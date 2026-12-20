-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 13, 2026 at 10:37 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `sfcl_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL,
  `item_code` varchar(50) NOT NULL,
  `part_no` varchar(80) DEFAULT NULL,
  `item_name` varchar(200) NOT NULL,
  `specification` text DEFAULT NULL,
  `unit` varchar(30) NOT NULL,
  `rack_bin_no` varchar(50) DEFAULT NULL,
  `reorder_level` decimal(12,2) DEFAULT 0.00,
  `current_stock` decimal(14,3) DEFAULT 0.000,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `items`
--

INSERT INTO `items` (`id`, `store_id`, `item_code`, `part_no`, `item_name`, `specification`, `unit`, `rack_bin_no`, `reorder_level`, `current_stock`, `created_at`) VALUES
(1, 1, '1001', 'SFCL-1001', 'Valve', 'USA,', 'PCS', '1', 3.00, 18.000, '2026-12-01 06:17:28');

-- --------------------------------------------------------

--
-- Table structure for table `stock_ledger`
--

CREATE TABLE `stock_ledger` (
  `id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `trans_type` enum('IN_MRR','OUT_SR','ADJUSTMENT') NOT NULL,
  `ref_no` varchar(60) NOT NULL,
  `po_no` varchar(60) DEFAULT NULL,
  `trans_date` date NOT NULL,
  `qty_in` decimal(14,3) DEFAULT 0.000,
  `qty_out` decimal(14,3) DEFAULT 0.000,
  `balance_after` decimal(14,3) NOT NULL,
  `created_by` varchar(30) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_ledger`
--

INSERT INTO `stock_ledger` (`id`, `item_id`, `trans_type`, `ref_no`, `po_no`, `trans_date`, `qty_in`, `qty_out`, `balance_after`, `created_by`, `created_at`) VALUES
(1, 1, 'ADJUSTMENT', 'OPENING_BAL', NULL, '2026-12-01', 9.000, 0.000, 9.000, 'SFCL-101', '2026-12-01 06:17:28'),
(2, 1, 'IN_MRR', 'MRR-20261203-101950', 'PO-001', '2026-12-01', 9.000, 0.000, 18.000, 'SFCL-101', '2026-12-03 09:32:54');

-- --------------------------------------------------------

--
-- Table structure for table `stock_receipts`
--

CREATE TABLE `stock_receipts` (
  `id` int(11) NOT NULL,
  `mrr_no` varchar(50) NOT NULL,
  `mrr_date` date NOT NULL,
  `po_no` varchar(60) NOT NULL,
  `po_date` date NOT NULL,
  `supplier_name` varchar(150) NOT NULL,
  `qc_cert_no` varchar(60) NOT NULL,
  `received_by_emp_id` varchar(30) NOT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_receipts`
--

INSERT INTO `stock_receipts` (`id`, `mrr_no`, `mrr_date`, `po_no`, `po_date`, `supplier_name`, `qc_cert_no`, `received_by_emp_id`, `remarks`, `created_at`) VALUES
(1, 'MRR-20261203-101950', '2026-12-01', 'PO-001', '2026-11-30', 'Mridla Computer', 'QC-001', 'SFCL-101', 'Good', '2026-12-03 09:32:54');

-- --------------------------------------------------------

--
-- Table structure for table `stock_receipt_items`
--

CREATE TABLE `stock_receipt_items` (
  `id` int(11) NOT NULL,
  `receipt_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `batch_lot_no` varchar(60) DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `received_qty` decimal(14,3) NOT NULL,
  `unit_rate` decimal(14,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stock_receipt_items`
--

INSERT INTO `stock_receipt_items` (`id`, `receipt_id`, `item_id`, `batch_lot_no`, `expiry_date`, `received_qty`, `unit_rate`) VALUES
(1, 1, 1, 'B-001', '2026-12-31', 9.000, 100.00);

-- --------------------------------------------------------

--
-- Table structure for table `stores`
--

CREATE TABLE `stores` (
  `id` int(11) NOT NULL,
  `store_code` varchar(20) NOT NULL,
  `store_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `stores`
--

INSERT INTO `stores` (`id`, `store_code`, `store_name`) VALUES
(1, 'SPARE', 'Spare Parts Store'),
(2, 'CHEM', 'Chemical & Raw Material Store'),
(3, 'BAG', 'Bag Godown (WPP/HDPE)'),
(4, 'GEN', 'General & Stationery Godown'),
(5, 'MED', 'Medical & Medicine Store');

-- --------------------------------------------------------

--
-- Table structure for table `store_requisitions`
--

CREATE TABLE `store_requisitions` (
  `id` int(11) NOT NULL,
  `sr_no` varchar(50) NOT NULL,
  `sr_date` date NOT NULL,
  `sr_mode` enum('HARD_COPY','DIGITAL') NOT NULL DEFAULT 'HARD_COPY',
  `department` varchar(100) NOT NULL,
  `requested_by_emp_id` varchar(30) NOT NULL,
  `approved_by_emp_id` varchar(30) DEFAULT NULL,
  `status` enum('PENDING_APPROVAL','APPROVED','ISSUED','REJECTED') NOT NULL DEFAULT 'APPROVED',
  `issued_by_emp_id` varchar(30) DEFAULT NULL,
  `issued_at` datetime DEFAULT NULL,
  `purpose` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `store_requisitions`
--

INSERT INTO `store_requisitions` (`id`, `sr_no`, `sr_date`, `sr_mode`, `department`, `requested_by_emp_id`, `approved_by_emp_id`, `status`, `issued_by_emp_id`, `issued_at`, `purpose`, `created_at`) VALUES
(2, 'SR-20261203-101031', '2026-12-03', 'DIGITAL', 'MM', 'SFCL-103', 'SFCL-102', 'APPROVED', NULL, NULL, 'For Urgent Needed', '2026-12-03 09:10:48');

-- --------------------------------------------------------

--
-- Table structure for table `store_requisition_items`
--

CREATE TABLE `store_requisition_items` (
  `id` int(11) NOT NULL,
  `sr_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `requested_qty` decimal(14,3) NOT NULL,
  `issued_qty` decimal(14,3) DEFAULT 0.000
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `store_requisition_items`
--

INSERT INTO `store_requisition_items` (`id`, `sr_id`, `item_id`, `requested_qty`, `issued_qty`) VALUES
(1, 2, 1, 1.000, 0.000);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `item_code` (`item_code`),
  ADD KEY `store_id` (`store_id`);

--
-- Indexes for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `stock_receipts`
--
ALTER TABLE `stock_receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `mrr_no` (`mrr_no`);

--
-- Indexes for table `stock_receipt_items`
--
ALTER TABLE `stock_receipt_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `receipt_id` (`receipt_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `stores`
--
ALTER TABLE `stores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `store_code` (`store_code`);

--
-- Indexes for table `store_requisitions`
--
ALTER TABLE `store_requisitions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sr_no` (`sr_no`);

--
-- Indexes for table `store_requisition_items`
--
ALTER TABLE `store_requisition_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sr_id` (`sr_id`),
  ADD KEY `item_id` (`item_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `stock_receipts`
--
ALTER TABLE `stock_receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `stock_receipt_items`
--
ALTER TABLE `stock_receipt_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `stores`
--
ALTER TABLE `stores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `store_requisitions`
--
ALTER TABLE `store_requisitions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `store_requisition_items`
--
ALTER TABLE `store_requisition_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `items`
--
ALTER TABLE `items`
  ADD CONSTRAINT `items_ibfk_1` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`);

--
-- Constraints for table `stock_ledger`
--
ALTER TABLE `stock_ledger`
  ADD CONSTRAINT `stock_ledger_ibfk_1` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `stock_receipt_items`
--
ALTER TABLE `stock_receipt_items`
  ADD CONSTRAINT `stock_receipt_items_ibfk_1` FOREIGN KEY (`receipt_id`) REFERENCES `stock_receipts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_receipt_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Constraints for table `store_requisition_items`
--
ALTER TABLE `store_requisition_items`
  ADD CONSTRAINT `store_requisition_items_ibfk_1` FOREIGN KEY (`sr_id`) REFERENCES `store_requisitions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `store_requisition_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
