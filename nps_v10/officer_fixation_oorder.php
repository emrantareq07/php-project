<?php
require_once 'nps_portion.php'
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NPS 2026 Section Wise Basic Pay Fixation - Officers</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<style>
:root{
  --ink:#1b2430; --muted:#5d6877; --line:#2b3441; --soft:#eef1ea;
  --green:#1f5d3a; --green-soft:#dcebd9; --amber:#fff3cd; --red:#f8d7da;
  --serif:Georgia,"Times New Roman",serif; --sans:"Segoe UI",Arial,sans-serif;
  --sign-gap:20px;
}
*{box-sizing:border-box}
body{margin:0;padding:24px;background:#e9ece6;color:var(--ink);font-family:var(--sans)}
.wrap{max-width:1000px;margin:auto}
b{font-weight:700}
.panel{background:#fff;border-radius:10px;padding:22px 24px;margin-bottom:16px;box-shadow:0 1px 8px rgba(0,0,0,.08)}
.panel h1{margin:0 0 16px;font:700 22px var(--serif);color:var(--green)}
.panel form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.field{flex:1 1 180px}
.field label{display:block;font-size:13px;font-weight:600;margin-bottom:5px;color:var(--muted)}
select,input[type=text]{width:100%;padding:10px;border:1px solid #aab2a8;border-radius:6px;font-size:15px;background:#fff}
.hint{font-weight:400;font-size:11px}
button{border:0;padding:11px 18px;border-radius:6px;font-weight:600;font-size:14px;cursor:pointer;color:#fff}
.b-go{background:var(--green)} .b-print{background:#2f5f98} .b-reset{background:#6c757d}
.alert{padding:11px 14px;border-radius:6px;margin-bottom:14px;font-size:14px}
.alert.err{background:var(--red);color:#842029;border:1px solid #f5c2c7}
.alert.warn{background:var(--amber);color:#664d03;border:1px solid #ffecb5}
.stats{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.stat{background:#fff;border-radius:8px;padding:10px 16px;box-shadow:0 1px 4px rgba(0,0,0,.06);font-size:13px;color:var(--muted)}
.stat b{display:block;font:700 20px var(--serif);color:var(--ink)}
.sheet{width:100%;border-collapse:collapse;background:#fff;margin-bottom:24px;box-shadow:0 1px 8px rgba(0,0,0,.08)}
.sheet>thead>tr>td,.sheet>tbody>tr>td{padding:0 18px}
.sheet>thead>tr>td{padding-top:16px}
.sheet>tbody>tr>td{padding-bottom:16px}
.letterhead{position:relative;text-align:center;border-bottom:2px solid var(--line);padding-bottom:8px;margin-bottom:12px}
.lh-logo{position:absolute;left:0;top:0;height:54px;width:auto}
.lh-name{font:700 22px var(--serif);letter-spacing:.02em;padding:0 70px}
.lh-addr{font-size:15px;color:var(--muted);margin-top:2px}
.lh-sub{display:flex;justify-content:space-between;gap:12px;font-size:13px;color:var(--muted);margin-top:8px;text-align:left}
.lh-sub b{color:var(--ink)}
.card{border:0;margin-bottom:16px;break-inside:avoid;page-break-inside:avoid}
.card-head{background:var(--soft);padding:6px 10px;text-align:center;font-size:14px;border-bottom:1px solid var(--line)}
.card-head .ref{margin-top:2px;color:var(--muted)}
.card-body{padding:8px}
table.calc{width:100%;border-collapse:collapse;table-layout:fixed;font-size:14px;margin-bottom:6px}
.calc th,.calc td{border:1px solid var(--line);padding:3px 6px;vertical-align:middle}
.calc th{background:var(--soft);text-align:center}
.calc .no{width:7%;text-align:center;font-weight:700}
.calc .amt{width:27%;text-align:center;font-weight:700;font-variant-numeric:tabular-nums}
.calc tr.hl td{background:var(--green-soft);font-weight:700}
.calc small{font-weight:400;color:var(--muted);font-size:80%}
.admin-note{text-align:center;font-size:10px;color:var(--muted);margin-top:3px}
.bad{background:var(--red);color:#842029;border:1px solid #f5c2c7;padding:8px 10px;font-size:13px}
.foot{text-align:center;font-size:10px;color:var(--muted);padding-top:10px;}

/* Signature & Distribution Section Styling */
.sign-block-wrapper {
  margin-top: 20px;
  page-break-inside: avoid;
  break-inside: avoid;
}
.sign-approved {
  text-align: right;
  margin-bottom: 10px;
}
.sign-approved b {
  display: inline-block;
  padding-top: 30px;
  border-top: 0px solid #000;
  min-width: 180px;
  text-align: center;
  margin-top: 10px;
  margin-right: 30px;
}
.sign-distribution {
  font-size: 13px;
  line-height: 1.5;
  text-align: left;
  margin-left: 20px;
}
.sign-distribution ol {
  margin: 4px 0 0 0;
  padding-left: 20px;
}

@media (max-width:700px){ body{padding:10px} .lh-sub{flex-direction:column} }

/* Fixed Footer Print Rules */
@media print{
  @page{
    size: A4 portrait;
    margin: 8mm 8mm 16mm 8mm;
  }
  body{padding:0;background:#fff}
  .no-print{display:none!important}
  .wrap{max-width:none}
  .sheet{box-shadow:none;margin:0;break-before:page;page-break-before:always}
  .sheet:first-of-type{break-before:auto;page-break-before:auto}
  
  .card{margin-bottom:0;border:0}
  .card + .card{break-before:page;page-break-before:always}
  .letterhead{padding-bottom:4px;margin-bottom:6px}
  .lh-logo{height:44px}
  .lh-name{font-size:17pt;padding:0 60px}
  .lh-addr{font-size:10pt}
  .lh-sub{font-size:9pt;margin-top:4px}
  .card-head{font-size:9.5pt;padding:3px 6px;line-height:1.2;border-bottom:0}
  .card-body{padding:5px}
  table.calc{font-size:10pt;margin-bottom:3px}
  .calc th,.calc td{padding:1.5px 5px;line-height:1.15}
  .calc tr{break-inside:avoid;page-break-inside:avoid}
  .admin-note{font-size:8pt}
  .sign-block-wrapper { margin-top: 15px; font-size: 9.5pt; }
  .sign-approved b { padding-top: 15px; min-width: 150px; }
  .sign-distribution { font-size: 8.5pt; line-height: 1.3; }
  
  /* Force fixed footer across ALL printed pages (including page 1) */
  .sheet>tfoot {
    display: table-footer-group !important;
  }
  .foot {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    width: 100%;
    background: #fff;
    font-size: 7.5pt;
    text-align: center;
    padding-top: 4px;
    border-top: 1px solid #ccc;
    z-index: 1000;
  }
}
</style>
</head>
<body>
<div class="wrap">

<div class="panel no-print">
  <h1>NPS 2026 Section Wise Basic Pay Fixation - Office Order | <span class="badge bg-warning text-dark">Officer</span></h1>
  <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <div class="field">
      <label for="months">Number of months</label>
      <select name="months" id="months" required>
        <option value="">— Select —</option>
        <option value="3" <?= $months === 3 ? 'selected' : '' ?>>3 Months</option>
        <option value="4" <?= $months === 4 ? 'selected' : '' ?>>4 Months</option>
      </select>
    </div>
    <div class="field">
      <label for="city">House rent area</label>
      <select name="city" id="city" class="form-select" disabled>
            <option value="other" <?= $city === 'other' ? 'selected' : '' ?>>Other City</option>
            <option value="dhaka" <?= $city === 'dhaka' ? 'selected' : '' ?>>Dhaka</option>
        </select>
    </div>
    <div class="field">
      <label for="factory_emp_id">Officer ID <span class="hint">(optional – blank = all officers)</span></label>
      <input type="text" name="factory_emp_id" id="factory_emp_id" value="<?= e($empFilter) ?>"
             placeholder="e.g. 1024 or 1024, 1055" autocomplete="off">
    </div>
    <button type="submit" class="b-go">Calculate All Officers</button>
    <?php if ($report): ?><button type="button" class="b-print" onclick="window.print()">Print / Save PDF</button><?php endif; ?>
    <button type="button" class="b-reset" onclick="location.href=location.pathname">Reset</button>
    <a href="index.php" class="btn btn-success"><i class="fa fa-arrow-left"></i> Back</a>
  </form>
</div>

<?php if ($report): ?>
  <div class="stats no-print">
    <div class="stat"><b><?= e($months) ?></b>Months</div>
    <div class="stat"><b><?= e($valid) ?></b>Valid officers</div>
    <div class="stat"><b><?= e($invalid) ?></b>Invalid officers</div>
    <div class="stat"><b><?= e(count($report)) ?></b>Sections</div>
  </div>
  <?php if ($invalid): ?>
    <div class="alert warn no-print"><b>Warning:</b> <?= e($invalid) ?> officer(s) could not be calculated because their grade / current basic does not match the NPS 2015 scale. They appear in their section with the reason.</div>
  <?php endif; ?>

  <?php foreach ($report as $group): $sectionName = $group['section']; $sectionCode = $group['code']; $list = $group['list']; ?>
  <table class="sheet">
    <thead><tr><td><?= letterhead($sectionName, $sectionCode) ?></td></tr></thead>
    <tbody><tr><td>
      <?php foreach ($list as $i => $r): $emp = $r['employee']; ?>
      <div class="card">
        <div class="card-head">
            <div class="ref"><span class="float-start">REF NO: 36.01.0000.117.119.2026.<?= e($emp['factory_emp_id'] ?? '') ?></span><span class="float-end">Date: 17-10-2026</span></div>
            <br>
            <div class="ref text-uppercase fw-bold text-decoration-underline"><h3><b>Office Order</b></h3></div>
            <div class="subj my-2"><b>PAY FIXATION AS PER NATIONAL PAY SCALE 2026 (with effect from 01-07-2026)</b></div>
        </div>
        <div class="card-body">
        <?php if (!$r['valid']): ?>
          <?= renderTable([
              ['1', 'Designation', e($emp['designation'] ?? '-'), false],
              ['2', 'Grade', e($emp['grade'] ?? '-'), false],
              ['3', 'Administrative Grade', e($emp['grade_administrative'] ?? '-'), false],
              ['4', 'Current Basic', e($emp['current_basic'] ?? '-'), false],
          ]) ?>
          <div class="bad"><b>Cannot calculate this officer:</b> <?= e($r['reason']) ?></div>
        <?php else: ?>
          <?= renderTable(payRows($r, $sectionName)) ?>

          <?php if ($r['hasAdmin']): ?>
            <!-- <div class="admin-note">
              Administrative Grade: <b>Grade <?= e($r['adminGn']) ?></b> |
              Benefit Grade: <b>Grade <?= e($r['benefitGn']) ?></b> |
              Benefit: <b><?= e($r['benefitPct']) ?>%</b>
            </div> -->
          <?php endif; ?>

          <div class="sign-block-wrapper">           
            <?php //require_once'manager_sign.php'?>
			
			 <div class="sign-approved text-center my-5 ms-auto p-3" style="max-width: 250px;">
              <img src="jfcl sign.jpg"
                   alt="Authorized Signature"
                   class="img-fluid mb-2"
                   style="width: 100px; height: 50px; object-fit: contain;">

              <div class="border-top pt-2">
                  <strong class="d-block">Md Mahmudur Rahman</strong>
                  <small class="d-block text-muted">Manager (Security)</small>

                  <b class="d-block mt-0 " style="margin-left: 30px;">For Managing Director</b>
              </div>
          </div>

            <div class="sign-distribution p-3 text-uppercase">
              <b>Distribution:</b>
              <ol>
                <li> Person Concerned</li>                
                <li>Head of Accounts</li>
                <li>Office Copy</li>
                <li>Personal File</li>
              </ol>
            </div>
          </div>
        <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </td></tr></tbody>
    <tfoot><tr><td>
      <div class="foot">NPS 2026 Basic Pay Fixation (Officers) — Section: <?= e($sectionName) ?> (<?= e($sectionCode) ?>) | Design &amp; Developed by ICT Division, BCIC.</div>
    </td></tr></tfoot>
  </table>
  <?php endforeach; ?>
<?php endif; ?>

</div>
</body>
</html>