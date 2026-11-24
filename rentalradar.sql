-- phpMyAdmin SQL Dump
-- version 5.0.4
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 23, 2026 at 04:57 PM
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
(59, '30432368', 'login', 'Signed in', '::1', '2026-11-10 20:56:12'),
(60, '30432368', 'tenancy_started', 'Property 3, tenant 30432371', '::1', '2026-11-10 22:13:55'),
(61, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 22:15:49'),
(62, '30432371', 'login', 'Signed in', '::1', '2026-11-10 22:15:52'),
(63, '30432371', 'tenant_payment_request', 'Tenant 30432371 requested payment of 15,000.00', '::1', '2026-11-10 22:16:07'),
(64, '30432371', 'logout', 'Signed out', '::1', '2026-11-10 22:16:12'),
(65, '30432368', 'login', 'Signed in', '::1', '2026-11-10 22:16:16'),
(66, '30432368', 'payment_approved', 'Receipt #9 approved by admin 30432368', '::1', '2026-11-10 22:16:30'),
(67, '30432368', 'logout', 'Signed out', '::1', '2026-11-10 22:17:23'),
(68, '30432371', 'login', 'Signed in', '::1', '2026-11-10 22:17:34'),
(69, '30432371', 'tenant_payment_request', 'Tenant 30432371 requested payment of 2,000.00', '::1', '2026-11-10 22:17:58'),
(70, '30432371', 'tenant_payment_request', 'Tenant 30432371 requested payment of 2,000.00', '::1', '2026-11-10 22:18:07'),
(71, '30432371', 'tenant_payment_request', 'Tenant 30432371 requested payment of 1,000.00', '::1', '2026-11-10 22:18:16'),
(72, '30432371', 'logout', 'Signed out', '::1', '2026-11-10 22:18:25'),
(73, '30432368', 'login', 'Signed in', '::1', '2026-11-10 22:18:28'),
(74, '30432368', 'payment_approved', 'Receipt #10 approved by admin 30432368', '::1', '2026-11-10 22:18:40'),
(75, '30432368', 'payment_approved', 'Receipt #11 approved by admin 30432368', '::1', '2026-11-10 22:19:11'),
(76, '30432368', 'payment_approved', 'Receipt #12 approved by admin 30432368', '::1', '2026-11-10 22:19:26'),
(77, '30432368', 'move_out', 'Property 2, moved out 2026-11-11', '::1', '2026-11-10 22:55:15'),
(78, '30432368', 'deposit_refunded', 'Deposit #2 refunded. Deductions: 4350', '::1', '2026-11-10 23:08:12'),
(79, '30432368', 'deposit_paid', 'Deposit #3 updated. Paid: 6000. Status: Partial', '::1', '2026-11-10 23:29:23'),
(80, '30432368', 'login', 'Signed in', '::1', '2026-11-12 16:56:45'),
(81, '30432368', 'login', 'Signed in', '::1', '2026-11-12 17:25:10'),
(82, '30432368', 'login', 'Signed in', '::1', '2026-11-12 18:53:18'),
(83, '30432368', 'property_added', 'Kisii Town - house 1', '::1', '2026-11-12 18:54:36'),
(84, '30432368', 'tenancy_started', 'Property 4, tenant 30432370', '::1', '2026-11-12 19:15:32'),
(85, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 19:17:39'),
(86, '30432370', 'login', 'Signed in', '::1', '2026-11-12 19:17:43'),
(87, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 19:22:17'),
(88, '30432368', 'login', 'Signed in', '::1', '2026-11-12 19:22:22'),
(89, '30432368', 'tenant_registered', '30432372 Lucy Achieng', '::1', '2026-11-12 19:23:27'),
(90, '30432368', 'tenant_registered', '30432373 John Simanto', '::1', '2026-11-12 19:24:09'),
(91, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 19:24:56'),
(92, '30432368', 'login', 'Signed in', '::1', '2026-11-12 22:25:24'),
(93, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 22:31:37'),
(94, '30432370', 'login', 'Signed in', '::1', '2026-11-12 22:31:43'),
(95, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 22:32:17'),
(96, '30432368', 'login', 'Signed in', '::1', '2026-11-12 22:32:47'),
(97, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 22:45:22'),
(98, '30432370', 'login', 'Signed in', '::1', '2026-11-12 22:45:30'),
(99, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 22:46:02'),
(100, '30432368', 'login', 'Signed in', '::1', '2026-11-12 22:46:07'),
(101, '30432368', 'move_out', 'Property 4, moved out 2026-11-13', '::1', '2026-11-12 22:46:33'),
(102, '30432368', 'tenancy_started', 'Property 4, tenant 30432370', '::1', '2026-11-12 22:47:45'),
(103, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 22:47:56'),
(104, '30432370', 'login', 'Signed in', '::1', '2026-11-12 22:47:59'),
(105, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: PIPES', '::1', '2026-11-12 22:48:15'),
(106, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 22:48:20'),
(107, '30432368', 'login', 'Signed in', '::1', '2026-11-12 22:48:24'),
(108, '30432368', 'maintenance_updated', 'Request #2 updated to In Progress', '::1', '2026-11-12 22:48:47'),
(109, '30432368', 'move_out', 'Property 4, moved out 2026-11-13', '::1', '2026-11-12 22:49:02'),
(110, '30432368', 'maintenance_updated', 'Request #1 updated to Resolved', '::1', '2026-11-12 22:50:15'),
(111, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 22:50:22'),
(112, '30432370', 'login', 'Signed in', '::1', '2026-11-12 22:50:25'),
(113, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 22:59:49'),
(114, '30432368', 'login', 'Signed in', '::1', '2026-11-12 22:59:54'),
(115, '30432368', 'tenancy_started', 'Property 4, tenant 30432370', '::1', '2026-11-12 23:00:41'),
(116, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 23:00:51'),
(117, '30432370', 'login', 'Signed in', '::1', '2026-11-12 23:00:56'),
(118, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: TILES', '::1', '2026-11-12 23:01:18'),
(119, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 23:01:22'),
(120, '30432368', 'login', 'Signed in', '::1', '2026-11-12 23:01:26'),
(121, '30432368', 'move_out', 'Property 4, moved out 2026-11-13', '::1', '2026-11-12 23:01:56'),
(122, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 23:02:08'),
(123, '30432370', 'login', 'Signed in', '::1', '2026-11-12 23:02:13'),
(124, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 23:02:28'),
(125, '30432370', 'login', 'Signed in', '::1', '2026-11-12 23:02:35'),
(126, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 23:02:42'),
(127, '30432368', 'login', 'Signed in', '::1', '2026-11-12 23:02:50'),
(128, '30432368', 'tenant_deactivated', '30432370 Clare Mars', '::1', '2026-11-12 23:15:22'),
(129, '30432368', 'tenancy_started', 'Property 2, tenant 30432370', '::1', '2026-11-12 23:15:46'),
(130, '30432368', 'logout', 'Signed out', '::1', '2026-11-12 23:16:47'),
(131, '30432370', 'login', 'Signed in', '::1', '2026-11-12 23:16:52'),
(132, '30432370', 'logout', 'Signed out', '::1', '2026-11-12 23:17:41'),
(133, '30432368', 'login', 'Signed in', '::1', '2026-11-12 23:17:46'),
(134, '30432368', 'tenancy_started', 'Property 4, tenant 30432372', '::1', '2026-11-12 23:40:48'),
(135, '30432368', 'deposit_paid', 'Deposit #8 updated. Paid: 1000. Status: Partial', '::1', '2026-11-12 23:41:15'),
(136, '30432368', 'move_out', 'Property 4, moved out 2026-11-13', '::1', '2026-11-12 23:41:45'),
(137, '30432368', 'deposit_refunded', 'Deposit #8 refunded. Deductions: 1000', '::1', '2026-11-12 23:42:38'),
(138, '30432368', 'move_out', 'Property 2, moved out 2026-11-13', '::1', '2026-11-13 00:08:20'),
(139, '30432368', 'deposit_refunded', 'Deposit #7 refunded. Deductions: 0', '::1', '2026-11-13 00:08:52'),
(140, '30432368', 'tenant_deactivated', '30432370 Clare Mars', '::1', '2026-11-13 00:09:23'),
(141, '30432368', 'tenancy_started', 'Property 4, tenant 30432370', '::1', '2026-11-13 00:10:03'),
(142, '30432368', 'login', 'Signed in', '::1', '2026-11-14 17:07:33'),
(143, '30432368', 'move_out', 'Property 3, moved out 2026-11-14', '::1', '2026-11-14 17:39:07'),
(144, '30432368', 'deposit_refunded', 'Deposit #3 refunded. Deductions: 2000', '::1', '2026-11-14 17:41:16'),
(145, '30432368', 'tenant_deactivated', '30432371 Bruce Nyatigo', '::1', '2026-11-14 17:42:58'),
(146, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 18:02:20'),
(147, '30432371', 'login', 'Signed in', '::1', '2026-11-14 18:02:24'),
(148, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 18:03:11'),
(149, '30432368', 'login', 'Signed in', '::1', '2026-11-14 18:03:17'),
(150, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 18:13:10'),
(151, '30432368', 'login', 'Signed in', '::1', '2026-11-14 18:13:43'),
(152, '30432368', 'tenant_activated', '30432371 Bruce Nyatigo', '::1', '2026-11-14 18:14:07'),
(153, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 18:14:52'),
(154, '30432371', 'login', 'Signed in', '::1', '2026-11-14 18:15:15'),
(155, '30432371', 'password_changed', 'Own password changed', '::1', '2026-11-14 18:15:53'),
(156, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 18:16:32'),
(157, '30432368', 'login', 'Signed in', '::1', '2026-11-14 18:16:41'),
(158, '30432368', 'deposit_refunded', 'Deposit #4 refunded. Deductions: 0', '::1', '2026-11-14 18:17:04'),
(159, '30432368', 'admin_created', 'New admin 30432360', '::1', '2026-11-14 18:22:02'),
(160, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 18:22:53'),
(161, '30432360', 'login', 'Signed in', '::1', '2026-11-14 18:22:59'),
(162, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:34:01'),
(163, '30432360', 'deposit_refunded', 'Deposit #1 refunded. Deductions: 0', '::1', '2026-11-14 18:41:03'),
(164, '30432360', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 18:42:47'),
(165, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:43:05'),
(166, '30432360', 'deposit_refunded', 'Deposit #10 refunded. Deductions: 0', '::1', '2026-11-14 18:49:48'),
(167, '30432360', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 18:50:11'),
(168, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:50:21'),
(169, '30432360', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 18:50:58'),
(170, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:51:43'),
(171, '30432360', 'deposit_refunded', 'Deposit #12 refunded. Deductions: 0', '::1', '2026-11-14 18:52:35'),
(172, '30432360', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 18:52:57'),
(173, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:53:11'),
(174, '30432360', 'deposit_refunded', 'Deposit #13 refunded. Deductions: 0', '::1', '2026-11-14 18:55:33'),
(175, '30432360', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 18:55:59'),
(176, '30432360', 'move_out', 'Property 1, moved out 2026-11-14', '::1', '2026-11-14 18:56:18'),
(177, '30432360', 'logout', 'Signed out', '::1', '2026-11-14 19:38:14'),
(178, '30432370', 'login', 'Signed in', '::1', '2026-11-14 19:38:18'),
(179, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: TEST', '::1', '2026-11-14 19:38:36'),
(180, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 19:38:42'),
(181, '30432368', 'login', 'Signed in', '::1', '2026-11-14 19:38:47'),
(182, '30432368', 'tenancy_started', 'Property 3, tenant 30432373', '::1', '2026-11-14 19:52:49'),
(183, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 19:53:45'),
(184, '30432373', 'login', 'Signed in', '::1', '2026-11-14 19:53:55'),
(185, '30432373', 'maintenance_requested', 'Tenant 30432373 requested: TEST', '::1', '2026-11-14 19:54:09'),
(186, '30432373', 'logout', 'Signed out', '::1', '2026-11-14 19:54:13'),
(187, '30432368', 'login', 'Signed in', '::1', '2026-11-14 19:54:17'),
(188, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-11-14 19:55:57'),
(189, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 20:05:11'),
(190, '30432370', 'login', 'Signed in', '::1', '2026-11-14 20:05:14'),
(191, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 20:07:15'),
(192, '30432368', 'login', 'Signed in', '::1', '2026-11-14 20:07:21'),
(193, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-11-14 20:09:48'),
(194, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 20:09:54'),
(195, '30432370', 'login', 'Signed in', '::1', '2026-11-14 20:09:57'),
(196, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 20:58:12'),
(197, '30432368', 'login', 'Signed in', '::1', '2026-11-14 20:58:16'),
(198, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 20:58:23'),
(199, '30432370', 'login', 'Signed in', '::1', '2026-11-14 20:58:26'),
(200, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-14 20:58:37'),
(201, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 20:58:48'),
(202, '30432368', 'login', 'Signed in', '::1', '2026-11-14 20:58:52'),
(203, '30432368', 'payment_approved', 'Receipt #27 approved by admin 30432368', '::1', '2026-11-14 20:59:14'),
(204, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-11-14 20:59:46'),
(205, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 20:59:52'),
(206, '30432370', 'login', 'Signed in', '::1', '2026-11-14 20:59:56'),
(207, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-14 21:00:57'),
(208, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 21:01:33'),
(209, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:01:37'),
(210, '30432368', 'payment_declined', 'Receipt #28 declined. Reason: not received', '::1', '2026-11-14 21:01:59'),
(211, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:02:05'),
(212, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:02:08'),
(213, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:02:32'),
(214, '30432370', 'login', 'Signed in', '::1', '2026-11-14 21:02:36'),
(215, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 21:03:16'),
(216, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:03:21'),
(217, '30432368', 'deposit_refunded', 'Deposit #14 refunded. Deductions: 0', '::1', '2026-11-14 21:03:36'),
(218, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:03:45'),
(219, '30432369', 'login', 'Signed in', '::1', '2026-11-14 21:03:48'),
(220, '30432369', 'logout', 'Signed out', '::1', '2026-11-14 21:04:01'),
(221, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:04:04'),
(222, '30432368', 'tenancy_started', 'Property 1, tenant 30432369', '::1', '2026-11-14 21:04:35'),
(223, '30432368', 'tenancy_started', 'Property 2, tenant 30432371', '::1', '2026-11-14 21:05:26'),
(224, '30432368', 'deposit_paid', 'Deposit #17 updated. Paid: 14000. Status: Paid', '::1', '2026-11-14 21:06:18'),
(225, '30432368', 'move_out', 'Property 2, moved out 2026-11-15', '::1', '2026-11-14 21:06:42'),
(226, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:07:03'),
(227, '30432371', 'login', 'Signed in', '::1', '2026-11-14 21:07:06'),
(228, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 21:07:11'),
(229, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:07:17'),
(230, '30432368', 'deposit_refunded', 'Deposit #17 refunded. Deductions: 0', '::1', '2026-11-14 21:07:28'),
(231, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:07:34'),
(232, '30432371', 'login', 'Signed in', '::1', '2026-11-14 21:07:37'),
(233, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 21:07:55'),
(234, '30432369', 'login', 'Signed in', '::1', '2026-11-14 21:08:01'),
(235, '30432369', 'logout', 'Signed out', '::1', '2026-11-14 21:08:42'),
(236, '30432371', 'login', 'Signed in', '::1', '2026-11-14 21:08:47'),
(237, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 21:08:51'),
(238, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:08:53'),
(239, '30432368', 'tenancy_started', 'Property 2, tenant 30432371', '::1', '2026-11-14 21:09:11'),
(240, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:09:15'),
(241, '30432371', 'login', 'Signed in', '::1', '2026-11-14 21:09:20'),
(242, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 21:10:00'),
(243, '30432360', 'login', 'Signed in', '::1', '2026-11-14 21:10:07'),
(244, '30432360', 'logout', 'Signed out', '::1', '2026-11-14 21:10:41'),
(245, '30432370', 'login', 'Signed in', '::1', '2026-11-14 21:10:44'),
(246, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-14 21:28:17'),
(247, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 21:28:27'),
(248, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:28:31'),
(249, '30432368', 'payment_declined', 'Receipt #32 declined. Reason: not received', '::1', '2026-11-14 21:28:45'),
(250, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-11-14 21:28:59'),
(251, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:29:08'),
(252, '30432370', 'login', 'Signed in', '::1', '2026-11-14 21:29:12'),
(253, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 21:49:36'),
(254, '30432368', 'login', 'Signed in', '::1', '2026-11-14 21:49:42'),
(255, '30432368', 'move_out', 'Property 3, moved out 2026-11-15', '::1', '2026-11-14 21:50:51'),
(256, '30432368', 'deposit_refunded', 'Deposit #15 refunded. Deductions: 5000', '::1', '2026-11-14 21:51:21'),
(257, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 21:51:46'),
(258, '30432373', 'login', 'Signed in', '::1', '2026-11-14 21:51:52'),
(259, '30432373', 'logout', 'Signed out', '::1', '2026-11-14 21:53:37'),
(260, '30432370', 'login', 'Signed in', '::1', '2026-11-14 21:53:44'),
(261, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 21:55:22'),
(262, '30432373', 'login', 'Signed in', '::1', '2026-11-14 21:55:26'),
(263, '30432373', 'logout', 'Signed out', '::1', '2026-11-14 21:55:46'),
(264, '30432370', 'login', 'Signed in', '::1', '2026-11-14 21:55:54'),
(265, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-14 22:12:21'),
(266, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 4,000.00', '::1', '2026-11-14 22:13:38'),
(267, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: NEW', '::1', '2026-11-14 22:14:12'),
(268, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 22:15:51'),
(269, '30432368', 'login', 'Signed in', '::1', '2026-11-14 22:15:56'),
(270, '30432368', 'payment_approved', 'Receipt #33 approved by admin 30432368', '::1', '2026-11-14 22:16:08'),
(271, '30432368', 'payment_declined', 'Receipt #34 declined. Reason: did not receive', '::1', '2026-11-14 22:16:32'),
(272, '30432368', 'maintenance_updated', 'Request #6 updated to In Progress', '::1', '2026-11-14 22:17:06'),
(273, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 22:17:38'),
(274, '30432370', 'login', 'Signed in', '::1', '2026-11-14 22:17:42'),
(275, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 22:19:54'),
(276, '30432368', 'login', 'Signed in', '::1', '2026-11-14 22:20:14'),
(277, '30432368', 'deposit_paid', 'Deposit #9 updated. Paid: 4000. Status: Partial', '::1', '2026-11-14 22:21:39'),
(278, '30432368', 'move_out', 'Property 4, moved out 2026-11-15', '::1', '2026-11-14 22:22:27'),
(279, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 22:22:55'),
(280, '30432370', 'login', 'Signed in', '::1', '2026-11-14 22:22:58'),
(281, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 22:23:20'),
(282, '30432368', 'login', 'Signed in', '::1', '2026-11-14 22:23:24'),
(283, '30432368', 'deposit_refunded', 'Deposit #9 refunded. Deductions: 1000', '::1', '2026-11-14 22:24:43'),
(284, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 22:25:51'),
(285, '30432370', 'login', 'Signed in', '::1', '2026-11-14 22:25:55'),
(286, '30432370', 'logout', 'Signed out', '::1', '2026-11-14 22:26:21'),
(287, '30432368', 'login', 'Signed in', '::1', '2026-11-14 22:26:25'),
(288, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 7000. Status: Partial', '::1', '2026-11-14 22:59:41'),
(289, '30432368', 'tenancy_started', 'Property 4, tenant 30432372', '::1', '2026-11-14 23:11:29'),
(290, '30432368', 'move_out', 'Property 4, moved out 2026-11-15', '::1', '2026-11-14 23:12:15'),
(291, '30432368', 'deposit_refunded', 'Deposit #19 refunded. Deductions: 0', '::1', '2026-11-14 23:18:34'),
(292, '30432368', 'tenancy_started', 'Property 4, tenant 30432372', '::1', '2026-11-14 23:18:53'),
(293, '30432368', 'move_out', 'Property 4, moved out 2026-11-15', '::1', '2026-11-14 23:19:01'),
(294, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 23:50:51'),
(295, '30432372', 'login', 'Signed in', '::1', '2026-11-14 23:50:55'),
(296, '30432372', 'logout', 'Signed out', '::1', '2026-11-14 23:51:30'),
(297, '30432368', 'login', 'Signed in', '::1', '2026-11-14 23:51:35'),
(298, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 2000. Status: Partial', '::1', '2026-11-14 23:53:36'),
(299, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 23:53:46'),
(300, '30432371', 'login', 'Signed in', '::1', '2026-11-14 23:53:50'),
(301, '30432371', 'logout', 'Signed out', '::1', '2026-11-14 23:54:18'),
(302, '30432368', 'login', 'Signed in', '::1', '2026-11-14 23:54:21'),
(303, '30432368', 'deposit_refunded', 'Deposit #20 refunded. Deductions: 2000', '::1', '2026-11-14 23:55:02'),
(304, '30432368', 'logout', 'Signed out', '::1', '2026-11-14 23:55:25'),
(305, '30432372', 'login', 'Signed in', '::1', '2026-11-14 23:55:29'),
(306, '30432372', 'logout', 'Signed out', '::1', '2026-11-14 23:58:22'),
(307, '30432368', 'login', 'Signed in', '::1', '2026-11-14 23:58:26'),
(308, '30432368', 'tenancy_started', 'Property 4, tenant 30432372', '::1', '2026-11-14 23:59:13'),
(309, '30432368', 'logout', 'Signed out', '::1', '2026-11-15 00:00:01'),
(310, '30432372', 'login', 'Signed in', '::1', '2026-11-15 00:00:06'),
(311, '30432372', 'maintenance_requested', 'Tenant 30432372 requested: LEAKING PIPES', '::1', '2026-11-15 00:01:24'),
(312, '30432372', 'logout', 'Signed out', '::1', '2026-11-15 00:01:31'),
(313, '30432368', 'login', 'Signed in', '::1', '2026-11-15 00:01:34'),
(314, '30432368', 'logout', 'Signed out', '::1', '2026-11-15 00:10:59'),
(315, '30432372', 'login', 'Signed in', '::1', '2026-11-15 00:11:04'),
(316, '30432372', 'logout', 'Signed out', '::1', '2026-11-15 00:16:21'),
(317, '30432368', 'login', 'Signed in', '::1', '2026-11-15 00:16:24'),
(318, '30432368', 'logout', 'Signed out', '::1', '2026-11-15 00:16:44'),
(319, '30432372', 'login', 'Signed in', '::1', '2026-11-15 00:16:48'),
(320, '30432372', 'logout', 'Signed out', '::1', '2026-11-15 00:17:32'),
(321, '30432368', 'login', 'Signed in', '::1', '2026-11-15 00:17:36'),
(322, '30432368', 'maintenance_updated', 'Request #7 updated to Open', '::1', '2026-11-15 00:17:51'),
(323, '30432368', 'maintenance_updated', 'Request #7 updated to In Progress', '::1', '2026-11-15 00:17:59'),
(324, '30432368', 'logout', 'Signed out', '::1', '2026-11-15 00:18:05'),
(325, '30432372', 'login', 'Signed in', '::1', '2026-11-15 00:18:09'),
(326, '30432372', 'logout', 'Signed out', '::1', '2026-11-15 00:18:54'),
(327, '30432368', 'login', 'Signed in', '::1', '2026-11-15 00:18:59'),
(328, '30432368', 'tenant_deactivated', '30432370 Clare Mars', '::1', '2026-11-15 00:20:14'),
(329, '30432368', 'tenancy_started', 'Property 3, tenant 30432370', '::1', '2026-11-15 00:21:33'),
(330, '30432368', 'property_added', 'kilimani - g1', '::1', '2026-11-15 00:22:28'),
(331, '30432368', 'login', 'Signed in', '::1', '2026-11-16 19:50:24'),
(332, '30432368', 'maintenance_updated', 'Request #7 updated to Resolved', '::1', '2026-11-16 20:13:43'),
(333, '30432368', 'logout', 'Signed out', '::1', '2026-11-16 20:40:13'),
(334, '30432370', 'login', 'Signed in', '::1', '2026-11-16 20:40:16'),
(335, '30432370', 'logout', 'Signed out', '::1', '2026-11-16 20:41:05'),
(336, '30432368', 'login', 'Signed in', '::1', '2026-11-16 20:41:10'),
(337, '30432368', 'logout', 'Signed out', '::1', '2026-11-16 20:43:03'),
(338, '30432370', 'login', 'Signed in', '::1', '2026-11-16 20:52:31'),
(339, '30432370', 'logout', 'Signed out', '::1', '2026-11-16 20:52:46'),
(340, '30432368', 'login', 'Signed in', '::1', '2026-11-16 20:52:49'),
(341, '30432368', 'tenant_registered', '30432374 Bruce Wayne', '::1', '2026-11-16 21:01:33'),
(342, '30432368', 'property_added', 'kilimani - G3', '::1', '2026-11-16 21:08:14'),
(343, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 2000. Status: Partial', '::1', '2026-11-16 21:17:06'),
(344, '30432368', 'property_updated', 'Updated property ID: 6', '::1', '2026-11-16 21:21:20'),
(345, '30432368', 'logout', 'Signed out', '::1', '2026-11-16 21:25:45'),
(346, '30432370', 'login', 'Signed in', '::1', '2026-11-16 21:25:52'),
(347, '30432370', 'logout', 'Signed out', '::1', '2026-11-16 21:26:12'),
(348, '30432368', 'login', 'Signed in', '::1', '2026-11-18 13:27:11'),
(349, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 14:59:59'),
(350, '30432368', 'login', 'Signed in', '::1', '2026-11-18 15:00:04'),
(351, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 15:23:47'),
(352, '30432371', 'login', 'Signed in', '::1', '2026-11-18 15:23:51'),
(353, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 15:25:16'),
(354, '30432368', 'login', 'Signed in', '::1', '2026-11-18 15:25:19'),
(355, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 1000. Status: Partial', '::1', '2026-11-18 15:25:39'),
(356, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 15:25:49'),
(357, '30432371', 'login', 'Signed in', '::1', '2026-11-18 15:25:53'),
(358, '30432371', 'maintenance_requested', 'Tenant 30432371 requested: LEAKING', '::1', '2026-11-18 15:27:46'),
(359, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 15:27:51'),
(360, '30432368', 'login', 'Signed in', '::1', '2026-11-18 15:27:53'),
(361, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 16:38:13'),
(362, '30432370', 'login', 'Signed in', '::1', '2026-11-18 16:38:16'),
(363, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 5,000.00', '::1', '2026-11-18 16:38:35'),
(364, '30432370', 'logout', 'Signed out', '::1', '2026-11-18 16:38:45'),
(365, '30432368', 'login', 'Signed in', '::1', '2026-11-18 16:38:56'),
(366, '30432368', 'payment_approved', 'Receipt #41 approved by admin 30432368', '::1', '2026-11-18 16:39:32'),
(367, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 16:39:42'),
(368, '30432370', 'login', 'Signed in', '::1', '2026-11-18 16:39:45'),
(369, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 5,000.00', '::1', '2026-11-18 16:40:16'),
(370, '30432370', 'logout', 'Signed out', '::1', '2026-11-18 16:41:01'),
(371, '30432368', 'login', 'Signed in', '::1', '2026-11-18 16:41:04'),
(372, '30432368', 'payment_declined', 'Receipt #42 declined. Reason: not received', '::1', '2026-11-18 16:41:34'),
(373, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 16:41:46'),
(374, '30432370', 'login', 'Signed in', '::1', '2026-11-18 16:41:50'),
(375, '30432370', 'logout', 'Signed out', '::1', '2026-11-18 16:46:16'),
(376, '30432368', 'login', 'Signed in', '::1', '2026-11-18 16:46:20'),
(377, '30432368', 'move_out', 'Property 1, moved out 2026-11-18', '::1', '2026-11-18 16:47:16'),
(378, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 16:47:38'),
(379, '30432369', 'login', 'Signed in', '::1', '2026-11-18 16:47:44'),
(380, '30432369', 'logout', 'Signed out', '::1', '2026-11-18 16:48:34'),
(381, '30432368', 'login', 'Signed in', '::1', '2026-11-18 16:48:39'),
(382, '30432368', 'deposit_refunded', 'Deposit #16 refunded. Deductions: 4000', '::1', '2026-11-18 16:49:09'),
(383, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 16:51:47'),
(384, '30432369', 'login', 'Signed in', '::1', '2026-11-18 16:51:53'),
(385, '30432369', 'logout', 'Signed out', '::1', '2026-11-18 16:52:24'),
(386, '30432368', 'login', 'Signed in', '::1', '2026-11-18 16:52:29'),
(387, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 500. Status: Partial', '::1', '2026-11-18 16:58:09'),
(388, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 500. Status: Partial', '::1', '2026-11-18 17:19:39'),
(389, '30432368', 'deposit_paid', 'Deposit #18 updated. Paid: 100. Status: Partial', '::1', '2026-11-18 17:52:42'),
(390, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 18:32:33'),
(391, '30432371', 'login', 'Signed in', '::1', '2026-11-18 18:32:37'),
(392, '30432371', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 100.00', '::1', '2026-11-18 18:36:48'),
(393, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 18:37:29'),
(394, '30432368', 'login', 'Signed in', '::1', '2026-11-18 18:37:39'),
(395, '30432368', 'deposit_payment_approved', 'Deposit request #1 approved.', '::1', '2026-11-18 18:48:49'),
(396, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 18:50:15'),
(397, '30432371', 'login', 'Signed in', '::1', '2026-11-18 18:50:19'),
(398, '30432371', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 100.00', '::1', '2026-11-18 18:50:38'),
(399, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 18:50:43'),
(400, '30432368', 'login', 'Signed in', '::1', '2026-11-18 18:50:48'),
(401, '30432368', 'deposit_payment_declined', 'Deposit request #2 declined.', '::1', '2026-11-18 18:51:14'),
(402, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 19:04:36'),
(403, '30432371', 'login', 'Signed in', '::1', '2026-11-18 19:04:40'),
(404, '30432371', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 100.00', '::1', '2026-11-18 19:04:54'),
(405, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 19:05:06'),
(406, '30432368', 'login', 'Signed in', '::1', '2026-11-18 19:05:11'),
(407, '30432368', 'deposit_payment_declined', 'Deposit request #3 declined.', '::1', '2026-11-18 19:06:07'),
(408, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 19:06:51'),
(409, '30432371', 'login', 'Signed in', '::1', '2026-11-18 19:06:55'),
(410, '30432371', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2027-01-15', '::1', '2026-11-18 19:08:16'),
(411, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 19:08:28'),
(412, '30432368', 'login', 'Signed in', '::1', '2026-11-18 19:08:32'),
(413, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 19:29:53'),
(414, '30432371', 'login', 'Signed in', '::1', '2026-11-18 19:29:57'),
(415, '30432371', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 100.00', '::1', '2026-11-18 19:30:13'),
(416, '30432371', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2027-01-15', '::1', '2026-11-18 19:30:35'),
(417, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 19:30:39'),
(418, '30432368', 'login', 'Signed in', '::1', '2026-11-18 19:30:43'),
(419, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 19:59:56'),
(420, '30432371', 'login', 'Signed in', '::1', '2026-11-18 20:00:01'),
(421, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 20:02:39'),
(422, '30432368', 'login', 'Signed in', '::1', '2026-11-18 20:02:43'),
(423, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 20:05:27'),
(424, '30432371', 'login', 'Signed in', '::1', '2026-11-18 20:05:33'),
(425, '30432371', 'logout', 'Signed out', '::1', '2026-11-18 20:11:38'),
(426, '30432368', 'login', 'Signed in', '::1', '2026-11-18 20:11:42'),
(427, '30432368', 'deposit_payment_declined', 'Deposit request #4 declined.', '::1', '2026-11-18 20:12:17'),
(428, '30432368', 'logout', 'Signed out', '::1', '2026-11-18 20:12:28'),
(429, '30432371', 'login', 'Signed in', '::1', '2026-11-18 20:12:32');

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `app_settings`
--

INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
('notif_cleanup_last_run', '2026-11-18 19:02:37');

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
  `paid_at` datetime DEFAULT NULL,
  `payment_method` enum('Cash','M-Pesa','Bank','Other') DEFAULT NULL,
  `reference_code` varchar(30) DEFAULT NULL,
  `status` enum('Pending','Paid','Partial','Awaiting Refund','Refunded') DEFAULT NULL,
  `deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deduction_reason` varchar(255) DEFAULT NULL,
  `refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `refund_date` date DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL,
  `refund_method` enum('Cash','M-Pesa','Bank','Other') DEFAULT NULL,
  `refund_reference` varchar(30) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `deposits`
--

INSERT INTO `deposits` (`id`, `lease_id`, `property_id`, `tenant_id`, `amount_due`, `amount_paid`, `paid_date`, `paid_at`, `payment_method`, `reference_code`, `status`, `deductions`, `deduction_reason`, `refund_amount`, `refund_date`, `refunded_at`, `refund_method`, `refund_reference`, `created_at`) VALUES
(1, 1, 1, '30432369', '14000.00', '14000.00', '2026-11-10', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-14', NULL, 'Cash', NULL, '2026-11-10 19:00:04'),
(2, 2, 2, '30432370', '14000.00', '14000.00', '2026-11-10', NULL, 'Cash', NULL, 'Refunded', '4350.00', 'broken tiles', '9650.00', '2026-11-11', NULL, 'Cash', NULL, '2026-11-10 19:21:59'),
(3, 3, 3, '30432371', '15000.00', '6000.00', '2026-11-11', NULL, 'Cash', NULL, 'Refunded', '2000.00', '', '4000.00', '2026-11-14', NULL, 'M-Pesa', NULL, '2026-11-10 22:13:55'),
(4, 4, 4, '30432370', '8000.00', '8000.00', '2026-11-12', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '8000.00', '2026-11-14', NULL, 'Cash', NULL, '2026-11-12 19:15:32'),
(5, 5, 4, '30432370', '8000.00', '0.00', '2026-11-13', NULL, 'Cash', NULL, 'Pending', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-12 22:47:45'),
(6, 6, 4, '30432370', '8000.00', '0.00', '2026-11-13', NULL, 'Cash', NULL, 'Pending', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-12 23:00:41'),
(7, 7, 2, '30432370', '14000.00', '14000.00', '2026-11-13', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-13', NULL, 'Cash', NULL, '2026-11-12 23:15:46'),
(8, 8, 4, '30432372', '8000.00', '1000.00', '2026-11-13', NULL, 'Cash', NULL, 'Refunded', '1000.00', '', '0.00', '2026-11-13', NULL, 'Cash', NULL, '2026-11-12 23:40:48'),
(9, 9, 4, '30432370', '8000.00', '4000.00', '2026-11-15', NULL, 'Cash', NULL, 'Refunded', '1000.00', 'broken tiles', '3000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-13 00:10:03'),
(10, 10, 1, '30432369', '14000.00', '14000.00', '2026-11-14', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-14', NULL, 'Cash', NULL, '2026-11-14 18:42:47'),
(11, 11, 1, '30432369', '14000.00', '0.00', '2026-11-14', NULL, 'Cash', NULL, 'Pending', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-14 18:50:11'),
(12, 12, 1, '30432369', '14000.00', '14000.00', '2026-11-14', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-14', NULL, 'Cash', NULL, '2026-11-14 18:50:58'),
(13, 13, 1, '30432369', '14000.00', '14000.00', '2026-11-14', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-14', NULL, 'Cash', NULL, '2026-11-14 18:52:56'),
(14, 14, 1, '30432369', '14000.00', '14000.00', '2026-11-14', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-14 18:55:59'),
(15, 15, 3, '30432373', '15000.00', '15000.00', '2026-11-14', NULL, 'Cash', NULL, 'Refunded', '5000.00', '', '10000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-14 19:52:49'),
(16, 16, 1, '30432369', '14000.00', '14000.00', '2026-11-15', NULL, 'Cash', NULL, 'Refunded', '4000.00', 'for repainting', '10000.00', '2026-11-18', NULL, 'Cash', NULL, '2026-11-14 21:04:35'),
(17, 17, 2, '30432371', '14000.00', '14000.00', '2026-11-15', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '14000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-14 21:05:26'),
(18, 18, 2, '30432371', '14000.00', '13200.00', '2026-11-18', '2026-11-18 21:48:49', 'Cash', NULL, 'Partial', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-14 21:09:11'),
(19, 19, 4, '30432372', '8000.00', '8000.00', '2026-11-15', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '8000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-14 23:11:29'),
(20, 20, 4, '30432372', '8000.00', '8000.00', '2026-11-15', NULL, 'Cash', NULL, 'Refunded', '2000.00', '', '6000.00', '2026-11-15', NULL, 'Cash', NULL, '2026-11-14 23:18:53'),
(21, 21, 4, '30432372', '8000.00', '8000.00', '2026-11-15', NULL, 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-14 23:59:13'),
(22, 22, 3, '30432370', '15000.00', '15000.00', '2026-11-15', NULL, 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-11-15 00:21:33');

-- --------------------------------------------------------

--
-- Table structure for table `deposit_payment_requests`
--

CREATE TABLE `deposit_payment_requests` (
  `id` int(11) NOT NULL,
  `deposit_id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_date` date NOT NULL,
  `payment_method` enum('Cash','M-Pesa','Bank','Other') NOT NULL,
  `reference_code` varchar(30) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Declined') NOT NULL DEFAULT 'Pending',
  `reviewed_by` varchar(8) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `decline_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `deposit_payment_requests`
--

INSERT INTO `deposit_payment_requests` (`id`, `deposit_id`, `tenant_id`, `amount`, `payment_date`, `payment_method`, `reference_code`, `notes`, `status`, `reviewed_by`, `reviewed_at`, `decline_reason`, `created_at`) VALUES
(1, 18, '30432371', '100.00', '2026-11-18', 'Cash', NULL, NULL, 'Approved', '30432368', '2026-11-18 21:48:49', NULL, '2026-11-18 18:36:48'),
(2, 18, '30432371', '100.00', '2026-11-18', 'Cash', NULL, NULL, 'Declined', '30432368', '2026-11-18 21:51:14', 'not received', '2026-11-18 18:50:38'),
(3, 18, '30432371', '100.00', '2026-11-18', 'Cash', NULL, NULL, 'Declined', '30432368', '2026-11-18 22:06:07', 'not received the payment', '2026-11-18 19:04:54'),
(4, 18, '30432371', '100.00', '2026-11-18', 'Cash', NULL, NULL, 'Declined', '30432368', '2026-11-18 23:12:17', 'not seen', '2026-11-18 19:30:13');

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
  `move_out_at` datetime DEFAULT NULL,
  `monthly_rent` decimal(10,2) NOT NULL,
  `status` enum('Active','Ended') NOT NULL DEFAULT 'Active',
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `leases`
--

INSERT INTO `leases` (`id`, `property_id`, `tenant_id`, `start_date`, `end_date`, `move_out_date`, `move_out_at`, `monthly_rent`, `status`, `notes`, `created_at`) VALUES
(1, 1, '30432369', '2026-11-10', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-10 19:00:04'),
(2, 2, '30432370', '2026-09-09', NULL, '2026-11-11', NULL, '14000.00', 'Ended', '', '2026-11-10 19:21:59'),
(3, 3, '30432371', '2026-09-11', NULL, '2026-11-14', NULL, '15000.00', 'Ended', '', '2026-11-10 22:13:55'),
(4, 4, '30432370', '2026-10-11', NULL, '2026-11-13', NULL, '8000.00', 'Ended', '', '2026-11-12 19:15:32'),
(5, 4, '30432370', '2026-11-13', NULL, '2026-11-13', NULL, '8000.00', 'Ended', '', '2026-11-12 22:47:45'),
(6, 4, '30432370', '2026-11-13', NULL, '2026-11-13', NULL, '8000.00', 'Ended', '', '2026-11-12 23:00:41'),
(7, 2, '30432370', '2026-11-13', NULL, '2026-11-13', NULL, '14000.00', 'Ended', '', '2026-11-12 23:15:46'),
(8, 4, '30432372', '2026-11-13', NULL, '2026-11-13', NULL, '8000.00', 'Ended', '', '2026-11-12 23:40:48'),
(9, 4, '30432370', '2026-10-12', NULL, '2026-11-15', NULL, '8000.00', 'Ended', '', '2026-11-13 00:10:03'),
(10, 1, '30432369', '2026-11-13', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-14 18:42:47'),
(11, 1, '30432369', '2026-11-13', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-14 18:50:11'),
(12, 1, '30432369', '2026-11-13', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-14 18:50:58'),
(13, 1, '30432369', '2026-11-14', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-14 18:52:56'),
(14, 1, '30432369', '2026-11-14', NULL, '2026-11-14', NULL, '14000.00', 'Ended', '', '2026-11-14 18:55:59'),
(15, 3, '30432373', '2026-11-14', NULL, '2026-11-15', NULL, '15000.00', 'Ended', '', '2026-11-14 19:52:49'),
(16, 1, '30432369', '2026-11-15', NULL, '2026-11-18', NULL, '14000.00', 'Ended', '', '2026-11-14 21:04:35'),
(17, 2, '30432371', '2026-10-15', NULL, '2026-11-15', NULL, '14000.00', 'Ended', '', '2026-11-14 21:05:26'),
(18, 2, '30432371', '2026-11-15', NULL, NULL, NULL, '14000.00', 'Active', NULL, '2026-11-14 21:09:11'),
(19, 4, '30432372', '2026-11-15', NULL, '2026-11-15', NULL, '8000.00', 'Ended', '', '2026-11-14 23:11:29'),
(20, 4, '30432372', '2026-11-15', NULL, '2026-11-15', NULL, '8000.00', 'Ended', '', '2026-11-14 23:18:53'),
(21, 4, '30432372', '2026-10-15', NULL, NULL, NULL, '8000.00', 'Active', NULL, '2026-11-14 23:59:13'),
(22, 3, '30432370', '2026-09-14', NULL, NULL, NULL, '15000.00', 'Active', NULL, '2026-11-15 00:21:33');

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
(1, 2, '30432370', 'PAINTING', 'Painting needed', 'High', 'Resolved', 'Done', '2026-11-10 20:04:59', '2026-11-12 22:50:29', 1),
(2, 4, '30432370', 'PIPES', '', 'Medium', 'Resolved', 'Working on it | Tenant moved out on 13 Nov 2026 - request closed automatically.', '2026-11-12 22:48:15', '2026-11-12 22:49:02', 1),
(3, 4, '30432370', 'TILES', 'Cracked', 'Low', 'Resolved', 'Tenant moved out on 13 Nov 2026 - request closed automatically.', '2026-11-12 23:01:18', '2026-11-12 23:01:56', 1),
(4, 4, '30432370', 'TEST', 'Test', 'Medium', 'Resolved', 'Working on it | Tenant moved out on 15 Nov 2026 - request closed automatically.', '2026-11-14 19:38:36', '2026-11-14 22:22:27', 1),
(5, 3, '30432373', 'TEST', 'Test', 'Medium', 'Resolved', 'Tenant moved out on 15 Nov 2026 - request closed automatically.', '2026-11-14 19:54:09', '2026-11-14 21:50:51', 1),
(6, 4, '30432370', 'NEW', 'New test', 'Medium', 'Resolved', 'Working on it | Tenant moved out on 15 Nov 2026 - request closed automatically.', '2026-11-14 22:14:12', '2026-11-14 22:22:27', 1),
(7, 4, '30432372', 'LEAKING PIPES', 'Test', 'Medium', 'Resolved', 'Working on it', '2026-11-15 00:01:24', '2026-11-16 20:13:43', 0),
(8, 2, '30432371', 'LEAKING', 'Leaking', 'High', 'Open', NULL, '2026-11-18 15:27:46', '2026-11-18 15:27:46', 1);

-- --------------------------------------------------------

--
-- Table structure for table `move_out_notices`
--

CREATE TABLE `move_out_notices` (
  `id` int(11) NOT NULL,
  `lease_id` int(11) NOT NULL,
  `property_id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `intended_move_out_date` date NOT NULL,
  `message` varchar(500) DEFAULT NULL,
  `status` enum('Pending','Acknowledged','Declined','Withdrawn') NOT NULL DEFAULT 'Pending',
  `reviewed_by` varchar(8) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `move_out_notices`
--

INSERT INTO `move_out_notices` (`id`, `lease_id`, `property_id`, `tenant_id`, `intended_move_out_date`, `message`, `status`, `reviewed_by`, `reviewed_at`, `admin_note`, `created_at`) VALUES
(1, 18, 2, '30432371', '2027-01-15', 'i would love to move out in this date when my lease ends', 'Acknowledged', '30432368', '2026-11-18 22:14:36', NULL, '2026-11-18 19:08:16'),
(2, 18, 2, '30432371', '2027-01-15', 'Moving to a new town', 'Withdrawn', NULL, NULL, NULL, '2026-11-18 19:30:35');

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
(7, 2, 2, 7, '30432370', '4000.00', '2026-11-10', '2026-10-09', '14000.00', '7.50', '300.00', '0.00', '3000.00', 'Paid', NULL),
(8, 3, 3, 8, '30432371', '15000.00', '2026-11-11', '2026-09-11', '15000.00', '7.50', '1125.00', '0.00', '0.00', 'Paid', 'First month'),
(9, 3, 3, 9, '30432371', '15000.00', '2026-11-11', '2026-10-11', '15000.00', '7.50', '1125.00', '0.00', '0.00', 'Paid', NULL),
(10, 3, 3, 10, '30432371', '2000.00', '2026-11-11', '2026-11-11', '15000.00', '7.50', '150.00', '0.00', '13000.00', 'Paid', NULL),
(11, 3, 3, 11, '30432371', '2000.00', '2026-11-11', '2026-11-11', '15000.00', '7.50', '150.00', '0.00', '13000.00', 'Paid', NULL),
(12, 3, 3, 12, '30432371', '1000.00', '2026-11-11', '2026-11-11', '15000.00', '7.50', '75.00', '0.00', '14000.00', 'Paid', NULL),
(13, 3, 3, 13, '30432371', '10000.00', '2026-11-11', '2026-11-11', '15000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', NULL),
(14, 3, 3, 13, '30432371', '1000.00', '2026-11-11', '2026-12-11', '15000.00', '7.50', '75.00', '0.00', '14000.00', 'Partial', NULL),
(15, 2, 2, 14, '30432370', '10000.00', '2026-11-11', '2026-11-09', '14000.00', '7.50', '750.00', '0.00', '4000.00', 'Partial', NULL),
(16, 4, 4, 15, '30432370', '8000.00', '2026-11-12', '2026-10-11', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(17, 4, 5, 16, '30432370', '8000.00', '2026-11-13', '2026-11-13', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(18, 4, 6, 17, '30432370', '8000.00', '2026-11-13', '2026-11-13', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(19, 2, 7, 18, '30432370', '14000.00', '2026-11-13', '2026-11-13', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(20, 4, 8, 19, '30432372', '8000.00', '2026-11-13', '2026-11-13', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(21, 4, 9, 20, '30432370', '8000.00', '2026-11-13', '2026-10-12', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(22, 1, 10, 21, '30432369', '14000.00', '2026-11-14', '2026-11-13', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(23, 1, 11, 22, '30432369', '14000.00', '2026-11-14', '2026-11-13', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(24, 1, 12, 23, '30432369', '14000.00', '2026-11-14', '2026-11-13', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(25, 1, 13, 24, '30432369', '14000.00', '2026-11-14', '2026-11-14', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(26, 1, 14, 25, '30432369', '14000.00', '2026-11-14', '2026-11-14', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(27, 3, 15, 26, '30432373', '15000.00', '2026-11-14', '2026-11-14', '15000.00', '7.50', '1125.00', '0.00', '0.00', 'Paid', 'First month'),
(28, 4, 9, 27, '30432370', '4000.00', '2026-11-14', '2026-11-12', '8000.00', '7.50', '300.00', '0.00', '4000.00', 'Paid', NULL),
(29, 4, 9, 28, '30432370', '4000.00', '2026-11-14', '2026-11-12', '8000.00', '7.50', '300.00', '0.00', '0.00', 'Paid', NULL),
(30, 1, 16, 29, '30432369', '14000.00', '2026-11-15', '2026-11-15', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(31, 2, 17, 30, '30432371', '14000.00', '2026-11-15', '2026-10-15', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(32, 2, 18, 31, '30432371', '14000.00', '2026-11-15', '2026-11-15', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(33, 4, 9, 32, '30432370', '4000.00', '2026-11-15', '2026-12-12', '8000.00', '7.50', '300.00', '0.00', '4000.00', 'Partial', NULL),
(34, 4, 9, 33, '30432370', '4000.00', '2026-11-15', '2026-12-12', '8000.00', '7.50', '300.00', '0.00', '4000.00', 'Paid', NULL),
(35, 4, 9, 34, '30432370', '4000.00', '2026-11-15', '2026-12-12', '8000.00', '7.50', '300.00', '0.00', '4000.00', 'Partial', NULL),
(36, 4, 19, 35, '30432372', '8000.00', '2026-11-15', '2026-11-15', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(37, 4, 20, 36, '30432372', '8000.00', '2026-11-15', '2026-11-15', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(38, 4, 21, 37, '30432372', '8000.00', '2026-11-15', '2026-10-15', '8000.00', '7.50', '600.00', '0.00', '0.00', 'Paid', 'First month'),
(39, 4, 21, 38, '30432372', '1000.00', '2026-11-15', '2026-11-15', '8000.00', '7.50', '75.00', '0.00', '7000.00', 'Partial', NULL),
(40, 4, 21, 39, '30432372', '1000.00', '2026-11-15', '2026-11-15', '8000.00', '7.50', '75.00', '0.00', '6000.00', 'Partial', NULL),
(41, 3, 22, 40, '30432370', '15000.00', '2026-11-15', '2026-09-14', '15000.00', '7.50', '1125.00', '0.00', '0.00', 'Paid', 'First month'),
(42, 3, 22, 41, '30432370', '5000.00', '2026-11-18', '2026-10-14', '15000.00', '7.50', '375.00', '0.00', '10000.00', 'Paid', NULL),
(43, 3, 22, 42, '30432370', '5000.00', '2026-11-18', '2026-10-14', '15000.00', '7.50', '375.00', '0.00', '5000.00', 'Partial', NULL);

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
(1, 'Pesa Mingi', 'unit 1', '1 bedroom', 'Kasarani - Mwiki road, garage', '10000.00', '14000.00', '14000.00', NULL, NULL, NULL, 'un-occupied'),
(2, 'Pesa Mingi', 'unit 2', '1 bedroom', 'Kasarani - Mwiki road, garage', '10000.00', '14000.00', '14000.00', '30432371', '2026-11-15', '2026-12-15', 'occupied'),
(3, 'Pesa Mingi', 'unit 3', '1 bedroom', 'Kasarani - Mwiki road, garage', '13000.00', '15000.00', '15000.00', '30432370', '2026-09-14', '2026-10-14', 'occupied'),
(4, 'Kisii Town', 'house 1', 'Studio', 'Off Kisii - kilgoris Road', '7000.00', '8000.00', '8000.00', '30432372', '2026-10-15', '2026-11-15', 'occupied'),
(5, 'kilimani', 'g1', 'Studio', 'ngong road', '13000.00', '5000.00', '5000.00', NULL, NULL, NULL, 'un-occupied'),
(6, 'kilimani', 'G2', '2 bedroom', 'ngong road', '20000.00', '17000.00', '17000.00', NULL, NULL, NULL, 'un-occupied');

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
(7, 2, 2, '30432370', '4000.00', 'Cash', NULL, '2026-11-10', '7.50', NULL, '30432368', NULL, '2026-11-10 20:47:29', 'Pending'),
(8, 3, 3, '30432371', '15000.00', 'Cash', NULL, '2026-11-11', '7.50', 'First month', '30432368', NULL, '2026-11-10 22:13:55', 'Pending'),
(9, 3, 3, '30432371', '15000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:16:07', 'Pending'),
(10, 3, 3, '30432371', '2000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:17:58', 'Pending'),
(11, 3, 3, '30432371', '2000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:18:07', 'Pending'),
(12, 3, 3, '30432371', '1000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:18:16', 'Pending'),
(13, 3, 3, '30432371', '11000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:21:58', 'Pending'),
(14, 2, 2, '30432370', '10000.00', 'Cash', NULL, '2026-11-11', '7.50', NULL, '30432368', NULL, '2026-11-10 22:47:46', 'Pending'),
(15, 4, 4, '30432370', '8000.00', 'Cash', NULL, '2026-11-12', '7.50', 'First month', '30432368', NULL, '2026-11-12 19:15:32', 'Pending'),
(16, 4, 5, '30432370', '8000.00', 'Cash', NULL, '2026-11-13', '7.50', 'First month', '30432368', NULL, '2026-11-12 22:47:45', 'Pending'),
(17, 4, 6, '30432370', '8000.00', 'Cash', NULL, '2026-11-13', '7.50', 'First month', '30432368', NULL, '2026-11-12 23:00:41', 'Pending'),
(18, 2, 7, '30432370', '14000.00', 'Cash', NULL, '2026-11-13', '7.50', 'First month', '30432368', NULL, '2026-11-12 23:15:46', 'Pending'),
(19, 4, 8, '30432372', '8000.00', 'Cash', NULL, '2026-11-13', '7.50', 'First month', '30432368', NULL, '2026-11-12 23:40:48', 'Pending'),
(20, 4, 9, '30432370', '8000.00', 'Cash', NULL, '2026-11-13', '7.50', 'First month', '30432368', NULL, '2026-11-13 00:10:03', 'Pending'),
(21, 1, 10, '30432369', '14000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432360', NULL, '2026-11-14 18:42:47', 'Pending'),
(22, 1, 11, '30432369', '14000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432360', NULL, '2026-11-14 18:50:11', 'Pending'),
(23, 1, 12, '30432369', '14000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432360', NULL, '2026-11-14 18:50:58', 'Pending'),
(24, 1, 13, '30432369', '14000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432360', NULL, '2026-11-14 18:52:57', 'Pending'),
(25, 1, 14, '30432369', '14000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432360', NULL, '2026-11-14 18:55:59', 'Pending'),
(26, 3, 15, '30432373', '15000.00', 'Cash', NULL, '2026-11-14', '7.50', 'First month', '30432368', NULL, '2026-11-14 19:52:49', 'Pending'),
(27, 4, 9, '30432370', '4000.00', 'Cash', NULL, '2026-11-14', '7.50', NULL, '30432368', NULL, '2026-11-14 20:58:37', 'Pending'),
(28, 4, 9, '30432370', '4000.00', 'Cash', NULL, '2026-11-14', '7.50', 'not received', NULL, NULL, '2026-11-14 21:00:57', 'Declined'),
(29, 1, 16, '30432369', '14000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 21:04:35', 'Pending'),
(30, 2, 17, '30432371', '14000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 21:05:26', 'Pending'),
(31, 2, 18, '30432371', '14000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 21:09:11', 'Pending'),
(32, 4, 9, '30432370', '4000.00', 'Cash', NULL, '2026-11-15', '7.50', 'not received', NULL, NULL, '2026-11-14 21:28:16', 'Declined'),
(33, 4, 9, '30432370', '4000.00', 'Cash', NULL, '2026-11-15', '7.50', NULL, '30432368', NULL, '2026-11-14 22:12:21', 'Pending'),
(34, 4, 9, '30432370', '4000.00', 'Cash', NULL, '2026-11-15', '7.50', 'did not receive', NULL, NULL, '2026-11-14 22:13:38', 'Declined'),
(35, 4, 19, '30432372', '8000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 23:11:29', 'Pending'),
(36, 4, 20, '30432372', '8000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 23:18:53', 'Pending'),
(37, 4, 21, '30432372', '8000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-14 23:59:13', 'Pending'),
(38, 4, 21, '30432372', '1000.00', 'Cash', NULL, '2026-11-15', '7.50', NULL, '30432368', NULL, '2026-11-15 00:10:49', 'Pending'),
(39, 4, 21, '30432372', '1000.00', 'Cash', NULL, '2026-11-15', '7.50', NULL, '30432368', NULL, '2026-11-15 00:16:40', 'Pending'),
(40, 3, 22, '30432370', '15000.00', 'Cash', NULL, '2026-11-15', '7.50', 'First month', '30432368', NULL, '2026-11-15 00:21:33', 'Pending'),
(41, 3, 22, '30432370', '5000.00', 'Cash', NULL, '2026-11-18', '7.50', NULL, '30432368', NULL, '2026-11-18 16:38:35', 'Pending'),
(42, 3, 22, '30432370', '5000.00', 'Cash', NULL, '2026-11-18', '7.50', 'not received', NULL, NULL, '2026-11-18 16:40:16', 'Declined');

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
-- Table structure for table `tenant_notifications`
--

CREATE TABLE `tenant_notifications` (
  `id` int(11) NOT NULL,
  `tenant_id` varchar(8) NOT NULL,
  `type` varchar(40) NOT NULL,
  `message` varchar(255) NOT NULL,
  `link` varchar(100) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `tenant_notifications`
--

INSERT INTO `tenant_notifications` (`id`, `tenant_id`, `type`, `message`, `link`, `is_read`, `created_at`) VALUES
(1, '30432370', 'payment_approved', 'Your payment of Kshs 4,000.00 was approved.', 'receipt.php?id=27', 1, '2026-11-14 20:59:14'),
(2, '30432370', 'payment_declined', 'Your payment was declined: not received', 'tenant_payments.php', 1, '2026-11-14 21:01:59'),
(3, '30432369', 'deposit_refunded', 'Your deposit refund of Kshs 14,000.00 has been processed.', NULL, 1, '2026-11-14 21:03:36'),
(4, '30432371', 'deposit_pending', 'Your deposit of Kshs 14,000.00 is being processed for refund.', 'tenant_dashboard.php', 1, '2026-11-14 21:06:42'),
(5, '30432371', 'deposit_refunded', 'Your deposit refund of Kshs 14,000.00 has been processed.', NULL, 1, '2026-11-14 21:07:28'),
(6, '30432370', 'payment_declined', 'Your payment was declined: not received', NULL, 1, '2026-11-14 21:28:45'),
(7, '30432370', 'maintenance_update', 'Your request \"TEST\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-11-14 21:28:59'),
(8, '30432373', 'deposit_pending', 'Your deposit of Kshs 15,000.00 is being processed for refund.', 'tenant_dashboard.php', 0, '2026-11-14 21:50:51'),
(9, '30432373', 'deposit_refunded', 'Your deposit refund of Kshs 10,000.00 has been processed.', NULL, 0, '2026-11-14 21:51:21'),
(10, '30432370', 'payment_approved', 'Your payment of Kshs 4,000.00 was approved.', 'receipt.php?id=33', 1, '2026-11-14 22:16:08'),
(11, '30432370', 'payment_declined', 'Your payment was declined: did not receive', NULL, 1, '2026-11-14 22:16:32'),
(12, '30432370', 'maintenance_update', 'Your request \"NEW\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-11-14 22:17:06'),
(13, '30432370', 'deposit_pending', 'Your deposit of Kshs 4,000.00 is being processed for refund.', NULL, 1, '2026-11-14 22:22:27'),
(14, '30432370', 'deposit_refunded', 'Your deposit refund of Kshs 3,000.00 has been processed.', NULL, 1, '2026-11-14 22:24:43'),
(15, '30432372', 'deposit_pending', 'Your deposit of Kshs 8,000.00 is being processed for refund.', NULL, 1, '2026-11-14 23:12:15'),
(16, '30432372', 'deposit_refunded', 'Your deposit refund of Kshs 8,000.00 has been processed.', NULL, 1, '2026-11-14 23:18:34'),
(17, '30432372', 'deposit_pending', 'Your deposit of Kshs 8,000.00 is being processed for refund.', NULL, 1, '2026-11-14 23:19:01'),
(18, '30432372', 'deposit_refunded', 'Your deposit refund of Kshs 6,000.00 has been processed.', NULL, 1, '2026-11-14 23:55:02'),
(19, '30432372', 'payment_approved', 'A payment of Kshs 1,000.00 was recorded on your account.', 'receipt.php?id=39', 1, '2026-11-15 00:16:40'),
(20, '30432372', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to Open.', 'tenant_maintenance.php', 1, '2026-11-15 00:17:51'),
(21, '30432372', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-11-15 00:17:59'),
(22, '30432372', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to Resolved.', 'tenant_maintenance.php', 0, '2026-11-16 20:13:43'),
(23, '30432370', 'payment_approved', 'Your payment of Kshs 5,000.00 was approved.', 'receipt.php?id=41', 1, '2026-11-18 16:39:32'),
(24, '30432370', 'payment_declined', 'Your payment was declined: not received', NULL, 1, '2026-11-18 16:41:34'),
(25, '30432369', 'deposit_pending', 'Your deposit of Kshs 14,000.00 is being processed for refund.', NULL, 1, '2026-11-18 16:47:16'),
(26, '30432369', 'deposit_refunded', 'Your deposit refund of Kshs 10,000.00 has been processed.', NULL, 1, '2026-11-18 16:49:09'),
(27, '30432371', 'deposit_payment_approved', 'Your deposit payment of Kshs 100.00 was approved. Deposit status: Partial.', 'tenant_deposit.php', 1, '2026-11-18 18:48:49'),
(28, '30432371', 'deposit_payment_declined', 'Your deposit payment request was declined: not received', 'tenant_deposit.php', 1, '2026-11-18 18:51:14'),
(29, '30432371', 'deposit_payment_declined', 'Your deposit payment request was declined: not received the payment', 'tenant_deposit.php', 1, '2026-11-18 19:06:07'),
(30, '30432371', 'move_out_notice_acknowledged', 'Your intended move-out date of 15 Jan 2027 has been acknowledged. Contact the property manager to complete move-out.', 'tenant_deposit.php', 1, '2026-11-18 19:14:36'),
(31, '30432371', 'deposit_payment_declined', 'Your deposit payment request was declined: not seen', 'tenant_deposit.php', 0, '2026-11-18 20:12:17');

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
('30432360', 'Bill', 'clinton', 'mogusi', '+254703837068', 'billcm10615@gmail.com', '$2y$10$C4q.mJsrrEjc69f2aPdogeznDwDQjcbUNgLMHiGIOVFDc4uM3aC7u', 'admin', 0, '2026-11-14 18:22:02', 1),
('30432368', 'James', 'Simanto', 'matara', '+254703837012', 'jms@gmail.com', '$2y$10$naQgODoExTy3fJDeZSyEVO/GGvx77HH/QImN7EkmWUVhsRpJP6XjS', 'admin', 0, '2024-08-21 23:04:11', 1),
('30432369', 'Milton', 'Atieno', '', '+254703837013', NULL, '$2y$10$bhWW0nrGwkM3M8uMII/EeuDRS38fIA/zKId1VKAmrVInYdhPsDepC', 'tenant', 0, '2026-11-10 17:41:33', 1),
('30432370', 'Clare', 'Mars', '', '+254703837014', NULL, '$2y$10$8EGQzUlyuGgJSmet11UxTueHkkYwNojwF8L6PybrtuVx6jJyss1ma', 'tenant', 0, '2026-11-10 19:10:25', 1),
('30432371', 'Bruce', 'Nyatigo', '', '+254703837015', NULL, '$2y$10$UsVnUaTMCpTg1wnAkwzQZeQm6GZG.juhwaK30rqDtmLNAJPNmiQwS', 'tenant', 0, '2026-11-10 19:11:00', 1),
('30432372', 'Lucy', 'Achieng', '', '+254703837016', NULL, '$2y$10$5K5yCOb4ehNvgB/ASR4nyOr6wge5rjx154IxDBfFx2kjwLCIqbM4e', 'tenant', 0, '2026-11-12 19:23:27', 1),
('30432373', 'John', 'Simanto', '', '+254703837017', NULL, '$2y$10$VBMPLnKEFyJlN/vuQOj3auX5/TZTO2PvpvCHq9Y5h.L1fBr1idUIq', 'tenant', 0, '2026-11-12 19:24:09', 1),
('30432374', 'Bruce', 'Wayne', '', '+254703837019', NULL, '$2y$10$KFgJgTg11QgPrHAPuiq0fe2LrElZBeJXk35p648wVDFFcAijeMUtS', 'tenant', 0, '2026-11-16 21:01:33', 1);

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
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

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
-- Indexes for table `deposit_payment_requests`
--
ALTER TABLE `deposit_payment_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_deposit_request_status` (`deposit_id`,`status`),
  ADD KEY `idx_deposit_request_tenant` (`tenant_id`,`status`);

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
-- Indexes for table `move_out_notices`
--
ALTER TABLE `move_out_notices`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_move_out_notice_status` (`status`,`intended_move_out_date`),
  ADD KEY `idx_move_out_notice_tenant` (`tenant_id`,`status`),
  ADD KEY `fk_move_out_notice_lease` (`lease_id`),
  ADD KEY `fk_move_out_notice_property` (`property_id`);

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
-- Indexes for table `tenant_notifications`
--
ALTER TABLE `tenant_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_tenant_unread` (`tenant_id`,`is_read`);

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=430;

--
-- AUTO_INCREMENT for table `deposits`
--
ALTER TABLE `deposits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `deposit_payment_requests`
--
ALTER TABLE `deposit_payment_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `leases`
--
ALTER TABLE `leases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `move_out_notices`
--
ALTER TABLE `move_out_notices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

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
-- AUTO_INCREMENT for table `tenant_notifications`
--
ALTER TABLE `tenant_notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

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
-- Constraints for table `deposit_payment_requests`
--
ALTER TABLE `deposit_payment_requests`
  ADD CONSTRAINT `fk_deposit_request_deposit` FOREIGN KEY (`deposit_id`) REFERENCES `deposits` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_deposit_request_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE;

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
-- Constraints for table `move_out_notices`
--
ALTER TABLE `move_out_notices`
  ADD CONSTRAINT `fk_move_out_notice_lease` FOREIGN KEY (`lease_id`) REFERENCES `leases` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_move_out_notice_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_move_out_notice_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE;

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

--
-- Constraints for table `tenant_notifications`
--
ALTER TABLE `tenant_notifications`
  ADD CONSTRAINT `fk_tnotif_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
