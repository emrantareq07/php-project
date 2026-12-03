-- =====================================================
-- Fertilizer Factory Inventory System (TSPCL / DAPFCL)
-- STEP 1: Database schema + seed data  (MySQL 5.7+/8)
-- =====================================================
CREATE DATABASE IF NOT EXISTS fertilizer_inventory
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fertilizer_inventory;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------- Master tables ----------
CREATE TABLE factories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  address VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE stores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  factory_id INT NOT NULL,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  type ENUM('spare_parts','chemical','raw_material','bag_packing','finished_goods',
            'fuel_lubricant','tools_tackles','general','medical','scrap') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_store (factory_id, code),
  FOREIGN KEY (factory_id) REFERENCES factories(id)
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  factory_id INT NULL,
  store_id INT NULL,                       -- store keeper's assigned store
  name VARCHAR(120) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','manager','store_officer','store_keeper') NOT NULL DEFAULT 'store_keeper',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (factory_id) REFERENCES factories(id),
  FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

CREATE TABLE item_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  code VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  specification TEXT NULL,
  hs_code VARCHAR(20) NULL,
  uom VARCHAR(20) NOT NULL,                              -- pcs, kg, ltr, MT, m3 ...
  uom_type ENUM('count','weight','volume','bulk_tank') NOT NULL DEFAULT 'count',
  reorder_level DECIMAL(15,3) NOT NULL DEFAULT 0,
  min_stock DECIMAL(15,3) NOT NULL DEFAULT 0,
  max_stock DECIMAL(15,3) NULL,
  is_batch_tracked TINYINT(1) NOT NULL DEFAULT 0,
  is_expiry_tracked TINYINT(1) NOT NULL DEFAULT 0,
  is_returnable TINYINT(1) NOT NULL DEFAULT 0,
  is_bulk_raw_material TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES item_categories(id)
) ENGINE=InnoDB;

CREATE TABLE vendors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(100) NULL,
  address VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------- Current balance (fast) + Ledger (history) ----------
CREATE TABLE item_stocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  store_id INT NOT NULL,
  quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_item_store (item_id, store_id),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

CREATE TABLE stock_ledgers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  store_id INT NOT NULL,
  txn_type ENUM('GRN_IN','ISSUE_OUT','TRANSFER_IN','TRANSFER_OUT',
                'ADJUST_IN','ADJUST_OUT','OPENING') NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,               -- always positive
  balance_after DECIMAL(18,3) NOT NULL,
  ref_type VARCHAR(30) NULL,                     -- grn / issue / transfer / verification
  ref_id INT NULL,
  batch_no VARCHAR(50) NULL,
  expiry_date DATE NULL,
  remarks VARCHAR(255) NULL,
  created_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_item_store (item_id, store_id),
  KEY idx_created (created_at),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- Per-batch balance (for batch / expiry tracked items). Sum of batches = item_stocks for those items.
CREATE TABLE stock_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  store_id INT NOT NULL,
  batch_no VARCHAR(50) NOT NULL,
  expiry_date DATE NULL,
  quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_batch (item_id, store_id, batch_no),
  KEY idx_expiry (expiry_date),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

-- ---------- Purchase / GRN ----------
CREATE TABLE purchase_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  po_number VARCHAR(40) NOT NULL UNIQUE,
  vendor_id INT NOT NULL,
  store_id INT NOT NULL,
  order_date DATE NOT NULL,
  status ENUM('open','partially_received','closed','cancelled') NOT NULL DEFAULT 'open',
  created_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (vendor_id) REFERENCES vendors(id),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id INT NOT NULL,
  item_id INT NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

CREATE TABLE grns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grn_number VARCHAR(40) NOT NULL UNIQUE,
  purchase_order_id INT NULL,
  vendor_id INT NULL,
  store_id INT NOT NULL,
  received_date DATE NOT NULL,
  challan_no VARCHAR(60) NULL,
  status ENUM('pending_inspection','accepted','rejected') NOT NULL DEFAULT 'pending_inspection',
  inspected_by INT NULL,
  remarks VARCHAR(255) NULL,
  created_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id),
  FOREIGN KEY (vendor_id) REFERENCES vendors(id),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE grn_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grn_id INT NOT NULL,
  item_id INT NOT NULL,
  received_qty DECIMAL(18,3) NOT NULL,
  accepted_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  rejected_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit_price DECIMAL(15,2) NOT NULL DEFAULT 0,
  batch_no VARCHAR(50) NULL,
  expiry_date DATE NULL,
  FOREIGN KEY (grn_id) REFERENCES grns(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

-- ---------- Indent / Issue ----------
CREATE TABLE indents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  indent_number VARCHAR(40) NOT NULL UNIQUE,
  store_id INT NOT NULL,
  department VARCHAR(100) NOT NULL,
  requested_by INT NOT NULL,
  approved_by INT NULL,
  status ENUM('pending','approved','rejected','issued','partially_issued','cancelled') NOT NULL DEFAULT 'pending',
  remarks VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (requested_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE indent_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  indent_id INT NOT NULL,
  item_id INT NOT NULL,
  requested_qty DECIMAL(18,3) NOT NULL,
  approved_qty DECIMAL(18,3) NULL,
  issued_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  FOREIGN KEY (indent_id) REFERENCES indents(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

CREATE TABLE issues (
  id INT AUTO_INCREMENT PRIMARY KEY,
  issue_number VARCHAR(40) NOT NULL UNIQUE,
  indent_id INT NULL,
  store_id INT NOT NULL,
  gate_pass_no VARCHAR(40) NULL,
  issue_date DATE NOT NULL,
  received_by VARCHAR(100) NULL,
  remarks VARCHAR(255) NULL,
  issued_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (indent_id) REFERENCES indents(id),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (issued_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE issue_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  issue_id INT NOT NULL,
  item_id INT NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,
  FOREIGN KEY (issue_id) REFERENCES issues(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

-- ---------- Bulk raw material tracking (TSPCL / DAPFCL) ----------
CREATE TABLE tank_stocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,               -- sulfuric acid / phosphoric acid
  store_id INT NOT NULL,
  tank_name VARCHAR(60) NOT NULL,
  capacity DECIMAL(18,3) NOT NULL,    -- in the item's unit (MT)
  current_level DECIMAL(18,3) NOT NULL DEFAULT 0,
  last_dip_date DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_tank (store_id, tank_name),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

CREATE TABLE stockpile_readings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,               -- rock phosphate
  store_id INT NOT NULL,
  reading_date DATE NOT NULL,
  weight_mt DECIMAL(18,3) NOT NULL,
  surveyed_by INT NULL,
  remarks VARCHAR(255) NULL,
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

-- ---------- STEP 7 tables ----------
CREATE TABLE tank_dips (                       -- history of tank dip readings
  id INT AUTO_INCREMENT PRIMARY KEY,
  tank_id INT NOT NULL,
  dip_date DATE NOT NULL,
  level_qty DECIMAL(18,3) NOT NULL,            -- tank content in the item's unit (MT)
  dip_height_m DECIMAL(8,3) NULL,
  recorded_by INT NOT NULL,
  remarks VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tank_date (tank_id, dip_date),
  FOREIGN KEY (tank_id) REFERENCES tank_stocks(id),
  FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE bulk_reconciliations (            -- book vs measured stock adjustments (audit trail)
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  item_id INT NOT NULL,
  as_of_date DATE NOT NULL,
  source ENUM('tank','stockpile') NOT NULL,
  physical_qty DECIMAL(18,3) NOT NULL,
  book_qty DECIMAL(18,3) NOT NULL,
  variance DECIMAL(18,3) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  posted_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recon (store_id, item_id, as_of_date),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (posted_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE production_issues (               -- raw material consumed by the plant
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  item_id INT NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,
  consumption_date DATE NOT NULL,
  shift ENUM('A','B','C','General') NOT NULL DEFAULT 'General',
  plant_unit VARCHAR(80) NULL,
  remarks VARCHAR(255) NULL,
  created_by INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_date (consumption_date),
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (item_id) REFERENCES items(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stock_transfers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_number VARCHAR(40) NOT NULL UNIQUE,
  from_store_id INT NOT NULL,
  to_store_id INT NOT NULL,
  status ENUM('pending','in_transit','received','cancelled') NOT NULL DEFAULT 'pending',
  remarks VARCHAR(255) NULL,
  created_by INT NOT NULL,
  dispatched_by INT NULL,
  dispatched_at DATETIME NULL,
  received_by INT NULL,
  received_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (from_store_id) REFERENCES stores(id),
  FOREIGN KEY (to_store_id) REFERENCES stores(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (dispatched_by) REFERENCES users(id),
  FOREIGN KEY (received_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stock_transfer_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_id INT NOT NULL,
  item_id INT NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,
  received_qty DECIMAL(18,3) NULL,
  FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

CREATE TABLE stock_transfer_batches (          -- which batches physically left the source store
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_item_id INT NOT NULL,
  batch_no VARCHAR(50) NULL,
  expiry_date DATE NULL,
  quantity DECIMAL(18,3) NOT NULL,
  FOREIGN KEY (transfer_item_id) REFERENCES stock_transfer_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE stock_verifications (             -- physical stock count
  id INT AUTO_INCREMENT PRIMARY KEY,
  verification_number VARCHAR(40) NOT NULL UNIQUE,
  store_id INT NOT NULL,
  count_date DATE NOT NULL,
  status ENUM('counting','submitted','approved','cancelled') NOT NULL DEFAULT 'counting',
  remarks VARCHAR(255) NULL,
  created_by INT NOT NULL,
  submitted_at DATETIME NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (store_id) REFERENCES stores(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stock_verification_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  verification_id INT NOT NULL,
  item_id INT NOT NULL,
  batch_no VARCHAR(50) NULL,
  expiry_date DATE NULL,
  system_qty DECIMAL(18,3) NOT NULL DEFAULT 0,   -- snapshot when the count started
  counted_qty DECIMAL(18,3) NULL,
  is_extra TINYINT(1) NOT NULL DEFAULT 0,        -- item found that the system did not know about
  FOREIGN KEY (verification_id) REFERENCES stock_verifications(id) ON DELETE CASCADE,
  FOREIGN KEY (item_id) REFERENCES items(id)
) ENGINE=InnoDB;

-- ---------- Audit ----------
CREATE TABLE audit_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(50) NOT NULL,
  table_name VARCHAR(60) NULL,
  record_id INT NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ===================== SEED DATA =====================
INSERT INTO factories (code, name) VALUES
 ('TSPCL',  'Triple Super Phosphate Complex Ltd'),
 ('DAPFCL', 'Diammonium Phosphate Fertilizer Co. Ltd');

-- Stores for TSPCL (factory_id=1)
INSERT INTO stores (factory_id, code, name, type) VALUES
 (1,'SP-01',  'Spare Parts Store',            'spare_parts'),
 (1,'CH-01',  'Chemical & Catalyst Store',    'chemical'),
 (1,'RM-01',  'Raw Material Store',           'raw_material'),
 (1,'BG-01',  'Bag / Packing Godown',         'bag_packing'),
 (1,'FG-01',  'Finished Fertilizer Godown',   'finished_goods'),
 (1,'FL-01',  'Fuel & Lubricant Store',       'fuel_lubricant'),
 (1,'TT-01',  'Tools & Tackles Store',        'tools_tackles'),
 (1,'GN-01',  'General Godown',               'general'),
 (1,'MD-01',  'Medical Store',                'medical');

-- Stores for DAPFCL (factory_id=2)
INSERT INTO stores (factory_id, code, name, type) VALUES
 (2,'SP-01',  'Spare Parts Store',            'spare_parts'),
 (2,'CH-01',  'Chemical & Catalyst Store',    'chemical'),
 (2,'RM-01',  'Raw Material Store',           'raw_material'),
 (2,'BG-01',  'Bag / Packing Godown',         'bag_packing'),
 (2,'FG-01',  'Finished Fertilizer Godown',   'finished_goods'),
 (2,'FL-01',  'Fuel & Lubricant Store',       'fuel_lubricant'),
 (2,'TT-01',  'Tools & Tackles Store',        'tools_tackles'),
 (2,'GN-01',  'General Godown',               'general'),
 (2,'MD-01',  'Medical Store',                'medical');

INSERT INTO item_categories (code, name) VALUES
 ('SPARE','Spare Parts'),
 ('CHEM','Chemicals & Catalyst'),
 ('RAW','Raw Material'),
 ('PACK','Packing Material'),
 ('FUEL','Fuel & Lubricant'),
 ('TOOL','Tools & Tackles'),
 ('STAT','Stationery & Office'),
 ('COMP','Computer & Accessories'),
 ('MED','Medical');

-- Sample items (category ids follow insert order above)
INSERT INTO items (category_id, code, name, uom, uom_type, reorder_level, is_batch_tracked, is_expiry_tracked, is_returnable, is_bulk_raw_material) VALUES
 (3,'RM-0001','Rock Phosphate',        'MT',  'bulk_tank', 5000, 1,0,0,1),
 (3,'RM-0002','Sulfuric Acid (98%)',   'MT',  'bulk_tank', 1000, 1,0,0,1),
 (3,'RM-0003','Phosphoric Acid (54%)', 'MT',  'bulk_tank', 800,  1,0,0,1),
 (4,'PK-0001','PP Bag 50 kg (printed)','pcs', 'count',     50000,0,0,0,0),
 (1,'SP-0001','Ball Bearing 6310',     'pcs', 'count',     10,  0,0,0,0),
 (6,'TL-0001','Spanner Set 8-32mm',    'set', 'count',     2,   0,0,1,0),
 (7,'ST-0001','A4 Paper (500 sheets)', 'ream','count',     50,  0,0,0,0),
 (7,'ST-0002','Ball Pen (Blue)',       'pcs', 'count',     200, 0,0,0,0),
 (8,'CP-0001','Laser Toner Cartridge', 'pcs', 'count',     5,   0,0,0,0),
 (9,'MD-0001','Paracetamol 500mg',     'strip','count',    100, 1,1,0,0);

INSERT INTO vendors (name, phone) VALUES
 ('Sample Chemical Supplier Ltd', '01700000000'),
 ('Sample Stationery House',      '01800000000');

-- NOTE: Admin user is created by install.php (so the password is hashed safely).
