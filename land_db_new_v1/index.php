<?php
require_once 'db.php';

function bnToEn($str) {$bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($bn, $en,$str);
}

$divisions =$pdo->query("SELECT DISTINCT division FROM land_tbl WHERE division != '' ORDER BY division")->fetchAll();
$districts =$pdo->query("SELECT DISTINCT name FROM districts ORDER BY name")->fetchAll();
$orgs =$pdo->query("SELECT DISTINCT org_name FROM land_tbl WHERE org_name != '' ORDER BY org_name")->fetchAll();

$total_props =$pdo->query("SELECT COUNT(*) FROM land_tbl")->fetchColumn();
$total_orgs =$pdo->query("SELECT COUNT(DISTINCT org_name) FROM land_tbl")->fetchColumn();

$raw_sizes =$pdo->query("SELECT land_size FROM land_tbl")->fetchAll(PDO::FETCH_COLUMN);
$total_area = 0;
foreach($raw_sizes as$size) {
    $total_area += floatval(bnToEn($size));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BCIC Land Asset Intelligence Portal</title>
    <!-- Bootstrap 5 & FontAwesome Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        body { background-color: #f4f7f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .navbar { background: linear-gradient(135deg, #0f2027, #203a43, #2c5364); }
        .kpi-card { border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        #map { height: 720px; width: 100%; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .sidebar-list { max-height: 680px; overflow-y: auto; padding-right: 5px; }
        .property-item { cursor: pointer; transition: all 0.2s; border-left: 4px solid #0d6efd; border-radius: 8px; background: #fff; margin-bottom: 10px; padding: 12px; box-shadow: 0 2px 5px rgba(0,0,0,0.03); }
        .property-item:hover { background: #f8f9fa; transform: translateX(3px); }
        /* Glowing Map Pins */
        .glowing-pin {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid #fff;
            box-shadow: 0 0 10px rgba(0,0,0,0.4);
        }
        .offcanvas-body { background-color: #f8f9fa; }
        .info-group { background: #fff; border-radius: 8px; padding: 12px; margin-bottom: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); }
    </style>
</head>
<body>

    <!-- Top Navigation -->
    <nav class="navbar navbar-dark shadow-sm px-4">
        <div class="container-fluid">
            <span class="navbar-brand mb-0 h1 fs-4"><i class="fa-solid fa-map-location-dot text-info me-2"></i> BCIC Land & Property GIS Portal</span>
            <div>
                <a href="login.php" class="btn btn-outline-light btn-sm px-3 rounded-pill"><i class="fa-solid fa-lock me-1"></i> Admin Login</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 my-4">
        
        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card kpi-card p-3 border-start border-primary border-4">
                    <div class="d-flex align-items-center">
                        <div class="fs-1 text-primary me-3"><i class="fa-solid fa-cubes"></i></div>
                        <div>
                            <h6 class="text-muted mb-1">Total Land Parcels</h6>
                            <h3 class="fw-bold mb-0"><?= number_format($total_props); ?></h3>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card kpi-card p-3 border-start border-success border-4">
                    <div class="d-flex align-items-center">
                        <div class="fs-1 text-success me-3"><i class="fa-solid fa-chart-area"></i></div>
                        <div>
                            <h6 class="text-muted mb-1">Total Land Area</h6>
                            <h3 class="fw-bold mb-0"><?= number_format($total_area, 4); ?> <span class="fs-6 text-muted">Acres</span></h3>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card kpi-card p-3 border-start border-warning border-4">
                    <div class="d-flex align-items-center">
                        <div class="fs-1 text-warning me-3"><i class="fa-solid fa-industry"></i></div>
                        <div>
                            <h6 class="text-muted mb-1">Active Factories / Entities</h6>
                            <h3 class="fw-bold mb-0"><?= $total_orgs; ?></h3>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="card shadow-sm border-0 mb-4 rounded-4 p-3 bg-white">
            <form id="filterForm" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary small">Division</label>
                    <select name="division" class="form-select rounded-pill">
                        <option value="">All Divisions</option>
                        <?php foreach($divisions as$d): ?>
                            <option value="<?= $d['division']; ?>"><?= $d['division']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary small">District</label>
                    <select name="district" class="form-select rounded-pill">
                        <option value="">All Districts</option>
                        <?php foreach($districts as$dis): ?>
                            <option value="<?= $dis['name']; ?>"><?= $dis['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary small">Organization / Factory</label>
                    <select name="org_name" class="form-select rounded-pill">
                        <option value="">All Organizations</option>
                        <?php foreach($orgs as$o): ?>
                            <option value="<?= $o['org_name']; ?>"><?= $o['org_name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="button" onclick="loadMapData()" class="btn btn-dark w-100 rounded-pill shadow-sm"><i class="fa-solid fa-filter me-2"></i> Apply Filters</button>
                </div>
            </form>
        </div>

        <!-- Split Screen Layout -->
        <div class="row g-4">
            <!-- Sidebar Property List -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 p-3 bg-white">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-list-check me-2 text-primary"></i> Property Directory</h5>
                        <span id="resultCount" class="badge bg-primary rounded-pill">0 parcels</span>
                    </div>
                    <div class="input-group mb-3">
                        <span class="input-group-text bg-light border-end-0 rounded-start-pill"><i class="fa-solid fa-search text-muted"></i></span>
                        <input type="text" id="searchInput" class="form-control bg-light border-start-0 rounded-end-pill" placeholder="Search mouza, upazila..." onkeyup="filterSidebarList()">
                    </div>
                    <div class="sidebar-list" id="propertySidebarList">
                        <div class="text-center text-muted py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Loading properties...</p></div>
                    </div>
                </div>
            </div>

            <!-- Map Area -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 p-2 bg-white">
                    <div id="map"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Offcanvas Drawer -->
    <div class="offcanvas offcanvas-end" tabindex="-1" id="propertyDrawer" style="width: 500px;">
        <div class="offcanvas-header bg-dark text-white">
            <h5 class="offcanvas-title fw-bold"><i class="fa-solid fa-file-invoice text-info me-2"></i> Property Asset Details</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body" id="drawerContent">
            <!-- Content injected dynamically -->
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        var map = L.map('map').setView([23.6850, 90.3563], 7);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 18,
            attribution: '&copy; OpenStreetMap & BCIC GIS'
        }).addTo(map);

        var markersLayer = L.layerGroup().addTo(map);
        let allProperties = [];

        function getPinIcon(color) {
            return L.divIcon({
                className: 'custom-pin-icon',
                html: `<div class="glowing-pin" style="background-color: ${color};"></div>`,
                iconSize: [16, 16],
                iconAnchor: [8, 8]
            });
        }

        function loadMapData() {
            const formData = new FormData(document.getElementById('filterForm'));
            const params = new URLSearchParams(formData);

            fetch('api/get_lands.php?' + params.toString())
                .then(response => response.json())
                .then(data => {
                    allProperties = data;
                    renderMapAndSidebar(data);
                });
        }

        function renderMapAndSidebar(data) {
            markersLayer.clearLayers();
            const sidebarContainer = document.getElementById('propertySidebarList');
            sidebarContainer.innerHTML = '';
            document.getElementById('resultCount').innerText = `${data.length} parcels`;

            if(data.length === 0) {
                sidebarContainer.innerHTML = `<div class="text-center text-muted py-5">No matching land records found.</div>`;
                return;
            }

            data.forEach((item, index) => {
                let badgeClass = item.color === '#198754' ? 'success' : (item.color === '#ffc107' ? 'warning text-dark' : 'danger');

                // 1. Add Map Marker with Popup showing: mouza (JL No: jl_no), upazilla_thana
                let marker = L.marker([item.lat, item.lon], { icon: getPinIcon(item.color) });
                
                let popupContent = `
                    <div style="font-family: Arial, sans-serif; padding: 2px;">
                        <h6 style="margin: 0 0 5px 0; color: #0d6efd; font-weight: bold;">${item.org_name}</h6>
                        <div style="font-size: 13px; font-weight: bold; color: #333; margin-bottom: 4px;">
                            📍 ${item.location_title}
                        </div>
                        <div style="font-size: 12px; color: #666; margin-bottom: 6px;">
                            District: ${item.district} | Size: <strong>${item.land_size} Acres</strong>
                        </div>
                        <span class="badge bg-${badgeClass}">${item.status}</span>
                    </div>
                `;
                
                marker.bindPopup(popupContent);
                marker.on('click', () => openPropertyDetails(item));
                markersLayer.addLayer(marker);

                // 2. Add Sidebar Card displaying location_title
                let cardHtml = `
                    <div class="property-item" onclick="flyToLocation(${item.lat}, ${item.lon}, ${index})" style="border-left-color: ${item.color};">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="fw-bold mb-1 text-dark">${item.org_name}</h6>
                            <span class="badge bg-${badgeClass} small">${item.status}</span>
                        </div>
                        <p class="text-primary fw-semibold small mb-1"><i class="fa-solid fa-location-dot me-1 text-danger"></i> ${item.location_title}</p>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="text-success fw-bold small"><i class="fa-solid fa-ruler-combined me-1"></i> ${item.land_size} Acres</span>
                            <span class="text-muted small">${item.district}</span>
                        </div>
                    </div>
                `;
                sidebarContainer.insertAdjacentHTML('beforeend', cardHtml);
            });
        }

        function flyToLocation(lat, lon, index) {
            map.flyTo([lat, lon], 15, { animate: true, duration: 1.2 });
            openPropertyDetails(allProperties[index]);
        }

        function openPropertyDetails(item) {
            let badgeClass = item.color === '#198754' ? 'success' : (item.color === '#ffc107' ? 'warning text-dark' : 'danger');
            let content = `
                <div class="mb-3 text-center">
                    <h4 class="fw-bold text-dark mb-1">${item.org_name}</h4>
                    <div class="text-primary fw-bold mb-2"><i class="fa-solid fa-map-location-dot me-1"></i> ${item.location_title}</div>
                    <span class="badge bg-${badgeClass} fs-6 px-3 py-2">${item.status}</span>
                </div>

                <div class="info-group">
                    <h6 class="fw-bold text-primary border-bottom pb-1 mb-2"><i class="fa-solid fa-map-pin me-1"></i> Location Summary</h6>
                    <p class="mb-1"><strong>Formatted Location:</strong> ${item.location_title}</p>
                    <p class="mb-1"><strong>Division:</strong> ${item.division}</p>
                    <p class="mb-1"><strong>District:</strong> ${item.district}</p>
                    <p class="mb-1"><strong>Upazila / Thana:</strong> ${item.upazila}</p>
                    <p class="mb-0"><strong>Mouza:</strong> ${item.mouza} (JL No: ${item.jl_no})</p>
                </div>

                <div class="info-group">
                    <h6 class="fw-bold text-primary border-bottom pb-1 mb-2"><i class="fa-solid fa-file-contract me-1"></i> Survey & Ownership Info</h6>
                    <p class="mb-1"><strong>Land Type:</strong> ${item.land_type}</p>
                    <p class="mb-1"><strong>Owner Name:</strong> ${item.owner_name}</p>
                    <p class="mb-1"><strong>Land Size:</strong> <span class="text-success fw-bold">${item.land_size} Acres</span></p>
                    <p class="mb-1"><strong>Khatian:</strong> ${item.khatian}</p>
                    <p class="mb-0"><strong>Dag:</strong> ${item.dag}</p>
                </div>

                <div class="info-group">
                    <h6 class="fw-bold text-primary border-bottom pb-1 mb-2"><i class="fa-solid fa-scale-balanced me-1"></i> Legal, Tax & Boundary</h6>
                    <p class="mb-1"><strong>Proprietary Source:</strong> ${item.source || 'N/A'}</p>
                    <p class="mb-1"><strong>Namjaree Case & Date:</strong> ${item.namjaree || 'N/A'}</p>
                    <p class="mb-1"><strong>Tax Payment:</strong> ${item.tax || 'N/A'}</p>
                    <p class="mb-0"><strong>Boundary Wall:</strong> ${item.boundary || 'N/A'}</p>
                </div>
            `;
            document.getElementById('drawerContent').innerHTML = content;
            var drawer = new bootstrap.Offcanvas(document.getElementById('propertyDrawer'));
            drawer.show();
        }

        function filterSidebarList() {
            let query = document.getElementById('searchInput').value.toLowerCase();
            let filtered = allProperties.filter(item => 
                item.org_name.toLowerCase().includes(query) ||
                item.location_title.toLowerCase().includes(query) ||
                item.district.toLowerCase().includes(query)
            );
            renderMapAndSidebar(filtered);
        }

        loadMapData();
    </script>
</body>
</html>