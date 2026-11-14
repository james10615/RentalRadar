-- phpMyAdmin SQL Dump
-- version 5.0.4
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 10, 2026 at 09:58 PM
-- Server version: 10.4.16-MariaDB
-- PHP Version: 7.4.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `rentalradar`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_log`
--

CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL,
  `user_id` varchar(8) DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `details` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `activity_log`
--

INSERT INTO `activity_log` (`id`, `user_id`, `action`, `details`, `ip`, `created_at`) VALUES
(1, '30432368', 'login', 'Signed in', '::1', '2026-11-10 17:01:18'),
(2, '30432368', 'tenant_registered', '30432369 Milton Atieno', '::1', '2026-11-10 17:41:33'),
(3, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 17:56:09'),
(4, '30432369', 'login', 'Signed in', '::1', '2026-11-10 17:56:19'),
(5, '30432369', 'logout', 'Signed out', '::1', '2026-11-10 17:57:06'),
(6, '30432368', 'login', 'Signed in', '::1', '2026-11-10 17:57:34'),
(7, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 18:55:31'),
(8, '30432369', 'login', 'Signed in', '::1', '2026-11-10 18:55:34'),
(9, '30432369', 'logout', 'Signed out', '::1', '2026-11-10 18:55:44'),
(10, '30432368', 'login', 'Signed in', '::1', '2026-11-10 18:55:55'),
(11, '30432368', 'property_added', 'Pesa Mingi - unit 1', '::1', '2026-11-10 18:57:45'),
(12, '30432368', 'property_updated', 'Updated property ID: 1', '::1', '2026-11-10 18:58:44'),
(13, '30432368', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-10 19:00:04'),
(14, '30432368', 'tenant_registered', '30432370 Clare Mars', '::1', '2026-11-10 19:10:25'),
(15, '30432368', 'tenant_registered', '30432371 Bruce Nyatigo', '::1', '2026-11-10 19:11:00'),
(16, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 19:11:19'),
(17, '30432369', 'login', 'Signed in', '::1', '2026-11-10 19:11:28'),
(18, '30432369', 'logout', 'Signed out', '::1', '2026-11-10 19:13:06'),
(19, '30432368', 'login', 'Signed in', '::1', '2026-11-10 19:13:18'),
(20, '30432368', 'property_added', 'Pesa Mingi - unit 2', '::1', '2026-11-10 19:15:04'),
(21, '30432368', 'property_added', 'Pesa Mingi - unit 3', '::1', '2026-11-10 19:16:23'),
(22, '30432368', 'tenancy_started', 'Property 2, tenant 30432370', '::1', '2026-11-10 19:21:59'),
(23, '30432368', 'deposit_paid', 'Deposit #2 updated. Paid: 4000. Status: Partial', '::1', '2026-11-10 19:33:08'),
(24, '30432368', 'deposit_paid', 'Deposit #2 updated. Paid: 10000. Status: Paid', '::1', '2026-11-10 19:36:29'),
(25, '30432368', 'expense_added', 'Repairs & Maintenance - Kshs 5,000.00', '::1', '2026-11-10 19:40:02'),
(26, '30432368', 'expense_deleted', 'Expense #1 removed', '::1', '2026-11-10 19:42:35'),
(27, '30432368', 'expense_added', 'Repairs & Maintenance - Kshs 5,000.00', '::1', '2026-11-10 19:43:18'),
(28, '30432368', 'expense_deleted', 'Expense #2 removed', '::1', '2026-11-10 19:56:01'),
(29, '30432368', 'expense_added', 'Repairs & Maintenance - Kshs 5,000.00', '::1', '2026-11-10 19:56:22'),
(30, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 20:00:29'),
(31, '30432370', 'login', 'Signed in', '::1', '2026-11-10 20:00:33'),
(32, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 7,000.00', '::1', '2026-11-10 20:01:24'),
(33, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: PAINTING', '::1', '2026-11-10 20:04:59'),
(34, '30432370', 'logout', 'Signed out', '::1', '2026-11-10 20:05:25'),
(35, '30432368', 'login', 'Signed in', '::1', '2026-11-10 20:05:32'),
(36, '30432368', 'maintenance_updated', 'Request #1 updated to In Progress', '::1', '2026-11-10 20:13:19'),
(37, '30432368', 'payment_declined', 'Receipt #3 declined. Reason: not seen', '::1', '2026-11-10 20:22:11'),
(38, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 20:22:22'),
(39, '30432369', 'login', 'Signed in', '::1', '2026-11-10 20:22:26'),
(40, '30432369', 'logout', 'Signed out', '::1', '2026-11-10 20:22:29'),
(41, '30432370', 'login', 'Signed in', '::1', '2026-11-10 20:22:33'),
(42, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 7,000.00', '::1', '2026-11-10 20:22:54'),
(43, '30432370', 'logout', 'Signed out', '::1', '2026-11-10 20:23:20'),
(44, '30432368', 'login', 'Signed in', '::1', '2026-11-10 20:23:26'),
(45, '30432368', 'payment_approved', 'Receipt #4 approved by admin 30432368', '::1', '2026-11-10 20:38:41'),
(46, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 20:45:43'),
(47, '30432370', 'login', 'Signed in', '::1', '2026-11-10 20:45:56'),
(48, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 5,000.00', '::1', '2026-11-10 20:46:35'),
(49, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 2,000.00', '::1', '2026-11-10 20:46:53'),
(50, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-10 20:47:29'),
(51, '30432370', 'logout', 'Signed out', '::1', '2026-11-10 20:48:06'),
(52, '30432368', 'login', 'Signed in', '::1', '2026-11-10 20:48:14'),
(53, '30432368', 'payment_approved', 'Receipt #5 approved by admin 30432368', '::1', '2026-11-10 20:48:56'),
(54, '30432368', 'payment_approved', 'Receipt #6 approved by admin 30432368', '::1', '2026-11-10 20:49:47'),
(55, '30432368', 'payment_approved', 'Receipt #7 approved by admin 30432368', '::1', '2026-11-10 20:54:52'),
(56, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 20:55:32'),
(57, '30432370', 'login', 'Signed in', '::1', '2026-11-10 20:55:36'),
(58, '30432370', 'logout', 'Signed out', '::1', '2026-11-10 20:55:52'),
(59, '30432368', 'login', 'Signed in', '::1', '2026-11-10 20:56:12');

-- --------------------------------------------------------

--
-- Table structure for table `deposits`
--

CREATE TABLE `deposits` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `amount_due` decimal(10,2) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paid_date` date DEFAULT NULL,
  `payment_method` enum('Cash','M-Pesa','Bank','Other') DEFAULT NULL,
  `reference_code` varchar(30) DEFAULT NULL,
  `status` enum('Pending','Paid','Partial','Awaiting Refund','Refunded') DEFAULT NULL,
  `deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deduction_reason` varchar(255) DEFAULT NULL,
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_date` date DEFAULT NULL,
  `refund_method` enum('Cash','M-Pesa','Bank','Other') DEFAULT NULL,
  `refund_reference` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `deposits`
--

INSERT INTO `deposits` (`id`, `lease_id`, `property_id`, `tenant_id`, `amount_due`, `amount_paid`, `paid_date`, `payment_method`, `reference_code`, `status`, `deductions`, `deduction_reason`, `refund_amount`, `refund_date`, `refund_method`, `refund_reference`, `created_at`) VALUES
(1, 1, 1, '30432369', '14000.00', '14000.00', '2026-11-10', 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, '2026-11-10 19:00:04'),
(2, 2, 2, '30432370', '14000.00', '14000.00', '2026-11-10', 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, '2026-11-10 19:21:59');

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
  `property_id` int(11) DEFAULT NULL,
  `category` varchar(60) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `expense_date` date NOT NULL,
  `created_by` varchar(8) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `expenses`
--

INSERT INTO `expenses` (`id`, `property_id`, `category`, `description`, `amount`, `expense_date`, `created_by`, `created_at`) VALUES
(3, 1, 'Repairs & Maintenance', 'Painting', '5000.00', '2026-11-10', '30432368', '2026-11-10 19:56:22');

--
-- Triggers `expenses`
--
DELIMITER $$
CREATE TRIGGER `capitalize_expense_description_insert` BEFORE INSERT ON `expenses` FOR EACH ROW BEGIN
    SET NEW.description = CONCAT(
        UPPER(LEFT(NEW.description, 1)),
        SUBSTRING(NEW.description, 2)
    );
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `capitalize_expense_description_update` BEFORE UPDATE ON `expenses` FOR EACH ROW BEGIN
    SET NEW.description = CONCAT(
        UPPER(LEFT(NEW.description, 1)),
        SUBSTRING(NEW.description, 2)
    );
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `leases`
--

CREATE TABLE `leases` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `move_out_date` date DEFAULT NULL,
  `monthly_rent` decimal(10,2) NOT NULL,
  `status` enum('Active','Ended') NOT NULL DEFAULT 'Active',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `leases`
--

INSERT INTO `leases` (`id`, `property_id`, `tenant_id`, `start_date`, `end_date`, `move_out_date`, `monthly_rent`, `status`, `notes`, `created_at`) VALUES
(1, 1, '30432369', '2026-11-10', NULL, NULL, '14000.00', 'Active', NULL, '2026-11-10 19:00:04'),
(2, 2, '30432370', '2026-09-09', NULL, NULL, '14000.00', 'Active', NULL, '2026-11-10 19:21:59');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `id_number` varchar(20) DEFAULT NULL,
  `attempted_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `ip`, `id_number`, `attempted_at`) VALUES
(1, '::1', '30432373', '2026-11-10 20:57:10');

-- --------------------------------------------------------

--
-- Table structure for table `maintenance_requests`
--

CREATE TABLE `maintenance_requests` (
  `id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `priority` enum('Low','Medium','High') NOT NULL DEFAULT 'Medium',
  `status` enum('Open','In Progress','Resolved') NOT NULL DEFAULT 'Open',
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `tenant_seen` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `maintenance_requests`
--

INSERT INTO `maintenance_requests` (`id`, `property_id`, `tenant_id`, `title`, `description`, `priority`, `status`, `admin_notes`, `created_at`, `updated_at`, `tenant_seen`) VALUES
(1, 2, '30432370', 'PAINTING', 'Painting needed', 'High', 'In Progress', 'Working on it', '2026-11-10 20:04:59', '2026-11-10 20:23:01', 1);

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `id_number` varchar(8) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `property_id` int(11) DEFAULT NULL,
  `lease_id` int(11) DEFAULT NULL,
  `receipt_id` int(11) DEFAULT NULL,
  `tenant_id` varchar(255) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `payment_due_date` date NOT NULL,
  `base_rent` decimal(10,2) NOT NULL,
  `tax_rate` decimal(5,2) DEFAULT 0.00,
  `tax_amount` decimal(10,2) NOT NULL,
  `overpayment_amount` decimal(10,2) DEFAULT 0.00,
  `underpayment_amount` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('Paid','Partial','Unpaid','Overpaid','Pending') DEFAULT NULL,
  `remarks` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `property_id`, `lease_id`, `receipt_id`, `tenant_id`, `amount_paid`, `payment_date`, `payment_due_date`, `base_rent`, `tax_rate`, `tax_amount`, `overpayment_amount`, `underpayment_amount`, `payment_status`, `remarks`) VALUES
(1, 1, 1, 1, '30432369', '14000.00', '2026-11-10', '2026-11-10', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(2, 2, 2, 2, '30432370', '14000.00', '2026-11-10', '2026-09-09', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(3, 2, 2, 3, '30432370', '7000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '525.00', '0.00', '7000.00', 'Partial', NULL),
(4, 2, 2, 4, '30432370', '7000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '525.00', '0.00', '7000.00', 'Paid', NULL),
(5, 2, 2, 5, '30432370', '5000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '375.00', '0.00', '2000.00', 'Paid', NULL),
(6, 2, 2, 6, '30432370', '2000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '150.00', '0.00', '5000.00', 'Paid', NULL),
(7, 2, 2, 7, '30432370', '4000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '300.00', '0.00', '3000.00', 'Paid', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `properties`
--

CREATE TABLE `properties` (
  `id` int(11) NOT NULL,
  `property_name` varchar(255) NOT NULL,
  `unit_name` varchar(255) NOT NULL,
  `property_type` varchar(255) NOT NULL,
  `address` text NOT NULL,
  `size` decimal(10,2) NOT NULL,
  `rent` decimal(10,2) NOT NULL,
  `deposit` decimal(10,2) NOT NULL,
  `tenant_id` varchar(255) DEFAULT NULL,
  `move_in_date` date DEFAULT NULL,
  `rent_due_date` date DEFAULT NULL,
  `is_occupied` enum('occupied','un-occupied') DEFAULT 'un-occupied'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `properties`
--

INSERT INTO `properties` (`id`, `property_name`, `unit_name`, `property_type`, `address`, `size`, `rent`, `deposit`, `tenant_id`, `move_in_date`, `rent_due_date`, `is_occupied`) VALUES
(1, 'Pesa Mingi', 'unit 1', '1 bedroom', 'Kasarani - Mwiki road, garage', '10000.00', '14000.00', '14000.00', '30432369', '2026-11-10', '2026-12-10', 'occupied'),
(2, 'Pesa Mingi', 'unit 2', '1 bedroom', 'Kasarani - Mwiki road, garage', '10000.00', '14000.00', '14000.00', '30432370', '2026-09-09', '2026-10-09', 'occupied'),
(3, 'Pesa Mingi', 'unit 3', '1 bedroom', 'Kasarani - Mwiki road, garage', '13000.00', '15000.00', '15000.00', NULL, NULL, NULL, 'un-occupied');

-- --------------------------------------------------------

--
-- Table structure for table `receipts`
--

CREATE TABLE `receipts` (
  `id` int(11) NOT NULL,
  `property_id` int(11) DEFAULT NULL,
  `lease_id` int(11) DEFAULT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` enum('Cash','M-Pesa','Bank','Other') NOT NULL DEFAULT 'Cash',
  `reference_code` varchar(30) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `remarks` varchar(255) DEFAULT NULL,
  `received_by` varchar(8) DEFAULT NULL,
  `legacy_payment_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('Pending','Approved','Declined') DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `receipts`
--

INSERT INTO `receipts` (`id`, `property_id`, `lease_id`, `tenant_id`, `total_amount`, `payment_method`, `reference_code`, `payment_date`, `tax_rate`, `remarks`, `received_by`, `legacy_payment_id`, `created_at`, `status`) VALUES
(1, 1, 1, '30432369', '14000.00', 'Cash', NULL, '2026-11-10', '7.50', 'First month', '30432368', NULL, '2026-11-10 19:00:04', 'Pending'),
(2, 2, 2, '30432370', '14000.00', 'Cash', NULL, '2026-11-10', '7.50', 'First month', '30432368', NULL, '2026-11-10 19:21:59', 'Pending'),
(3, 2, 2, '30432370', '7000.00', 'Cash', NULL, '2026-11-10', '7.50', 'not seen', NULL, NULL, '2026-11-10 20:01:24', 'Declined'),
(4, 2, 2, '30432370', '7000.00', 'Cash', NULL, '2026-11-10', '7.50', NULL, '30432368', NULL, '2026-11-10 20:22:54', 'Pending'),
(5, 2, 2, '30432370', '5000.00', 'Cash', NULL, '2026-11-10', '7.50', NULL, '30432368', NULL, '2026-11-10 20:46:35', 'Pending'),
(6, 2, 2, '30432370', '2000.00', 'Cash', NULL, '2026-11-10', '7.50', NULL, '30432368', NULL, '2026-11-10 20:46:53', 'Pending'),
(7, 2, 2, '30432370', '4000.00', 'Cash', NULL, '2026-11-10', '7.50', NULL, '30432368', NULL, '2026-11-10 20:47:29', 'Pending');

-- --------------------------------------------------------

--
-- Table structure for table `reminder_log`
--

CREATE TABLE `reminder_log` (
  `id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `property_id` int(11) NOT NULL,
  `reminder_type` enum('Due Soon','Overdue','Manual') NOT NULL,
  `due_date` date DEFAULT NULL,
  `channel` enum('SMS','Email') NOT NULL,
  `recipient` varchar(100) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `status` enum('Sent','Failed','Skipped') NOT NULL,
  `response` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `rent_changes`
--

CREATE TABLE `rent_changes` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `old_rent` decimal(10,2) NOT NULL,
  `new_rent` decimal(10,2) NOT NULL,
  `effective_date` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `changed_by` varchar(8) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_number` varchar(8) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `surname` varchar(50) NOT NULL,
  `lastname` varchar(50) NOT NULL,
  `phone_no` varchar(20) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','tenant') NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `registration_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_number`, `first_name`, `surname`, `lastname`, `phone_no`, `email`, `password`, `role`, `must_change_password`, `registration_date`, `is_active`) VALUES
('30432368', 'James', 'Simanto', 'matara', '+254703837012', 'jms@gmail.com', '$2y$10$naQgODoExTy3fJDeZSyEVO/GGvx77HH/QImN7EkmWUVhsRpJP6XjS', 'admin', 0, '2024-08-21 23:04:11', 1),
('30432369', 'Milton', 'Atieno', '', '+254703837013', NULL, '$2y$10$bhWW0nrGwkM3M8uMII/EeuDRS38fIA/zKId1VKAmrVInYdhPsDepC', 'tenant', 0, '2026-11-10 17:41:33', 1),
('30432370', 'Clare', 'Mars', '', '+254703837014', NULL, '$2y$10$8EGQzUlyuGgJSmet11UxTueHkkYwNojwF8L6PybrtuVx6jJyss1ma', 'tenant', 0, '2026-11-10 19:10:25', 1),
('30432371', 'Bruce', 'Nyatigo', '', '+254703837015', NULL, '$2y$10$VTwFs0Daz25l0oqI.nS07.TqyfYveAM932pmeWZlGsFUGhLdqg3ZO', 'tenant', 0, '2026-11-10 19:11:00', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_log`
--
ALTER TABLE `activity_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_activity_created` (`created_at`),
  ADD KEY `idx_activity_user` (`user_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `deposits`
--
ALTER TABLE `deposits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_deposits_lease` (`lease_id`),
  ADD KEY `idx_deposits_tenant` (`tenant_id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `tenant_id` (`tenant_id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_expenses_date` (`expense_date`),
  ADD KEY `idx_expenses_property` (`property_id`);

--
-- Indexes for table `leases`
--
ALTER TABLE `leases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_leases_property` (`property_id`,`status`),
  ADD KEY `idx_leases_tenant` (`tenant_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `tenant_id` (`tenant_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_attempts_ip` (`ip`,`attempted_at`),
  ADD KEY `idx_attempts_id` (`id_number`,`attempted_at`);

--
-- Indexes for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_maint_status` (`status`),
  ADD KEY `idx_maint_tenant` (`tenant_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `tenant_id` (`tenant_id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_resets_token` (`token_hash`),
  ADD KEY `fk_resets_user` (`id_number`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_payments_lease_due` (`lease_id`,`payment_due_date`),
  ADD KEY `idx_payments_receipt` (`receipt_id`),
  ADD KEY `idx_payments_date` (`payment_date`),
  ADD KEY `fk_payments_tenant` (`tenant_id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `receipt_id` (`receipt_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `payment_date` (`payment_date`),
  ADD KEY `payment_due_date` (`payment_due_date`);

--
-- Indexes for table `properties`
--
ALTER TABLE `properties`
  ADD PRIMARY KEY (`id`),
  ADD KEY `tenant_id` (`tenant_id`);

--
-- Indexes for table `receipts`
--
ALTER TABLE `receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_receipts_reference` (`reference_code`),
  ADD KEY `idx_receipts_tenant` (`tenant_id`),
  ADD KEY `idx_receipts_property` (`property_id`),
  ADD KEY `property_id` (`property_id`),
  ADD KEY `lease_id` (`lease_id`),
  ADD KEY `tenant_id` (`tenant_id`),
  ADD KEY `payment_date` (`payment_date`);

--
-- Indexes for table `reminder_log`
--
ALTER TABLE `reminder_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reminders_lookup` (`tenant_id`,`property_id`,`reminder_type`,`channel`,`created_at`);

--
-- Indexes for table `rent_changes`
--
ALTER TABLE `rent_changes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rent_changes_lease` (`lease_id`,`effective_date`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_number`),
  ADD UNIQUE KEY `uq_users_email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_log`
--
ALTER TABLE `activity_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=60;

--
-- AUTO_INCREMENT for table `deposits`
--
ALTER TABLE `deposits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `leases`
--
ALTER TABLE `leases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `reminder_log`
--
ALTER TABLE `reminder_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rent_changes`
--
ALTER TABLE `rent_changes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `deposits`
--
ALTER TABLE `deposits`
  ADD CONSTRAINT `fk_deposits_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_deposits_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_deposits_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE;

--
-- Constraints for table `expenses`
--
ALTER TABLE `expenses`
  ADD CONSTRAINT `fk_expenses_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `leases`
--
ALTER TABLE `leases`
  ADD CONSTRAINT `fk_leases_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_leases_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE;

--
-- Constraints for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  ADD CONSTRAINT `fk_maint_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_maint_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_resets_user` FOREIGN KEY (`id_number`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `receipts` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE;

--
-- Constraints for table `properties`
--
ALTER TABLE `properties`
  ADD CONSTRAINT `properties_ibfk_1` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`);

--
-- Constraints for table `receipts`
--
ALTER TABLE `receipts`
  ADD CONSTRAINT `fk_receipts_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_receipts_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE;

--
-- Constraints for table `rent_changes`
--
ALTER TABLE `rent_changes`
  ADD CONSTRAINT `fk_rent_changes_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
