-- Run ONLY if you already imported the Step 1-5 database (fresh installs of the new database.sql don't need this)
USE fertilizer_inventory;

ALTER TABLE tank_stocks
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1,
  ADD UNIQUE KEY uq_tank (store_id, tank_name);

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

