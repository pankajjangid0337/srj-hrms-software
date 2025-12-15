-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 15, 2025 at 05:23 AM
-- Server version: 9.1.0
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hrms`
--

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

DROP TABLE IF EXISTS `complaints`;
CREATE TABLE IF NOT EXISTS `complaints` (
  `id` int NOT NULL AUTO_INCREMENT,
  `emp_id` int NOT NULL,
  `category` varchar(100) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `details` text NOT NULL,
  `urgency` varchar(20) DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `complaints`
--

INSERT INTO `complaints` (`id`, `emp_id`, `category`, `subject`, `details`, `urgency`, `attachment`, `status`, `created_at`) VALUES
(2, 1, 'IT Support', 'sdfsdfsdf', 'sfdsfsdf', 'low', '', 'Resolved', '2025-08-22 05:40:01'),
(3, 1, 'Leave / Attendance', 'dfgdfg', 'dfgdfg', 'low', 'hrms.sql', 'In Progress', '2025-08-22 05:40:41'),
(4, 1, 'Facilities', 'sdfsfsdf', 'sdfsdfsdf', 'high', '4c16f0f2-973a-4e3d-b769-f1a6b9b0b532.png', 'Closed', '2025-08-22 05:41:16');

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
CREATE TABLE IF NOT EXISTS `departments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `hod_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_departments_hod_id` (`hod_id`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `hod_id`, `created_at`) VALUES
(19, 'Sms', NULL, '2025-11-24 10:14:57'),
(20, 'Ptm', NULL, '2025-11-24 10:18:33'),
(21, 'Hbm', NULL, '2025-11-24 10:25:03'),
(22, 'Hr', NULL, '2025-12-03 10:27:08'),
(23, 'Hsm', NULL, '2025-12-04 08:44:59'),
(24, 'It', NULL, '2025-12-04 08:47:55');

-- --------------------------------------------------------

--
-- Table structure for table `employees`
--

DROP TABLE IF EXISTS `employees`;
CREATE TABLE IF NOT EXISTS `employees` (
  `id` int NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(20) DEFAULT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `role` varchar(50) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `contact_number` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `aadhar_card` varchar(12) DEFAULT NULL,
  `pan_card` varchar(10) DEFAULT NULL,
  `uan_number` varchar(12) DEFAULT NULL,
  `location_address` text,
  `esic_number` varchar(17) DEFAULT NULL,
  `father_name` varchar(100) DEFAULT NULL,
  `experience_years` int DEFAULT '0',
  `dob` date DEFAULT NULL,
  `doj` date DEFAULT NULL,
  `dol` date DEFAULT NULL,
  `username` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `department_id` int DEFAULT NULL,
  `telegram_chat_id` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_id` (`employee_id`),
  KEY `idx_employee_id` (`employee_id`),
  KEY `idx_aadhar_card` (`aadhar_card`),
  KEY `idx_pan_card` (`pan_card`),
  KEY `idx_uan_number` (`uan_number`),
  KEY `idx_esic_number` (`esic_number`)
) ENGINE=MyISAM AUTO_INCREMENT=289 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `employees`
--

INSERT INTO `employees` (`id`, `employee_id`, `first_name`, `last_name`, `role`, `department`, `designation`, `gender`, `contact_number`, `aadhar_card`, `pan_card`, `uan_number`, `location_address`, `esic_number`, `father_name`, `experience_years`, `dob`, `doj`, `dol`, `username`, `email`, `password`, `department_id`, `telegram_chat_id`) VALUES
(288, '4458777', 'hansraj', 'choudhary', 'HSM-Mechanical', 'HSM', 'Employee', 'Male', '9307916194', '165445454545', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'hansraj', 'hansraj@gmail.com', '$2y$10$UyW3ZgpZYhfuT4s6HTNkaeFbIVUXYi/o0lHcmxtF5mP4b1qJmirlK', 23, NULL),
(284, '444455577', 'kiran', 'ingle', 'HOD', 'HSM', 'HOD', 'Male', '7374886191', '234232344778', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'kiran', 'kiran@gmail.com', '$2y$10$rMBMg2Z/w4qiuLmXOycu6ehPLMmUE5D8p.sm5CoxnOgSQ1EjSlB1u', 23, '6542103406'),
(285, '44588779', 'Rahul', 'sharma', 'HSM-Electrical', 'HSM', 'Employee', 'Male', '4154545477', '234232344662', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Rahul', 'Rahul@gmail.com', '$2y$10$F.coCGA21Ny3ZQmr4Eiet.9KRQv8MaHenH9Yy1eZDcGVYXXgRkc5u', 23, '65421424777'),
(286, '11100002', 'Suresh', 'sharma', 'HSM-Electrical', 'HSM', 'Employee', 'Male', '7374886191', '213123223123', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Suresh', 'Suresh@gmail.com', '$2y$10$mlR6aXLOVP/hyuKXpmU/BOyREt38j6Uq9HUQ.cKlFCY0IT34MoXOy', 23, '6542103406'),
(287, '454433434', 'sonu', 'sharma', 'HSM-Mechanical', 'HSM', 'employee', 'Male', '9307916191', '121212145487', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'sonu', 'sonu@gmail.com', '$2y$10$KXSK5PSotgcTlYXchrwKn.PD7qRRfSF2l6t9jxTSt.CwR2mm.P/Sy', 23, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `fixed_kra_points`
--

DROP TABLE IF EXISTS `fixed_kra_points`;
CREATE TABLE IF NOT EXISTS `fixed_kra_points` (
  `id` int NOT NULL AUTO_INCREMENT,
  `hod_id` int NOT NULL,
  `kra_point_id` int NOT NULL COMMENT 'KRA Point number (1-10)',
  `kra_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Name of the KRA Point',
  `rating_weight` decimal(5,2) NOT NULL COMMENT 'Rating weight percentage (0-100) - Fixed weightage',
  `matrix` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Matrix (fixed value)',
  `target` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Target (fixed value)',
  `self_rating` decimal(5,2) DEFAULT '0.00' COMMENT 'HOD self-rating percentage (0-100) - Monthly rating',
  `is_fixed` tinyint(1) DEFAULT '1' COMMENT '1 if fixed, 0 if not fixed',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_hod_kra_point` (`hod_id`,`kra_point_id`),
  KEY `idx_hod_id` (`hod_id`),
  KEY `idx_is_fixed` (`is_fixed`)
) ENGINE=InnoDB AUTO_INCREMENT=211 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores fixed KRA points, their rating weights, and self-ratings for HODs';

--
-- Dumping data for table `fixed_kra_points`
--

INSERT INTO `fixed_kra_points` (`id`, `hod_id`, `kra_point_id`, `kra_name`, `rating_weight`, `matrix`, `target`, `self_rating`, `is_fixed`, `created_at`, `updated_at`) VALUES
(171, 288, 1, '1111111111', 20.00, '1000000000000', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(172, 288, 2, '222222222222', 10.00, '99999999999999', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(173, 288, 3, '3333', 10.00, '8888888888', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(174, 288, 4, '4444444444444', 15.00, '777777777777777', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(175, 288, 5, '5555555555555', 15.00, '6666666666', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(176, 288, 6, '6666666666666', 10.00, '55555555555', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(177, 288, 7, '77777777777777777', 5.00, '44444444444', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(178, 288, 8, '888888888888', 5.00, '33333333333', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(179, 288, 9, '999999999999', 5.00, '22222222', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(180, 288, 10, '00000000000000', 5.00, '1111111111', '100', 0.00, 1, '2025-11-28 04:34:03', '2025-11-28 04:34:03'),
(181, 291, 1, 'aaaaaaaaaaaaaaa', 20.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(182, 291, 2, 'aaaaaaaaaaaaaaa', 5.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(183, 291, 3, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(184, 291, 4, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(185, 291, 5, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(186, 291, 6, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(187, 291, 7, 'aaaaaaaaaaaaaaa', 5.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(188, 291, 8, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(189, 291, 9, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(190, 291, 10, 'aaaaaaaaaaaaaaa', 10.00, 'aaaaaaaaaaaaaaa', '150', 0.00, 1, '2025-12-03 10:48:32', '2025-12-03 10:48:32'),
(191, 295, 1, 'AAAAAAAAAA', 20.00, '11111111', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(192, 295, 2, 'BBBBBBBBBBB', 15.00, '22222222222', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(193, 295, 3, 'CCCCCCCC', 10.00, '3333333333333', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(194, 295, 4, 'DDDDDDDDD', 10.00, '44444', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(195, 295, 5, 'EEEEEEEEE', 10.00, '55555', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(196, 295, 6, 'FFFFFFFFFFF', 5.00, '6666666', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(197, 295, 7, 'GGGGGGGGGG', 5.00, '7777777777', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(198, 295, 8, 'HHHHHHHH', 5.00, '8888888888', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(199, 295, 9, 'IIIIIIIIIIIIIII', 5.00, '999999999999', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(200, 295, 10, 'JJJJJJJJJJJJJJJJJJJ', 15.00, '000000000000', '100', 0.00, 1, '2025-12-04 08:54:04', '2025-12-04 08:54:04'),
(201, 299, 1, 'dfg', 20.00, 'dfg', '10', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(202, 299, 2, 'sdfgsdfg', 5.00, 'sdffgsffgg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(203, 299, 3, 'sdfg', 20.00, 'sdffg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(204, 299, 4, 'sdffg', 5.00, 'sdfg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(205, 299, 5, 'sdfg', 0.00, 'dsfg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(206, 299, 6, 'sdfg', 5.00, 'sdffg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(207, 299, 7, 'sdfgsdfg', 10.00, 'dsfg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(208, 299, 8, 'sdfg', 10.00, 'sdfg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(209, 299, 9, 'sdffg', 10.00, 'sdffg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28'),
(210, 299, 10, 'sddffg', 15.00, 'dfg', '', 0.00, 1, '2025-12-09 06:09:28', '2025-12-09 06:09:28');

-- --------------------------------------------------------

--
-- Table structure for table `head_fixed_kra_points`
--

DROP TABLE IF EXISTS `head_fixed_kra_points`;
CREATE TABLE IF NOT EXISTS `head_fixed_kra_points` (
  `id` int NOT NULL AUTO_INCREMENT,
  `head_id` int NOT NULL,
  `kra_point_id` int NOT NULL COMMENT 'KRA Point number (1-10)',
  `kra_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Name of the KRA Point',
  `rating_weight` decimal(5,2) NOT NULL COMMENT 'Rating weight percentage (0-100) - Fixed weightage',
  `matrix` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Matrix (fixed value)',
  `target` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Target (fixed value)',
  `is_fixed` tinyint(1) DEFAULT '1' COMMENT '1 if fixed, 0 if not fixed',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_head_kra_point` (`head_id`,`kra_point_id`),
  KEY `idx_head_id` (`head_id`),
  KEY `idx_is_fixed` (`is_fixed`)
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores fixed KRA points and their rating weights for Heads';

--
-- Dumping data for table `head_fixed_kra_points`
--

INSERT INTO `head_fixed_kra_points` (`id`, `head_id`, `kra_point_id`, `kra_name`, `rating_weight`, `matrix`, `target`, `is_fixed`, `created_at`, `updated_at`) VALUES
(31, 290, 1, 'AAAAAAAAAAA', 20.00, 'aaaaaaaaaa', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(32, 290, 2, 'BBBBBBBBB', 10.00, 'bbbbbbbbb', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(33, 290, 3, 'CCCCCCCC', 10.00, 'ccccccccc', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(34, 290, 4, 'DDDDDDDDDD', 10.00, 'ddddddddddd', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(35, 290, 5, 'EEEEEEEEEE', 15.00, 'eeeeeeeeeee', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(36, 290, 6, 'FFFFFFFFF', 15.00, 'ffffffffff', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(37, 290, 7, 'GGGGGGGGGGGGGG', 5.00, 'gggggggggggggg', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(38, 290, 8, 'HHHHHHHH', 5.00, 'hhhhhhh', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(39, 290, 9, 'IIIIIIIIIIIIIII', 5.00, 'iiiiiiiiiii', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(40, 290, 10, 'JJJJJJJJJJJJJJJJJJJJJJJ', 5.00, 'jjjjjjjjjjjjjjj', '100', 1, '2025-11-25 05:06:07', '2025-11-25 05:06:07'),
(41, 292, 1, 'bbbbbbbbbbbb', 20.00, 'bbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(42, 292, 2, 'bbbbbbbbbbbb', 15.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(43, 292, 3, 'bbbbbbbbbbbb', 10.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(44, 292, 4, 'bbbbbbbbbbbb', 15.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(45, 292, 5, 'bbbbbbbbbbbb', 10.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(46, 292, 6, 'bbbbbbbbbbbb', 5.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(47, 292, 7, 'bbbbbbbbbbbb', 5.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(48, 292, 8, 'bbbbbbbbbbbb', 5.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(49, 292, 9, 'bbbbbbbbbbbb', 10.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(50, 292, 10, 'bbbbbbbbbbbb', 5.00, 'bbbbbbbbbbbb', '200', 1, '2025-12-03 10:52:32', '2025-12-03 10:52:32'),
(51, 296, 1, 'sdfgdfg', 20.00, 'dfgdfg', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(52, 296, 2, 'dsfgdsfg', 15.00, 'sdfgdfg', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(53, 296, 3, 'aaaaaaaaa', 15.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(54, 296, 4, 'aaaaaaaaa', 10.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(55, 296, 5, 'aaaaaaaaa', 15.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(56, 296, 6, 'aaaaaaaaa', 5.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(57, 296, 7, 'aaaaaaaaa', 5.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(58, 296, 8, 'aaaaaaaaa', 5.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(59, 296, 9, 'aaaaaaaaa', 5.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(60, 296, 10, 'aaaaaaaaa', 5.00, 'aaaaaaaaa', '150', 1, '2025-12-04 08:59:05', '2025-12-04 08:59:05'),
(61, 300, 1, 'aaaaaaa', 20.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(62, 300, 2, 'aaaaaaa', 15.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(63, 300, 3, 'aaaaaaa', 15.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(64, 300, 4, 'aaaaaaa', 10.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(65, 300, 5, 'aaaaaaa', 10.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(66, 300, 6, 'aaaaaaa', 5.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(67, 300, 7, 'aaaaaaa', 5.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(68, 300, 8, 'aaaaaaa', 5.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(69, 300, 9, 'aaaaaaa', 5.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31'),
(70, 300, 10, 'aaaaaaa', 10.00, 'aaaaaaa', '100', 1, '2025-12-11 11:31:31', '2025-12-11 11:31:31');

-- --------------------------------------------------------

--
-- Table structure for table `head_kra_self_ratings`
--

DROP TABLE IF EXISTS `head_kra_self_ratings`;
CREATE TABLE IF NOT EXISTS `head_kra_self_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `head_id` int NOT NULL,
  `kra_point_id` int NOT NULL COMMENT 'KRA Point number (1-10)',
  `self_rating` decimal(5,2) NOT NULL COMMENT 'Self-rating percentage (0-100)',
  `HOD_rating` decimal(5,2) DEFAULT NULL COMMENT 'Director rating percentage (0-100)',
  `rating_month` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Rating month in YYYY-MM format',
  `achieved` decimal(5,2) DEFAULT NULL COMMENT 'Achieved value/percentage',
  `timeline` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Timeline/target date',
  `file_upload` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files',
  `comments` text COLLATE utf8mb4_unicode_ci COMMENT 'Head comments for the KRA point',
  `hod_comments` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'Director comments for the KRA point',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_head_month` (`head_id`,`rating_month`),
  KEY `idx_head_kra_month` (`head_id`,`kra_point_id`,`rating_month`)
) ENGINE=InnoDB AUTO_INCREMENT=251 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly self-ratings for KRA points for Heads';

--
-- Dumping data for table `head_kra_self_ratings`
--

INSERT INTO `head_kra_self_ratings` (`id`, `head_id`, `kra_point_id`, `self_rating`, `HOD_rating`, `rating_month`, `achieved`, `timeline`, `file_upload`, `comments`, `hod_comments`, `created_at`) VALUES
(231, 296, 1, 20.00, 19.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'dfgdfgdsfg', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(232, 296, 2, 15.00, 14.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'sdfgdfg', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(233, 296, 3, 15.00, 14.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(234, 296, 4, 10.00, 9.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(235, 296, 5, 15.00, 14.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(236, 296, 6, 5.00, 4.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(237, 296, 7, 5.00, 4.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(238, 296, 8, 5.00, 4.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(239, 296, 9, 3.00, 4.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'aaaaaaaaa', '2025-12-04 08:59:05'),
(240, 296, 10, 3.00, 1.00, '2025-12', 130.00, 'monthly', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/kra_ratings\\/69314d59adcfe_1764838745_0.docx\"}]', 'aaaaaaaaa', 'asdfsafd', '2025-12-04 08:59:05'),
(241, 300, 1, 20.00, 19.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbb', '2025-12-11 11:31:31'),
(242, 300, 2, 15.00, 15.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(243, 300, 3, 15.00, 14.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(244, 300, 4, 10.00, 9.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(245, 300, 5, 10.00, 9.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(246, 300, 6, 1.00, 4.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(247, 300, 7, 5.00, 4.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(248, 300, 8, 5.00, 4.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(249, 300, 9, 2.00, 4.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31'),
(250, 300, 10, 7.00, 9.00, '2025-12', 90.00, 'monthly', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', 'aaaaaaa', 'bbbbbb', '2025-12-11 11:31:31');

-- --------------------------------------------------------

--
-- Table structure for table `head_overall_ratings`
--

DROP TABLE IF EXISTS `head_overall_ratings`;
CREATE TABLE IF NOT EXISTS `head_overall_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL COMMENT 'Head/User ID',
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Head/User Name',
  `self_percentage` decimal(5,2) NOT NULL COMMENT 'Self-rating percentage (0-100)',
  `star_rating` decimal(3,2) NOT NULL COMMENT 'Star rating (1-5)',
  `rating_date` date NOT NULL COMMENT 'Rating date',
  `rating_month` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Rating month in YYYY-MM format',
  `hod_rating` decimal(3,2) DEFAULT NULL COMMENT 'Director star rating (1-5)',
  `hod_percentage` decimal(5,2) DEFAULT NULL COMMENT 'Director rating percentage (0-100)',
  `rated_by` int DEFAULT NULL COMMENT 'ID of person who gave the rating',
  `rated_by_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Name of person who gave the rating',
  `file_upload` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files',
  `hod_file_upload` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files by Director',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_rating_month` (`rating_month`),
  KEY `idx_rating_date` (`rating_date`),
  KEY `idx_user_month` (`user_id`,`rating_month`)
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly overall ratings for Heads';

--
-- Dumping data for table `head_overall_ratings`
--

INSERT INTO `head_overall_ratings` (`id`, `user_id`, `user_name`, `self_percentage`, `star_rating`, `rating_date`, `rating_month`, `hod_rating`, `hod_percentage`, `rated_by`, `rated_by_name`, `file_upload`, `hod_file_upload`, `created_at`, `updated_at`) VALUES
(28, 300, 'Rahul', 90.00, 4.50, '2025-12-11', '2025', 4.55, 91.00, 299, 'kiran', '[{\"file_name\":\"DBMS Assignment.docx\",\"file_path\":\"uploads\\/kra_ratings\\/693aab93c6f91_1765452691_0.docx\"}]', NULL, '2025-12-11 11:31:31', '2025-12-11 11:32:15');

-- --------------------------------------------------------

--
-- Table structure for table `hod_kra_self_ratings`
--

DROP TABLE IF EXISTS `hod_kra_self_ratings`;
CREATE TABLE IF NOT EXISTS `hod_kra_self_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `hod_id` int NOT NULL,
  `kra_point_id` int NOT NULL,
  `self_rating` decimal(5,2) NOT NULL,
  `achieved` decimal(5,2) DEFAULT NULL COMMENT 'Achieved value/percentage',
  `timeline` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Timeline/target date',
  `director_rating` decimal(5,2) DEFAULT NULL COMMENT 'Director rating percentage (0-100)',
  `file_upload` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files',
  `comments` text COLLATE utf8mb4_unicode_ci COMMENT 'HOD comments',
  `director_comments` text COLLATE utf8mb4_unicode_ci COMMENT 'Director comments',
  `rating_month` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Format: YYYY-MM',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hod_month` (`hod_id`,`rating_month`),
  KEY `idx_kra_point` (`kra_point_id`)
) ENGINE=InnoDB AUTO_INCREMENT=434 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly self-ratings for HOD KRA points';

-- --------------------------------------------------------

--
-- Table structure for table `hod_overall_ratings`
--

DROP TABLE IF EXISTS `hod_overall_ratings`;
CREATE TABLE IF NOT EXISTS `hod_overall_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL COMMENT 'HOD/User ID',
  `user_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'HOD/User Name',
  `self_percentage` decimal(5,2) NOT NULL COMMENT 'Self-rating percentage (0-100)',
  `star_rating` decimal(3,2) NOT NULL COMMENT 'Star rating (1-5)',
  `rating_date` date NOT NULL COMMENT 'Rating date',
  `rating_month` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Rating month in YYYY-MM format',
  `Director_rating` decimal(3,2) DEFAULT NULL COMMENT 'Director star rating (1-5)',
  `Director_percentage` decimal(5,2) DEFAULT NULL COMMENT 'Director rating percentage (0-100)',
  `rated_by` int DEFAULT NULL COMMENT 'ID of person who gave the rating',
  `rated_by_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Name of person who gave the rating',
  `file_upload` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files',
  `director_file_upload` text COLLATE utf8mb4_unicode_ci COMMENT 'JSON array of uploaded files by Director',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_rating_month` (`rating_month`),
  KEY `idx_rating_date` (`rating_date`),
  KEY `idx_user_month` (`user_id`,`rating_month`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores monthly overall ratings for HODs';

-- --------------------------------------------------------

--
-- Table structure for table `hod_ratings`
--

DROP TABLE IF EXISTS `hod_ratings`;
CREATE TABLE IF NOT EXISTS `hod_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(20) NOT NULL,
  `employee_name` varchar(100) NOT NULL,
  `self_rating_id` int DEFAULT NULL,
  `total_percentage` decimal(5,2) NOT NULL,
  `star_rating` decimal(3,1) NOT NULL,
  `rating_date` date NOT NULL,
  `rated_by` varchar(20) NOT NULL,
  `rated_by_name` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=75 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `hod_rating_details`
--

DROP TABLE IF EXISTS `hod_rating_details`;
CREATE TABLE IF NOT EXISTS `hod_rating_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rating_id` int NOT NULL,
  `task_name` varchar(255) DEFAULT NULL,
  `director_percentage` int DEFAULT '0',
  `director_comment` text,
  `hod_self_percentage` int DEFAULT '0',
  `comment` text,
  PRIMARY KEY (`id`),
  KEY `rating_id` (`rating_id`)
) ENGINE=MyISAM AUTO_INCREMENT=1297 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `hod_rating_details`
--

INSERT INTO `hod_rating_details` (`id`, `rating_id`, `task_name`, `director_percentage`, `director_comment`, `hod_self_percentage`, `comment`) VALUES
(1287, 455, 'aaaaaaaaaaaaa', 10, '1111111111', 10, 'aaaaaaaaaaaaa'),
(1288, 455, 'bbbb', 10, '2222222', 10, 'bbbbbbbb'),
(1289, 455, 'ccccc', 10, '333333', 10, 'cccccccc'),
(1290, 455, 'ddddddd', 10, '44444444', 10, 'dddd'),
(1291, 455, 'eeeee', 10, '555555', 6, 'eeeee'),
(1292, 455, 'ffff', 10, '666666', 8, 'fffffff'),
(1293, 455, 'ggggg', 10, '77777', 8, 'ggggg'),
(1294, 455, 'hhhhhh', 10, '88888', 8, 'hhhhhh'),
(1295, 455, 'iiiiiiiii', 8, '9999999', 10, 'iiiiiii'),
(1296, 455, 'jjjjjjj', 7, '100000000', 8, 'jjjjjjjjjjj');

-- --------------------------------------------------------

--
-- Table structure for table `hod_self_rating_attachments`
--

DROP TABLE IF EXISTS `hod_self_rating_attachments`;
CREATE TABLE IF NOT EXISTS `hod_self_rating_attachments` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rating_id` int NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rating_id` (`rating_id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `hod_self_rating_attachments`
--

INSERT INTO `hod_self_rating_attachments` (`id`, `rating_id`, `file_name`, `file_path`, `uploaded_at`) VALUES
(2, 448, 'Assignment_DCA6109_Set 1& 2_Oct2025.docx', 'uploads/hod_self_kra/rating_448_Assignment_DCA6109_Set_1__2_Oct2025_1764753699.docx', '2025-12-03 09:21:39'),
(3, 449, 'sub_department_tasks.xlsx', 'uploads/hod_self_kra/rating_449_sub_department_tasks_1765191519.xlsx', '2025-12-08 10:58:39'),
(4, 450, 'sub_department_tasks.xlsx', 'uploads/hod_self_kra/rating_450_sub_department_tasks_1765261478.xlsx', '2025-12-09 06:24:38'),
(5, 451, 'Assignment_DCA6109_Set 1& 2_Oct2025.docx', 'uploads/hod_self_kra/rating_451_Assignment_DCA6109_Set_1__2_Oct2025_1765261646.docx', '2025-12-09 06:27:26'),
(6, 449, 'Data Visualization.docx', 'uploads/hod_self_kra/rating_449_Data_Visualization_1765264913.docx', '2025-12-09 07:21:53'),
(7, 449, 'DBMS Assignment.docx', 'uploads/hod_self_kra/rating_449_DBMS_Assignment_1765268490.docx', '2025-12-09 08:21:30'),
(8, 449, 'Assignment_DCA6109_Set 1& 2_Oct2025.docx', 'uploads/hod_self_kra/rating_449_Assignment_DCA6109_Set_1__2_Oct2025_1765268984.docx', '2025-12-09 08:29:44'),
(9, 453, 'Assignment_DCA6109_Set 1& 2_Oct2025.docx', 'uploads/hod_self_kra/rating_453_Assignment_DCA6109_Set_1__2_Oct2025_1765275122.docx', '2025-12-09 10:12:02'),
(10, 454, 'sub_department_tasks.xlsx', 'uploads/hod_self_kra/rating_454_sub_department_tasks_1765275973.xlsx', '2025-12-09 10:26:13'),
(11, 455, 'sub_department_tasks.xlsx', 'uploads/hod_self_kra/rating_455_sub_department_tasks_1765348037.xlsx', '2025-12-10 06:27:17');

-- --------------------------------------------------------

--
-- Table structure for table `kra_employees`
--

DROP TABLE IF EXISTS `kra_employees`;
CREATE TABLE IF NOT EXISTS `kra_employees` (
  `id` int NOT NULL AUTO_INCREMENT,
  `emp_code` varchar(20) NOT NULL,
  `emp_name` varchar(100) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `emp_code` (`emp_code`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kra_ratings`
--

DROP TABLE IF EXISTS `kra_ratings`;
CREATE TABLE IF NOT EXISTS `kra_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `emp_code` varchar(20) NOT NULL,
  `month_period` varchar(20) NOT NULL,
  `self_rating` decimal(3,1) DEFAULT NULL,
  `hod_rating` decimal(3,1) DEFAULT NULL,
  `hr_rating` decimal(3,1) DEFAULT NULL,
  `final_rating` decimal(3,1) DEFAULT NULL,
  `average_percentage` decimal(5,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `emp_code` (`emp_code`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kra_rating_details`
--

DROP TABLE IF EXISTS `kra_rating_details`;
CREATE TABLE IF NOT EXISTS `kra_rating_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rating_id` int NOT NULL,
  `question` varchar(255) NOT NULL,
  `percentage` int NOT NULL,
  `comment` text,
  PRIMARY KEY (`id`),
  KEY `rating_id` (`rating_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kra_users`
--

DROP TABLE IF EXISTS `kra_users`;
CREATE TABLE IF NOT EXISTS `kra_users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `name` varchar(100) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `role` enum('Employee','HOD','Admin') NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notices`
--

DROP TABLE IF EXISTS `notices`;
CREATE TABLE IF NOT EXISTS `notices` (
  `id` int NOT NULL AUTO_INCREMENT,
  `notice_title` varchar(255) NOT NULL,
  `notice_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `notices`
--

INSERT INTO `notices` (`id`, `notice_title`, `notice_date`) VALUES
(6, 'Office will remain closed on 15th August', '2025-08-21 10:48:35'),
(5, 'hello', '2025-08-21 10:48:31'),
(8, 'hiiii', '2025-08-22 06:52:22');

-- --------------------------------------------------------

--
-- Table structure for table `notice_board`
--

DROP TABLE IF EXISTS `notice_board`;
CREATE TABLE IF NOT EXISTS `notice_board` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) DEFAULT NULL,
  `description` text,
  `department` varchar(100) DEFAULT NULL,
  `priority` varchar(20) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `notice_board`
--

INSERT INTO `notice_board` (`id`, `title`, `description`, `department`, `priority`, `start_date`, `expiry_date`, `status`) VALUES
(6, 'HAPPY HOLI FROM SRJ STRIPS GROUP', 'HAPPY HOLI', 'All Departments', 'info', '2026-12-05', '2025-10-24', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `performance_targets`
--

DROP TABLE IF EXISTS `performance_targets`;
CREATE TABLE IF NOT EXISTS `performance_targets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `hod_employee` varchar(255) NOT NULL,
  `monthly_target` decimal(10,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `achieved` decimal(10,2) DEFAULT '0.00',
  `weightage` decimal(5,2) DEFAULT '0.00',
  `comments` text,
  `file_upload` text,
  `comment` text,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ratings`
--

DROP TABLE IF EXISTS `ratings`;
CREATE TABLE IF NOT EXISTS `ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(20) NOT NULL,
  `employee_name` varchar(100) NOT NULL,
  `total_percentage` decimal(5,2) NOT NULL,
  `star_rating` decimal(3,1) NOT NULL,
  `rating_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `rated_by` varchar(20) DEFAULT NULL,
  `rated_by_name` varchar(100) DEFAULT NULL,
  `hr_percentage` decimal(5,2) DEFAULT '0.00',
  `hr_star_rating` decimal(3,1) DEFAULT '0.0',
  `self_percentage` decimal(5,2) DEFAULT '0.00',
  `self_star_rating` decimal(3,1) DEFAULT '0.0',
  `file_upload` varchar(255) DEFAULT NULL,
  `director_file_upload` varchar(255) DEFAULT NULL,
  `hod_file_upload` text,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=456 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `ratings`
--

INSERT INTO `ratings` (`id`, `employee_id`, `employee_name`, `total_percentage`, `star_rating`, `rating_date`, `created_at`, `rated_by`, `rated_by_name`, `hr_percentage`, `hr_star_rating`, `self_percentage`, `self_star_rating`, `file_upload`, `director_file_upload`, `hod_file_upload`) VALUES
(455, '299', 'kiran ingle', 95.00, 4.8, '2025-12-10', '2025-12-10 06:27:17', 'HR', 'HR', 95.00, 4.8, 88.00, 4.4, '[{\"file_name\":\"sub_department_tasks.xlsx\",\"file_path\":\"uploads\\/hod_self_kra\\/rating_455_sub_department_tasks_1765348037.xlsx\"}]', '[{\"file_name\":\"Assignment_DCA6109_Set 1& 2_Oct2025.docx\",\"file_path\":\"uploads\\/hr_rating\\/rating_455_Assignment_DCA6109_Set_1__2_Oct2025_1765348398.docx\"}]', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `rating_details`
--

DROP TABLE IF EXISTS `rating_details`;
CREATE TABLE IF NOT EXISTS `rating_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rating_id` int NOT NULL,
  `question` varchar(255) NOT NULL,
  `percentage` int NOT NULL,
  `comment` text,
  PRIMARY KEY (`id`),
  KEY `rating_id` (`rating_id`)
) ENGINE=MyISAM AUTO_INCREMENT=4333 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `rating_details`
--

INSERT INTO `rating_details` (`id`, `rating_id`, `question`, `percentage`, `comment`) VALUES
(4332, 455, '', 8, '100000000'),
(4331, 455, '', 8, '9999999'),
(4330, 455, '', 10, '88888'),
(4329, 455, '', 10, '77777'),
(4328, 455, '', 10, '666666'),
(4327, 455, '', 10, '555555'),
(4326, 455, '', 10, '44444444'),
(4325, 455, '', 10, '333333'),
(4324, 455, '', 10, '2222222'),
(4323, 455, '', 10, '1111111111'),
(4322, 455, '', 8, 'jjjjjjjjjjj'),
(4321, 455, '', 10, 'iiiiiii'),
(4320, 455, '', 8, 'hhhhhh'),
(4319, 455, '', 8, 'ggggg'),
(4318, 455, '', 8, 'fffffff'),
(4317, 455, '', 6, 'eeeee'),
(4316, 455, '', 10, 'dddd'),
(4315, 455, '', 10, 'cccccccc'),
(4314, 455, '', 10, 'bbbbbbbb'),
(4313, 455, '', 10, 'aaaaaaaaaaaaa'),
(4312, 454, '', 10, 'asdasdsd'),
(4311, 454, '', 9, ''),
(4310, 454, '', 10, ''),
(4309, 454, '', 10, 'ddddddd'),
(4308, 454, '', 10, 'cccccc'),
(4307, 454, '', 10, 'bbbbbbbbb'),
(4306, 454, '', 8, 'ffffff'),
(4305, 454, '', 8, 'eeeee'),
(4304, 454, '', 10, 'ddddd'),
(4303, 454, '', 10, 'cccccc'),
(4302, 454, '', 10, 'bbbbbbbbb'),
(4301, 454, '', 10, 'aaaaaaa'),
(4300, 452, '', 6, 'aaaaa'),
(4299, 453, '', 10, ''),
(4298, 453, '', 10, ''),
(4297, 453, '', 10, ''),
(4256, 451, '', 8, 'jkjj'),
(4255, 451, '', 9, 'sdfgsfg'),
(4254, 450, '', 10, ''),
(4253, 450, '', 5, ''),
(4252, 450, '', 10, 'dfdf'),
(4251, 450, '', 8, 'asddf'),
(4250, 450, '', 10, 'asdfasdf'),
(4249, 450, '', 10, 'sadfsdf'),
(4296, 453, '', 9, 'bbbbbb'),
(4295, 453, '', 10, 'aaaaaaa'),
(4294, 453, '', 10, 'aaaaaaaaaa'),
(4293, 453, '', 10, 'dsfgdfg'),
(4292, 453, '', 7, 'sdfgdfg'),
(4291, 453, '', 10, 'dsfgdfg'),
(4290, 453, '', 7, 'sdfgdsfg'),
(4289, 453, '', 10, 'sdfgsdfg'),
(4288, 453, '', 9, 'sdfgdfg'),
(4287, 452, '', 10, ''),
(4286, 449, '', 10, '100000000'),
(4285, 449, '', 10, '99999999'),
(4284, 449, '', 10, '88888'),
(4283, 449, '', 10, '7777777'),
(4282, 449, '', 10, ''),
(4281, 449, '', 10, ''),
(4280, 449, '', 10, ''),
(4279, 449, '', 7, '333333333333'),
(4278, 449, '', 8, '2222222'),
(4277, 449, '', 9, '111111'),
(4228, 448, '', 10, 'FFFFFFFF'),
(4227, 448, '', 9, ''),
(4226, 448, '', 8, 'GGGGGGGGG'),
(4225, 448, '', 7, ''),
(4224, 448, '', 6, 'VVVVV'),
(4223, 448, '', 5, ''),
(4222, 448, '', 4, ''),
(4221, 448, '', 3, 'CCCCCCCCCCCC'),
(4220, 448, '', 2, 'BBBBBBBBBBBB'),
(4219, 448, '', 1, 'AAAAAAAAAAAAA');

-- --------------------------------------------------------

--
-- Table structure for table `rating_employees`
--

DROP TABLE IF EXISTS `rating_employees`;
CREATE TABLE IF NOT EXISTS `rating_employees` (
  `id` int NOT NULL AUTO_INCREMENT,
  `employee_id` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `position` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_id` (`employee_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `self_ratings`
--

DROP TABLE IF EXISTS `self_ratings`;
CREATE TABLE IF NOT EXISTS `self_ratings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `user_name` varchar(255) NOT NULL,
  `total_percentage` decimal(5,2) NOT NULL,
  `star_rating` decimal(3,2) NOT NULL,
  `rating_date` date NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `hod_rating` decimal(3,1) DEFAULT NULL,
  `hod_percentage` decimal(5,2) DEFAULT NULL,
  `hod_rated_by` varchar(20) DEFAULT NULL,
  `hod_rated_by_name` varchar(100) DEFAULT NULL,
  `hod_rating_date` timestamp NULL DEFAULT NULL,
  `file_upload` text,
  `hod_file_upload` text,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=120 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `self_ratings`
--

INSERT INTO `self_ratings` (`id`, `user_id`, `user_name`, `total_percentage`, `star_rating`, `rating_date`, `created_at`, `updated_at`, `hod_rating`, `hod_percentage`, `hod_rated_by`, `hod_rated_by_name`, `hod_rating_date`, `file_upload`, `hod_file_upload`) VALUES
(114, 301, 'Suresh', 88.00, 4.40, '2025-12-11', '2025-12-11 10:48:03', '2025-12-11 11:33:15', 3.8, 76.00, '299', 'kiran', '2025-12-11 11:33:15', NULL, NULL),
(119, 303, 'hansraj', 47.00, 2.35, '2025-12-12', '2025-12-12 09:13:56', '2025-12-12 09:14:37', 2.1, 41.00, '299', 'kiran', '2025-12-12 09:14:37', '[{\"file_name\":\"Data Visualization.docx\",\"file_path\":\"uploads\\/self_rating\\/self_rating_119_Data_Visualization_1765530836.docx\"}]', NULL),
(113, 300, 'Rahul', 92.00, 4.60, '2025-12-09', '2025-12-09 06:52:07', '2025-12-09 06:52:41', 5.0, 99.00, '299', 'kiran', '2025-12-09 06:52:41', '[{\"file_name\":\"sub_department_tasks.xlsx\",\"file_path\":\"uploads\\/self_rating\\/self_rating_113_sub_department_tasks_1765263127.xlsx\"}]', '[{\"file_name\":\"Relational Database Management\\u00a0System.docx\",\"file_path\":\"uploads\\/hod_rating\\/hod_rating_113_Relational_Database_Management__System_1765263161.docx\"}]'),
(118, 302, 'sonu', 96.00, 4.80, '2025-12-12', '2025-12-12 08:36:27', '2025-12-12 08:51:05', 4.9, 97.00, '299', 'kiran', '2025-12-12 08:51:05', '[{\"file_name\":\"programming & problem-solving using\\u00a0C.docx\",\"file_path\":\"uploads\\/self_rating\\/self_rating_118_programming___problem-solving_using__C_1765528587.docx\"}]', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `self_rating_details`
--

DROP TABLE IF EXISTS `self_rating_details`;
CREATE TABLE IF NOT EXISTS `self_rating_details` (
  `id` int NOT NULL AUTO_INCREMENT,
  `rating_id` int NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `hod_percentage` int DEFAULT NULL,
  `head_self_percentage` int DEFAULT '0',
  `comment` text,
  `hod_comment` text,
  `tasks_name` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `rating_id` (`rating_id`)
) ENGINE=MyISAM AUTO_INCREMENT=1311 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `self_rating_details`
--

INSERT INTO `self_rating_details` (`id`, `rating_id`, `created_at`, `hod_percentage`, `head_self_percentage`, `comment`, `hod_comment`, `tasks_name`) VALUES
(1300, 118, '2025-12-12 08:36:27', 7, 6, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1299, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1298, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1297, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', '', ''),
(1296, 118, '2025-12-12 08:36:27', 10, 10, '', '', ''),
(1295, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1294, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1293, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1291, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1292, 118, '2025-12-12 08:36:27', 10, 10, 'vvvvvvvv', 'vvvvvvvv', 'vvvvvvvv'),
(1260, 114, '2025-12-11 10:48:03', 7, 6, 'aaaaaaa', 'dsdasd', 'aaaaaaa'),
(1259, 114, '2025-12-11 10:48:03', 8, 6, 'aaaaaaa', '', 'aaaaaaa'),
(1253, 114, '2025-12-11 10:48:03', 7, 10, '', '', 'aaaaaaa'),
(1254, 114, '2025-12-11 10:48:03', 6, 10, 'aaaaaaa', '', 'aaaaaaa'),
(1255, 114, '2025-12-11 10:48:03', 4, 10, 'aaaaaaa', '', 'aaaaaaa'),
(1256, 114, '2025-12-11 10:48:03', 8, 10, 'aaaaaaa', '', 'aaaaaaa'),
(1257, 114, '2025-12-11 10:48:03', 9, 8, 'aaaaaaa', '', 'aaaaaaa'),
(1258, 114, '2025-12-11 10:48:03', 10, 8, 'aaaaaaa', '', 'aaaaaaa'),
(1252, 114, '2025-12-11 10:48:03', 8, 10, '', '', 'aaaaaaa'),
(1251, 114, '2025-12-11 10:48:03', 9, 10, 'aaaaaaa', 'bbbbb', 'aaaaaaa'),
(1250, 113, '2025-12-09 06:52:07', 10, 7, '', '', ''),
(1249, 113, '2025-12-09 06:52:07', 10, 10, '', '', ''),
(1248, 113, '2025-12-09 06:52:07', 10, 10, '', '', ''),
(1247, 113, '2025-12-09 06:52:07', 10, 10, '', '', ''),
(1246, 113, '2025-12-09 06:52:07', 10, 10, '', '', ''),
(1245, 113, '2025-12-09 06:52:07', 10, 7, 'dfasdf', '', 'asdfsadf'),
(1244, 113, '2025-12-09 06:52:07', 10, 10, 'asdfasdf', '', 'asdfsadf'),
(1241, 113, '2025-12-09 06:52:07', 9, 8, 'asdfassdf', 'fgdfgdfg', 'sdfsdf'),
(1242, 113, '2025-12-09 06:52:07', 10, 10, 'asdfsadf', '', 'asddfsadf'),
(1243, 113, '2025-12-09 06:52:07', 10, 10, 'asdfasdf', '', 'asdfasdf'),
(1307, 119, '2025-12-12 09:13:56', 5, 2, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1306, 119, '2025-12-12 09:13:56', 10, 2, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1304, 119, '2025-12-12 09:13:56', 5, 3, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1301, 119, '2025-12-12 09:13:56', 2, 10, 'wwwwwwwwww', 'wwwwwwwwww', 'fgdfsgdfg'),
(1305, 119, '2025-12-12 09:13:56', 2, 4, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1303, 119, '2025-12-12 09:13:56', 2, 10, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1302, 119, '2025-12-12 09:13:56', 4, 10, '', '', 'wwwwwwwwww'),
(1308, 119, '2025-12-12 09:13:56', 5, 4, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1309, 119, '2025-12-12 09:13:56', 1, 1, 'wwwwwwwwww', 'wwwwwwwwww', 'wwwwwwwwww'),
(1310, 119, '2025-12-12 09:13:56', 5, 1, '', '', '');

-- --------------------------------------------------------

--
-- Table structure for table `tasks`
--

DROP TABLE IF EXISTS `tasks`;
CREATE TABLE IF NOT EXISTS `tasks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `description` text,
  `status` enum('Pending','In Progress','Completed','Cancel','Not Important','Required team for make in House') NOT NULL DEFAULT 'Pending',
  `priority` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `department` varchar(50) DEFAULT NULL,
  `assigned_to` int DEFAULT NULL,
  `assigned_by` int DEFAULT NULL,
  `assigned_by_name` varchar(255) DEFAULT NULL,
  `department_id` int DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `from_date` date DEFAULT NULL,
  `in_progress_date` date DEFAULT NULL,
  `attachments` text,
  `Reasons` text,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `reminder_sent_8days` tinyint(1) DEFAULT '0' COMMENT 'Reminder sent 8 days before deadline',
  `reminder_sent_3days` tinyint(1) DEFAULT '0' COMMENT 'Reminder sent 3 days before deadline',
  `reminder_sent_1day` tinyint(1) DEFAULT '0' COMMENT 'Reminder sent 1 day before deadline',
  `reminder_sent_50percent` tinyint(1) DEFAULT '0' COMMENT 'Reminder sent at 50% of time remaining',
  `reminder_sent_25percent` tinyint(1) DEFAULT '0' COMMENT 'Reminder sent at 25% of time remaining',
  PRIMARY KEY (`id`),
  KEY `idx_tasks_assigned_to` (`assigned_to`),
  KEY `idx_tasks_assigned_by` (`assigned_by`),
  KEY `idx_tasks_department_id` (`department_id`)
) ENGINE=InnoDB AUTO_INCREMENT=764 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `tasks`
--

INSERT INTO `tasks` (`id`, `title`, `description`, `status`, `priority`, `department`, `assigned_to`, `assigned_by`, `assigned_by_name`, `department_id`, `due_date`, `completed_date`, `created_at`, `from_date`, `in_progress_date`, `attachments`, `Reasons`, `updated_at`, `reminder_sent_8days`, `reminder_sent_3days`, `reminder_sent_1day`, `reminder_sent_50percent`, `reminder_sent_25percent`) VALUES
(762, 'Data Entry', 'Data Entry', 'In Progress', 'medium', 'HSM', 299, 298, 'Vineet peety', NULL, '2025-12-09', NULL, '2025-12-08 10:45:59', '2025-12-08', '2025-12-08', '', NULL, '2025-12-08 11:37:46', 0, 0, 1, 0, 0),
(763, 'test', 'test', 'In Progress', 'medium', 'HSM-Electrical', 300, 299, NULL, 23, '2025-12-16', NULL, '2025-12-10 10:48:35', '2025-12-10', '2025-12-10', '', NULL, '2025-12-10 10:48:35', 0, 0, 0, 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `task_reasons`
--

DROP TABLE IF EXISTS `task_reasons`;
CREATE TABLE IF NOT EXISTS `task_reasons` (
  `id` int NOT NULL AUTO_INCREMENT,
  `task_id` int NOT NULL,
  `reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `added_by` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `added_by_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_task_id` (`task_id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `designation` varchar(100) NOT NULL,
  `role` varchar(50) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `contact_number` varchar(15) DEFAULT NULL,
  `employee_id` varchar(50) DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `doj` date DEFAULT NULL,
  `dol` date DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `department_id` int DEFAULT NULL,
  `aadhaar_no` varchar(12) NOT NULL,
  `aadhaar` varchar(12) DEFAULT NULL,
  `telegram_chat_id` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `aadhaar` (`aadhaar`),
  KEY `fk_users_department_id` (`department_id`)
) ENGINE=InnoDB AUTO_INCREMENT=305 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `designation`, `role`, `username`, `email`, `contact_number`, `employee_id`, `dob`, `doj`, `dol`, `password`, `department_id`, `aadhaar_no`, `aadhaar`, `telegram_chat_id`) VALUES
(298, 'Vineet peety', 'Director', 'Director', 'Vineet', 'Vineet@gmail.com', '9307916195', '1112255', NULL, '2025-12-08', NULL, '$2y$10$V0Eg.hhZlUYTUW0Ixgi57usOV.ffLau7NGBeT.CVRA/VTqst0lHRu', NULL, '1112255', NULL, NULL),
(299, 'kiran ingle', 'HOD', 'HOD', 'kiran', 'kiran@gmail.com', NULL, NULL, NULL, NULL, NULL, '$2y$10$rMBMg2Z/w4qiuLmXOycu6ehPLMmUE5D8p.sm5CoxnOgSQ1EjSlB1u', 23, '234232344778', NULL, '6542142411'),
(300, 'Rahul sharma', 'Employee', 'HSM-Electrical', 'Rahul', 'Rahul@gmail.com', NULL, NULL, NULL, NULL, NULL, '$2y$10$F.coCGA21Ny3ZQmr4Eiet.9KRQv8MaHenH9Yy1eZDcGVYXXgRkc5u', 23, '234232344662', NULL, '65421424777'),
(301, 'Suresh sharma', 'Employee', 'HSM-Electrical', 'Suresh', 'Suresh@gmail.com', NULL, NULL, NULL, NULL, NULL, '$2y$10$mlR6aXLOVP/hyuKXpmU/BOyREt38j6Uq9HUQ.cKlFCY0IT34MoXOy', 23, '213123223123', NULL, '6542103406'),
(302, 'sonu sharma', 'employee', 'HSM-Mechanical', 'sonu', 'sonu@gmail.com', NULL, NULL, NULL, NULL, NULL, '$2y$10$KXSK5PSotgcTlYXchrwKn.PD7qRRfSF2l6t9jxTSt.CwR2mm.P/Sy', 23, '121212145487', NULL, NULL),
(303, 'hansraj choudhary', 'Employee', 'HSM-Mechanical', 'hansraj', 'hansraj@gmail.com', NULL, NULL, NULL, NULL, NULL, '$2y$10$UyW3ZgpZYhfuT4s6HTNkaeFbIVUXYi/o0lHcmxtF5mP4b1qJmirlK', 23, '165445454545', NULL, NULL),
(304, 'Pankaj', 'Administrator', 'Admin', 'Pankaj', NULL, NULL, NULL, NULL, NULL, NULL, '$2y$10$FZ6UlrGhFUQr.IMN6nSacOZNdDmn3p07C37VEPyvBOvPd2E82qIvO', NULL, '', NULL, NULL);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `tasks`
--
ALTER TABLE `tasks`
  ADD CONSTRAINT `fk_tasks_department_id` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `task_reasons`
--
ALTER TABLE `task_reasons`
  ADD CONSTRAINT `fk_task_reasons_task_id` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_department_id` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
