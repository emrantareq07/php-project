<?php
// purchase_order.php (Dynamic Rows + Serial/Asset Support + Full Edit with Stock Re-Sync)
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit;
}

$pdo       = getFactoryPDO();
$addlRole  = $_SESSION['addl_role'] ?? 'viewer';
$canManage = ($addlRole === 'store_incharge' || str_starts_with($addlRole, 'store_keeper'));

$msg       = '';
$error     = '';
$editPO    = null;
$editItems = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    try {
        $pdo->beginTransaction();

        $editPoId         = (int)($_POST['edit_po_id'] ?? 0);
        $mrr_no           = strtoupper(trim($_POST['mrr_no']));
        $mrr_date         = $_POST['mrr_date'];
        $po_no            = strtoupper(trim($_POST['po_no']));
        $po_date          = $_POST['po_date'];
        $vendor_id        = (int)$_POST['vendor_id'];
        $app_ref          = trim($_POST['app_ref'] ?? '');
        $qc_cert_no       = strtoupper(trim($_POST['qc_cert_no']));
        $procurement_type = $_POST['procurement_type'];
        $package_info     = trim($_POST['package_info'] ?? '');
        $num_lots         = (int)$_POST['num_lots_supplied'];
        $final_del_date   = !empty($_POST['final_delivery_date']) ? $_POST['final_delivery_date'] : null;
        $lot_status       = $_POST['lot_status'];

        if ($mrr_no === '' || $po_no === '' || $vendor_id <= 0 || $qc_cert_no === '') {
            throw new Exception("MRR No, PO No, Vendor, and QC Certificate No are required.");
        }

        $vStmt = $pdo->prepare("SELECT vendor_name FROM vendors WHERE id = ?");
        $vStmt->execute([$vendor_id]);
        $vendorName = $vStmt->fetchColumn();
        if (!$vendorName) {
            throw new Exception("Selected vendor not found.");
        }

        // If EDITING an existing PO: Reverse previous stock & ledger entries first
        if ($editPoId > 0) {
            $oldPoStmt = $pdo->prepare("SELECT mrr_no FROM purchase_orders WHERE id = ?");
            $oldPoStmt->execute([$editPoId]);
            $oldMrrNo = $oldPoStmt->fetchColumn();
            if (!$oldMrrNo) {
                throw new Exception("Purchase Order to edit was not found.");
            }

            $oldItemsStmt = $pdo->prepare("SELECT item_id, received_qty FROM purchase_order_items WHERE po_id = ?");
            $oldItemsStmt->execute([$editPoId]);
            $oldItems = $oldItemsStmt->fetchAll();

            foreach ($oldItems as $oi) {
                $lock = $pdo->prepare("SELECT current_stock FROM items WHERE id = ? FOR UPDATE");
                $lock->execute([(int)$oi['item_id']]);
                $curr = (float)$lock->fetchColumn();
                $reverted = $curr - (float)$oi['received_qty'];
                $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")
                    ->execute([$reverted, (int)$oi['item_id']]);
            }

            // Clear old ledger rows for the previous MRR and old PO item rows
            $pdo->prepare("DELETE FROM stock_ledger WHERE trans_type = 'IN_MRR' AND ref_memo_no = ?")
                ->execute([$oldMrrNo]);
            $pdo->prepare("DELETE FROM purchase_order_items WHERE po_id = ?")
                ->execute([$editPoId]);

            // Update PO header
            $updPo = $pdo->prepare("UPDATE purchase_orders SET 
                mrr_no = ?, mrr_date = ?, po_no = ?, po_date = ?, vendor_id = ?, app_ref = ?,
                qc_cert_no = ?, procurement_type = ?, package_info = ?, num_lots_supplied = ?,
                final_delivery_date = ?, lot_status = ?
                WHERE id = ?");
            $updPo->execute([
                $mrr_no, $mrr_date, $po_no, $po_date, $vendor_id, $app_ref ?: null,
                $qc_cert_no, $procurement_type, $package_info ?: null, $num_lots,
                $final_del_date, $lot_status, $editPoId
            ]);
            $poId = $editPoId;
        } else {
            // INSERT new PO header
            $poStmt = $pdo->prepare("INSERT INTO purchase_orders 
                (mrr_no, mrr_date, po_no, po_date, vendor_id, app_ref, qc_cert_no, procurement_type, package_info, num_lots_supplied, final_delivery_date, lot_status, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $poStmt->execute([
                $mrr_no, $mrr_date, $po_no, $po_date, $vendor_id, $app_ref ?: null,
                $qc_cert_no, $procurement_type, $package_info ?: null, $num_lots,
                $final_del_date, $lot_status, $_SESSION['emp_id']
            ]);
            $poId = (int)$pdo->lastInsertId();
        }

        // Process dynamic item rows
        $itemIds  = $_POST['item_id'] ?? [];
        $qtys     = $_POST['qty'] ?? [];
        $prices   = $_POST['unit_price'] ?? [];
        $batches  = $_POST['batch_lot_no'] ?? [];
        $expiries = $_POST['expiry_date'] ?? [];
        $serials  = $_POST['serial_numbers'] ?? [];
        $remarks  = $_POST['remark'] ?? [];

        $validRowCount = 0;

        for ($i = 0; $i < count($itemIds); $i++) {
            $iid = (int)$itemIds[$i];
            $qty = (float)($qtys[$i] ?? 0);
            $prc = (float)($prices[$i] ?? 0);
            if ($iid <= 0 || $qty <= 0) continue;

            $validRowCount++;
            $tot   = $qty * $prc;
            $batch = trim($batches[$i] ?? '') ?: null;
            $exp   = !empty($expiries[$i]) ? $expiries[$i] : null;
            $ser   = trim($serials[$i] ?? '') ?: null;
            $rem   = trim($remarks[$i] ?? '') ?: null;

            $pdo->prepare("INSERT INTO purchase_order_items 
                (po_id, item_id, batch_lot_no, expiry_date, serial_numbers, received_qty, unit_price, total_price, remark) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$poId, $iid, $batch, $exp, $ser, $qty, $prc, $tot, $rem]);

            // Update item stock & write Kardex ledger
            $lock = $pdo->prepare("SELECT store_id, current_stock FROM items WHERE id = ? FOR UPDATE");
            $lock->execute([$iid]);
            $itRow = $lock->fetch();
            $newBal = (float)$itRow['current_stock'] + $qty;

            $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$newBal, $iid]);

            $particulars = "Vendor: $vendorName (QC: $qc_cert_no)" . ($ser ? " | SN: $ser" : '');
            $pdo->prepare("INSERT INTO stock_ledger 
                (store_id, item_id, trans_date, trans_type, ref_memo_no, po_no, particulars, qty_in, qty_out, balance_qty, unit_rate, balance_value, created_by) 
                VALUES (?, ?, ?, 'IN_MRR', ?, ?, ?, ?, 0, ?, ?, ?, ?)")
                ->execute([
                    $itRow['store_id'], $iid, $mrr_date, $mrr_no, $po_no,
                    $particulars, $qty, $newBal, $prc, ($newBal * $prc), $_SESSION['emp_id']
                ]);
        }

        if ($validRowCount === 0) {
            throw new Exception("Please add at least one valid item with quantity greater than 0.");
        }

        $pdo->commit();
        $msg = $editPoId > 0
            ? "MRR '$mrr_no' updated and stock ledger re-synced successfully!"
            : "MRR '$mrr_no' against PO '$po_no' posted successfully ($validRowCount item(s))!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error: " . $e->getMessage();
    }
}

// Load PO & its Items if Edit mode requested
if (isset($_GET['edit']) && $canManage) {
    $editId = (int)$_GET['edit'];
    $eStmt = $pdo->prepare("SELECT * FROM purchase_orders WHERE id = ?");
    $eStmt->execute([$editId]);
    $editPO = $eStmt->fetch();

    if ($editPO) {
        $eiStmt = $pdo->prepare("SELECT * FROM purchase_order_items WHERE po_id = ? ORDER BY id ASC");
        $eiStmt->execute([$editId]);
        $editItems = $eiStmt->fetchAll();
    }
}

$vendors = $pdo->query("SELECT id, vendor_name FROM vendors WHERE status = 1 ORDER BY vendor_name ASC")->fetchAll();
$items   = $pdo->query("
    SELECT i.id, i.item_code, i.item_name, i.serial_required, i.default_serial_no, i.is_asset, u.symbol
    FROM items i
    JOIN units u ON i.unit_id = u.id
    WHERE i.status = 1
    ORDER BY i.item_code ASC
")->fetchAll();

$poList  = $pdo->query("
    SELECT po.*, v.vendor_name,
           (SELECT COUNT(*) FROM purchase_order_items poi WHERE poi.po_id = po.id) AS item_count,
           (SELECT COALESCE(SUM(poi.total_price), 0) FROM purchase_order_items poi WHERE poi.po_id = po.id) AS grand_total
    FROM purchase_orders po
    JOIN vendors v ON po.vendor_id = v.id
    ORDER BY po.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>PO &amp; MRR Stock Entry — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .card { background: #fff; border: 1px solid #ccc; padding: 18px; border-radius: 6px; margin-bottom: 22px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; margin-bottom: 15px; }
        label { display: block; font-size: 12.5px; font-weight: bold; margin-bottom: 3px; color: #1b365d; }
        input[type="text"], input[type="number"], input[type="date"], select {
            width: 100%; padding: 6px; border: 1px solid #bbb; border-radius: 4px; box-sizing: border-box; font-size: 12.5px;
        }
        table { width: 100%; border-collapse: collapse; font-size: 12.5px; margin-top: 8px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #e9ecef; }
        .btn { padding: 8px 16px; background: #1b365d; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-add { padding: 6px 12px; background: #005f73; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; font-weight: bold; }
        .btn-del { padding: 4px 8px; background: #ae2012; color: #fff; border: none; border-radius: 3px; cursor: pointer; font-size: 11px; }
        .serial-req { border: 1.5px solid #ca6702 !important; background: #fff8e7; }
        .badge-asset { background: #005f73; color: #fff; padding: 1px 5px; border-radius: 3px; font-size: 10px; margin-left: 4px; }
        .tfoot-row td { background: #f0f2f5; font-weight: bold; }
    </style>
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<h2>Vendor Selection &amp; Purchase Order MRR Entry — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<?php if ($canManage): ?>
<div class="card">
    <h3 style="margin-top:0;">
        <?= $editPO ? 'Edit Purchase Order / MRR: ' . htmlspecialchars($editPO['mrr_no']) : 'New Purchase Order / MRR Entry' ?>
    </h3>
    <form method="POST" id="poForm">
        <input type="hidden" name="edit_po_id" value="<?= $editPO['id'] ?? 0 ?>">

        <div class="grid">
            <div>
                <label>MRR Number (Unique)*:</label>
                <input type="text" name="mrr_no" value="<?= htmlspecialchars($editPO['mrr_no'] ?? ('MRR-' . date('Ymd-His'))) ?>" required>
            </div>
            <div>
                <label>MRR / Store Entry Date*:</label>
                <input type="date" name="mrr_date" value="<?= htmlspecialchars($editPO['mrr_date'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div>
                <label>Purchase Order Number*:</label>
                <input type="text" name="po_no" value="<?= htmlspecialchars($editPO['po_no'] ?? '') ?>" required>
            </div>
            <div>
                <label>Purchase Order Date*:</label>
                <input type="date" name="po_date" value="<?= htmlspecialchars($editPO['po_date'] ?? '') ?>" required>
            </div>
            <div>
                <label>Supplier / Vendor Name*:</label>
                <select name="vendor_id" required>
                    <option value="">-- Select Vendor --</option>
                    <?php foreach ($vendors as $v): ?>
                        <option value="<?= $v['id'] ?>" <?= ($editPO && (int)$editPO['vendor_id'] === (int)$v['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($v['vendor_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Annual Procurement Plan (Optional):</label>
                <input type="text" name="app_ref" value="<?= htmlspecialchars($editPO['app_ref'] ?? '') ?>">
            </div>
            <div>
                <label>QC Clearance Certificate No.*:</label>
                <input type="text" name="qc_cert_no" value="<?= htmlspecialchars($editPO['qc_cert_no'] ?? '') ?>" required>
            </div>
            <div>
                <label>Procurement Type*:</label>
                <select name="procurement_type" required>
                    <?php foreach (['RFQ','OTM', 'LTM', 'IOTM', 'DPM', 'Cash Purchase'] as $pt): ?>
                        <option value="<?= $pt ?>" <?= ($editPO && $editPO['procurement_type'] === $pt) ? 'selected' : '' ?>><?= $pt ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Package:</label>
                <input type="text" name="package_info" value="<?= htmlspecialchars($editPO['package_info'] ?? '') ?>">
            </div>
            <div>
                <label>Number of Lots Supplied*:</label>
                <input type="number" name="num_lots_supplied" value="<?= htmlspecialchars($editPO['num_lots_supplied'] ?? 1) ?>" min="1" required>
            </div>
            <div>
                <label>Final Delivery Date:</label>
                <input type="date" name="final_delivery_date" value="<?= htmlspecialchars($editPO['final_delivery_date'] ?? '') ?>">
            </div>
            <div>
                <label>Lot Status:</label>
                <select name="lot_status">
                    <option value="Completed" <?= ($editPO && $editPO['lot_status'] === 'Completed') ? 'selected' : '' ?>>Completed</option>
                    <option value="Partial Lot" <?= ($editPO && $editPO['lot_status'] === 'Partial Lot') ? 'selected' : '' ?>>Partial Lot</option>
                </select>
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px;">
            <h4 style="margin:0;">QC Passed Items</h4>
            <button type="button" class="btn-add" onclick="addRow()">+ Add Item Row</button>
        </div>

        <table id="itemsTable">
            <thead>
                <tr>
                    <th style="width:36px;">Sl</th>
                    <th style="min-width:220px;">Item &amp; Unit</th>
                    <th style="width:110px;">Batch/Lot No</th>
                    <th style="width:125px;">Expiry Date</th>
                    <th style="width:140px;">Serial Numbers</th>
                    <th style="width:85px;">Qty</th>
                    <th style="width:105px;">Unit Price (BDT)</th>
                    <th style="width:105px;">Total (BDT)</th>
                    <th>Remark</th>
                    <th style="width:55px;">Del</th>
                </tr>
            </thead>
            <tbody id="itemsBody"></tbody>
            <tfoot>
                <tr class="tfoot-row">
                    <td colspan="7" style="text-align:right;">Grand Total (BDT):</td>
                    <td id="grandTotal">0.00</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>

        <div style="margin-top:14px;">
            <button type="submit" class="btn"><?= $editPO ? 'Update MRR & Sync Stock' : 'Post MRR & Update Stock' ?></button>
            <?php if ($editPO): ?>
                <a href="purchase_order.php" style="margin-left:12px;">Cancel Edit</a>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h3 style="margin-top:0;">Purchase Order List (<?= count($poList) ?>)</h3>
    <table>
        <tr>
            <th>MRR Number</th>
            <th>MRR Entry Date</th>
            <th>PO Number</th>
            <th>PO Date</th>
            <th>Vendor</th>
            <th>Items</th>
            <th>Total (BDT)</th>
            <th>Lots</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
        <?php foreach ($poList as $p): ?>
        <tr>
            <td><strong><?= htmlspecialchars($p['mrr_no']) ?></strong></td>
            <td><?= htmlspecialchars($p['mrr_date']) ?></td>
            <td><?= htmlspecialchars($p['po_no']) ?></td>
            <td><?= htmlspecialchars($p['po_date']) ?></td>
            <td><?= htmlspecialchars($p['vendor_name']) ?></td>
            <td><?= (int)$p['item_count'] ?></td>
            <td><strong><?= number_format((float)$p['grand_total'], 2) ?></strong></td>
            <td><?= (int)$p['num_lots_supplied'] ?></td>
            <td><?= htmlspecialchars($p['lot_status']) ?></td>
            <td>
                <?php if ($canManage): ?>
                    <a href="purchase_order.php?edit=<?= $p['id'] ?>"><strong>Edit</strong></a> |
                <?php endif; ?>
                <a href="bin_kardex.php">View Ledger</a>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$poList): ?>
            <tr><td colspan="10">No purchase orders recorded yet.</td></tr>
        <?php endif; ?>
    </table>
</div>

<script>
const catalogItems = <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const existingRows = <?= json_encode($editItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function buildItemOptions(selectedId) {
    let html = '<option value="0">-- Select Item --</option>';
    catalogItems.forEach(it => {
        const sel = (String(it.id) === String(selectedId)) ? 'selected' : '';
        const assetTag = (parseInt(it.is_asset) === 1) ? ' [ASSET]' : '';
        html += `<option value="${it.id}" data-serial="${it.serial_required}" data-defserial="${(it.default_serial_no || '').replace(/"/g, '&quot;')}" ${sel}>
                    ${it.item_code} - ${it.item_name} [${it.symbol}]${assetTag}
                 </option>`;
    });
    return html;
}

function addRow(data = null) {
    const tbody = document.getElementById('itemsBody');
    if (!tbody) return;

    const tr = document.createElement('tr');
    const itemId  = data ? data.item_id : 0;
    const batch   = data && data.batch_lot_no ? data.batch_lot_no : '';
    const expiry  = data && data.expiry_date ? data.expiry_date : '';
    const serial  = data && data.serial_numbers ? data.serial_numbers : '';
    const qty     = data ? data.received_qty : '';
    const price   = data ? data.unit_price : '';
    const remark  = data && data.remark ? data.remark : '';

    tr.innerHTML = `
        <td class="sl-no"></td>
        <td>
            <select name="item_id[]" onchange="handleItemChange(this)" required>
                ${buildItemOptions(itemId)}
            </select>
        </td>
        <td><input type="text" name="batch_lot_no[]" value="${batch}" placeholder="Chem/Med/Bag"></td>
        <td><input type="date" name="expiry_date[]" value="${expiry}"></td>
        <td><input type="text" name="serial_numbers[]" class="serial-input" value="${serial}" placeholder="SN1, SN2..."></td>
        <td><input type="number" step="0.001" min="0" name="qty[]" class="qty-input" value="${qty}" oninput="calcTotals()" required></td>
        <td><input type="number" step="0.01" min="0" name="unit_price[]" class="price-input" value="${price}" oninput="calcTotals()" required></td>
        <td class="row-total">0.00</td>
        <td><input type="text" name="remark[]" value="${remark}"></td>
        <td><button type="button" class="btn-del" onclick="removeRow(this)">X</button></td>
    `;
    tbody.appendChild(tr);
    renumberRows();
    if (data) {
        handleItemChange(tr.querySelector('select'), true);
    }
    calcTotals();
}

function handleItemChange(selectEl, preserveExisting = false) {
    const opt = selectEl.options[selectEl.selectedIndex];
    const tr = selectEl.closest('tr');
    const serialInput = tr.querySelector('.serial-input');
    if (!opt || !serialInput) return;

    const needsSerial = opt.getAttribute('data-serial') === 'Yes';
    const defSerial = opt.getAttribute('data-defserial') || '';

    serialInput.classList.toggle('serial-req', needsSerial);
    serialInput.placeholder = needsSerial ? 'Required Serial No(s)' : 'Optional';

    if (!preserveExisting && needsSerial && !serialInput.value && defSerial) {
        serialInput.value = defSerial;
    }
}

function removeRow(btn) {
    const tbody = document.getElementById('itemsBody');
    if (tbody.children.length <= 1) {
        alert('At least one item row is required.');
        return;
    }
    btn.closest('tr').remove();
    renumberRows();
    calcTotals();
}

function renumberRows() {
    document.querySelectorAll('#itemsBody tr').forEach((tr, idx) => {
        tr.querySelector('.sl-no').textContent = idx + 1;
    });
}

function calcTotals() {
    let grand = 0;
    document.querySelectorAll('#itemsBody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.qty-input').value) || 0;
        const p = parseFloat(tr.querySelector('.price-input').value) || 0;
        const sub = q * p;
        tr.querySelector('.row-total').textContent = sub.toFixed(2);
        grand += sub;
    });
    const gtEl = document.getElementById('grandTotal');
    if (gtEl) gtEl.textContent = grand.toFixed(2);
}

// Initialize rows on page load
if (existingRows && existingRows.length > 0) {
    existingRows.forEach(r => addRow(r));
} else {
    addRow();
}
</script>
</body>
</html>