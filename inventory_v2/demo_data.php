<?php
// OPTIONAL - DEMO DATA GENERATOR (for testing / training only). DELETE THIS FILE before real use.
// Loads ~45 days of realistic activity for TSPCL and DAPFCL through the REAL stock engine, so the
// dashboard and all reports have data. Dates are back-dated. Works only on a database with NO
// transactions yet, and only for the admin user. Load demo_users.sql first for realistic user names.
require_once __DIR__ . '/includes/access.php';
require_once __DIR__ . '/includes/stock.php';
require_role('admin');
@set_time_limit(300);
$pdo = db();
$me = current_user();
$fresh = (int)$pdo->query('SELECT (SELECT COUNT(*) FROM stock_ledgers) + (SELECT COUNT(*) FROM grns) + (SELECT COUNT(*) FROM indents) + (SELECT COUNT(*) FROM stock_transfers)')->fetchColumn() === 0;
$log = []; $error = null;

// ----------------------------------------------------------------------------------- helpers
function uid(string $username): int {
    static $c = [];
    if (!isset($c[$username])) { $s = db()->prepare('SELECT id FROM users WHERE username = ?'); $s->execute([$username]); $c[$username] = (int)($s->fetchColumn() ?: current_user()['id']); }
    return $c[$username];
}
function at(int $daysAgo, int $hour = 10): string { return date('Y-m-d', strtotime("-$daysAgo days")) . sprintf(' %02d:%02d:%02d', $hour, mt_rand(0, 59), mt_rand(0, 59)); }
function maxLedger(): int { return (int)db()->query('SELECT COALESCE(MAX(id),0) FROM stock_ledgers')->fetchColumn(); }
/** move everything created since $since to the back-dated time $at */
function stamp(int $since, string $at, array $docs = []): void {
    db()->prepare('UPDATE stock_ledgers SET created_at = ? WHERE id > ?')->execute([$at, $since]);
    foreach ($docs as [$table, $id]) db()->prepare("UPDATE $table SET created_at = ? WHERE id = ?")->execute([$at, $id]);
}
function newDoc(string $table, string $col, string $prefix, array $cols, array $vals): int {
    $pdo = db();
    $pdo->prepare("INSERT INTO $table ($col, " . implode(',', $cols) . ') VALUES (?,' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_merge([temp_number()], $vals));
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE $table SET $col = ? WHERE id = ?")->execute([doc_number($prefix, $id), $id]);
    return $id;
}
$skipped = 0;
/** run one operation; a failure (e.g. not enough stock) skips it instead of stopping the whole demo */
function attempt(callable $fn) { global $skipped; try { return $fn(); } catch (Throwable $e) { $skipped++; return null; } }

function demo_grn(int $storeId, int $vendorId, string $dateAt, array $lines, int $by, int $inspector, bool $accept): ?int {
    return db_transaction(function ($pdo) use ($storeId, $vendorId, $dateAt, $lines, $by, $inspector, $accept) {
        $since = maxLedger(); $d = substr($dateAt, 0, 10);
        $id = newDoc('grns', 'grn_number', 'GRN', ['vendor_id', 'store_id', 'received_date', 'challan_no', 'created_by'], [$vendorId, $storeId, $d, 'CH-' . mt_rand(1000, 9999), $by]);
        $ins = $pdo->prepare('INSERT INTO grn_items (grn_id, item_id, received_qty, accepted_qty, rejected_qty, unit_price, batch_no, expiry_date) VALUES (?,?,?,?,?,?,?,?)');
        foreach ($lines as [$itemId, $qty, $price, $batch, $exp, $rejPct]) {
            $rej = $accept ? round($qty * $rejPct / 100, 3) : 0; $acc = $accept ? round($qty - $rej, 3) : 0;
            $ins->execute([$id, $itemId, $qty, $acc, $rej, $price, $batch, $exp]);
            if ($accept && $acc > 0) stock_in('GRN_IN', $itemId, $storeId, $acc, $inspector, ['ref_type' => 'grn', 'ref_id' => $id, 'batch_no' => $batch, 'expiry_date' => $exp, 'remarks' => 'GRN demo']);
        }
        if ($accept) $pdo->prepare("UPDATE grns SET status = 'accepted', inspected_by = ? WHERE id = ?")->execute([$inspector, $id]);
        stamp($since, $dateAt, [['grns', $id]]);
        return $id;
    });
}

/** mode: pending | approved | partial | issued */
function demo_indent(int $storeId, string $dept, int $by, int $approver, int $issuer, string $at, array $lines, string $mode, bool $gate = false): ?int {
    return db_transaction(function ($pdo) use ($storeId, $dept, $by, $approver, $issuer, $at, $lines, $mode, $gate) {
        $since = maxLedger(); $d = substr($at, 0, 10);
        $id = newDoc('indents', 'indent_number', 'IND', ['store_id', 'department', 'requested_by'], [$storeId, $dept, $by]);
        $li = [];
        $ins = $pdo->prepare('INSERT INTO indent_items (indent_id, item_id, requested_qty) VALUES (?,?,?)');
        foreach ($lines as [$itemId, $q]) { $ins->execute([$id, $itemId, $q]); $li[$itemId] = (int)$pdo->lastInsertId(); }
        $docs = [['indents', $id]];
        if ($mode !== 'pending') {
            $pdo->prepare('UPDATE indent_items SET approved_qty = requested_qty WHERE indent_id = ?')->execute([$id]);
            $pdo->prepare("UPDATE indents SET status = 'approved', approved_by = ? WHERE id = ?")->execute([$approver, $id]);
        }
        if ($mode === 'issued' || $mode === 'partial') {
            $iss = newDoc('issues', 'issue_number', 'ISS', ['indent_id', 'store_id', 'issue_date', 'received_by', 'issued_by'], [$id, $storeId, $d, 'Dept. representative', $issuer]);
            if ($gate) $pdo->prepare('UPDATE issues SET gate_pass_no = ? WHERE id = ?')->execute([doc_number('GP', $iss), $iss]);
            $docs[] = ['issues', $iss];
            $num = $pdo->query("SELECT issue_number FROM issues WHERE id = $iss")->fetchColumn();
            foreach ($lines as [$itemId, $q]) {
                $take = $mode === 'partial' ? round($q * 0.6, 3) : $q;
                if ($take <= 0) continue;
                stock_out_fefo('ISSUE_OUT', $itemId, $storeId, $take, $issuer, ['ref_type' => 'issue', 'ref_id' => $iss, 'remarks' => "Issue $num"]);
                $pdo->prepare('INSERT INTO issue_items (issue_id, item_id, quantity) VALUES (?,?,?)')->execute([$iss, $itemId, $take]);
                $pdo->prepare('UPDATE indent_items SET issued_qty = ? WHERE id = ?')->execute([$take, $li[$itemId]]);
            }
            $pdo->prepare('UPDATE indents SET status = ? WHERE id = ?')->execute([$mode === 'partial' ? 'partially_issued' : 'issued', $id]);
        }
        stamp($since, $at, $docs);
        return $id;
    });
}

function demo_prod(int $storeId, int $itemId, float $qty, string $at, string $plant, int $by): void {
    db_transaction(function ($pdo) use ($storeId, $itemId, $qty, $at, $plant, $by) {
        $since = maxLedger(); $d = substr($at, 0, 10);
        $pdo->prepare('INSERT INTO production_issues (store_id, item_id, quantity, consumption_date, shift, plant_unit, created_by) VALUES (?,?,?,?,?,?,?)')
            ->execute([$storeId, $itemId, $qty, $d, 'General', $plant, $by]);
        $pid = (int)$pdo->lastInsertId();
        stock_out_fefo('ISSUE_OUT', $itemId, $storeId, $qty, $by, ['ref_type' => 'production', 'ref_id' => $pid, 'remarks' => "Production use $d shift General - $plant"]);
        stamp($since, $at, [['production_issues', $pid]]);
    });
}

function demo_transfer(int $from, int $to, array $lines, string $at, int $by, int $disp, int $recv, bool $receive, int $shortItem = 0): void {
    db_transaction(function ($pdo) use ($from, $to, $lines, $at, $by, $disp, $recv, $receive, $shortItem) {
        $since = maxLedger();
        $id = newDoc('stock_transfers', 'transfer_number', 'TRF', ['from_store_id', 'to_store_id', 'created_by', 'remarks'], [$from, $to, $by, 'Demo transfer']);
        $no = $pdo->query("SELECT transfer_number FROM stock_transfers WHERE id = $id")->fetchColumn();
        $parts = [];
        foreach ($lines as [$itemId, $q]) {
            $pdo->prepare('INSERT INTO stock_transfer_items (transfer_id, item_id, quantity) VALUES (?,?,?)')->execute([$id, $itemId, $q]);
            $tiId = (int)$pdo->lastInsertId();
            $parts[$tiId] = [$itemId, $q, stock_out_fefo('TRANSFER_OUT', $itemId, $from, $q, $disp, ['ref_type' => 'transfer', 'ref_id' => $id, 'remarks' => "Transfer $no"])];
            foreach ($parts[$tiId][2] as $p) $pdo->prepare('INSERT INTO stock_transfer_batches (transfer_item_id, batch_no, expiry_date, quantity) VALUES (?,?,?,?)')->execute([$tiId, $p[0], $p[1], $p[2]]);
        }
        $pdo->prepare("UPDATE stock_transfers SET status = 'in_transit', dispatched_by = ?, dispatched_at = ? WHERE id = ?")->execute([$disp, $at, $id]);
        if ($receive) {
            foreach ($parts as $tiId => [$itemId, $q, $bp]) {
                $remaining = $itemId === $shortItem ? $q - 1 : $q;
                foreach ($bp as $p) { $take = min($remaining, $p[2]); if ($take > 0) stock_in('TRANSFER_IN', $itemId, $to, $take, $recv, ['ref_type' => 'transfer', 'ref_id' => $id, 'batch_no' => $p[0], 'expiry_date' => $p[1], 'remarks' => "Transfer $no"]); $remaining -= $take; }
                $pdo->prepare('UPDATE stock_transfer_items SET received_qty = ? WHERE id = ?')->execute([$itemId === $shortItem ? $q - 1 : $q, $tiId]);
            }
            $pdo->prepare("UPDATE stock_transfers SET status = 'received', received_by = ?, received_at = ?, remarks = ? WHERE id = ?")
                ->execute([$recv, $at, $shortItem ? 'Demo transfer | Receipt note: 1 damaged in transit' : 'Demo transfer', $id]);
        }
        stamp($since, $at, [['stock_transfers', $id]]);
    });
}

function demo_count(int $storeId, int $by, int $approver, string $at, bool $approve, array $deltaByItem = []): void {
    db_transaction(function ($pdo) use ($storeId, $by, $approver, $at, $approve, $deltaByItem) {
        $since = maxLedger();
        $id = newDoc('stock_verifications', 'verification_number', 'CNT', ['store_id', 'count_date', 'remarks', 'created_by'], [$storeId, substr($at, 0, 10), 'Demo verification', $by]);
        $num = $pdo->query("SELECT verification_number FROM stock_verifications WHERE id = $id")->fetchColumn();
        $stocks = $pdo->prepare('SELECT item_id, quantity FROM item_stocks WHERE store_id = ? AND quantity > 0 ORDER BY item_id'); $stocks->execute([$storeId]);
        $ins = $pdo->prepare('INSERT INTO stock_verification_items (verification_id, item_id, batch_no, expiry_date, system_qty, counted_qty) VALUES (?,?,?,?,?,?)');
        $bq = $pdo->prepare('SELECT batch_no, expiry_date, quantity FROM stock_batches WHERE item_id = ? AND store_id = ? AND quantity > 0 ORDER BY expiry_date, id');
        $rows = []; $n = 0;
        foreach ($stocks->fetchAll() as $s) {
            $bq->execute([$s['item_id'], $storeId]); $sum = 0.0; $lines = [];
            foreach ($bq->fetchAll() as $b) { $lines[] = [$b['batch_no'], $b['expiry_date'], (float)$b['quantity']]; $sum += (float)$b['quantity']; }
            if (round((float)$s['quantity'] - $sum, 3) > 0) $lines[] = [null, null, round((float)$s['quantity'] - $sum, 3)];
            foreach ($lines as $first => [$bn, $ex, $sys]) {
                $n++;
                $counted = $sys + ($first === 0 ? ($deltaByItem[$s['item_id']] ?? 0) : 0);
                if (!$approve && $n % 2 === 0) $counted = null;                       // an unfinished count
                $ins->execute([$id, $s['item_id'], $bn, $ex, $sys, $counted]);
                $rows[] = [$s['item_id'], $bn, $ex, $sys, $counted];
            }
        }
        if ($approve) {
            foreach ($rows as [$itemId, $bn, $ex, $sys, $counted]) {
                $delta = round($counted - $sys, 3); if (abs($delta) < 0.0005) continue;
                $opt = ['ref_type' => 'verification', 'ref_id' => $id, 'batch_no' => $bn, 'expiry_date' => $ex, 'remarks' => "Stock count $num"];
                if ($delta > 0) stock_in('ADJUST_IN', $itemId, $storeId, $delta, $approver, $opt); else stock_out('ADJUST_OUT', $itemId, $storeId, -$delta, $approver, $opt);
            }
            $pdo->prepare("UPDATE stock_verifications SET status = 'approved', submitted_at = ?, approved_by = ?, approved_at = ? WHERE id = ?")->execute([$at, $approver, $at, $id]);
        }
        stamp($since, $at, [['stock_verifications', $id]]);
    });
}

function demo_dip(int $tankId, string $at, float $level, int $by): void {
    $d = substr($at, 0, 10);
    db()->prepare('INSERT INTO tank_dips (tank_id, dip_date, level_qty, recorded_by, remarks, created_at) VALUES (?,?,?,?,?,?)')->execute([$tankId, $d, $level, $by, 'Demo dip', $at]);
    db()->prepare('UPDATE tank_stocks SET current_level = ?, last_dip_date = ? WHERE id = ?')->execute([$level, $d, $tankId]);
}

/** post the measured-vs-book difference the way modules/bulk.php does (uses current balance = book at that moment) */
function demo_recon(int $storeId, int $itemId, string $source, float $phys, string $at, int $manager, string $reason): void {
    db_transaction(function ($pdo) use ($storeId, $itemId, $source, $phys, $at, $manager, $reason) {
        $since = maxLedger(); $book = stock_balance($itemId, $storeId); $delta = round($phys - $book, 3);
        if (abs($delta) < 0.0005) return;
        $opt = ['ref_type' => 'bulk_recon', 'remarks' => 'Bulk reconciliation: ' . $reason];
        if ($delta > 0) { $opt['batch_no'] = latest_batch($itemId, $storeId) ?? 'ADJ-DEMO'; stock_in('ADJUST_IN', $itemId, $storeId, $delta, $manager, $opt); }
        else { $opt['allow_expired'] = true; stock_out_fefo('ADJUST_OUT', $itemId, $storeId, -$delta, $manager, $opt); }
        $pdo->prepare('INSERT INTO bulk_reconciliations (store_id, item_id, as_of_date, source, physical_qty, book_qty, variance, reason, posted_by, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$storeId, $itemId, substr($at, 0, 10), $source, $phys, $book, $delta, $reason, $manager, $at]);
        stamp($since, $at);
    });
}

// ----------------------------------------------------------------------------------- the generator
function demo_generate(): array {
    $pdo = db(); mt_srand(2026);
    $o = [];
    // vendors
    foreach (['Bengal Phosphate Traders', 'Chittagong Chemical Supply', 'Dhaka Industrial Spares Ltd', 'National Stationery House', 'Medilife Pharma Distributors', 'PetroFuel Services'] as $v)
        $pdo->prepare('INSERT INTO vendors (name, phone) VALUES (?,?)')->execute([$v, '01' . mt_rand(700000000, 999999999)]);
    $vend = fn($i) => (int)$pdo->query('SELECT id FROM vendors ORDER BY id DESC LIMIT 1 OFFSET ' . (5 - $i))->fetchColumn();   // 0..5 = the six vendors above
    // extra items (code, category, name, uom, type, reorder, batch, expiry, returnable)
    $new = [['SP-0002',1,'Mechanical Seal 50mm','pcs','count',5,0,0,0],['SP-0003',1,'V-Belt B-72','pcs','count',10,0,0,0],['SP-0004',1,'Acid Pump Impeller','pcs','count',2,0,0,0],
            ['SP-0005',1,'Pressure Gauge 0-10 bar','pcs','count',4,0,0,0],['SP-0006',1,'Gearbox Oil Seal','pcs','count',6,0,0,0],
            ['CH-0001',2,'Caustic Soda Flakes','kg','weight',500,1,1,0],['CH-0002',2,'Vanadium Catalyst','kg','weight',200,1,0,0],['CH-0003',2,'Hydrochloric Acid (Lab)','ltr','volume',20,1,1,0],
            ['FL-0001',5,'Diesel','ltr','volume',2000,0,0,0],['FL-0002',5,'Gear Oil SAE 90','ltr','volume',100,0,0,0],['TL-0002',6,'Ball Peen Hammer','pcs','count',3,0,0,1],
            ['ST-0003',7,'Envelope A4 (box of 500)','box','count',5,0,0,0],['ST-0004',7,'Pencil HB (box of 12)','box','count',20,0,0,0],['CP-0002',8,'USB Mouse','pcs','count',5,0,0,0],
            ['MD-0002',9,'Saline 500 ml','pcs','count',50,1,1,0],['MD-0003',9,'Crepe Bandage Roll','pcs','count',40,0,0,0]];
    foreach ($new as [$code, $cat, $name, $uom, $type, $re, $b, $x, $r])
        $pdo->prepare('INSERT INTO items (category_id, code, name, uom, uom_type, reorder_level, is_batch_tracked, is_expiry_tracked, is_returnable) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$cat, $code, $name, $uom, $type, $re, $b, $x, $r]);
    $item = []; foreach ($pdo->query('SELECT id, code FROM items') as $r) $item[$r['code']] = (int)$r['id'];
    $price = ['RM-0001'=>16500,'RM-0002'=>21500,'RM-0003'=>98000,'PK-0001'=>28,'SP-0001'=>2500,'TL-0001'=>3800,'ST-0001'=>520,'ST-0002'=>12,'CP-0001'=>7500,'MD-0001'=>18,
              'SP-0002'=>18500,'SP-0003'=>950,'SP-0004'=>64000,'SP-0005'=>3200,'SP-0006'=>1400,'CH-0001'=>78,'CH-0002'=>4800,'CH-0003'=>210,'FL-0001'=>112,'FL-0002'=>420,
              'TL-0002'=>1100,'ST-0003'=>1250,'ST-0004'=>96,'CP-0002'=>450,'MD-0002'=>85,'MD-0003'=>60];
    $plan = ['spare_parts' => [['SP-0001',60],['SP-0002',25],['SP-0003',80],['SP-0004',6],['SP-0005',30],['SP-0006',100]],
             'chemical' => [['CH-0001',2000],['CH-0002',800],['CH-0003',120]], 'bag_packing' => [['PK-0001',300000]],
             'fuel_lubricant' => [['FL-0001',20000],['FL-0002',800]], 'tools_tackles' => [['TL-0001',12],['TL-0002',15]],
             'general' => [['ST-0001',400],['ST-0002',3000],['ST-0003',30],['ST-0004',200],['CP-0001',20],['CP-0002',15]],
             'medical' => [['MD-0001',2000],['MD-0002',400],['MD-0003',300]]];
    $short = ['spare_parts'=>'sp','chemical'=>'chem','raw_material'=>'rm','bag_packing'=>'bag','finished_goods'=>'fg','fuel_lubricant'=>'fuel','tools_tackles'=>'tools','general'=>'gen','medical'=>'med'];
    $depts = ['Mechanical Maintenance', 'Electrical Maintenance', 'Instrumentation', 'Production', 'Civil', 'Safety & Fire', 'Administration', 'Laboratory', 'Packing Section'];
    $isBatch = fn($code) => in_array($code, ['CH-0001','CH-0002','CH-0003','MD-0001','MD-0002'], true);
    $hasExp  = fn($code) => in_array($code, ['CH-0001','CH-0003','MD-0001','MD-0002'], true);

    $events = []; $seq = 0;
    $ev = function (int $daysAgo, callable $fn) use (&$events, &$seq) { $events[] = [$daysAgo, $seq++, $fn]; };

    foreach (['TSPCL' => 'tspcl', 'DAPFCL' => 'dapfcl'] as $fc => $suf) {
        $st = []; foreach ($pdo->query("SELECT s.id, s.type FROM stores s JOIN factories f ON f.id = s.factory_id WHERE f.code = '$fc'") as $r) $st[$r['type']] = (int)$r['id'];
        $keeper = fn($type) => uid($short[$type] . '.' . $suf);
        $off1 = uid("officer1.$suf"); $off2 = uid("officer2.$suf"); $mgr = uid("mgr.$suf");
        $k = $fc === 'DAPFCL' ? 0.8 : 1.0; $plant = $fc === 'TSPCL' ? 'TSP Plant' : 'DAP Plant';

        // --- 1. opening stock of an EXPIRED medicine batch (shows up in the expiry report)
        $ev(46, function () use ($st, $item, $off1) { attempt(fn() => db_transaction(function () use ($st, $item, $off1) {
            $since = maxLedger();
            stock_in('OPENING', $item['MD-0001'], $st['medical'], 60, $off1, ['ref_type' => 'opening', 'batch_no' => 'OLD-2025', 'expiry_date' => date('Y-m-d', strtotime('-30 days')), 'remarks' => 'Opening balance']);
            stamp($since, at(46)); })); });

        // --- 2. first receipts for every ordinary store
        foreach ($plan as $type => $items) {
            $ev(45, function () use ($st, $type, $items, $item, $price, $isBatch, $hasExp, $vend, $k, $keeper, $off1, $off2) {
                $lines = [];
                foreach ($items as [$code, $q]) {
                    $exp = $hasExp($code) ? date('Y-m-d', strtotime('+14 months')) : null;
                    if ($code === 'MD-0002') $exp = date('Y-m-d', strtotime('+40 days'));           // near-expiry batch for the demo
                    $lines[] = [$item[$code], max(1, round($q * $k)), $price[$code], $isBatch($code) ? 'B-' . $code . '-01' : null, $exp, mt_rand(0, 3) === 0 ? 2 : 0];
                }
                $vi = ['spare_parts'=>2,'chemical'=>1,'bag_packing'=>3,'fuel_lubricant'=>5,'tools_tackles'=>2,'general'=>3,'medical'=>4][$type];
                attempt(fn() => demo_grn($st[$type], $vend($vi), at(45), $lines, $keeper($type), $off1, true));
            });
        }
        // --- 3. bulk raw material shipments
        $rm = $st['raw_material'];
        $ship = [[45,'RM-0001',6000,'RP-SHIP-01'],[30,'RM-0001',6000,'RP-SHIP-02'],
                 [45,'RM-0002',1500,'SA-LOT-01'],[33,'RM-0002',1500,'SA-LOT-02'],[21,'RM-0002',1500,'SA-LOT-03'],[9,'RM-0002',1500,'SA-LOT-04'],
                 [45,'RM-0003',1200,'PA-LOT-01'],[30,'RM-0003',1200,'PA-LOT-02'],[15,'RM-0003',1200,'PA-LOT-03']];
        foreach ($ship as [$d, $code, $q, $batch]) $ev($d, function () use ($rm, $item, $price, $vend, $off1, $off2, $keeper, $d, $code, $q, $batch, $suf) {
            attempt(fn() => demo_grn($rm, $vend(0), at($d, 8), [[$item[$code], $q, $price[$code], $batch, null, 0]], $keeper('raw_material'), $off2, true)); });
        // a GRN still waiting for inspection
        $ev(1, function () use ($st, $item, $price, $vend, $keeper) { attempt(fn() => demo_grn($st['spare_parts'], $vend(2), at(1, 15), [[$item['SP-0003'], 40, $price['SP-0003'], null, null, 0], [$item['SP-0006'], 50, $price['SP-0006'], null, null, 0]], $keeper('spare_parts'), 0, false)); });

        // --- 4. tanks
        $tank = [];
        foreach ([['SA-1', 'RM-0002', 1500], ['SA-2', 'RM-0002', 1500], ['PA-1', 'RM-0003', 2500]] as [$n, $code, $cap]) {
            $pdo->prepare('INSERT INTO tank_stocks (item_id, store_id, tank_name, capacity) VALUES (?,?,?,?)')->execute([$item[$code], $rm, $n, $cap]);
            $tank[$n] = (int)$pdo->lastInsertId();
        }

        // --- 5. daily production use (day 38 .. 1)
        for ($d = 38; $d >= 1; $d--) $ev($d, function () use ($rm, $item, $d, $plant, $k, $keeper) {
            $u = $keeper('raw_material');
            attempt(fn() => demo_prod($rm, $item['RM-0001'], round((300 * $k + mt_rand(-15, 15)) * 2) / 2, at($d, 14), $plant, $u));
            attempt(fn() => demo_prod($rm, $item['RM-0002'], round((130 + mt_rand(-10, 10)) * 2) / 2, at($d, 14), $plant, $u));
            attempt(fn() => demo_prod($rm, $item['RM-0003'], round((85 + mt_rand(-5, 5)) * 2) / 2, at($d, 14), $plant, $u));
        });

        // --- 6. dips, survey and reconciliations
        foreach ([14, 7, 1] as $d) $ev($d, function () use ($rm, $item, $tank, $d, $keeper, $mgr) {
            $u = $keeper('raw_material');
            $sa = stock_balance($item['RM-0002'], $rm) * (1 - mt_rand(2, 9) / 1000); $pa = stock_balance($item['RM-0003'], $rm) * (1 - mt_rand(2, 9) / 1000);
            attempt(function () use ($tank, $d, $sa, $pa, $u, $rm, $item, $mgr) {
                demo_dip($tank['SA-1'], at($d, 16), min(1500, round($sa * 0.55, 3)), $u); demo_dip($tank['SA-2'], at($d, 16), min(1500, round($sa * 0.45, 3)), $u);
                demo_dip($tank['PA-1'], at($d, 16), min(2500, round($pa, 3)), $u);
                if ($d === 14) { demo_recon($rm, $item['RM-0002'], 'tank', round($sa, 3), at($d, 17), $mgr, 'Evaporation and line losses'); demo_recon($rm, $item['RM-0003'], 'tank', round($pa, 3), at($d, 17), $mgr, 'Measurement tolerance'); }
            });
        });
        foreach ([10, 1] as $d) $ev($d, function () use ($rm, $item, $d, $mgr) {
            attempt(function () use ($rm, $item, $d, $mgr) {
                $phys = round(stock_balance($item['RM-0001'], $rm) * (1 - mt_rand(3, 8) / 1000), 3);
                db()->prepare('INSERT INTO stockpile_readings (item_id, store_id, reading_date, weight_mt, surveyed_by, remarks) VALUES (?,?,?,?,?,?)')
                    ->execute([$item['RM-0001'], $rm, substr(at($d), 0, 10), $phys, $mgr, 'Demo stockpile survey']);
                if ($d === 10) demo_recon($rm, $item['RM-0001'], 'stockpile', $phys, at($d, 17), $mgr, 'Stockpile survey difference (handling loss)');
            });
        });

        // --- 7. indents -> approval -> issue for the ordinary stores
        foreach (array_keys($plan) as $type) {
            foreach ([34, 27, 20, 13, 6, 2] as $di => $d) $ev($d, function () use ($type, $di, $d, $plan, $item, $st, $k, $depts, $keeper, $off1, $off2) {
                $cands = $plan[$type];
                $pick = array_slice($cands, mt_rand(0, max(0, count($cands) - 2)), 2);
                $lines = [];
                foreach ($pick as [$code, $q]) $lines[] = [$item[$code], max(1, (int)round($q * $k * mt_rand(2, 6) / 100))];
                $dept = ['bag_packing' => 'Packing Section', 'chemical' => 'Laboratory', 'medical' => 'Dispensary'][$type] ?? $depts[mt_rand(0, 6)];
                $u = $keeper($type);
                attempt(fn() => demo_indent($st[$type], $dept, $u, $di % 2 ? $off2 : $off1, $u, at($d, 11), $lines, mt_rand(1, 6) === 1 ? 'partial' : 'issued', mt_rand(1, 4) === 1));
            });
        }
        // open items that make the dashboard interesting
        $ev(1, function () use ($st, $item, $keeper, $off1) {
            attempt(fn() => demo_indent($st['spare_parts'], 'Mechanical Maintenance', $keeper('spare_parts'), $off1, $keeper('spare_parts'), at(1, 12), [[$item['SP-0001'], 8], [$item['SP-0004'], 1]], 'pending'));
            attempt(fn() => demo_indent($st['general'], 'Administration', $keeper('general'), $off1, $keeper('general'), at(1, 13), [[$item['ST-0001'], 20]], 'pending'));
        });
        $ev(0, function () use ($st, $item, $keeper, $off1) {
            attempt(fn() => demo_indent($st['chemical'], 'Laboratory', $keeper('chemical'), $off1, $keeper('chemical'), at(0, 9), [[$item['CH-0002'], 40]], 'approved'));
        });

        // --- 8. transfers (two completed, one still in transit)
        $ev(12, function () use ($st, $item, $off1, $keeper) { attempt(fn() => demo_transfer($st['spare_parts'], $st['tools_tackles'], [[$item['SP-0005'], 4]], at(12, 10), $keeper('spare_parts'), $off1, $keeper('tools_tackles'), true)); });
        $ev(8, function () use ($st, $item, $off1, $keeper) { attempt(fn() => demo_transfer($st['tools_tackles'], $st['spare_parts'], [[$item['TL-0002'], 3]], at(8, 10), $keeper('tools_tackles'), $off1, $keeper('spare_parts'), true, $item['TL-0002'])); });
        $ev(1, function () use ($st, $item, $off1, $keeper) { attempt(fn() => demo_transfer($st['spare_parts'], $st['chemical'], [[$item['SP-0003'], 10]], at(1, 16), $keeper('spare_parts'), $off1, 0, false)); });

        // --- 9. physical counts (one approved with small differences, one unfinished)
        $ev(5, function () use ($st, $item, $off1, $mgr) { attempt(fn() => demo_count($st['general'], $off1, $mgr, at(5, 15), true, [$item['ST-0002'] => -12, $item['CP-0002'] => -1])); });
        $ev(0, function () use ($st, $off2, $mgr) { attempt(fn() => demo_count($st['medical'], $off2, $mgr, at(0, 11), false)); });
    }

    // ---- run everything in time order
    usort($events, fn($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
    foreach ($events as [, , $fn]) $fn();
    audit('demo_data', null, null, 'Demo data generated');

    $o = [];
    foreach (['grns', 'grn_items', 'indents', 'issues', 'production_issues', 'stock_transfers', 'stock_verifications', 'tank_dips', 'stockpile_readings', 'bulk_reconciliations', 'stock_ledgers', 'stock_batches', 'item_stocks'] as $t)
        $o[$t] = (int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    return $o;
}

// ----------------------------------------------------------------------------------- page
$summary = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$fresh) $error = 'This database already has transactions. Demo data can only be loaded into an empty database.';
    else {
        try { $summary = demo_generate(); $fresh = false; }
        catch (Throwable $e) { $error = 'Demo data failed: ' . $e->getMessage(); }
    }
}
$GLOBALS['skipped'] = $skipped;
$pageTitle = 'Demo Data';
require __DIR__ . '/includes/header.php';
?>
<h2>Demo Data Generator</h2>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($summary): ?>
    <div class="alert alert-success">Demo data loaded. <?= (int)$GLOBALS['skipped'] ?> operation(s) skipped. <b>Now delete demo_data.php from the server.</b></div>
    <section class="panel"><table><thead><tr><th>Table</th><th class="r">Rows</th></tr></thead><tbody>
    <?php foreach ($summary as $t => $n): ?><tr><td><?= e($t) ?></td><td class="r"><?= number_format($n) ?></td></tr><?php endforeach; ?></tbody></table>
    <p><a class="btn" href="<?= e(url('index.php')) ?>">Go to Dashboard</a> <a class="btn secondary" href="<?= e(url('modules/reports.php')) ?>">Open Reports</a></p></section>
<?php else: ?>
    <section class="panel">
        <p>This loads about <b>45 days</b> of realistic activity for <b>TSPCL</b> and <b>DAPFCL</b>: receipts with prices, issues against approved indents,
           daily rock phosphate / acid consumption, tank dips and stockpile surveys with reconciliations, transfers, a stock count,
           a near-expiry and an expired batch, and some open items (pending indents, a GRN awaiting inspection, a transfer in transit).</p>
        <p class="muted">Everything goes through the real stock engine, so balances, ledger and batches stay consistent. Use only for testing or training.</p>
        <?php if (!$fresh): ?>
            <div class="alert alert-warning">This database already contains transactions, so demo data cannot be loaded.</div>
        <?php else: ?>
            <form method="post"><?= csrf_field() ?><button onclick="return confirm('Load demo data now? This can take a few seconds.')">Load Demo Data</button></form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
