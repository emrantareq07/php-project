<?php
// STEP 6: Reports - index, filters, on-screen table, and export to Excel (.xlsx) / PDF / CSV
require_once __DIR__ . '/../includes/reports.php';
require_once __DIR__ . '/../includes/xlsx.php';
require_once __DIR__ . '/../includes/pdf.php';
require_role('store_officer');
$pageTitle = 'Reports';
$activeMenu = 'reports.php';
$me = current_user();

$defs = report_defs();
$key = $_GET['r'] ?? '';
$def = $defs[$key] ?? null;
if ($def && !has_role($def['role'])) { http_response_code(403); die('<h3>403 - You do not have permission to run this report.</h3>'); }

// ================= INDEX =================
if (!$def) {
    $groups = [];
    foreach ($defs as $k => $d) if (has_role($d['role'])) $groups[$d['group']][$k] = $d;
    require __DIR__ . '/../includes/header.php';
    echo '<h2>Reports</h2><p class="muted">Every report can be exported to Excel, PDF or CSV. You only see the stores you are allowed to use.</p>';
    foreach ($groups as $g => $list) {
        echo '<h3>' . e($g) . '</h3><div class="cards">';
        foreach ($list as $k => $d) {
            echo '<a class="card rep" href="' . e(url('modules/reports.php?r=' . $k)) . '"><b>' . e($d['title']) . '</b><div class="muted">' . e($d['desc']) . '</div></a>';
        }
        echo '</div>';
    }
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ================= RUN =================
$f = report_inputs($def);
$missing = report_missing($def, $f);
$export = $_GET['export'] ?? '';
$res = null;
if (!$missing) $res = run_report($key, $f);

// ================= EXPORT =================
if ($res && in_array($export, ['xlsx', 'pdf', 'csv'], true)) {
    $all = $res['rows'];
    $truncated = count($all) > REPORT_MAX_ROWS;
    $rows = array_slice($all, 0, REPORT_MAX_ROWS);
    $title = $def['title'];
    $meta = ['Generated: ' . date('d-M-Y H:i') . ' by ' . $me['name'] . ' (' . $me['username'] . ')'];
    $ft = report_filter_text($def, $f);
    if ($ft) $meta[] = implode('   |   ', $ft);
    if ($res['note']) $meta[] = $res['note'];
    $cols = $res['columns'];
    $base = $key . '_' . date('Ymd_His');
    audit('report_export', null, null, "$key as $export (" . count($rows) . ' rows)');

    if ($export === 'xlsx') {
        if ($truncated) $meta[] = 'Only the first ' . REPORT_MAX_ROWS . ' rows are included.';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $base . '.xlsx"');
        echo XlsxWriter::build($title, $meta, $cols, $rows, $res['totals']);
    } elseif ($export === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $base . '.csv"');
        $o = fopen('php://output', 'w');
        fwrite($o, "\xEF\xBB\xBF");                                           // UTF-8 BOM so Excel opens it correctly
        fputcsv($o, [$title]); foreach ($meta as $m) fputcsv($o, [$m]); fputcsv($o, []);
        fputcsv($o, array_column($cols, 'label'));
        foreach ($rows as $r) fputcsv($o, array_map(fn($c) => $r[$c['key']] ?? '', $cols));
        if ($res['totals']) fputcsv($o, array_map(fn($c) => $res['totals'][$c['key']] ?? '', $cols));
        fclose($o);
    } else {
        $pdfMax = 3000;
        if (count($rows) > $pdfMax) { $meta[] = "PDF shows the first $pdfMax of " . count($rows) . ' rows - export to Excel for the full list.'; $rows = array_slice($rows, 0, $pdfMax); }
        $fmt = fn($r) => array_map(fn($c) => cell_text($r[$c['key']] ?? null, $c['type']), $cols);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $base . '.pdf"');
        echo PdfReport::build($title, $meta, array_column($cols, 'label'), array_map(fn($c) => col_align($c['type']), $cols),
            array_map($fmt, $rows), $res['totals'] ? $fmt($res['totals']) : null, config('app_name') . ' - ' . $me['username']);
    }
    exit;
}

// ================= SCREEN =================
$stores = allowed_stores();
$cats = in_array('category', $def['filters'], true) ? db()->query('SELECT id, name FROM item_categories ORDER BY name')->fetchAll() : [];
$vendors = in_array('vendor', $def['filters'], true) ? db()->query('SELECT id, name FROM vendors ORDER BY name')->fetchAll() : [];
$items = in_array('item_req', $def['filters'], true) ? db()->query('SELECT id, code, name FROM items ORDER BY name')->fetchAll() : [];
$qs = $_GET; unset($qs['export']);
$exportUrl = fn($fmt) => url('modules/reports.php?' . http_build_query($qs + []) . '&export=' . $fmt);

require __DIR__ . '/../includes/header.php';
?>
<p class="noprint"><a href="reports.php">&larr; All reports</a></p>
<h2><?= e($def['title']) ?></h2>
<p class="muted"><?= e($def['desc']) ?></p>

<section class="panel noprint">
    <form method="get" class="inline">
        <input type="hidden" name="r" value="<?= e($key) ?>">
        <?php foreach ($def['filters'] as $fk): switch ($fk):
            case 'store': case 'store_req': ?>
                <select name="store"><?php if ($fk === 'store'): ?><option value="0">All my stores</option><?php else: ?><option value="">-- store --</option><?php endif; ?>
                    <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($f['store'], $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select>
            <?php break; case 'category': ?>
                <select name="category"><option value="0">All categories</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= sel($f['category'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
            <?php break; case 'vendor': ?>
                <select name="vendor"><option value="0">All vendors</option><?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"<?= sel($f['vendor'], $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?></select>
            <?php break; case 'item_req': ?>
                <select name="item" style="max-width:320px"><option value="">-- item --</option><?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"<?= sel($f['item'], $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name']) ?></option><?php endforeach; ?></select>
            <?php break; case 'status': ?>
                <select name="status"><option value="">All status</option><?php foreach ($def['status_options'] as $so): ?><option value="<?= e($so) ?>"<?= sel($f['status'], $so) ?>><?= e(str_replace('_', ' ', $so)) ?></option><?php endforeach; ?></select>
            <?php break; case 'from': ?>
                <label class="plain">From</label><input type="date" name="from" value="<?= e($f['from']) ?>"> <label class="plain">to</label><input type="date" name="to" value="<?= e($f['to']) ?>">
            <?php break; case 'as_of': ?>
                <label class="plain">As of</label><input type="date" name="as_of" value="<?= e($f['as_of']) ?>">
            <?php break; case 'days': ?>
                <label class="plain">Days</label><input type="number" name="days" min="0" value="<?= (int)$f['days'] ?>" style="width:90px">
            <?php break; case 'dept': ?>
                <input type="text" name="dept" placeholder="Department contains..." value="<?= e($f['dept']) ?>">
            <?php break; case 'q': ?>
                <input type="text" name="q" placeholder="Search action / details / user" value="<?= e($f['q']) ?>">
            <?php break; case 'low_only': ?>
                <label class="plain"><input type="checkbox" name="low_only" value="1"<?= chk($f['low_only']) ?>> Low stock only</label>
        <?php endswitch; endforeach; ?>
        <button>Show report</button>
    </form>
</section>

<?php if ($missing): ?>
    <div class="alert alert-warning"><?= e($missing) ?></div>
<?php else:
    $rows = $res['rows']; $total = count($rows); $show = array_slice($rows, 0, 500); ?>
    <p class="noprint">
        <a class="btn" href="<?= e($exportUrl('xlsx')) ?>">&#8681; Excel</a>
        <a class="btn" href="<?= e($exportUrl('pdf')) ?>">&#8681; PDF</a>
        <a class="btn secondary" href="<?= e($exportUrl('csv')) ?>">&#8681; CSV</a>
        <span class="muted"><?= number_format(min($total, REPORT_MAX_ROWS)) ?> row(s)</span>
    </p>
    <?php $ft = report_filter_text($def, $f); if ($ft): ?><p class="muted"><?= e(implode('   |   ', $ft)) ?></p><?php endif; ?>
    <section class="panel">
        <table>
            <thead><tr><?php foreach ($res['columns'] as $c): ?><th class="<?= col_align($c['type']) === 'r' ? 'r' : '' ?>"><?= e($c['label']) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($show as $r): ?>
                <tr><?php foreach ($res['columns'] as $c): $v = cell_text($r[$c['key']] ?? null, $c['type']); ?>
                    <td class="<?= col_align($c['type']) === 'r' ? 'r' : '' ?><?= in_array($v, ['LOW', 'EXPIRED - do not issue'], true) ? ' danger-text' : '' ?>"><?= e($v) ?></td>
                <?php endforeach; ?></tr>
            <?php endforeach; if (!$show): ?><tr><td colspan="<?= count($res['columns']) ?>" class="muted">No data for these filters.</td></tr><?php endif; ?>
            <?php if ($res['totals'] && $show): ?>
                <tr class="totalrow"><?php foreach ($res['columns'] as $c): ?><td class="<?= col_align($c['type']) === 'r' ? 'r' : '' ?>"><b><?= e(cell_text($res['totals'][$c['key']] ?? null, $c['type'])) ?></b></td><?php endforeach; ?></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <?php if ($total > 500): ?><p class="muted">Showing the first 500 of <?= number_format($total) ?> rows. Export to Excel for the complete list.</p><?php endif; ?>
        <?php if ($res['note']): ?><p class="muted"><?= e($res['note']) ?></p><?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
