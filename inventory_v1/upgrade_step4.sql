-- Run ONLY if you already imported the Step 1-2 database.sql (fresh installs don't need this)
USE fertilizer_inventory;
ALTER TABLE grns
  ADD COLUMN vendor_id INT NULL AFTER purchase_order_id,
  ADD CONSTRAINT fk_grns_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id);
