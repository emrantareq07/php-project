-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 10, 2026 at 11:52 AM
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
-- Database: `nps_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `nps_tbl`
--

CREATE TABLE `nps_tbl` (
  `id` int(11) NOT NULL,
  `ho_emp_id` varchar(100) DEFAULT NULL,
  `factory_emp_id` varchar(100) NOT NULL,
  `name` varchar(255) NOT NULL,
  `designation` varchar(255) NOT NULL,
  `division` varchar(255) NOT NULL,
  `section` varchar(255) NOT NULL,
  `section_code` int(11) DEFAULT NULL,
  `grade_administrative` varchar(100) DEFAULT NULL,
  `grade` varchar(100) NOT NULL,
  `current_basic` int(11) NOT NULL,
  `pf` int(11) NOT NULL,
  `addl_pf` int(11) NOT NULL,
  `ot1` int(11) DEFAULT NULL,
  `ot2` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `nps_tbl`
--

INSERT INTO `nps_tbl` (`id`, `ho_emp_id`, `factory_emp_id`, `name`, `designation`, `division`, `section`, `section_code`, `grade_administrative`, `grade`, `current_basic`, `pf`, `addl_pf`, `ot1`, `ot2`) VALUES
(1, '6594-6', '6594', 'Shenwarn', 'Assistant Programmer', 'Accounts Division', 'Accounts Division', 0, '', 'Grade_9', 26760, 1, 0, 50, 40),
(2, '5620-0', '5620', 'Md Tareq', 'Programmer', 'Accounts', 'Accounts', 20, '', 'Grade_6', 43170, 4, 1, 30, 20),
(3, '5510-3', '2737', 'Md. Eunus Ali', 'Chemist', 'Technical', 'Documentation and Data Processing', 0, 'Grade_6', 'Grade_6', 37280, 1, 1, 0, 0),
(4, '5197-9', '2671', 'Md. Saiful Islam', 'ACA', 'Accounts', 'Accounts', 20, 'Grade_6', 'Grade_6', 43170, 1, 1, 0, 0),
(5, NULL, '5673', 'Md. Nazmul Huda', 'Computer Operator', 'Accounts', 'Accounts', 0, 'Grade_16', 'Grade_16', 10780, 1, 0, 56, 56),
(6, NULL, '5011', 'Md. Ali Hossain', 'Office Assistant', 'Accounts', 'Accounts', 20, 'Grade_12', 'Grade_11', 24850, 1, 1, 56, 56),
(7, NULL, '5641', 'Samsul Alamin', 'RS', 'Accounts', 'Accounts', 20, 'Grade_17', 'Grade_17', 15460, 1, 0, 56, 56),
(8, NULL, '5671', 'Kamruzzaman', 'Office Assistant', 'Admin', 'admin', 18, 'Grade_12', 'Grade_12', 17580, 1, 1, 24, 24),
(9, NULL, '7040', 'Mozzammel', 'STO', 'Technical', 'Technical', NULL, 'Grade_6', 'Grade_6', 37280, 1, 1, NULL, NULL),
(10, NULL, '3141', 'Azmal Hossain', 'Office Assistant', 'Admin', 'Estate', 13, 'Grade_12', 'Grade_12', 27300, 1, 1, 32, 32),
(11, NULL, '2699', 'Md. Aminul Islam', 'ACA', 'Accounts', 'Accounts', 20, 'Grade_6', 'Grade_6', 43170, 1, 1, NULL, NULL),
(12, NULL, '3061', 'Delwara Khatun', 'AAO', 'Accounts', 'Accounts', 20, 'Grade_10', 'Grade_10', 35040, 1, 1, NULL, NULL),
(13, NULL, '4013', 'Anjuman Ara', 'CO', 'Admin', 'admin', 18, 'Grade_9', 'Grade_9', 28100, 1, 1, NULL, NULL),
(14, NULL, '6592', 'Amjad hossain', 'STO', 'MPIC', 'MPIC', 22, 'Grade_6', 'Grade_6', 35500, 1, 1, NULL, NULL),
(15, NULL, '2778', 'Md. Ruman', 'ACO', 'Commercial', 'sales', 77, 'Grade_10', 'Grade_10', 18530, 1, 1, NULL, NULL),
(16, NULL, '6529', 'Habibur Rahman', 'TO', 'Accounts', 'Accounts', 20, 'Grade_9', 'Grade_9', 28100, 1, 0, NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `nps_tbl`
--
ALTER TABLE `nps_tbl`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `nps_tbl`
--
ALTER TABLE `nps_tbl`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
