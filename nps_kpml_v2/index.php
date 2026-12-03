<!DOCTYPE html>
<html lang="en">
<head>
  <title>Pay Fixation System (NPS-2026)</title>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
  <style>
    :root{ --ink:#1f2937; --muted:#6b7280; }
    body{ background:linear-gradient(180deg,#eef2ff 0%,#f8fafc 45%,#fdf4ff 100%); min-height:100vh; color:var(--ink); }

    /* ---------- hero ---------- */
    .hero{
      background:linear-gradient(120deg,#1e3a8a 0%,#2563eb 50%,#7c3aed 100%);
      color:#fff; padding:34px 16px 70px; position:relative; overflow:hidden;
    }
    .hero::before,.hero::after{
      content:""; position:absolute; border-radius:50%; background:rgba(255,255,255,.08);
    }
    .hero::before{ width:260px; height:260px; top:-90px; left:-70px; }
    .hero::after { width:320px; height:320px; bottom:-170px; right:-80px; }
    .hero .logo{ height:84px; width:auto; background:#fff; border-radius:14px; padding:6px; box-shadow:0 6px 18px rgba(0,0,0,.25); }
    .hero h1{ font-size:clamp(1.3rem,3.2vw,2.1rem); letter-spacing:.04em; font-weight:800; }
    .hero .addr{ opacity:.9; }
    .hero .pill{
      display:inline-block; background:#fbbf24; color:#1f2937; font-weight:800; text-transform:uppercase;
      letter-spacing:.06em; padding:9px 22px; border-radius:50px; box-shadow:0 6px 16px rgba(0,0,0,.2);
      font-size:clamp(.9rem,2vw,1.15rem);
    }

    /* ---------- cards ---------- */
    .cards{ margin-top:-48px; position:relative; z-index:2; }

    .type-card{
      --accent:#2563eb; --accent2:#60a5fa; --soft:#eff6ff;
      border:0; border-radius:20px; overflow:hidden; height:100%;
      box-shadow:0 10px 30px rgba(30,41,59,.12); background:#fff;
      transition:transform .2s, box-shadow .2s;
    }
    .type-card:hover{ transform:translateY(-4px); box-shadow:0 16px 38px rgba(30,41,59,.18); }

    .c-officer{ --accent:#4338ca; --accent2:#818cf8; --soft:#eef2ff; }
    .c-staff  { --accent:#d97706; --accent2:#fbbf24; --soft:#fffbeb; }
    .c-worker { --accent:#0f766e; --accent2:#2dd4bf; --soft:#f0fdfa; }

    .type-head{
      background:linear-gradient(135deg,var(--accent),var(--accent2));
      color:#fff; padding:22px 20px; text-align:center;
    }
    .type-head .badge-ico{
      width:62px; height:62px; border-radius:50%; background:rgba(255,255,255,.22);
      display:inline-flex; align-items:center; justify-content:center; font-size:28px; margin-bottom:8px;
      border:2px solid rgba(255,255,255,.55);
    }
    .type-head h4{ margin:0; font-weight:800; text-transform:uppercase; letter-spacing:.06em; }
    .type-head small{ opacity:.92; }

    .type-body{ padding:18px; background:linear-gradient(180deg,var(--soft),#fff 70%); }

    .fix-link{
      display:flex; align-items:center; gap:14px; text-decoration:none; color:var(--ink);
      background:#fff; border:1px solid #e5e7eb; border-left:5px solid var(--accent);
      border-radius:14px; padding:13px 14px; margin-bottom:12px;
      transition:all .18s;
    }
    .fix-link:last-child{ margin-bottom:0; }
    .fix-link .ico{
      flex:0 0 44px; height:44px; border-radius:12px; background:var(--soft); color:var(--accent);
      display:flex; align-items:center; justify-content:center; font-size:20px;
    }
    .fix-link .txt{ flex:1; line-height:1.25; }
    .fix-link .txt strong{ display:block; font-size:1rem; }
    .fix-link .txt small{ color:var(--muted); }
    .fix-link .go{ color:var(--accent); font-size:22px; transition:transform .18s; }
    .fix-link:hover{ background:var(--accent); color:#fff; border-color:var(--accent); transform:translateX(3px); }
    .fix-link:hover .txt small{ color:rgba(255,255,255,.85); }
    .fix-link:hover .ico{ background:rgba(255,255,255,.22); color:#fff; }
    .fix-link:hover .go{ color:#fff; transform:translateX(4px); }

    /* ---------- employee record banner ---------- */
    .record-banner{
      border-radius:20px; color:#fff; padding:22px 26px; margin-top:26px;
      background:linear-gradient(120deg,#0891b2,#06b6d4 55%,#22d3ee);
      box-shadow:0 10px 28px rgba(8,145,178,.3);
    }
    .record-banner .btn{ font-weight:700; border-radius:50px; padding:12px 28px; }

    footer{ text-align:center; color:var(--muted); font-size:.85rem; padding:26px 10px 30px; }
  </style>
</head>
<body>

<!-- ============ HEADER ============ -->
<div class="hero text-center">
  <div class="container position-relative" style="z-index:1">
    <div class="d-flex flex-wrap align-items-center justify-content-center gap-3 mb-3">
      <img src="kpmlogofinal.png" alt="Karnaphuli Paper Mills Limited Logo" class="logo">
      <div class="text-center text-md-start">
        <h1 class="text-uppercase mb-1">Karnaphuli Paper Mills Limited</h1>
        <div class="addr"><i class="fa fa-map-marker"></i>  Chandraghona, Kaptai, Rangamati</div>
      </div>
    </div>
    <span class="pill"><i class="fa fa-money"></i> Pay Fixation System (NPS-2026)</span>
  </div>
</div>

<!-- ============ EMPLOYEE TYPE CARDS ============ -->
<div class="container cards">
  <div class="row g-4">

    <!-- OFFICER -->
    <div class="col-12 col-lg-4">
      <div class="type-card c-officer">
        <div class="type-head">
          <div class="badge-ico"><i class="fa fa-briefcase"></i></div>
          <h4>Officer</h4>
          <small>Pay Fixation (NPS-2026)</small>
        </div>
        <div class="type-body">
          <a href="officer_fixation_oorder.php" class="fix-link">
            <span class="ico"><i class="fa fa-calculator"></i></span>
            <span class="txt"><strong>Office Order</strong><small>Standard format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <a href="officer_fix_match_ho.php" class="fix-link"> 
            <span class="ico"><i class="fa fa-file-text-o"></i></span>
            <span class="txt"><strong>Pay Fixation HO Format</strong><small>Matches head office format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <!--<a href="officer_excel_export_new.php" class="fix-link">
            <span class="ico"><i class="fa fa-files-o"></i></span>
            <span class="txt"><strong>HO Format with Arrear</strong><small>Head office format + arrear</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>-->
		  <a href="officer_excel_export_new_without_incr.php" class="fix-link">
            <span class="ico"><i class="fa fa-files-o"></i></span>
            <span class="txt"><strong>HO Format with Arrear</strong><small>Head office format + arrear</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
        </div>
      </div>
    </div>

    <!-- STAFF -->
    <div class="col-12 col-lg-4">
      <div class="type-card c-staff">
        <div class="type-head">
          <div class="badge-ico"><i class="fa fa-id-badge"></i></div>
          <h4>Staff</h4>
          <small>Pay Fixation (NPS-2026)</small>
        </div>
        <div class="type-body">
          <a href="staff_fixation_oorder.php" class="fix-link">
            <span class="ico"><i class="fa fa-calculator"></i></span>
            <span class="txt"><strong>Office Order</strong><small>Standard format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <a href="staff_fix_match_ho.php" class="fix-link">
            <span class="ico"><i class="fa fa-file-text-o"></i></span>
            <span class="txt"><strong>Pay Fixation HO Format</strong><small>Matches head office format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <a href="staff_excel_export_new.php" class="fix-link">
            <span class="ico"><i class="fa fa-files-o"></i></span>
            <span class="txt"><strong>HO Format with Arrear</strong><small>Head office format + arrear</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
        </div>
      </div>
    </div>

    <!-- WORKER -->
    <div class="col-12 col-lg-4">
      <div class="type-card c-worker">
        <div class="type-head">
          <div class="badge-ico"><i class="fa fa-cogs"></i></div>
          <h4>Worker</h4>
          <small>Pay Fixation (NPS-2026)</small>
        </div>
        <div class="type-body">
          <a href="worker_fixation_oorder.php" class="fix-link">
            <span class="ico"><i class="fa fa-calculator"></i></span>
            <span class="txt"><strong>Office Order</strong><small>Standard format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <a href="worker_fix_match_ho.php" class="fix-link">
            <span class="ico"><i class="fa fa-file-text-o"></i></span>
            <span class="txt"><strong>Pay Fixation HO Format</strong><small>Matches head office format</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
          <a href="worker_excel_export_new.php" class="fix-link">
            <span class="ico"><i class="fa fa-files-o"></i></span>
            <span class="txt"><strong>HO Format with Arrear</strong><small>Head office format + arrear</small></span>
            <i class="fa fa-angle-right go"></i>
          </a>
        </div>
      </div>
    </div>

  </div>

  <!-- EMPLOYEE RECORD -->
  <div class="record-banner d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3">
      <i class="fa fa-users" style="font-size:40px"></i>
      <div>
        <h4 class="mb-0 fw-bold">Employee Record</h4>
        <div class="opacity-75">Add, edit and manage Officer, Staff and Worker information</div>
      </div>
    </div>
    <a href="emp_crud.php" class="btn btn-light btn-lg text-info-emphasis">
      <i class="fa fa-folder-open"></i> Open Records
    </a>
  </div>
</div>

<footer>
  &copy; <?php echo date('Y'); ?> Karnaphuli Paper Mills Limited, Chandraghona, Kaptai, Rangamati | Design & Developed by ICT, Division | BCIC
</footer>

</body>
</html>