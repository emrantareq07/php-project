<?php
// STEP 4: STOCK ENGINE
// Every change to stock in the whole system goes through stock_in() / stock_out().
// It updates the current balance (item_stocks) AND writes the history row (stock_ledgers)
// inside ONE database transaction, with the balance row locked (FOR UPDATE) so two users
// can never corrupt the balance at the same time.
// Later in Laravel this becomes:  App\Services\StockService
require_once __DIR__ . '/db.php';

class StockException extends Exception {}

/** Run $fn inside a DB transaction. Commits on success, rolls back on any error. */
function db_transaction(callable $fn) {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Current balance of one item in one store. */
function stock_balance(int $itemId, int $storeId): float {
    $st = db()->prepare('SELECT quantity FROM item_stocks WHERE item_id = ? AND store_id = ?');
    $st->execute([$itemId, $storeId]);
    $v = $st->fetchColumn();
    return $v === false ? 0.0 : (float)$v;
}

/**
 * Core mover. Do not call directly - use stock_in() / stock_out().
 * $opt keys: ref_type, ref_id, batch_no, expiry_date, remarks
 * Returns the new balance.
 */
function stock_move(string $dir, string $txnType, int $itemId, int $storeId,
                    float $qty, int $userId, array $opt = []): float
{
    $pdo = db();
    if (!$pdo->inTransaction()) {
        throw new StockException('stock_move() must be called inside db_transaction().');
    }
    $qty = round($qty, 3);
    if ($qty <= 0) throw new StockException('Quantity must be greater than zero.');

    // 1. make sure a balance row exists, then lock it
    $pdo->prepare('INSERT IGNORE INTO item_stocks (item_id, store_id, quantity) VALUES (?,?,0)')
        ->execute([$itemId, $storeId]);
    $st = $pdo->prepare('SELECT quantity FROM item_stocks WHERE item_id = ? AND store_id = ? FOR UPDATE');
    $st->execute([$itemId, $storeId]);
    $current = (float)$st->fetchColumn();

    // 2. compute new balance (never allow negative stock)
    $new = round($dir === 'IN' ? $current + $qty : $current - $qty, 3);
    if ($new < 0) {
        $n = $pdo->prepare('SELECT name, uom FROM items WHERE id = ?');
        $n->execute([$itemId]);
        $it = $n->fetch();
        throw new StockException(sprintf('Insufficient stock for "%s": available %s %s, requested %s.',
            $it['name'] ?? $itemId, fmt_qty($current), $it['uom'] ?? '', fmt_qty($qty)));
    }

    // 3. keep the per-batch balance in step (only when a batch number is given)
    $batch  = ($opt['batch_no'] ?? null) ?: null;
    $expiry = ($opt['expiry_date'] ?? null) ?: null;
    if ($batch !== null) {
        if ($dir === 'IN') {
            $pdo->prepare('INSERT INTO stock_batches (item_id, store_id, batch_no, expiry_date, quantity) VALUES (?,?,?,?,?)
                           ON DUPLICATE KEY UPDATE quantity = quantity + ?, expiry_date = COALESCE(expiry_date, ?)')
                ->execute([$itemId, $storeId, $batch, $expiry, $qty, $qty, $expiry]);
        } else {
            $b = $pdo->prepare('SELECT quantity FROM stock_batches WHERE item_id = ? AND store_id = ? AND batch_no = ? FOR UPDATE');
            $b->execute([$itemId, $storeId, $batch]);
            $have = $b->fetchColumn();
            if ($have === false || round((float)$have, 3) < $qty) {
                throw new StockException(sprintf('Batch "%s" has only %s available (requested %s).',
                    $batch, fmt_qty($have === false ? 0 : $have), fmt_qty($qty)));
            }
            $pdo->prepare('UPDATE stock_batches SET quantity = quantity - ? WHERE item_id = ? AND store_id = ? AND batch_no = ?')
                ->execute([$qty, $itemId, $storeId, $batch]);
        }
    }

    // 4. update balance + write ledger
    $pdo->prepare('UPDATE item_stocks SET quantity = ? WHERE item_id = ? AND store_id = ?')
        ->execute([$new, $itemId, $storeId]);

    $pdo->prepare('INSERT INTO stock_ledgers
        (item_id, store_id, txn_type, quantity, balance_after, ref_type, ref_id, batch_no, expiry_date, remarks, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            $itemId, $storeId, $txnType, $qty, $new,
            $opt['ref_type'] ?? null, $opt['ref_id'] ?? null,
            $batch, $expiry,
            $opt['remarks'] ?? null, $userId,
        ]);
    return $new;
}

/** Add stock. $txnType: GRN_IN | TRANSFER_IN | ADJUST_IN | OPENING */
function stock_in(string $txnType, int $itemId, int $storeId, float $qty, int $userId, array $opt = []): float {
    return stock_move('IN', $txnType, $itemId, $storeId, $qty, $userId, $opt);
}

/** Remove stock. $txnType: ISSUE_OUT | TRANSFER_OUT | ADJUST_OUT */
function stock_out(string $txnType, int $itemId, int $storeId, float $qty, int $userId, array $opt = []): float {
    return stock_move('OUT', $txnType, $itemId, $storeId, $qty, $userId, $opt);
}

/**
 * Issue stock using FEFO (First-Expiry-First-Out): earliest-expiry batch first,
 * batches without expiry after that, then any stock that has no batch number.
 * EXPIRED batches are never issued.
 * Returns the list of [batch_no, expiry_date, qty] that were taken.
 * Use this (not stock_out) for normal issues - it works for items without batches too.
 */
function stock_out_fefo(string $txnType, int $itemId, int $storeId, float $qty, int $userId, array $opt = []): array {
    $pdo = db();
    if (!$pdo->inTransaction()) {
        throw new StockException('stock_out_fefo() must be called inside db_transaction().');
    }
    $qty = round($qty, 3);
    if ($qty <= 0) throw new StockException('Quantity must be greater than zero.');

    // lock the balance row first (same order as stock_move -> no deadlocks)
    $pdo->prepare('INSERT IGNORE INTO item_stocks (item_id, store_id, quantity) VALUES (?,?,0)')->execute([$itemId, $storeId]);
    $st = $pdo->prepare('SELECT quantity FROM item_stocks WHERE item_id = ? AND store_id = ? FOR UPDATE');
    $st->execute([$itemId, $storeId]);
    $total = round((float)$st->fetchColumn(), 3);

    $st = $pdo->prepare('SELECT batch_no, expiry_date, quantity FROM stock_batches
                         WHERE item_id = ? AND store_id = ? AND quantity > 0
                         ORDER BY (expiry_date IS NULL), expiry_date, id FOR UPDATE');
    $st->execute([$itemId, $storeId]);
    $batches = $st->fetchAll();

    $today = date('Y-m-d');
    $allowExpired = !empty($opt['allow_expired']);   // true only for write-offs / adjustments
    $remaining = $qty; $parts = []; $expired = 0.0; $batchSum = 0.0;
    foreach ($batches as $b) {
        $batchSum += (float)$b['quantity'];
        if (!$allowExpired && $b['expiry_date'] !== null && $b['expiry_date'] < $today) { $expired += (float)$b['quantity']; continue; }
        if ($remaining <= 0) continue;
        $take = round(min($remaining, (float)$b['quantity']), 3);
        $parts[] = [$b['batch_no'], $b['expiry_date'], $take];
        $remaining = round($remaining - $take, 3);
    }
    // stock that never had a batch number (e.g. item became batch-tracked later)
    $unbatched = round($total - $batchSum, 3);
    if ($remaining > 0 && $unbatched > 0) {
        $take = round(min($remaining, $unbatched), 3);
        $parts[] = [null, null, $take];
        $remaining = round($remaining - $take, 3);
    }
    if ($remaining > 0) {
        $n = $pdo->prepare('SELECT name, uom FROM items WHERE id = ?');
        $n->execute([$itemId]);
        $it = $n->fetch();
        $usable = round($qty - $remaining, 3);
        $msg = sprintf('Insufficient usable stock for "%s": requested %s %s, usable %s.',
            $it['name'] ?? $itemId, fmt_qty($qty), $it['uom'] ?? '', fmt_qty($usable));
        if ($expired > 0) $msg .= sprintf(' %s %s is EXPIRED and cannot be issued.', fmt_qty($expired), $it['uom'] ?? '');
        throw new StockException($msg);
    }

    foreach ($parts as $p) {
        stock_out($txnType, $itemId, $storeId, $p[2], $userId, array_merge($opt, ['batch_no' => $p[0], 'expiry_date' => $p[1]]));
    }
    return $parts;
}

/** Most recently created batch of an item in a store (used to book surplus stock). */
function latest_batch(int $itemId, int $storeId): ?string {
    $st = db()->prepare('SELECT batch_no FROM stock_batches WHERE item_id = ? AND store_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$itemId, $storeId]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}

/**
 * Unique document numbers like GRN-2026-00012.
 * Insert the row with a temporary number, then call this with the new id.
 */
function doc_number(string $prefix, int $id): string {
    return sprintf('%s-%s-%05d', $prefix, date('Y'), $id);
}
function temp_number(): string {
    return 'TMP' . bin2hex(random_bytes(8));
}
