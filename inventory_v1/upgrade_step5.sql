-- Run ONLY if you already imported the Step 1-4 database (fresh installs of the new database.sql don't need this)
USE fertilizer_inventory;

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

-- Rebuild batch balances from the stock you already entered in Steps 3-4
INSERT INTO stock_batches (item_id, store_id, batch_no, expiry_date, quantity)
SELECT item_id, store_id, batch_no, MAX(expiry_date),
       SUM(CASE WHEN txn_type IN ('GRN_IN','TRANSFER_IN','ADJUST_IN','OPENING') THEN quantity ELSE -quantity END)
FROM stock_ledgers WHERE batch_no IS NOT NULL
GROUP BY item_id, store_id, batch_no
HAVING SUM(CASE WHEN txn_type IN ('GRN_IN','TRANSFER_IN','ADJUST_IN','OPENING') THEN quantity ELSE -quantity END) > 0;

ALTER TABLE issues ADD COLUMN received_by VARCHAR(100) NULL AFTER issue_date,
                   ADD COLUMN remarks VARCHAR(255) NULL AFTER received_by;

ALTER TABLE indents MODIFY status
  ENUM('pending','approved','rejected','issued','partially_issued','cancelled') NOT NULL DEFAULT 'pending';
