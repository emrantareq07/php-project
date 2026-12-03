<?php
// STEP 6: Report definitions + queries.
// Every report is: a definition (title, who may run it, which filters) + a function rpt_xxx($filters) that returns
//   ['columns' => [[key,label,type]...], 'rows' => [assoc...], 'totals' => assoc|null, 'note' => string]
// Column types: text | qty | money | int | date | pct     (the same data feeds the screen, Excel, PDF and CSV)
require_once __DIR__ . '/access.php';

const REPORT_MAX_ROWS = 50000;

// weighted-average purchase price of an item, from accepted GRN lines that carry a price
const AVG_PRICE_SQL = "(SELECT SUM(gi.accepted_qty*gi.unit_price)/NULLIF(SUM(gi.accepted_qty),0) FROM grn_items gi
    JOIN grns g ON g.id = gi.grn_id WHERE gi.item_id = %s AND g.status = 'accepted' AND gi.accepted_qty > 0 AND gi.unit_price > 0)";

function report_defs(): array {
    return [
        'stock_statement'  => ['group'=>'Stock', 'title'=>'Stock Statement', 'role'=>'store_officer', 'filters'=>['store','category','as_of','low_only'],
            'desc'=>'Closing balance of every item, store-wise and category-wise, as of any date.'],
        'stock_valuation'  => ['group'=>'Stock', 'title'=>'Stock Valuation', 'role'=>'manager', 'filters'=>['store','category'],
            'desc'=>'Current stock value using the weighted-average purchase price from accepted GRNs.'],
        'bin_card'         => ['group'=>'Stock', 'title'=>'Bin Card / Item Ledger', 'role'=>'store_officer', 'filters'=>['store_req','item_req','from','to'], 'from_days'=>90,
            'desc'=>'Every movement of one item in one store with opening balance, receipts, issues and running balance.'],
        'dead_stock'       => ['group'=>'Stock', 'title'=>'Non-moving / Dead Stock', 'role'=>'store_officer', 'filters'=>['store','days'], 'days'=>180,
            'desc'=>'Items with stock that have not been issued or transferred out for N days.'],
        'expiry'           => ['group'=>'Stock', 'title'=>'Batch & Expiry', 'role'=>'store_officer', 'filters'=>['store','days'], 'days'=>90,
            'desc'=>'Batches that are expired or will expire within N days.'],
        'consumption_item' => ['group'=>'Consumption & Analysis', 'title'=>'Consumption by Item', 'role'=>'store_officer', 'filters'=>['store','from','to'],
            'desc'=>'Quantity issued against indents plus production use, per item and store.'],
        'consumption_dept' => ['group'=>'Consumption & Analysis', 'title'=>'Consumption by Department', 'role'=>'store_officer', 'filters'=>['store','from','to'],
            'desc'=>'What each department (and plant unit) consumed in the period.'],
        'abc_analysis'     => ['group'=>'Consumption & Analysis', 'title'=>'ABC Analysis', 'role'=>'manager', 'filters'=>['store','from','to'], 'from_days'=>365,
            'desc'=>'Items ranked by consumption value: A = top 80%, B = next 15%, C = last 5%.'],
        'grn_register'     => ['group'=>'Registers', 'title'=>'GRN Register', 'role'=>'store_officer', 'filters'=>['store','vendor','status','from','to'],
            'status_options'=>['pending_inspection','accepted','rejected'], 'desc'=>'All goods received, line by line, with accepted / rejected quantities and value.'],
        'issue_register'   => ['group'=>'Registers', 'title'=>'Issue Register', 'role'=>'store_officer', 'filters'=>['store','dept','from','to'],
            'desc'=>'All material issued, line by line, with department, receiver and gate pass.'],
        'transfer_register'=> ['group'=>'Registers', 'title'=>'Stock Transfer Register', 'role'=>'store_officer', 'filters'=>['store','status','from','to'],
            'status_options'=>['pending','in_transit','received','cancelled'], 'desc'=>'Transfers between stores with quantities sent, received and any shortage.'],
        'bulk_recon'       => ['group'=>'Registers', 'title'=>'Bulk Reconciliation History', 'role'=>'manager', 'filters'=>['store','from','to'],
            'desc'=>'Book-vs-measured adjustments posted for rock phosphate and acids.'],
        'audit_log'        => ['group'=>'Audit', 'title'=>'Audit Trail', 'role'=>'admin', 'filters'=>['from','to','q'], 'from_days'=>7,
            'desc'=>'Who did what and when (logins, creations, approvals, adjustments).'],
    ];
}

// ------------------------------------------------------------------ helpers
function rq(string $sql, array $p = []): array { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(); }

/** store ids the report may use: all my stores, or the one chosen (if allowed) */
function rstore_ids(array $f): array {
    $ids = allowed_store_ids() ?: [0];
    if (!empty($f['store']) && in_array((int)$f['store'], $ids, true)) $ids = [(int)$f['store']];
    return array_map('intval', $ids);
}
function sc(array $f, string $col): string { return "$col IN (" . implode(',', rstore_ids($f)) . ')'; }
function C(string $key, string $label, string $type = 'text'): array { return ['key' => $key, 'label' => $label, 'type' => $type]; }

function report_inputs(array $def): array {
    $g = fn($k, $d = '') => isset($_GET[$k]) ? trim((string)$_GET[$k]) : $d;
    $vd = fn($s) => (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s)) ? $s : null;
    $today = date('Y-m-d');
    $f = [
        'store' => (int)$g('store', 0), 'category' => (int)$g('category', 0), 'vendor' => (int)$g('vendor', 0), 'item' => (int)$g('item', 0),
        'status' => $g('status'), 'dept' => $g('dept'), 'q' => $g('q'), 'low_only' => isset($_GET['low_only']),
        'days' => max(0, (int)$g('days', (string)($def['days'] ?? 90))),
        'from' => $vd($g('from')) ?: date('Y-m-d', strtotime('-' . ($def['from_days'] ?? 30) . ' days')),
        'to' => $vd($g('to')) ?: $today, 'as_of' => $vd($g('as_of')) ?: $today,
    ];
    if ($f['from'] > $f['to']) [$f['from'], $f['to']] = [$f['to'], $f['from']];
    if (empty($def['status_options']) || !in_array($f['status'], $def['status_options'], true)) $f['status'] = '';
    return $f;
}

/** Is the report ready to run (required filters present)? Returns an error message or null. */
function report_missing(array $def, array $f): ?string {
    if (in_array('store_req', $def['filters'], true) && !can_use_store((int)$f['store'])) return 'Please choose a store.';
    if (in_array('item_req', $def['filters'], true) && !$f['item']) return 'Please choose an item.';
    return null;
}

function report_filter_text(array $def, array $f): array {
    $out = [];
    $name = fn($sql, $id) => (rq($sql, [$id])[0]['n'] ?? '?');
    foreach ($def['filters'] as $k) {
        switch ($k) {
            case 'store': case 'store_req':
                $out[] = 'Store: ' . ($f['store'] && can_use_store((int)$f['store']) ? $name("SELECT CONCAT(code,' - ',name) AS n FROM stores WHERE id = ?", $f['store']) : 'all my stores'); break;
            case 'category': $out[] = 'Category: ' . ($f['category'] ? $name('SELECT name AS n FROM item_categories WHERE id = ?', $f['category']) : 'all'); break;
            case 'vendor':   $out[] = 'Vendor: ' . ($f['vendor'] ? $name('SELECT name AS n FROM vendors WHERE id = ?', $f['vendor']) : 'all'); break;
            case 'item_req': $out[] = 'Item: ' . $name("SELECT CONCAT(code,' - ',name) AS n FROM items WHERE id = ?", $f['item']); break;
            case 'status':   $out[] = 'Status: ' . ($f['status'] ? str_replace('_', ' ', $f['status']) : 'all'); break;
            case 'dept':     if ($f['dept'] !== '') $out[] = 'Department contains: ' . $f['dept']; break;
            case 'q':        if ($f['q'] !== '') $out[] = 'Search: ' . $f['q']; break;
            case 'low_only': if ($f['low_only']) $out[] = 'Low stock only'; break;
            case 'days':     $out[] = 'Days: ' . $f['days']; break;
            case 'as_of':    $out[] = 'As of: ' . date('d-M-Y', strtotime($f['as_of'])); break;
            case 'from':     $out[] = 'Period: ' . date('d-M-Y', strtotime($f['from'])) . ' to ' . date('d-M-Y', strtotime($f['to'])); break;
        }
    }
    return $out;
}

function cell_text($v, string $type): string {
    if ($v === null || $v === '') return '';
    if (in_array($type, ['qty', 'money', 'int', 'pct'], true) && !is_numeric($v)) return (string)$v;   // e.g. the word TOTAL
    switch ($type) {
        case 'qty':   return fmt_qty($v);
        case 'money': return number_format((float)$v, 2);
        case 'int':   return number_format((float)$v, 0);
        case 'pct':   return number_format((float)$v, 2) . '%';
        case 'date':  return date('d-M-Y', strtotime(substr((string)$v, 0, 10)));
        default:      return (string)$v;
    }
}
function col_align(string $type): string { return in_array($type, ['qty', 'money', 'int', 'pct'], true) ? 'r' : 'l'; }

function run_report(string $key, array $f): array {
    $fn = 'rpt_' . $key;
    $res = $fn($f);
    $res += ['totals' => null, 'note' => ''];
    if ($res['totals'] !== null) { $k0 = $res['columns'][0]['key']; if (!isset($res['totals'][$k0])) $res['totals'][$k0] = 'TOTAL'; }
    return $res;
}

// ------------------------------------------------------------------ STOCK
function rpt_stock_statement(array $f): array {
    $p = [$f['as_of'] . ' 23:59:59']; $w = sc($f, 'st.store_id');
    if ($f['category']) { $w .= ' AND i.category_id = ?'; $p[] = $f['category']; }
    $having = 'balance <> 0' . ($f['low_only'] ? ' AND reorder_level > 0 AND balance <= reorder_level' : '');
    $rows = rq("SELECT * FROM (
        SELECT fa.code AS factory, s.code AS store_code, s.name AS store_name, c.name AS category, i.code, i.name AS item, i.uom, i.reorder_level,
          COALESCE((SELECT l.balance_after FROM stock_ledgers l WHERE l.item_id = st.item_id AND l.store_id = st.store_id AND l.created_at <= ? ORDER BY l.id DESC LIMIT 1), 0) AS balance
        FROM item_stocks st JOIN items i ON i.id = st.item_id JOIN item_categories c ON c.id = i.category_id
        JOIN stores s ON s.id = st.store_id JOIN factories fa ON fa.id = s.factory_id WHERE $w) x
        WHERE $having ORDER BY factory, store_code, category, item LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    foreach ($rows as &$r) $r['status'] = ($r['reorder_level'] > 0 && $r['balance'] <= $r['reorder_level']) ? 'LOW' : 'OK';
    return ['columns' => [C('factory', 'Factory'), C('store_code', 'Store'), C('category', 'Category'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'),
                          C('balance', 'Balance', 'qty'), C('reorder_level', 'Reorder Level', 'qty'), C('status', 'Status')], 'rows' => $rows,
            'note' => 'Balances are taken from the stock ledger at the end of the chosen date.'];
}

function rpt_stock_valuation(array $f): array {
    $p = []; $w = sc($f, 'st.store_id');
    if ($f['category']) { $w .= ' AND i.category_id = ?'; $p[] = $f['category']; }
    $rows = rq("SELECT fa.code AS factory, s.code AS store_code, c.name AS category, i.code, i.name AS item, i.uom, st.quantity AS balance,
          " . sprintf(AVG_PRICE_SQL, 'i.id') . " AS avg_price
        FROM item_stocks st JOIN items i ON i.id = st.item_id JOIN item_categories c ON c.id = i.category_id
        JOIN stores s ON s.id = st.store_id JOIN factories fa ON fa.id = s.factory_id
        WHERE st.quantity > 0 AND $w ORDER BY fa.code, s.code, c.name, i.name LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    $total = 0.0; $noPrice = 0;
    foreach ($rows as &$r) {
        if ($r['avg_price'] !== null) { $r['value'] = round($r['balance'] * $r['avg_price'], 2); $r['basis'] = 'GRN average'; $total += $r['value']; }
        else { $r['value'] = null; $r['basis'] = 'no price'; $noPrice++; }
    }
    return ['columns' => [C('factory', 'Factory'), C('store_code', 'Store'), C('category', 'Category'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'),
                          C('balance', 'Balance', 'qty'), C('avg_price', 'Avg Price', 'money'), C('value', 'Value', 'money'), C('basis', 'Price basis')],
            'rows' => $rows, 'totals' => ['value' => $total],
            'note' => "Weighted-average price of accepted GRN lines. $noPrice line(s) have no purchase price (e.g. opening balances) and are valued at 0."];
}

function rpt_bin_card(array $f): array {
    $storeId = (int)$f['store']; $itemId = (int)$f['item'];
    $open = rq('SELECT balance_after FROM stock_ledgers WHERE item_id = ? AND store_id = ? AND created_at < ? ORDER BY id DESC LIMIT 1', [$itemId, $storeId, $f['from'] . ' 00:00:00']);
    $opening = $open ? (float)$open[0]['balance_after'] : 0.0;
    $rows = [['when' => date('d-M-Y', strtotime($f['from'])), 'type' => 'BALANCE B/F', 'ref' => 'Opening balance for the period', 'batch' => '', 'in' => null, 'out' => null, 'balance' => $opening, 'by' => '']];
    $in = 0.0; $out = 0.0; $bal = $opening;
    foreach (rq('SELECT l.*, u.name AS by_name FROM stock_ledgers l JOIN users u ON u.id = l.created_by
                 WHERE l.item_id = ? AND l.store_id = ? AND l.created_at BETWEEN ? AND ? ORDER BY l.id LIMIT ' . REPORT_MAX_ROWS,
                [$itemId, $storeId, $f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59']) as $l) {
        $isIn = substr($l['txn_type'], -3) === '_IN' || $l['txn_type'] === 'OPENING';
        if ($isIn) $in += $l['quantity']; else $out += $l['quantity'];
        $bal = (float)$l['balance_after'];
        $rows[] = ['when' => date('d-M-Y H:i', strtotime($l['created_at'])), 'type' => $l['txn_type'], 'ref' => (string)$l['remarks'],
                   'batch' => trim($l['batch_no'] . ($l['expiry_date'] ? ' (exp ' . date('d-M-Y', strtotime($l['expiry_date'])) . ')' : '')),
                   'in' => $isIn ? $l['quantity'] : null, 'out' => $isIn ? null : $l['quantity'], 'balance' => $bal, 'by' => $l['by_name']];
    }
    return ['columns' => [C('when', 'Date / Time'), C('type', 'Type'), C('ref', 'Reference'), C('batch', 'Batch'), C('in', 'Received', 'qty'), C('out', 'Issued', 'qty'),
                          C('balance', 'Balance', 'qty'), C('by', 'By')],
            'rows' => $rows, 'totals' => ['in' => $in, 'out' => $out, 'balance' => $bal], 'note' => 'The last balance is the closing balance for the period.'];
}

function rpt_dead_stock(array $f): array {
    $rows = rq("SELECT * FROM (
        SELECT fa.code AS factory, s.code AS store_code, c.name AS category, i.code, i.name AS item, i.uom, st.quantity AS balance,
          (SELECT MAX(l.created_at) FROM stock_ledgers l WHERE l.item_id = st.item_id AND l.store_id = st.store_id AND l.txn_type IN ('ISSUE_OUT','TRANSFER_OUT')) AS last_out,
          (SELECT MIN(l.created_at) FROM stock_ledgers l WHERE l.item_id = st.item_id AND l.store_id = st.store_id) AS first_in
        FROM item_stocks st JOIN items i ON i.id = st.item_id JOIN item_categories c ON c.id = i.category_id
        JOIN stores s ON s.id = st.store_id JOIN factories fa ON fa.id = s.factory_id
        WHERE st.quantity > 0 AND " . sc($f, 'st.store_id') . ") x
        WHERE DATEDIFF(NOW(), COALESCE(last_out, first_in)) >= ?
        ORDER BY COALESCE(last_out, first_in) ASC LIMIT " . (REPORT_MAX_ROWS + 1), [(int)$f['days']]);
    foreach ($rows as &$r) {
        $ref = $r['last_out'] ?: $r['first_in'];
        $r['last_issue'] = $r['last_out'] ? substr($r['last_out'], 0, 10) : null;
        $r['idle'] = (int)floor((time() - strtotime($ref)) / 86400);
        $r['remark'] = $r['last_out'] ? '' : 'never issued';
    }
    return ['columns' => [C('factory', 'Factory'), C('store_code', 'Store'), C('category', 'Category'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'),
                          C('balance', 'Balance', 'qty'), C('last_issue', 'Last Issued', 'date'), C('idle', 'Days Idle', 'int'), C('remark', 'Remark')],
            'rows' => $rows, 'note' => 'Days idle counts from the last issue / transfer-out, or from first receipt if the item was never issued.'];
}

function rpt_expiry(array $f): array {
    $rows = rq("SELECT fa.code AS factory, s.code AS store_code, i.code, i.name AS item, i.uom, b.batch_no, b.expiry_date, b.quantity,
          DATEDIFF(b.expiry_date, CURDATE()) AS days_left
        FROM stock_batches b JOIN items i ON i.id = b.item_id JOIN stores s ON s.id = b.store_id JOIN factories fa ON fa.id = s.factory_id
        WHERE b.quantity > 0 AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY) AND " . sc($f, 'b.store_id') . "
        ORDER BY b.expiry_date, i.name LIMIT " . (REPORT_MAX_ROWS + 1), [(int)$f['days']]);
    foreach ($rows as &$r) $r['status'] = $r['days_left'] < 0 ? 'EXPIRED - do not issue' : 'expiring soon';
    return ['columns' => [C('factory', 'Factory'), C('store_code', 'Store'), C('code', 'Code'), C('item', 'Item'), C('batch_no', 'Batch'), C('expiry_date', 'Expiry', 'date'),
                          C('days_left', 'Days Left', 'int'), C('quantity', 'Quantity', 'qty'), C('uom', 'Unit'), C('status', 'Status')], 'rows' => $rows];
}

// ------------------------------------------------------------------ CONSUMPTION
function consumption_union(array $f, string $storeCol1, string $storeCol2): array {
    // issues (by issue_date) + production use (by consumption_date); returns [sql, params]
    return [" SELECT iss.store_id, ii.item_id, ii.quantity AS issued, 0 AS prod FROM issue_items ii JOIN issues iss ON iss.id = ii.issue_id
              WHERE iss.issue_date BETWEEN ? AND ? AND " . sc($f, $storeCol1) . "
              UNION ALL
              SELECT p.store_id, p.item_id, 0, p.quantity FROM production_issues p
              WHERE p.consumption_date BETWEEN ? AND ? AND " . sc($f, $storeCol2),
            [$f['from'], $f['to'], $f['from'], $f['to']]];
}

function rpt_consumption_item(array $f): array {
    [$u, $p] = consumption_union($f, 'iss.store_id', 'p.store_id');
    $rows = rq("SELECT fa.code AS factory, s.code AS store_code, c.name AS category, i.code, i.name AS item, i.uom,
          SUM(u.issued) AS issued_qty, SUM(u.prod) AS prod_qty, SUM(u.issued) + SUM(u.prod) AS total_qty
        FROM ($u) u JOIN items i ON i.id = u.item_id JOIN item_categories c ON c.id = i.category_id
        JOIN stores s ON s.id = u.store_id JOIN factories fa ON fa.id = s.factory_id
        GROUP BY u.store_id, u.item_id ORDER BY total_qty DESC LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    return ['columns' => [C('factory', 'Factory'), C('store_code', 'Store'), C('category', 'Category'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'),
                          C('issued_qty', 'Issued (indents)', 'qty'), C('prod_qty', 'Production use', 'qty'), C('total_qty', 'Total', 'qty')], 'rows' => $rows,
            'note' => 'Indent issues are counted by issue date, production use by consumption date.'];
}

function rpt_consumption_dept(array $f): array {
    $rows = rq("SELECT dept, code, item, uom, SUM(qty) AS qty, COUNT(*) AS entries FROM (
          SELECT d.department AS dept, i.code AS code, i.name AS item, i.uom AS uom, ii.quantity AS qty
          FROM issue_items ii JOIN issues iss ON iss.id = ii.issue_id JOIN indents d ON d.id = iss.indent_id JOIN items i ON i.id = ii.item_id
          WHERE iss.issue_date BETWEEN ? AND ? AND " . sc($f, 'iss.store_id') . "
          UNION ALL
          SELECT CONCAT('Production - ', COALESCE(NULLIF(p.plant_unit, ''), '(unspecified)')), i.code, i.name, i.uom, p.quantity
          FROM production_issues p JOIN items i ON i.id = p.item_id
          WHERE p.consumption_date BETWEEN ? AND ? AND " . sc($f, 'p.store_id') . ") x
        GROUP BY dept, code, item, uom ORDER BY dept, qty DESC LIMIT " . (REPORT_MAX_ROWS + 1), [$f['from'], $f['to'], $f['from'], $f['to']]);
    return ['columns' => [C('dept', 'Department / Plant unit'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'), C('qty', 'Quantity', 'qty'), C('entries', 'Entries', 'int')], 'rows' => $rows];
}

function rpt_abc_analysis(array $f): array {
    [$u, $p] = consumption_union($f, 'iss.store_id', 'p.store_id');
    $rows = rq("SELECT i.code, i.name AS item, i.uom, SUM(u.issued) + SUM(u.prod) AS qty, " . sprintf(AVG_PRICE_SQL, 'i.id') . " AS avg_price
        FROM ($u) u JOIN items i ON i.id = u.item_id GROUP BY i.id", $p);
    foreach ($rows as &$r) $r['value'] = $r['avg_price'] !== null ? round($r['qty'] * $r['avg_price'], 2) : null;
    unset($r);
    usort($rows, fn($a, $b) => [$b['value'] !== null, $b['value'] ?? 0, $b['qty']] <=> [$a['value'] !== null, $a['value'] ?? 0, $a['qty']]);
    $total = array_sum(array_map(fn($r) => $r['value'] ?? 0, $rows)); $cum = 0.0; $rank = 0; $noPrice = 0;
    foreach ($rows as &$r) {
        $rank++; $r['rank'] = $rank;
        if ($r['value'] === null || $total <= 0) { $r['pct'] = null; $r['cum'] = null; $r['class'] = 'no price'; $noPrice++; continue; }
        $before = $cum; $cum += $r['value'];
        $r['pct'] = $r['value'] / $total * 100; $r['cum'] = $cum / $total * 100;
        $r['class'] = $before / $total * 100 < 80 ? 'A' : ($before / $total * 100 < 95 ? 'B' : 'C');
    }
    return ['columns' => [C('rank', '#', 'int'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'), C('qty', 'Qty consumed', 'qty'), C('avg_price', 'Avg Price', 'money'),
                          C('value', 'Consumption Value', 'money'), C('pct', '% of Total', 'pct'), C('cum', 'Cumulative %', 'pct'), C('class', 'Class')],
            'rows' => $rows, 'totals' => ['value' => $total],
            'note' => "Value = quantity consumed x weighted-average GRN price. $noPrice item(s) have no purchase price and cannot be classified."];
}

// ------------------------------------------------------------------ REGISTERS
function rpt_grn_register(array $f): array {
    $p = [$f['from'], $f['to']]; $w = 'g.received_date BETWEEN ? AND ? AND ' . sc($f, 'g.store_id');
    if ($f['vendor']) { $w .= ' AND g.vendor_id = ?'; $p[] = $f['vendor']; }
    if ($f['status']) { $w .= ' AND g.status = ?'; $p[] = $f['status']; }
    $rows = rq("SELECT g.grn_number, g.received_date, fa.code AS factory, s.code AS store_code, v.name AS vendor, g.challan_no, i.code, i.name AS item, i.uom,
          gi.batch_no, gi.received_qty, gi.accepted_qty, gi.rejected_qty, gi.unit_price,
          CASE WHEN g.status = 'accepted' THEN gi.accepted_qty * gi.unit_price ELSE NULL END AS value, g.status
        FROM grn_items gi JOIN grns g ON g.id = gi.grn_id JOIN items i ON i.id = gi.item_id JOIN stores s ON s.id = g.store_id
        JOIN factories fa ON fa.id = s.factory_id LEFT JOIN vendors v ON v.id = g.vendor_id
        WHERE $w ORDER BY g.received_date, g.id, gi.id LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    $t = 0; foreach ($rows as $r) $t += (float)$r['value'];
    return ['columns' => [C('grn_number', 'GRN No.'), C('received_date', 'Date', 'date'), C('factory', 'Factory'), C('store_code', 'Store'), C('vendor', 'Vendor'), C('challan_no', 'Challan'),
                          C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'), C('batch_no', 'Batch'), C('received_qty', 'Received', 'qty'), C('accepted_qty', 'Accepted', 'qty'),
                          C('rejected_qty', 'Rejected', 'qty'), C('unit_price', 'Unit Price', 'money'), C('value', 'Value', 'money'), C('status', 'Status')],
            'rows' => $rows, 'totals' => ['value' => $t], 'note' => 'Value = accepted quantity x unit price (accepted GRNs only).'];
}

function rpt_issue_register(array $f): array {
    $p = [$f['from'], $f['to']]; $w = 'iss.issue_date BETWEEN ? AND ? AND ' . sc($f, 'iss.store_id');
    if ($f['dept'] !== '') { $w .= ' AND d.department LIKE ?'; $p[] = '%' . $f['dept'] . '%'; }
    $rows = rq("SELECT iss.issue_number, iss.issue_date, fa.code AS factory, s.code AS store_code, d.indent_number, d.department, i.code, i.name AS item, i.uom,
          ii.quantity, iss.received_by, iss.gate_pass_no
        FROM issue_items ii JOIN issues iss ON iss.id = ii.issue_id JOIN items i ON i.id = ii.item_id JOIN stores s ON s.id = iss.store_id
        JOIN factories fa ON fa.id = s.factory_id LEFT JOIN indents d ON d.id = iss.indent_id
        WHERE $w ORDER BY iss.issue_date, iss.id, ii.id LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    return ['columns' => [C('issue_number', 'Issue No.'), C('issue_date', 'Date', 'date'), C('factory', 'Factory'), C('store_code', 'Store'), C('indent_number', 'Indent'),
                          C('department', 'Department'), C('code', 'Code'), C('item', 'Item'), C('uom', 'Unit'), C('quantity', 'Quantity', 'qty'),
                          C('received_by', 'Received by'), C('gate_pass_no', 'Gate Pass')], 'rows' => $rows];
}

function rpt_transfer_register(array $f): array {
    $ids = implode(',', rstore_ids($f));
    $p = [$f['from'], $f['to']]; $w = "DATE(t.created_at) BETWEEN ? AND ? AND (t.from_store_id IN ($ids) OR t.to_store_id IN ($ids))";
    if ($f['status']) { $w .= ' AND t.status = ?'; $p[] = $f['status']; }
    $rows = rq("SELECT t.transfer_number, DATE(t.created_at) AS created, t.status, CONCAT(ff.code, ' / ', fs.code) AS from_store, CONCAT(tf.code, ' / ', ts.code) AS to_store,
          i.code, i.name AS item, i.uom, si.quantity AS sent_qty, si.received_qty,
          CASE WHEN t.status = 'received' THEN si.quantity - si.received_qty ELSE NULL END AS shortage
        FROM stock_transfer_items si JOIN stock_transfers t ON t.id = si.transfer_id JOIN items i ON i.id = si.item_id
        JOIN stores fs ON fs.id = t.from_store_id JOIN stores ts ON ts.id = t.to_store_id
        JOIN factories ff ON ff.id = fs.factory_id JOIN factories tf ON tf.id = ts.factory_id
        WHERE $w ORDER BY t.id, si.id LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    foreach ($rows as &$r) $r['status'] = str_replace('_', ' ', $r['status']);
    return ['columns' => [C('transfer_number', 'Transfer No.'), C('created', 'Date', 'date'), C('status', 'Status'), C('from_store', 'From'), C('to_store', 'To'), C('code', 'Code'),
                          C('item', 'Item'), C('uom', 'Unit'), C('sent_qty', 'Sent', 'qty'), C('received_qty', 'Received', 'qty'), C('shortage', 'Shortage', 'qty')], 'rows' => $rows];
}

function rpt_bulk_recon(array $f): array {
    $rows = rq("SELECT r.as_of_date, DATE(r.created_at) AS posted_on, fa.code AS factory, s.code AS store_code, i.name AS item, i.uom, r.source,
          r.physical_qty, r.book_qty, r.variance, r.reason, u.name AS posted_by
        FROM bulk_reconciliations r JOIN items i ON i.id = r.item_id JOIN stores s ON s.id = r.store_id JOIN factories fa ON fa.id = s.factory_id JOIN users u ON u.id = r.posted_by
        WHERE DATE(r.created_at) BETWEEN ? AND ? AND " . sc($f, 'r.store_id') . " ORDER BY r.id LIMIT " . (REPORT_MAX_ROWS + 1), [$f['from'], $f['to']]);
    $net = 0; foreach ($rows as $r) $net += (float)$r['variance'];
    return ['columns' => [C('as_of_date', 'Reading Date', 'date'), C('posted_on', 'Posted On', 'date'), C('factory', 'Factory'), C('store_code', 'Store'), C('item', 'Material'), C('uom', 'Unit'),
                          C('source', 'Source'), C('physical_qty', 'Measured', 'qty'), C('book_qty', 'Book', 'qty'), C('variance', 'Adjustment', 'qty'),
                          C('reason', 'Reason'), C('posted_by', 'Posted by')],
            'rows' => $rows, 'totals' => ['variance' => $net], 'note' => 'Negative adjustment = loss written off; positive = gain added to book stock.'];
}

function rpt_audit_log(array $f): array {
    $p = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59']; $w = 'a.created_at BETWEEN ? AND ?';
    if ($f['q'] !== '') { $w .= ' AND (a.action LIKE ? OR a.details LIKE ? OR a.table_name LIKE ? OR u.username LIKE ?)'; $l = '%' . $f['q'] . '%'; array_push($p, $l, $l, $l, $l); }
    $rows = rq("SELECT DATE_FORMAT(a.created_at, '%d-%b-%Y %H:%i') AS at, COALESCE(u.username, '-') AS username, a.action, a.table_name, a.record_id, a.details, a.ip_address
        FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC LIMIT " . (REPORT_MAX_ROWS + 1), $p);
    return ['columns' => [C('at', 'Date / Time'), C('username', 'User'), C('action', 'Action'), C('table_name', 'Table'), C('record_id', 'Record', 'int'), C('details', 'Details'), C('ip_address', 'IP')], 'rows' => $rows];
}
