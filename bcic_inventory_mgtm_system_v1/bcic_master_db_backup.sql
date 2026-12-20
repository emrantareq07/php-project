-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 13, 2026 at 10:44 AM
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
-- Database: `bcic_master_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `factories`
--

CREATE TABLE `factories` (
  `id` int(11) NOT NULL,
  `office_title` varchar(20) NOT NULL,
  `factory_full_name` varchar(150) NOT NULL,
  `office_type` enum('factory','head_office') NOT NULL DEFAULT 'factory',
  `factory_type` enum('urea','tsp','dap','paper','glass','ceramic','cement','head_office') NOT NULL,
  `db_name` varchar(50) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `factories`
--

INSERT INTO `factories` (`id`, `office_title`, `factory_full_name`, `office_type`, `factory_type`, `db_name`, `is_active`, `created_at`) VALUES
(1, 'HEAD_OFFICE', 'BCIC Head Office', 'head_office', 'head_office', 'bcic_master_db', 1, '2026-11-29 03:10:35'),
(2, 'SFCL', 'Shahjalal Fertilizer Company Ltd.', 'factory', 'urea', 'sfcl_db', 1, '2026-11-29 03:10:35'),
(3, 'JFCL', 'Jamuna Fertilizer Company Ltd.', 'factory', 'urea', 'jfcl_db', 1, '2026-11-29 03:10:35'),
(4, 'TSPCL', 'TSP Complex Limited', 'factory', 'tsp', 'tspcl_db', 1, '2026-11-29 03:10:35'),
(5, 'DAPFCL', 'DAP Fertilizer Company Ltd.', 'factory', 'dap', 'dapfcl_db', 1, '2026-11-29 03:10:35'),
(6, 'KPML', 'Karnaphuli Paper Mills Ltd.', 'factory', 'paper', 'kpml_db', 1, '2026-11-29 03:10:35'),
(7, 'UGSFCL', 'Usmania Glass Sheet Factory Ltd.', 'factory', 'glass', 'ugsfcl_db', 1, '2026-11-29 03:10:35'),
(8, 'BISFL', 'Bangladesh Insulator & Sanitaryware Factory Ltd.', 'factory', 'ceramic', 'bisfl_db', 1, '2026-11-29 03:10:35'),
(9, 'CCCL', 'Chhatak Cement Company Ltd.', 'factory', 'cement', 'cccl_db', 1, '2026-11-29 03:10:35'),
(10, 'CUFL', 'Chittagong Urea Fertilizer Ltd.', 'factory', 'urea', 'cufl_db', 1, '2026-12-01 05:45:50'),
(11, 'AFCCL', 'Ashuganj Fertilizer & Chemical Company Ltd.', 'factory', 'urea', 'afccl_db', 1, '2026-12-01 05:45:50'),
(12, 'GPFPLC', 'Ghorashal Polash Fertilizer PLC', 'factory', 'urea', 'gpfplc_db', 1, '2026-12-01 05:45:50');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `emp_id` varchar(30) NOT NULL,
  `user_fullname` varchar(100) NOT NULL,
  `user_designation` varchar(100) NOT NULL,
  `division_section` varchar(100) NOT NULL,
  `office_type` enum('factory','head_office') NOT NULL,
  `office_title` varchar(20) NOT NULL,
  `role` enum('user','admin','sadmin') NOT NULL DEFAULT 'user',
  `addl_role` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `mobile_no` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `db_name` varchar(50) NOT NULL,
  `factory_type` varchar(30) NOT NULL,
  `status` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `emp_id`, `user_fullname`, `user_designation`, `division_section`, `office_type`, `office_title`, `role`, `addl_role`, `password`, `mobile_no`, `email`, `db_name`, `factory_type`, `status`, `created_at`, `updated_at`) VALUES
(1, 'SADMIN-01', 'Tanvir Ahmed', 'System Analyst (MIS)', 'ICT Division', 'head_office', 'HEAD_OFFICE', 'sadmin', 'system_admin', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000001', 'sadmin@bcic.gov.bd', 'bcic_master_db', 'head_office', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(2, 'ADMIN-01', 'Engr. Mahmudul Hasan', 'General Manager (MTS)', 'Technical & Purchase Div', 'head_office', 'HEAD_OFFICE', 'admin', 'ho_viewer', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000002', 'gm.mts@bcic.gov.bd', 'bcic_master_db', 'head_office', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(3, 'SFCL-101', 'Rafiqul Islam', 'Store Officer', 'Commercial / Store', 'factory', 'SFCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000101', 'store@sfcl.gov.bd', 'sfcl_db', 'urea', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(4, 'SFCL-102', 'Engr. Kamal Uddin', 'Additional Chief Engineer', 'Mechanical (MTS)', 'factory', 'SFCL', 'user', 'dept_head', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000102', 'ace.mech@sfcl.gov.bd', 'sfcl_db', 'urea', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(5, 'SFCL-103', 'Nusrat Jahan', 'Assistant Engineer', 'Mechanical (MTS)', 'factory', 'SFCL', 'user', 'dept_user', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000103', 'ae.mech@sfcl.gov.bd', 'sfcl_db', 'urea', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(6, 'JFCL-101', 'Abul Kalam Azad', 'Deputy Manager (Store)', 'Store & Purchase', 'factory', 'JFCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000201', 'store@jfcl.gov.bd', 'jfcl_db', 'urea', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(7, 'JFCL-102', 'Engr. Farhana Yasmin', 'Executive Engineer', 'Electrical & Instrument', 'factory', 'JFCL', 'user', 'dept_head', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000202', 'ee.elec@jfcl.gov.bd', 'jfcl_db', 'urea', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(8, 'TSPCL-101', 'Mizanur Rahman', 'Senior Store Keeper', 'Main & Chemical Store', 'factory', 'TSPCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000301', 'store@tspcl.gov.bd', 'tspcl_db', 'tsp', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(9, 'DAPFCL-101', 'Shafiqul Alam', 'Store Officer', 'Raw Material & Bag Godown', 'factory', 'DAPFCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000401', 'store@dapfcl.gov.bd', 'dapfcl_db', 'dap', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(10, 'KPML-101', 'Debashish Barua', 'Store Officer', 'Pulp & Chemical Godown', 'factory', 'KPML', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000501', 'store@kpml.gov.bd', 'kpml_db', 'paper', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(11, 'UGSFCL-101', 'Rezaul Karim', 'Assistant Manager (Store)', 'Batch House & Furnace Store', 'factory', 'UGSFCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000601', 'store@ugsfcl.gov.bd', 'ugsfcl_db', 'glass', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(12, 'BISFL-101', 'Tahmina Akter', 'Store Keeper', 'Ceramic & Kiln Store', 'factory', 'BISFL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000701', 'store@bisfl.gov.bd', 'bisfl_db', 'ceramic', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59'),
(13, 'CCCL-101', 'Habibur Rahman', 'Store Officer', 'Limestone & Packing Godown', 'factory', 'CCCL', 'user', 'store_keeper', '$2y$10$V37K/G8jAp7M2hI29chQQeGkRx1nA1IW5eKLMMMM.9yIl3cJgubE.', '01711000801', 'store@cccl.gov.bd', 'cccl_db', 'cement', 1, '2026-12-01 05:51:55', '2026-12-01 06:08:59');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `factories`
--
ALTER TABLE `factories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `office_title` (`office_title`),
  ADD UNIQUE KEY `db_name` (`db_name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `emp_id` (`emp_id`),
  ADD KEY `db_name` (`db_name`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `factories`
--
ALTER TABLE `factories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`db_name`) REFERENCES `factories` (`db_name`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
