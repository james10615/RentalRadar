-- phpMyAdmin SQL Dump
-- version 5.0.4
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 12, 2026 at 01:24 AM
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
(1, '30432368', 'login', 'Signed in', '::1', '2026-12-04 18:16:41'),
(2, '30432368', 'property_added', 'Kisii Palace - unit 1', '::1', '2026-12-04 18:39:44'),
(3, '30432368', 'property_added', 'Kisii Palace - unit 2', '::1', '2026-12-04 18:44:29'),
(4, '30432368', 'tenant_registered', '30432369 Bruce Nyatigo', '::1', '2026-12-04 18:52:08'),
(5, '30432368', 'tenant_registered', '30432370 Brian Mars', '::1', '2026-12-04 18:52:45'),
(6, '30432368', 'tenant_registered', '30432371 Clare Simento', '::1', '2026-12-04 18:53:21'),
(7, '30432368', 'property_added', 'Kisii Palace - unit 3', '::1', '2026-12-04 18:55:21'),
(8, '30432368', 'tenant_registered', '30432372 James Otieno', '::1', '2026-12-04 18:56:45'),
(9, '30432368', 'tenancy_started', 'Property 3, tenant 30432369', '::1', '2026-12-04 19:35:56'),
(10, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 19:40:15'),
(11, '30432369', 'login', 'Signed in', '::1', '2026-12-04 19:40:22'),
(12, '30432369', 'login', 'Signed in', '::1', '2026-12-04 19:40:22'),
(13, '30432369', 'password_changed', 'Own password changed', '::1', '2026-12-04 19:40:50'),
(14, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 4,000.00', '::1', '2026-12-04 19:41:27'),
(15, '30432369', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 1,000.00', '::1', '2026-12-04 19:42:32'),
(16, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 19:43:21'),
(17, '30432368', 'login', 'Signed in', '::1', '2026-12-04 19:43:25'),
(18, '30432368', 'deposit_payment_approved', 'Deposit request #1 approved.', '::1', '2026-12-04 19:44:32'),
(19, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 19:44:55'),
(20, '30432369', 'login', 'Signed in', '::1', '2026-12-04 19:45:02'),
(21, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 19:45:46'),
(22, '30432368', 'login', 'Signed in', '::1', '2026-12-04 19:45:49'),
(23, '30432368', 'payment_approved', 'Receipt #2 approved by admin 30432368', '::1', '2026-12-04 19:46:13'),
(24, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 19:53:47'),
(25, '30432369', 'login', 'Signed in', '::1', '2026-12-04 19:53:53'),
(26, '30432369', 'maintenance_requested', 'Tenant 30432369 requested: PAINTING', '::1', '2026-12-04 19:56:15'),
(27, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 19:56:27'),
(28, '30432368', 'login', 'Signed in', '::1', '2026-12-04 19:56:31'),
(29, '30432368', 'maintenance_updated', 'Request #1 updated to In Progress', '::1', '2026-12-04 19:57:30'),
(30, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 19:57:42'),
(31, '30432369', 'login', 'Signed in', '::1', '2026-12-04 19:57:45'),
(32, '30432369', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2026-12-11', '::1', '2026-12-04 20:05:45'),
(33, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 20:06:12'),
(34, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:06:16'),
(35, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:07:10'),
(36, '30432369', 'login', 'Signed in', '::1', '2026-12-04 20:07:14'),
(37, '30432369', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 1,000.00', '::1', '2026-12-04 20:07:34'),
(38, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 20:08:13'),
(39, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:08:18'),
(40, '30432368', 'deposit_payment_approved', 'Deposit request #2 approved.', '::1', '2026-12-04 20:08:32'),
(41, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:08:39'),
(42, '30432369', 'login', 'Signed in', '::1', '2026-12-04 20:08:42'),
(43, '30432369', 'logout', 'Signed out', '::1', '2026-12-04 20:18:25'),
(44, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:18:32'),
(45, '30432368', 'tenancy_started', 'Property 1, tenant 30432370', '::1', '2026-12-04 20:33:06'),
(46, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:33:41'),
(47, '30432370', 'login', 'Signed in', '::1', '2026-12-04 20:33:45'),
(48, '30432370', 'profile_updated', 'Contact details changed', '::1', '2026-12-04 20:35:00'),
(49, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 20:37:00'),
(50, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:37:03'),
(51, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:41:02'),
(52, '30432370', 'login', 'Signed in', '::1', '2026-12-04 20:41:14'),
(53, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: PIPES', '::1', '2026-12-04 20:46:03'),
(54, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 20:46:07'),
(55, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:46:11'),
(56, '30432368', 'maintenance_updated', 'Request #2 updated to In Progress', '::1', '2026-12-04 20:46:38'),
(57, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:46:43'),
(58, '30432370', 'login', 'Signed in', '::1', '2026-12-04 20:46:48'),
(59, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 20:49:45'),
(60, '30432368', 'login', 'Signed in', '::1', '2026-12-04 20:49:53'),
(61, '30432368', 'maintenance_updated', 'Request #2 updated to In Progress', '::1', '2026-12-04 20:50:07'),
(62, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 20:50:13'),
(63, '30432370', 'login', 'Signed in', '::1', '2026-12-04 20:50:17'),
(64, '30432368', 'login', 'Signed in', '::1', '2026-12-04 22:15:07'),
(65, '30432368', 'maintenance_updated', 'Request #2 updated to Resolved', '::1', '2026-12-04 23:05:31'),
(66, '30432368', 'maintenance_updated', 'Request #1 updated to Resolved', '::1', '2026-12-04 23:05:52'),
(67, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:06:12'),
(68, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:06:15'),
(69, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: LEAKING PIPES', '::1', '2026-12-04 23:06:54'),
(70, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:07:00'),
(71, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:07:04'),
(72, '30432368', 'maintenance_dismissed', 'Admin dismissed open maintenance alert', '::1', '2026-12-04 23:08:32'),
(73, '30432368', 'maintenance_updated', 'Request #3 updated to In Progress', '::1', '2026-12-04 23:09:01'),
(74, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:09:21'),
(75, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:09:24'),
(76, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: WATER', '::1', '2026-12-04 23:10:42'),
(77, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:10:48'),
(78, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:10:52'),
(79, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:26:01'),
(80, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:26:05'),
(81, '30432370', 'maintenance_requested', 'Tenant 30432370 requested: NEW', '::1', '2026-12-04 23:26:15'),
(82, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:26:19'),
(83, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:26:23'),
(84, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-12-04 23:34:54'),
(85, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:35:00'),
(86, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:35:04'),
(87, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:40:26'),
(88, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:40:33'),
(89, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:51:30'),
(90, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:51:34'),
(91, '30432370', 'maintenance_message', 'Tenant 30432370 added an update to request #4', '::1', '2026-12-04 23:52:06'),
(92, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:52:30'),
(93, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:52:34'),
(94, '30432368', 'logout', 'Signed out', '::1', '2026-12-04 23:57:16'),
(95, '30432370', 'login', 'Signed in', '::1', '2026-12-04 23:57:22'),
(96, '30432370', 'logout', 'Signed out', '::1', '2026-12-04 23:57:37'),
(97, '30432368', 'login', 'Signed in', '::1', '2026-12-04 23:57:41'),
(98, '30432368', 'maintenance_updated', 'Request #4 updated to In Progress', '::1', '2026-12-05 00:01:23'),
(99, '30432368', 'logout', 'Signed out', '::1', '2026-12-05 00:01:29'),
(100, '30432370', 'login', 'Signed in', '::1', '2026-12-05 00:01:32'),
(101, '30432370', 'logout', 'Signed out', '::1', '2026-12-05 00:03:07'),
(102, '30432368', 'login', 'Signed in', '::1', '2026-12-05 00:03:10'),
(103, '30432368', 'maintenance_updated', 'Request #5 updated to Open', '::1', '2026-12-05 00:11:59'),
(104, '30432368', 'logout', 'Signed out', '::1', '2026-12-05 00:12:04'),
(105, '30432370', 'login', 'Signed in', '::1', '2026-12-05 00:12:07'),
(106, '30432370', 'maintenance_message', 'Tenant 30432370 added an update to request #5', '::1', '2026-12-05 00:12:26'),
(107, '30432370', 'logout', 'Signed out', '::1', '2026-12-05 00:12:36'),
(108, '30432368', 'login', 'Signed in', '::1', '2026-12-05 00:12:39'),
(109, '30432368', 'maintenance_updated', 'Request #5 updated to In Progress', '::1', '2026-12-05 00:13:32'),
(110, '30432368', 'logout', 'Signed out', '::1', '2026-12-05 00:13:36'),
(111, '30432370', 'login', 'Signed in', '::1', '2026-12-05 00:13:40'),
(112, '30432370', 'logout', 'Signed out', '::1', '2026-12-05 00:13:57'),
(113, '30432370', 'login', 'Signed in', '::1', '2026-12-05 00:14:05'),
(114, '30432370', 'maintenance_message', 'Tenant 30432370 added an update to request #5', '::1', '2026-12-05 00:14:19'),
(115, '30432370', 'logout', 'Signed out', '::1', '2026-12-05 00:14:23'),
(116, '30432368', 'login', 'Signed in', '::1', '2026-12-05 00:14:26'),
(117, '30432368', 'maintenance_updated', 'Request #5 updated to Resolved', '::1', '2026-12-05 00:14:49'),
(118, '30432368', 'logout', 'Signed out', '::1', '2026-12-05 00:14:58'),
(119, '30432370', 'login', 'Signed in', '::1', '2026-12-05 00:15:01'),
(120, '30432368', 'login', 'Signed in', '::1', '2026-12-07 10:32:50'),
(121, '30432368', 'maintenance_updated', 'Request #4: In Progress + message', '::1', '2026-12-07 10:38:07'),
(122, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 10:38:30'),
(123, '30432370', 'login', 'Signed in', '::1', '2026-12-07 10:38:33'),
(124, '30432370', 'maintenance_message', 'Tenant 30432370 on request #4', '::1', '2026-12-07 10:49:41'),
(125, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 10:49:50'),
(126, '30432368', 'login', 'Signed in', '::1', '2026-12-07 10:49:54'),
(127, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 10:56:16'),
(128, '30432370', 'login', 'Signed in', '::1', '2026-12-07 10:56:20'),
(129, '30432370', 'maintenance_message', 'Tenant 30432370 on request #4', '::1', '2026-12-07 10:58:31'),
(130, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 10:58:38'),
(131, '30432368', 'login', 'Signed in', '::1', '2026-12-07 10:58:44'),
(132, '30432368', 'maintenance_updated', 'Request #4: In Progress + message', '::1', '2026-12-07 11:00:14'),
(133, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 11:00:20'),
(134, '30432370', 'login', 'Signed in', '::1', '2026-12-07 11:00:23'),
(135, '30432368', 'login', 'Signed in', '::1', '2026-12-07 16:37:42'),
(136, '30432368', 'maintenance_updated', 'Request #4: In Progress + message', '::1', '2026-12-07 17:40:55'),
(137, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 17:41:05'),
(138, '30432370', 'login', 'Signed in', '::1', '2026-12-07 17:41:17'),
(139, '30432370', 'maintenance_message', 'Tenant 30432370 on request #4', '::1', '2026-12-07 17:41:39'),
(140, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 17:41:52'),
(141, '30432368', 'login', 'Signed in', '::1', '2026-12-07 17:41:59'),
(142, '30432368', 'maintenance_updated', 'Request #4: Resolved', '::1', '2026-12-07 17:42:40'),
(143, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 17:43:08'),
(144, '30432370', 'login', 'Signed in', '::1', '2026-12-07 17:43:12'),
(145, '30432370', 'maintenance_reopened', 'Tenant 30432370 on request #4', '::1', '2026-12-07 17:43:57'),
(146, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 17:44:04'),
(147, '30432368', 'login', 'Signed in', '::1', '2026-12-07 17:44:08'),
(148, '30432368', 'maintenance_updated', 'Request #4: Resolved', '::1', '2026-12-07 17:44:52'),
(149, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 18:30:48'),
(150, '30432370', 'login', 'Signed in', '::1', '2026-12-07 18:30:56'),
(151, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 18:34:55'),
(152, '30432368', 'login', 'Signed in', '::1', '2026-12-07 18:35:01'),
(153, '30432368', 'tenant_deactivated', '30432371 Clare Simento', '::1', '2026-12-07 19:01:21'),
(154, '30432368', 'tenant_activated', '30432371 Clare Simento', '::1', '2026-12-07 19:01:36'),
(155, '30432368', 'maintenance_updated', 'Request #3: In Progress + message', '::1', '2026-12-07 20:30:28'),
(156, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 20:30:36'),
(157, '30432370', 'login', 'Signed in', '::1', '2026-12-07 20:30:39'),
(158, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-07 20:32:11'),
(159, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 20:48:24'),
(160, '30432368', 'login', 'Signed in', '::1', '2026-12-07 20:48:31'),
(161, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 21:15:00'),
(162, '30432370', 'login', 'Signed in', '::1', '2026-12-07 21:15:08'),
(163, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 21:15:28'),
(164, '30432368', 'login', 'Signed in', '::1', '2026-12-07 21:15:33'),
(165, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 21:50:30'),
(166, '30432370', 'login', 'Signed in', '::1', '2026-12-07 21:50:35'),
(167, '30432370', 'tenant_payment_request', 'Tenant 30432370 requested payment of 1,000.00', '::1', '2026-12-07 21:59:36'),
(168, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 22:29:54'),
(169, '30432368', 'login', 'Signed in', '::1', '2026-12-07 22:30:03'),
(170, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 22:34:54'),
(171, '30432370', 'login', 'Signed in', '::1', '2026-12-07 22:35:03'),
(172, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 22:36:56'),
(173, '30432368', 'login', 'Signed in', '::1', '2026-12-07 22:37:01'),
(174, '30432368', 'payment_approved', 'Receipt #4 approved by admin 30432368', '::1', '2026-12-07 22:37:15'),
(175, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 22:37:27'),
(176, '30432370', 'login', 'Signed in', '::1', '2026-12-07 22:37:30'),
(177, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 22:45:55'),
(178, '30432368', 'login', 'Signed in', '::1', '2026-12-07 22:46:30'),
(179, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 23:38:01'),
(180, '30432370', 'login', 'Signed in', '::1', '2026-12-07 23:38:04'),
(181, '30432370', 'logout', 'Signed out', '::1', '2026-12-07 23:39:43'),
(182, '30432368', 'login', 'Signed in', '::1', '2026-12-07 23:39:47'),
(183, '30432368', 'logout', 'Signed out', '::1', '2026-12-07 23:40:27'),
(184, '30432370', 'login', 'Signed in', '::1', '2026-12-07 23:40:31'),
(185, '30432370', 'logout', 'Signed out', '::1', '2026-12-08 00:01:35'),
(186, '30432370', 'login', 'Signed in', '::1', '2026-12-08 00:01:38'),
(187, '30432370', 'logout', 'Signed out', '::1', '2026-12-08 00:01:46'),
(188, '30432368', 'login', 'Signed in', '::1', '2026-12-08 00:01:50'),
(189, '30432368', 'logout', 'Signed out', '::1', '2026-12-08 00:26:08'),
(190, '30432370', 'login', 'Signed in', '::1', '2026-12-08 00:26:12'),
(191, '30432370', 'logout', 'Signed out', '::1', '2026-12-08 00:31:14'),
(192, '30432368', 'login', 'Signed in', '::1', '2026-12-08 00:31:22'),
(193, '30432368', 'logout', 'Signed out', '::1', '2026-12-08 00:35:58'),
(194, '30432368', 'login', 'Signed in', '::1', '2026-12-09 14:05:51'),
(195, '30432368', 'deposit_paid', 'Deposit #2 updated. Paid: 5000. Status: Paid', '::1', '2026-12-09 15:32:21'),
(196, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 15:34:24'),
(197, '30432370', 'login', 'Signed in', '::1', '2026-12-09 15:34:32'),
(198, '30432370', 'logout', 'Signed out', '::1', '2026-12-09 15:37:30'),
(199, '30432368', 'login', 'Signed in', '::1', '2026-12-09 15:37:43'),
(200, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 16:30:57'),
(201, '30432369', 'login', 'Signed in', '::1', '2026-12-09 16:31:05'),
(202, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 1,000.00', '::1', '2026-12-09 16:31:48'),
(203, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 16:31:52'),
(204, '30432368', 'login', 'Signed in', '::1', '2026-12-09 16:32:00'),
(205, '30432368', 'payment_approved', 'Receipt #5 approved by admin 30432368', '::1', '2026-12-09 16:34:36'),
(206, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 16:42:49'),
(207, '30432368', 'login', 'Signed in', '::1', '2026-12-09 16:42:57'),
(208, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 17:29:37'),
(209, '30432369', 'login', 'Signed in', '::1', '2026-12-09 17:29:42'),
(210, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 1,000.00', '::1', '2026-12-09 17:31:04'),
(211, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 17:31:09'),
(212, '30432368', 'login', 'Signed in', '::1', '2026-12-09 17:31:18'),
(213, '30432368', 'payment_approved', 'Receipt #6 approved by admin 30432368', '::1', '2026-12-09 17:34:48'),
(214, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 17:35:07'),
(215, '30432369', 'login', 'Signed in', '::1', '2026-12-09 17:35:12'),
(216, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 17:42:26'),
(217, '30432368', 'login', 'Signed in', '::1', '2026-12-09 17:42:35'),
(218, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 18:49:04'),
(219, '30432369', 'login', 'Signed in', '::1', '2026-12-09 18:49:10'),
(220, '30432369', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2026-12-17', '::1', '2026-12-09 19:25:30'),
(221, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 19:25:37'),
(222, '30432368', 'login', 'Signed in', '::1', '2026-12-09 19:25:42'),
(223, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 19:26:09'),
(224, '30432369', 'login', 'Signed in', '::1', '2026-12-09 19:26:14'),
(225, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 19:39:29'),
(226, '30432368', 'login', 'Signed in', '::1', '2026-12-09 19:39:35'),
(227, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 21:24:50'),
(228, '30432369', 'login', 'Signed in', '::1', '2026-12-09 21:24:54'),
(229, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 21:49:47'),
(230, '30432368', 'login', 'Signed in', '::1', '2026-12-09 21:49:56'),
(231, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 21:51:48'),
(232, '30432369', 'login', 'Signed in', '::1', '2026-12-09 21:51:53'),
(233, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 22:04:32'),
(234, '30432368', 'login', 'Signed in', '::1', '2026-12-09 22:04:41'),
(235, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 22:04:57'),
(236, '30432369', 'login', 'Signed in', '::1', '2026-12-09 22:05:01'),
(237, '30432369', 'logout', 'Signed out', '::1', '2026-12-09 23:11:32'),
(238, '30432370', 'login', 'Signed in', '::1', '2026-12-09 23:11:41'),
(239, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-09 23:12:43'),
(240, '30432370', 'logout', 'Signed out', '::1', '2026-12-09 23:12:55'),
(241, '30432368', 'login', 'Signed in', '::1', '2026-12-09 23:13:02'),
(242, '30432368', 'maintenance_updated', 'Request #3: Open', '::1', '2026-12-09 23:19:54'),
(243, '30432368', 'maintenance_updated', 'Request #3: In Progress', '::1', '2026-12-09 23:20:00'),
(244, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 23:24:09'),
(245, '30432370', 'login', 'Signed in', '::1', '2026-12-09 23:24:15'),
(246, '30432370', 'logout', 'Signed out', '::1', '2026-12-09 23:26:02'),
(247, '30432368', 'login', 'Signed in', '::1', '2026-12-09 23:26:10'),
(248, '30432368', 'logout', 'Signed out', '::1', '2026-12-09 23:46:30'),
(249, '30432370', 'login', 'Signed in', '::1', '2026-12-09 23:46:35'),
(250, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-09 23:47:06'),
(251, '30432370', 'logout', 'Signed out', '::1', '2026-12-09 23:47:29'),
(252, '30432368', 'login', 'Signed in', '::1', '2026-12-09 23:47:34'),
(253, '30432368', 'maintenance_updated', 'Request #3: In Progress + message', '::1', '2026-12-10 00:00:54'),
(254, '30432368', 'logout', 'Signed out', '::1', '2026-12-10 00:01:04'),
(255, '30432370', 'login', 'Signed in', '::1', '2026-12-10 00:01:09'),
(256, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-10 00:09:46'),
(257, '30432370', 'logout', 'Signed out', '::1', '2026-12-10 00:10:00'),
(258, '30432368', 'login', 'Signed in', '::1', '2026-12-10 00:10:05'),
(259, '30432368', 'maintenance_updated', 'Request #3: In Progress + message', '::1', '2026-12-10 00:10:30'),
(260, '30432368', 'logout', 'Signed out', '::1', '2026-12-10 00:10:49'),
(261, '30432370', 'login', 'Signed in', '::1', '2026-12-10 00:10:55'),
(262, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-10 00:19:00'),
(263, '30432370', 'logout', 'Signed out', '::1', '2026-12-10 00:19:06'),
(264, '30432368', 'login', 'Signed in', '::1', '2026-12-10 00:19:13'),
(265, '30432368', 'maintenance_updated', 'Request #3: In Progress + message', '::1', '2026-12-10 00:20:17'),
(266, '30432368', 'logout', 'Signed out', '::1', '2026-12-10 00:20:57'),
(267, '30432370', 'login', 'Signed in', '::1', '2026-12-10 00:21:02'),
(268, '30432370', 'logout', 'Signed out', '::1', '2026-12-10 00:22:54'),
(269, '30432368', 'login', 'Signed in', '::1', '2026-12-10 00:22:58'),
(270, '30432368', 'maintenance_updated', 'Request #3: In Progress + message', '::1', '2026-12-10 00:23:11'),
(271, '30432368', 'logout', 'Signed out', '::1', '2026-12-10 00:23:19'),
(272, '30432370', 'login', 'Signed in', '::1', '2026-12-10 00:23:24'),
(273, '30432370', 'maintenance_message', 'Tenant 30432370 on request #3', '::1', '2026-12-10 00:28:01'),
(274, '30432370', 'logout', 'Signed out', '::1', '2026-12-10 00:28:09'),
(275, '30432368', 'login', 'Signed in', '::1', '2026-12-10 00:28:23'),
(276, '30432368', 'logout', 'Signed out', '::1', '2026-12-10 00:34:20'),
(277, '30432370', 'login', 'Signed in', '::1', '2026-12-10 00:34:26'),
(278, '30432370', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2026-12-31', '::1', '2026-12-10 00:34:48'),
(279, '30432370', 'logout', 'Signed out', '::1', '2026-12-10 00:34:53'),
(280, '30432368', 'login', 'Signed in', '::1', '2026-12-10 00:34:58'),
(281, '30432370', 'login', 'Signed in', '::1', '2026-12-11 15:56:59'),
(282, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 15:57:43'),
(283, '30432369', 'login', 'Signed in', '::1', '2026-12-11 15:57:49'),
(284, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 1,000.00', '::1', '2026-12-11 15:58:28'),
(285, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 15:58:35'),
(286, '30432368', 'login', 'Signed in', '::1', '2026-12-11 15:58:41'),
(287, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 16:04:13'),
(288, '30432369', 'login', 'Signed in', '::1', '2026-12-11 16:04:17'),
(289, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 1,000.00', '::1', '2026-12-11 16:04:59'),
(290, '30432369', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 500.00', '::1', '2026-12-11 16:05:27'),
(291, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 16:05:38'),
(292, '30432368', 'login', 'Signed in', '::1', '2026-12-11 16:05:44'),
(293, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 16:07:23'),
(294, '30432369', 'login', 'Signed in', '::1', '2026-12-11 16:07:37'),
(295, '30432369', 'maintenance_requested', 'Tenant 30432369 requested: [Electrical]', '::1', '2026-12-11 16:09:57'),
(296, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 16:10:15'),
(297, '30432368', 'login', 'Signed in', '::1', '2026-12-11 16:10:20'),
(298, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 16:34:44'),
(299, '30432369', 'login', 'Signed in', '::1', '2026-12-11 16:34:48'),
(300, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 16:47:47'),
(301, '30432368', 'login', 'Signed in', '::1', '2026-12-11 16:47:51'),
(302, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 16:50:30'),
(303, '30432369', 'login', 'Signed in', '::1', '2026-12-11 16:50:38'),
(304, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 16:55:50'),
(305, '30432370', 'login', 'Signed in', '::1', '2026-12-11 16:55:55'),
(306, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 16:56:31'),
(307, '30432369', 'login', 'Signed in', '::1', '2026-12-11 16:56:35'),
(308, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 16:57:26'),
(309, '30432368', 'login', 'Signed in', '::1', '2026-12-11 16:57:31'),
(310, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 17:10:27'),
(311, '30432369', 'login', 'Signed in', '::1', '2026-12-11 17:10:36'),
(312, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 17:11:32'),
(313, '30432370', 'login', 'Signed in', '::1', '2026-12-11 17:11:36'),
(314, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 17:12:06'),
(315, '30432368', 'login', 'Signed in', '::1', '2026-12-11 17:12:17'),
(316, '30432368', 'tenant_registered', '30432373 Bradley Wasira', '::1', '2026-12-11 17:52:20'),
(317, '30432368', 'property_added', 'Kisii Palace - unit 4', '::1', '2026-12-11 17:53:22'),
(318, '30432368', 'tenancy_started', 'Property 2, tenant 30432371', '::1', '2026-12-11 17:54:04'),
(319, '30432368', 'payment_approved', 'Receipt #8 approved by admin 30432368', '::1', '2026-12-11 18:28:23'),
(320, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 18:28:53'),
(321, '30432369', 'login', 'Signed in', '::1', '2026-12-11 18:29:05'),
(322, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 18:29:47'),
(323, '30432368', 'login', 'Signed in', '::1', '2026-12-11 18:29:52'),
(324, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 18:54:42'),
(325, '30432369', 'login', 'Signed in', '::1', '2026-12-11 18:54:50'),
(326, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 18:55:10'),
(327, '30432368', 'login', 'Signed in', '::1', '2026-12-11 18:55:16'),
(328, '30432368', 'payment_approved', 'Receipt #7 approved by admin 30432368', '::1', '2026-12-11 18:55:37'),
(329, '30432368', 'tenancy_started', 'Property 4, tenant 30432372', '::1', '2026-12-11 18:57:00'),
(330, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 18:58:49'),
(331, '30432372', 'login', 'Signed in', '::1', '2026-12-11 18:58:53'),
(332, '30432372', 'tenant_payment_request', 'Tenant 30432372 requested payment of 7,000.00', '::1', '2026-12-11 18:59:18'),
(333, '30432372', 'logout', 'Signed out', '::1', '2026-12-11 18:59:26'),
(334, '30432368', 'login', 'Signed in', '::1', '2026-12-11 18:59:31'),
(335, '30432368', 'payment_approved', 'Receipt #11 approved by admin 30432368', '::1', '2026-12-11 18:59:46'),
(336, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 19:00:25'),
(337, '30432372', 'login', 'Signed in', '::1', '2026-12-11 19:00:33'),
(338, '30432372', 'logout', 'Signed out', '::1', '2026-12-11 19:01:12'),
(339, '30432368', 'login', 'Signed in', '::1', '2026-12-11 19:01:20'),
(340, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 19:02:29'),
(341, '30432372', 'login', 'Signed in', '::1', '2026-12-11 19:02:36'),
(342, '30432372', 'logout', 'Signed out', '::1', '2026-12-11 19:02:50'),
(343, '30432368', 'login', 'Signed in', '::1', '2026-12-11 19:02:55'),
(344, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 19:10:36'),
(345, '30432372', 'login', 'Signed in', '::1', '2026-12-11 19:10:41'),
(346, '30432372', 'logout', 'Signed out', '::1', '2026-12-11 19:12:32'),
(347, '30432370', 'login', 'Signed in', '::1', '2026-12-11 19:12:37'),
(348, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 19:12:44'),
(349, '30432369', 'login', 'Signed in', '::1', '2026-12-11 19:12:48'),
(350, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 19:14:54'),
(351, '30432372', 'login', 'Signed in', '::1', '2026-12-11 19:21:27'),
(352, '30432372', 'logout', 'Signed out', '::1', '2026-12-11 19:28:07'),
(353, '30432369', 'login', 'Signed in', '::1', '2026-12-11 19:28:10'),
(354, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 19:28:31'),
(355, '30432368', 'login', 'Signed in', '::1', '2026-12-11 19:28:35'),
(356, '30432368', 'deposit_payment_approved', 'Deposit request #3 approved.', '::1', '2026-12-11 19:37:24'),
(357, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 20:01:59'),
(358, '30432370', 'login', 'Signed in', '::1', '2026-12-11 20:02:04'),
(359, '30432370', 'move_out_notice_withdrawn', 'Tenant withdrew move-out notice #3', '::1', '2026-12-11 20:03:03'),
(360, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 20:03:08'),
(361, '30432368', 'login', 'Signed in', '::1', '2026-12-11 20:03:13'),
(362, '30432368', 'tenant_deactivated', '30432373 Bradley Wasira', '::1', '2026-12-11 20:06:51'),
(363, '30432368', 'tenant_registered', '30432374 Milton Simanto', '::1', '2026-12-11 20:08:09'),
(364, '30432368', 'property_added', 'Kisii Palace - unit 5', '::1', '2026-12-11 20:09:03'),
(365, '30432368', 'property_added', 'Kisii Palace - unit 6', '::1', '2026-12-11 20:10:13'),
(366, '30432368', 'tenancy_started', 'Property 5, tenant 30432373', '::1', '2026-12-11 20:14:14'),
(367, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 20:23:48'),
(368, '30432370', 'login', 'Signed in', '::1', '2026-12-11 20:23:53'),
(369, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 20:38:22'),
(370, '30432369', 'login', 'Signed in', '::1', '2026-12-11 20:38:28'),
(371, '30432369', 'deposit_payment_requested', 'Tenant requested deposit payment of Kshs 500.00', '::1', '2026-12-11 20:39:29'),
(372, '30432369', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2026-12-18', '::1', '2026-12-11 20:40:05'),
(373, '30432369', 'maintenance_message', 'Tenant 30432369 on request #6', '::1', '2026-12-11 20:40:33'),
(374, '30432369', 'tenant_payment_request', 'Tenant 30432369 requested payment of 1,000.00', '::1', '2026-12-11 20:41:41'),
(375, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 20:41:53'),
(376, '30432370', 'login', 'Signed in', '::1', '2026-12-11 20:44:56'),
(377, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 20:45:21'),
(378, '30432368', 'login', 'Signed in', '::1', '2026-12-11 20:45:25'),
(379, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 20:47:36'),
(380, '30432369', 'login', 'Signed in', '::1', '2026-12-11 20:47:41'),
(381, '30432369', 'move_out_notice_withdrawn', 'Tenant withdrew move-out notice #4', '::1', '2026-12-11 20:52:38'),
(382, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 20:52:45'),
(383, '30432368', 'login', 'Signed in', '::1', '2026-12-11 20:52:50'),
(384, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 21:05:19'),
(385, '30432369', 'login', 'Signed in', '::1', '2026-12-11 21:05:22'),
(386, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 21:07:48'),
(387, '30432368', 'login', 'Signed in', '::1', '2026-12-11 21:07:56'),
(388, '30432368', 'move_out', 'Property 2, moved out 2026-12-12', '::1', '2026-12-11 21:37:02'),
(389, '30432368', 'move_out', 'Property 1, moved out 2026-12-12', '::1', '2026-12-11 21:40:07'),
(390, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 21:45:21'),
(391, '30432370', 'login', 'Signed in', '::1', '2026-12-11 21:45:24'),
(392, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 21:50:16'),
(393, '30432368', 'login', 'Signed in', '::1', '2026-12-11 21:50:24'),
(394, '30432368', 'deposit_refunded', 'Deposit #2 refunded. Deductions: 3000', '::1', '2026-12-11 21:51:25'),
(395, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 21:51:59'),
(396, '30432370', 'login', 'Signed in', '::1', '2026-12-11 21:52:03'),
(397, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 22:13:13'),
(398, '30432368', 'login', 'Signed in', '::1', '2026-12-11 22:13:18'),
(399, '30432368', 'tenancy_started', 'Property 2, tenant 30432370', '::1', '2026-12-11 22:13:50'),
(400, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 22:14:11'),
(401, '30432370', 'login', 'Signed in', '::1', '2026-12-11 22:14:16'),
(402, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 22:19:03'),
(403, '30432368', 'login', 'Signed in', '::1', '2026-12-11 22:19:10'),
(404, '30432368', 'expense_added', 'Repairs & Maintenance - Kshs 5,000.00', '::1', '2026-12-11 22:24:05'),
(405, '30432368', 'maintenance_updated', 'Request #6: Open + message', '::1', '2026-12-11 22:43:37'),
(406, '30432368', 'maintenance_updated', 'Request #6: In Progress', '::1', '2026-12-11 22:43:39'),
(407, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 22:43:58'),
(408, '30432369', 'login', 'Signed in', '::1', '2026-12-11 22:44:02'),
(409, '30432369', 'maintenance_message', 'Tenant 30432369 on request #6', '::1', '2026-12-11 22:44:23'),
(410, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 22:44:28'),
(411, '30432368', 'login', 'Signed in', '::1', '2026-12-11 22:44:33'),
(412, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 22:46:03'),
(413, '30432369', 'login', 'Signed in', '::1', '2026-12-11 22:46:08'),
(414, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 22:52:53'),
(415, '30432368', 'login', 'Signed in', '::1', '2026-12-11 22:53:02'),
(416, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 22:55:30'),
(417, '30432369', 'login', 'Signed in', '::1', '2026-12-11 22:55:34'),
(418, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 22:56:33'),
(419, '30432368', 'login', 'Signed in', '::1', '2026-12-11 22:56:37'),
(420, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:03:51'),
(421, '30432369', 'login', 'Signed in', '::1', '2026-12-11 23:03:55'),
(422, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 23:27:11'),
(423, '30432369', 'login', 'Signed in', '::1', '2026-12-11 23:27:22'),
(424, '30432369', 'logout', 'Signed out', '::1', '2026-12-11 23:27:30'),
(425, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:27:37'),
(426, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:28:36'),
(427, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:28:39'),
(428, '30432370', 'move_out_notice_submitted', 'Tenant submitted intended move-out date: 2026-12-12', '::1', '2026-12-11 23:29:08'),
(429, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:29:25'),
(430, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:29:30'),
(431, '30432368', 'deposit_payment_approved', 'Deposit request #4 approved.', '::1', '2026-12-11 23:29:56'),
(432, '30432368', 'move_out', 'Property 2, moved out 2026-12-12', '::1', '2026-12-11 23:30:36'),
(433, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:31:31'),
(434, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:31:36'),
(435, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:32:19'),
(436, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:32:23'),
(437, '30432368', 'payment_approved', 'Receipt #14 approved by admin 30432368', '::1', '2026-12-11 23:32:45'),
(438, '30432368', 'tenancy_started', 'Property 1, tenant 30432370', '::1', '2026-12-11 23:33:57'),
(439, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:34:40'),
(440, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:34:44'),
(441, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:35:50'),
(442, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:35:56'),
(443, '30432368', 'deposit_refunded', 'Deposit #6 refunded. Deductions: 0', '::1', '2026-12-11 23:41:04'),
(444, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:41:30'),
(445, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:41:34'),
(446, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:48:55'),
(447, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:49:05'),
(448, '30432368', 'move_out', 'Property 1, moved out 2026-12-12', '::1', '2026-12-11 23:49:45'),
(449, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:49:54'),
(450, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:49:59'),
(451, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:50:12'),
(452, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:50:17'),
(453, '30432368', 'deposit_refunded', 'Deposit #7 refunded. Deductions: 0', '::1', '2026-12-11 23:50:31'),
(454, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:51:29'),
(455, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:51:35'),
(456, '30432370', 'logout', 'Signed out', '::1', '2026-12-11 23:52:40'),
(457, '30432368', 'login', 'Signed in', '::1', '2026-12-11 23:52:50'),
(458, '30432368', 'tenancy_started', 'Property 2, tenant 30432370', '::1', '2026-12-11 23:53:35'),
(459, '30432368', 'logout', 'Signed out', '::1', '2026-12-11 23:55:30'),
(460, '30432370', 'login', 'Signed in', '::1', '2026-12-11 23:55:37'),
(461, '30432368', 'login', 'Signed in', '::1', '2026-12-12 00:10:40');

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
('notif_cleanup_last_run', '2026-12-11 21:59:31');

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
(1, 1, 3, '30432369', '7000.00', '3000.00', '2026-12-11', '2026-12-12 02:29:56', 'Cash', NULL, 'Partial', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-12-04 19:35:56'),
(2, 2, 1, '30432370', '10000.00', '10000.00', '2026-12-09', '2026-12-09 18:32:21', 'Cash', NULL, 'Refunded', '3000.00', 'Painting', '7000.00', '2026-12-12', '2026-12-12 00:51:25', 'Cash', NULL, '2026-12-04 20:33:05'),
(3, 3, 2, '30432371', '10000.00', '0.00', '2026-12-11', NULL, 'Cash', NULL, 'Pending', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-12-11 17:54:04'),
(4, 4, 4, '30432372', '7000.00', '7000.00', '2026-12-11', NULL, 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-12-11 18:57:00'),
(5, 5, 5, '30432373', '14000.00', '14000.00', '2026-12-11', NULL, 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-12-11 20:14:14'),
(6, 6, 2, '30432370', '10000.00', '10000.00', '2026-12-12', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '10000.00', '2026-12-12', '2026-12-12 02:41:04', 'Cash', NULL, '2026-12-11 22:13:50'),
(7, 7, 1, '30432370', '10000.00', '10000.00', '2026-12-12', NULL, 'Cash', NULL, 'Refunded', '0.00', '', '10000.00', '2026-12-12', '2026-12-12 02:50:31', 'Cash', NULL, '2026-12-11 23:33:57'),
(8, 8, 2, '30432370', '10000.00', '10000.00', '2026-12-12', NULL, 'Cash', NULL, 'Paid', '0.00', NULL, '0.00', NULL, NULL, NULL, NULL, '2026-12-11 23:53:35');

--
-- Triggers `deposits`
--
DELIMITER $$
CREATE TRIGGER `cap_deposits_insert` BEFORE INSERT ON `deposits` FOR EACH ROW BEGIN
    IF NEW.deduction_reason IS NOT NULL AND NEW.deduction_reason <> '' THEN
        SET NEW.deduction_reason = CONCAT(UPPER(LEFT(NEW.deduction_reason,1)), SUBSTRING(NEW.deduction_reason,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_deposits_update` BEFORE UPDATE ON `deposits` FOR EACH ROW BEGIN
    IF NEW.deduction_reason IS NOT NULL AND NEW.deduction_reason <> '' THEN
        SET NEW.deduction_reason = CONCAT(UPPER(LEFT(NEW.deduction_reason,1)), SUBSTRING(NEW.deduction_reason,2));
    END IF;
END
$$
DELIMITER ;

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
(1, 1, '30432369', '1000.00', '2026-12-04', 'Cash', NULL, NULL, 'Approved', '30432368', '2026-12-04 22:44:32', NULL, '2026-12-04 19:42:32'),
(2, 1, '30432369', '1000.00', '2026-12-04', 'Cash', NULL, NULL, 'Approved', '30432368', '2026-12-04 23:08:32', NULL, '2026-12-04 20:07:34'),
(3, 1, '30432369', '500.00', '2026-12-11', 'Cash', NULL, NULL, 'Approved', '30432368', '2026-12-11 22:37:24', NULL, '2026-12-11 16:05:27'),
(4, 1, '30432369', '500.00', '2026-12-11', 'Cash', NULL, NULL, 'Approved', '30432368', '2026-12-12 02:29:56', NULL, '2026-12-11 20:39:29');

--
-- Triggers `deposit_payment_requests`
--
DELIMITER $$
CREATE TRIGGER `cap_deposit_requests_insert` BEFORE INSERT ON `deposit_payment_requests` FOR EACH ROW BEGIN
    IF NEW.notes IS NOT NULL AND NEW.notes <> '' THEN
        SET NEW.notes = CONCAT(UPPER(LEFT(NEW.notes,1)), SUBSTRING(NEW.notes,2));
    END IF;
    IF NEW.decline_reason IS NOT NULL AND NEW.decline_reason <> '' THEN
        SET NEW.decline_reason = CONCAT(UPPER(LEFT(NEW.decline_reason,1)), SUBSTRING(NEW.decline_reason,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_deposit_requests_update` BEFORE UPDATE ON `deposit_payment_requests` FOR EACH ROW BEGIN
    IF NEW.notes IS NOT NULL AND NEW.notes <> '' THEN
        SET NEW.notes = CONCAT(UPPER(LEFT(NEW.notes,1)), SUBSTRING(NEW.notes,2));
    END IF;
    IF NEW.decline_reason IS NOT NULL AND NEW.decline_reason <> '' THEN
        SET NEW.decline_reason = CONCAT(UPPER(LEFT(NEW.decline_reason,1)), SUBSTRING(NEW.decline_reason,2));
    END IF;
END
$$
DELIMITER ;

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
(1, 1, 'Repairs & Maintenance', NULL, '5000.00', '2026-12-12', '30432368', '2026-12-11 22:24:05');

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
(1, 3, '30432369', '2026-10-04', NULL, NULL, NULL, '7000.00', 'Active', NULL, '2026-12-04 19:35:56'),
(2, 1, '30432370', '2026-12-04', NULL, '2026-12-12', '2026-12-12 00:40:07', '10000.00', 'Ended', '', '2026-12-04 20:33:05'),
(3, 2, '30432371', '2026-12-11', NULL, '2026-12-12', '2026-12-12 00:37:02', '10000.00', 'Ended', '', '2026-12-11 17:54:04'),
(4, 4, '30432372', '2026-10-11', NULL, NULL, NULL, '7000.00', 'Active', NULL, '2026-12-11 18:57:00'),
(5, 5, '30432373', '2026-09-11', NULL, NULL, NULL, '14000.00', 'Active', NULL, '2026-12-11 20:14:14'),
(6, 2, '30432370', '2026-12-12', NULL, '2026-12-12', '2026-12-12 02:30:36', '10000.00', 'Ended', '', '2026-12-11 22:13:50'),
(7, 1, '30432370', '2026-12-12', NULL, '2026-12-12', '2026-12-12 02:49:45', '10000.00', 'Ended', '', '2026-12-11 23:33:57'),
(8, 2, '30432370', '2026-12-12', NULL, NULL, NULL, '10000.00', 'Active', NULL, '2026-12-11 23:53:35');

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
-- Table structure for table `maintenance_messages`
--

CREATE TABLE `maintenance_messages` (
  `id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `sender` enum('tenant','admin','system') NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_read` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `maintenance_messages`
--

INSERT INTO `maintenance_messages` (`id`, `request_id`, `sender`, `message`, `created_at`, `is_read`) VALUES
(1, 4, 'tenant', 'i am still waiting', '2026-12-04 23:52:06', 1),
(2, 5, 'tenant', 'no water', '2026-12-05 00:12:26', 1),
(3, 5, 'tenant', 'ok', '2026-12-05 00:14:19', 1),
(4, 1, 'system', 'Status changed to Resolved', '2026-12-04 19:56:15', 1),
(5, 2, 'system', 'Status changed to Resolved', '2026-12-04 20:46:03', 1),
(6, 3, 'system', 'Status changed to In Progress', '2026-12-04 23:06:54', 1),
(7, 4, 'system', 'Status changed to In Progress', '2026-12-04 23:10:42', 1),
(8, 5, 'system', 'Status changed to Open', '2026-12-05 00:11:59', 1),
(9, 5, 'system', 'Status changed to In Progress', '2026-12-05 00:13:32', 1),
(10, 5, 'system', 'Status changed to Resolved', '2026-12-05 00:14:49', 1),
(11, 1, 'admin', 'Done', '2026-12-04 19:56:15', 1),
(12, 2, 'admin', 'Done', '2026-12-04 20:46:03', 1),
(13, 3, 'admin', 'Noted', '2026-12-04 23:06:54', 1),
(14, 4, 'admin', 'Got it', '2026-12-04 23:10:42', 1),
(15, 5, 'admin', 'Explain more', '2026-12-05 00:11:59', 1),
(16, 5, 'admin', 'Working on it', '2026-12-05 00:13:32', 1),
(17, 5, 'admin', 'Done', '2026-12-05 00:14:49', 1),
(19, 4, 'admin', 'Sending help', '2026-12-07 10:38:07', 1),
(20, 4, 'tenant', 'Ok', '2026-12-07 10:49:41', 1),
(21, 4, 'tenant', 'Waiting', '2026-12-07 10:58:31', 1),
(22, 4, 'admin', 'Ok', '2026-12-07 11:00:14', 1),
(23, 4, 'admin', 'Helped yet', '2026-12-07 17:40:55', 1),
(24, 4, 'tenant', 'Not yet', '2026-12-07 17:41:39', 1),
(25, 4, 'system', 'Status changed to Resolved', '2026-12-07 17:42:40', 0),
(26, 4, 'system', 'Reopened by tenant', '2026-12-07 17:43:57', 0),
(27, 4, 'tenant', 'Not resolved', '2026-12-07 17:43:57', 1),
(28, 4, 'system', 'Status changed to Resolved', '2026-12-07 17:44:52', 0),
(29, 3, 'admin', 'Waiting still?', '2026-12-07 20:30:28', 1),
(30, 3, 'tenant', 'Yes', '2026-12-07 20:32:11', 1),
(31, 3, 'tenant', 'Still waiting!', '2026-12-09 23:12:43', 1),
(32, 3, 'system', 'Status changed to Open', '2026-12-09 23:19:54', 0),
(33, 3, 'system', 'Status changed to In Progress', '2026-12-09 23:20:00', 0),
(34, 3, 'tenant', 'Still waiting!', '2026-12-09 23:47:06', 1),
(35, 3, 'admin', 'Ok', '2026-12-10 00:00:54', 1),
(36, 3, 'tenant', 'Waiting', '2026-12-10 00:09:46', 1),
(37, 3, 'admin', 'Ok', '2026-12-10 00:10:30', 1),
(38, 3, 'tenant', 'Wait', '2026-12-10 00:19:00', 1),
(39, 3, 'admin', 'A technician has been scheduled to inspect this.', '2026-12-10 00:20:17', 1),
(40, 3, 'admin', 'A technician has been scheduled to inspect this.', '2026-12-10 00:23:11', 1),
(41, 3, 'tenant', 'Ok', '2026-12-10 00:28:01', 1),
(42, 6, 'tenant', 'Still waiting', '2026-12-11 20:40:33', 1),
(43, 3, 'system', 'Tenant moved out on 12 Dec 2026 - request closed automatically.', '2026-12-11 21:40:07', 0),
(44, 6, 'admin', 'We have received your request and are reviewing it.', '2026-12-11 22:43:37', 1),
(45, 6, 'system', 'Status changed to In Progress', '2026-12-11 22:43:39', 0),
(46, 6, 'tenant', 'Ok', '2026-12-11 22:44:23', 1);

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
  `status` enum('Open','In Progress','Resolved') NOT NULL DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `tenant_seen` tinyint(1) DEFAULT 1,
  `admin_seen` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `maintenance_requests`
--

INSERT INTO `maintenance_requests` (`id`, `property_id`, `tenant_id`, `title`, `description`, `status`, `created_at`, `updated_at`, `tenant_seen`, `admin_seen`) VALUES
(1, 3, '30432369', 'PAINTING', 'House needs painting', 'Resolved', '2026-12-04 19:56:15', '2026-12-09 19:26:57', 1, 1),
(2, 1, '30432370', 'PIPES', 'Leaking', 'Resolved', '2026-12-04 20:46:03', '2026-12-04 23:06:22', 1, 1),
(3, 1, '30432370', 'LEAKING PIPES', 'Leaking pipes', 'Resolved', '2026-12-04 23:06:54', '2026-12-11 21:40:07', 1, 1),
(4, 1, '30432370', 'WATER', 'No water', 'Resolved', '2026-12-04 23:10:42', '2026-12-07 18:32:37', 1, 1),
(5, 1, '30432370', 'NEW', 'Water', 'Resolved', '2026-12-04 23:26:15', '2026-12-05 00:15:04', 1, 1),
(6, 3, '30432369', '[Electrical]', 'No electricity to bedroom socket', 'In Progress', '2026-12-11 16:09:57', '2026-12-11 22:44:49', 1, 1);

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
  `admin_seen` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Dumping data for table `move_out_notices`
--

INSERT INTO `move_out_notices` (`id`, `lease_id`, `property_id`, `tenant_id`, `intended_move_out_date`, `message`, `status`, `reviewed_by`, `reviewed_at`, `admin_note`, `admin_seen`, `created_at`) VALUES
(1, 1, 3, '30432369', '2026-12-11', NULL, 'Declined', '30432368', '2026-12-04 23:06:47', 'You still have a debt to pay', 1, '2026-12-04 20:05:45'),
(2, 1, 3, '30432369', '2026-12-17', NULL, 'Declined', '30432368', '2026-12-09 22:26:01', 'Pay debt', 1, '2026-12-09 19:25:30'),
(3, 2, 1, '30432370', '2026-12-31', NULL, 'Withdrawn', '30432368', '2026-12-11 23:03:03', NULL, 1, '2026-12-10 00:34:47'),
(4, 1, 3, '30432369', '2026-12-18', 'I want to move out', 'Withdrawn', '30432368', '2026-12-11 23:52:38', NULL, 1, '2026-12-11 20:40:05'),
(5, 6, 2, '30432370', '2026-12-12', NULL, 'Acknowledged', '30432368', '2026-12-12 02:30:12', NULL, 1, '2026-12-11 23:29:08');

--
-- Triggers `move_out_notices`
--
DELIMITER $$
CREATE TRIGGER `cap_move_out_notices_insert` BEFORE INSERT ON `move_out_notices` FOR EACH ROW BEGIN
    IF NEW.message IS NOT NULL AND NEW.message <> '' THEN
        SET NEW.message = CONCAT(UPPER(LEFT(NEW.message,1)), SUBSTRING(NEW.message,2));
    END IF;
    IF NEW.admin_note IS NOT NULL AND NEW.admin_note <> '' THEN
        SET NEW.admin_note = CONCAT(UPPER(LEFT(NEW.admin_note,1)), SUBSTRING(NEW.admin_note,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_move_out_notices_update` BEFORE UPDATE ON `move_out_notices` FOR EACH ROW BEGIN
    IF NEW.message IS NOT NULL AND NEW.message <> '' THEN
        SET NEW.message = CONCAT(UPPER(LEFT(NEW.message,1)), SUBSTRING(NEW.message,2));
    END IF;
    IF NEW.admin_note IS NOT NULL AND NEW.admin_note <> '' THEN
        SET NEW.admin_note = CONCAT(UPPER(LEFT(NEW.admin_note,1)), SUBSTRING(NEW.admin_note,2));
    END IF;
END
$$
DELIMITER ;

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
(1, 3, 1, 1, '30432369', '7000.00', '2026-12-04', '2026-10-04', '7000.00', '7.50', '525.00', '0.00', '0.00', 'Paid', 'First month'),
(2, 3, 1, 2, '30432369', '4000.00', '2026-12-04', '2026-11-04', '7000.00', '7.50', '300.00', '0.00', '3000.00', 'Paid', NULL),
(3, 1, 2, 3, '30432370', '10000.00', '2026-12-04', '2026-12-04', '10000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', 'First month'),
(4, 1, 2, 4, '30432370', '1000.00', '2026-12-08', '2027-01-04', '10000.00', '7.50', '75.00', '0.00', '9000.00', 'Paid', NULL),
(5, 3, 1, 5, '30432369', '1000.00', '2026-12-09', '2026-11-04', '7000.00', '7.50', '75.00', '0.00', '2000.00', 'Paid', NULL),
(6, 3, 1, 6, '30432369', '1000.00', '2026-12-09', '2026-11-04', '7000.00', '7.50', '75.00', '0.00', '1000.00', 'Paid', NULL),
(7, 3, 1, 7, '30432369', '1000.00', '2026-12-11', '2026-11-04', '7000.00', '7.50', '75.00', '0.00', '0.00', 'Paid', NULL),
(8, 3, 1, 8, '30432369', '1000.00', '2026-12-11', '2026-12-04', '7000.00', '7.50', '75.00', '0.00', '6000.00', 'Paid', NULL),
(9, 2, 3, 9, '30432371', '10000.00', '2026-12-11', '2026-12-11', '10000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', 'First month'),
(10, 4, 4, 10, '30432372', '7000.00', '2026-12-11', '2026-10-11', '7000.00', '7.50', '525.00', '0.00', '0.00', 'Paid', 'First month'),
(11, 4, 4, 11, '30432372', '7000.00', '2026-12-11', '2026-11-11', '7000.00', '7.50', '525.00', '0.00', '0.00', 'Paid', NULL),
(12, 4, 4, 12, '30432372', '4000.00', '2026-12-11', '2026-12-11', '7000.00', '7.50', '300.00', '0.00', '3000.00', 'Partial', NULL),
(13, 5, 5, 13, '30432373', '14000.00', '2026-12-11', '2026-09-11', '14000.00', '7.50', '1050.00', '0.00', '0.00', 'Paid', 'First month'),
(14, 3, 1, 14, '30432369', '1000.00', '2026-12-11', '2026-12-04', '7000.00', '7.50', '75.00', '0.00', '5000.00', 'Paid', NULL),
(15, 2, 6, 15, '30432370', '10000.00', '2026-12-12', '2026-12-12', '10000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', 'First month'),
(16, 1, 7, 16, '30432370', '10000.00', '2026-12-12', '2026-12-12', '10000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', 'First month'),
(17, 2, 8, 17, '30432370', '10000.00', '2026-12-12', '2026-12-12', '10000.00', '7.50', '750.00', '0.00', '0.00', 'Paid', 'First month');

--
-- Triggers `payments`
--
DELIMITER $$
CREATE TRIGGER `cap_payments_insert` BEFORE INSERT ON `payments` FOR EACH ROW BEGIN
    IF NEW.remarks IS NOT NULL AND NEW.remarks <> '' THEN
        SET NEW.remarks = CONCAT(UPPER(LEFT(NEW.remarks,1)), SUBSTRING(NEW.remarks,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_payments_update` BEFORE UPDATE ON `payments` FOR EACH ROW BEGIN
    IF NEW.remarks IS NOT NULL AND NEW.remarks <> '' THEN
        SET NEW.remarks = CONCAT(UPPER(LEFT(NEW.remarks,1)), SUBSTRING(NEW.remarks,2));
    END IF;
END
$$
DELIMITER ;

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
(1, 'Kisii Palace', 'Unit 1', '1 bedroom', 'Off Kisii - kilgoris Road', '13000.00', '10000.00', '10000.00', NULL, NULL, NULL, 'un-occupied'),
(2, 'Kisii Palace', 'Unit 2', '1 bedroom', 'Off Kisii - kilgoris Road', '13000.00', '10000.00', '10000.00', '30432370', '2026-12-12', '2027-01-12', 'occupied'),
(3, 'Kisii Palace', 'Unit 3', 'Studio', 'Off Kisii - kilgoris Road', '7000.00', '7000.00', '7000.00', '30432369', '2026-10-04', '2026-12-04', 'occupied'),
(4, 'Kisii Palace', 'Unit 4', 'Studio', 'Off Kisii - kilgoris Road', '7000.00', '7000.00', '7000.00', '30432372', '2026-10-11', '2026-12-11', 'occupied'),
(5, 'Kisii Palace', 'Unit 5', '1 bedroom', 'Off Kisii - kilgoris Road', '14000.00', '14000.00', '14000.00', '30432373', '2026-09-11', '2026-10-11', 'occupied'),
(6, 'Kisii Palace', 'Unit 6', '2 bedroom', 'Off Kisii - kilgoris Road', '21000.00', '21000.00', '21000.00', NULL, NULL, NULL, 'un-occupied');

--
-- Triggers `properties`
--
DELIMITER $$
CREATE TRIGGER `cap_properties_insert` BEFORE INSERT ON `properties` FOR EACH ROW BEGIN
    IF NEW.property_name IS NOT NULL AND NEW.property_name <> '' THEN
        SET NEW.property_name = CONCAT(UPPER(LEFT(NEW.property_name,1)), SUBSTRING(NEW.property_name,2));
    END IF;
    IF NEW.unit_name IS NOT NULL AND NEW.unit_name <> '' THEN
        SET NEW.unit_name = CONCAT(UPPER(LEFT(NEW.unit_name,1)), SUBSTRING(NEW.unit_name,2));
    END IF;
    IF NEW.address IS NOT NULL AND NEW.address <> '' THEN
        SET NEW.address = CONCAT(UPPER(LEFT(NEW.address,1)), SUBSTRING(NEW.address,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_properties_update` BEFORE UPDATE ON `properties` FOR EACH ROW BEGIN
    IF NEW.property_name IS NOT NULL AND NEW.property_name <> '' THEN
        SET NEW.property_name = CONCAT(UPPER(LEFT(NEW.property_name,1)), SUBSTRING(NEW.property_name,2));
    END IF;
    IF NEW.unit_name IS NOT NULL AND NEW.unit_name <> '' THEN
        SET NEW.unit_name = CONCAT(UPPER(LEFT(NEW.unit_name,1)), SUBSTRING(NEW.unit_name,2));
    END IF;
    IF NEW.address IS NOT NULL AND NEW.address <> '' THEN
        SET NEW.address = CONCAT(UPPER(LEFT(NEW.address,1)), SUBSTRING(NEW.address,2));
    END IF;
END
$$
DELIMITER ;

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
(1, 3, 1, '30432369', '7000.00', 'Cash', NULL, '2026-12-04', '7.50', 'First month', '30432368', NULL, '2026-12-04 19:35:56', 'Pending'),
(2, 3, 1, '30432369', '4000.00', 'Cash', NULL, '2026-12-04', '7.50', NULL, '30432368', NULL, '2026-12-04 19:41:27', 'Pending'),
(3, 1, 2, '30432370', '10000.00', 'Cash', NULL, '2026-12-04', '7.50', 'First month', '30432368', NULL, '2026-12-04 20:33:06', 'Pending'),
(4, 1, 2, '30432370', '1000.00', 'Cash', NULL, '2026-12-08', '7.50', NULL, '30432368', NULL, '2026-12-07 21:59:36', 'Pending'),
(5, 3, 1, '30432369', '1000.00', 'Cash', NULL, '2026-12-09', '7.50', NULL, '30432368', NULL, '2026-12-09 16:31:48', 'Pending'),
(6, 3, 1, '30432369', '1000.00', 'Cash', NULL, '2026-12-09', '7.50', NULL, '30432368', NULL, '2026-12-09 17:31:04', 'Pending'),
(7, 3, 1, '30432369', '1000.00', 'Cash', NULL, '2026-12-11', '7.50', NULL, '30432368', NULL, '2026-12-11 15:58:28', 'Pending'),
(8, 3, 1, '30432369', '1000.00', 'Cash', NULL, '2026-12-11', '7.50', NULL, '30432368', NULL, '2026-12-11 16:04:59', 'Pending'),
(9, 2, 3, '30432371', '10000.00', 'Cash', NULL, '2026-12-11', '7.50', 'First month', '30432368', NULL, '2026-12-11 17:54:04', 'Pending'),
(10, 4, 4, '30432372', '7000.00', 'Cash', NULL, '2026-12-11', '7.50', 'First month', '30432368', NULL, '2026-12-11 18:57:00', 'Pending'),
(11, 4, 4, '30432372', '7000.00', 'Cash', NULL, '2026-12-11', '7.50', NULL, '30432368', NULL, '2026-12-11 18:59:18', 'Pending'),
(12, 4, 4, '30432372', '4000.00', 'Cash', NULL, '2026-12-11', '7.50', NULL, '30432368', NULL, '2026-12-11 19:02:11', 'Pending'),
(13, 5, 5, '30432373', '14000.00', 'Cash', NULL, '2026-12-11', '7.50', 'First month', '30432368', NULL, '2026-12-11 20:14:14', 'Pending'),
(14, 3, 1, '30432369', '1000.00', 'Cash', NULL, '2026-12-11', '7.50', NULL, '30432368', NULL, '2026-12-11 20:41:41', 'Pending'),
(15, 2, 6, '30432370', '10000.00', 'Cash', NULL, '2026-12-12', '7.50', 'First month', '30432368', NULL, '2026-12-11 22:13:50', 'Pending'),
(16, 1, 7, '30432370', '10000.00', 'Cash', NULL, '2026-12-12', '7.50', 'First month', '30432368', NULL, '2026-12-11 23:33:57', 'Pending'),
(17, 2, 8, '30432370', '10000.00', 'Cash', NULL, '2026-12-12', '7.50', 'First month', '30432368', NULL, '2026-12-11 23:53:35', 'Pending');

--
-- Triggers `receipts`
--
DELIMITER $$
CREATE TRIGGER `cap_receipts_insert` BEFORE INSERT ON `receipts` FOR EACH ROW BEGIN
    IF NEW.remarks IS NOT NULL AND NEW.remarks <> '' THEN
        SET NEW.remarks = CONCAT(UPPER(LEFT(NEW.remarks,1)), SUBSTRING(NEW.remarks,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_receipts_update` BEFORE UPDATE ON `receipts` FOR EACH ROW BEGIN
    IF NEW.remarks IS NOT NULL AND NEW.remarks <> '' THEN
        SET NEW.remarks = CONCAT(UPPER(LEFT(NEW.remarks,1)), SUBSTRING(NEW.remarks,2));
    END IF;
END
$$
DELIMITER ;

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

--
-- Triggers `rent_changes`
--
DELIMITER $$
CREATE TRIGGER `cap_rent_changes_insert` BEFORE INSERT ON `rent_changes` FOR EACH ROW BEGIN
    IF NEW.reason IS NOT NULL AND NEW.reason <> '' THEN
        SET NEW.reason = CONCAT(UPPER(LEFT(NEW.reason,1)), SUBSTRING(NEW.reason,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_rent_changes_update` BEFORE UPDATE ON `rent_changes` FOR EACH ROW BEGIN
    IF NEW.reason IS NOT NULL AND NEW.reason <> '' THEN
        SET NEW.reason = CONCAT(UPPER(LEFT(NEW.reason,1)), SUBSTRING(NEW.reason,2));
    END IF;
END
$$
DELIMITER ;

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
(1, '30432369', 'deposit_payment_approved', 'Your deposit payment of Kshs 1,000.00 was approved. Deposit status: Partial.', 'tenant_deposit.php?highlight=req-1', 1, '2026-12-04 19:44:32'),
(2, '30432369', 'payment_approved', 'Your payment of Kshs 4,000.00 was approved.', 'receipt.php?id=2', 1, '2026-12-04 19:46:13'),
(3, '30432369', 'maintenance_update', 'Your request \"PAINTING\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-04 19:57:30'),
(4, '30432369', 'move_out_notice_declined', 'Your move-out notice was declined: you still have a debt to pay', 'tenant_deposit.php?highlight=notice-1', 1, '2026-12-04 20:06:47'),
(5, '30432369', 'deposit_payment_approved', 'Your deposit payment of Kshs 1,000.00 was approved. Deposit status: Partial.', 'tenant_deposit.php?highlight=req-2', 1, '2026-12-04 20:08:32'),
(6, '30432370', 'maintenance_update', 'Your request \"PIPES\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-04 20:46:38'),
(7, '30432370', 'maintenance_update', 'Your request \"PIPES\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-04 20:50:07'),
(8, '30432370', 'maintenance_update', 'Your request \"PIPES\" was updated to Resolved.', 'tenant_maintenance.php', 1, '2026-12-04 23:05:31'),
(9, '30432369', 'maintenance_update', 'Your request \"PAINTING\" was updated to Resolved.', 'tenant_maintenance.php', 1, '2026-12-04 23:05:52'),
(10, '30432370', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-04 23:09:02'),
(11, '30432370', 'maintenance_update', 'Your request \"WATER\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-04 23:34:54'),
(12, '30432370', 'maintenance_update', 'Your request \"WATER\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-05 00:01:23'),
(13, '30432370', 'maintenance_update', 'Your request \"NEW\" was updated to Open.', 'tenant_maintenance.php', 1, '2026-12-05 00:11:59'),
(14, '30432370', 'maintenance_update', 'Your request \"NEW\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-05 00:13:32'),
(15, '30432370', 'maintenance_update', 'Your request \"NEW\" was updated to Resolved.', 'tenant_maintenance.php', 1, '2026-12-05 00:14:49'),
(16, '30432370', 'maintenance_update', 'New reply on your request \"WATER\".', 'tenant_maintenance.php', 1, '2026-12-07 10:38:07'),
(17, '30432370', 'maintenance_update', 'New reply on your request \"WATER\".', 'tenant_maintenance.php', 1, '2026-12-07 11:00:14'),
(18, '30432370', 'maintenance_update', 'New reply on your request \"WATER\".', 'tenant_maintenance.php', 1, '2026-12-07 17:40:55'),
(19, '30432370', 'maintenance_update', 'Your request \"WATER\" was updated to Resolved.', 'tenant_maintenance.php', 1, '2026-12-07 17:42:40'),
(20, '30432370', 'maintenance_update', 'Your request \"WATER\" was updated to Resolved.', 'tenant_maintenance.php', 1, '2026-12-07 17:44:52'),
(21, '30432370', 'maintenance_update', 'New reply on your request \"LEAKING PIPES\".', 'tenant_maintenance.php', 1, '2026-12-07 20:30:28'),
(22, '30432370', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=4', 1, '2026-12-07 22:37:15'),
(23, '30432369', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=5', 1, '2026-12-09 16:34:36'),
(24, '30432369', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=6', 1, '2026-12-09 17:34:48'),
(25, '30432369', 'move_out_notice_declined', 'Your move-out notice was declined: pay debt', 'tenant_deposit.php?highlight=notice-2', 1, '2026-12-09 19:26:01'),
(26, '30432370', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to Open.', 'tenant_maintenance.php', 1, '2026-12-09 23:19:54'),
(27, '30432370', 'maintenance_update', 'Your request \"LEAKING PIPES\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-09 23:20:01'),
(28, '30432370', 'maintenance_update', 'New reply on your request \"LEAKING PIPES\".', 'tenant_maintenance.php', 1, '2026-12-10 00:00:54'),
(29, '30432370', 'maintenance_update', 'New reply on your request \"LEAKING PIPES\".', 'tenant_maintenance.php', 1, '2026-12-10 00:10:30'),
(30, '30432370', 'maintenance_update', 'New reply on your request \"LEAKING PIPES\".', 'tenant_maintenance.php', 1, '2026-12-10 00:20:17'),
(31, '30432370', 'maintenance_update', 'New reply on your request \"LEAKING PIPES\".', 'tenant_maintenance.php', 1, '2026-12-10 00:23:11'),
(32, '30432369', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=8', 1, '2026-12-11 18:28:23'),
(33, '30432369', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=7', 1, '2026-12-11 18:55:37'),
(34, '30432372', 'payment_approved', 'Your payment of Kshs 7,000.00 was approved.', 'receipt.php?id=11', 1, '2026-12-11 18:59:46'),
(35, '30432372', 'payment_approved', 'A payment of Kshs 4,000.00 was recorded on your account.', 'receipt.php?id=12', 0, '2026-12-11 19:02:11'),
(36, '30432369', 'deposit_payment_approved', 'Your deposit payment of Kshs 500.00 was approved. Deposit status: Partial.', 'tenant_deposit.php?highlight=req-3', 1, '2026-12-11 19:37:24'),
(37, '30432370', 'move_out_notice_acknowledged', 'Your intended move-out date of 31 Dec 2026 has been acknowledged. Contact the property manager to complete move-out.', 'tenant_deposit.php?highlight=notice-3', 1, '2026-12-11 20:01:30'),
(38, '30432369', 'move_out_notice_acknowledged', 'Your intended move-out date of 18 Dec 2026 has been acknowledged. Contact the property manager to complete move-out.', 'tenant_deposit.php?highlight=notice-4', 0, '2026-12-11 20:47:18'),
(39, '30432370', 'deposit_pending', 'Your deposit of Kshs 10,000.00 is being processed for refund.', NULL, 1, '2026-12-11 21:40:07'),
(40, '30432370', 'deposit_refunded', 'Your deposit refund of Kshs 7,000.00 has been processed.', NULL, 1, '2026-12-11 21:51:25'),
(41, '30432369', 'maintenance_update', 'New reply on your request \"[Electrical]\".', 'tenant_maintenance.php', 1, '2026-12-11 22:43:37'),
(42, '30432369', 'maintenance_update', 'Your request \"[Electrical]\" was updated to In Progress.', 'tenant_maintenance.php', 1, '2026-12-11 22:43:39'),
(43, '30432369', 'deposit_payment_approved', 'Your deposit payment of Kshs 500.00 was approved. Deposit status: Partial.', 'tenant_deposit.php?highlight=req-4', 0, '2026-12-11 23:29:56'),
(44, '30432370', 'move_out_notice_acknowledged', 'Your intended move-out date of 12 Dec 2026 has been acknowledged. Contact the property manager to complete move-out.', 'tenant_deposit.php?highlight=notice-5', 1, '2026-12-11 23:30:12'),
(45, '30432370', 'deposit_pending', 'You have been moved out of Kisii Palace - Unit 2. Your deposit of Kshs 10,000.00 is being processed for refund.', 'tenant_deposit.php', 1, '2026-12-11 23:30:36'),
(46, '30432369', 'payment_approved', 'Your payment of Kshs 1,000.00 was approved.', 'receipt.php?id=14', 0, '2026-12-11 23:32:45'),
(47, '30432370', 'deposit_refunded', 'Your deposit refund of Kshs 10,000.00 has been processed.', 'tenant_deposit.php', 1, '2026-12-11 23:41:04'),
(48, '30432370', 'deposit_pending', 'You have been moved out of Kisii Palace - Unit 1. Your deposit of Kshs 10,000.00 is being processed for refund.', 'tenant_deposit.php', 1, '2026-12-11 23:49:45'),
(49, '30432370', 'deposit_refunded', 'Your deposit refund of Kshs 10,000.00 has been processed.', 'tenant_deposit.php', 1, '2026-12-11 23:50:31');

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
('30432368', 'James', 'Simanto', 'Matara', '+254703837012', 'jsmproperty@gmail.com', '$2y$10$W3AzxklERpmTMJrpa/UPveXt4Ia/aiSv7/lBo.pErZkktZbhUEfBC', 'admin', 0, '2026-12-04 18:12:55', 1),
('30432369', 'Bruce', 'Nyatigo', '', '+254703837013', 'bruce@gmail.com', '$2y$10$vyH2B8Dh9gbc1GhKz6FZXeuXPbveFNyIdKv8t8p6oK/RBRb2YV.PK', 'tenant', 0, '2026-12-04 18:52:08', 1),
('30432370', 'Brian', 'Mars', '', '+254703837014', NULL, '$2y$10$o6cshFBCFt1/scB.osGpQOT/41fY1qoW61ZHkZ9T8YOGJI9EOHKSm', 'tenant', 0, '2026-12-04 18:52:45', 1),
('30432371', 'Clare', 'Simento', '', '+254703837015', NULL, '$2y$10$hJ5GpjbCIdEMvM6j4bnI5e4H9RqsVQP7BUqAxM3hOs4jp0uexnxIi', 'tenant', 0, '2026-12-04 18:53:21', 1),
('30432372', 'James', 'Otieno', '', '+254703837016', NULL, '$2y$10$Jgo.mkwjceofG8jEsJ5bAOpagdM7q44SEe7AIWvYxTnxCC9etKA4e', 'tenant', 0, '2026-12-04 18:56:45', 1),
('30432373', 'Bradley', 'Wasira', '', '+254703837017', NULL, '$2y$10$rIXRE4y25U8qW0iBJpzogeyLEmwOlmom7W2tYXBcDGdRjYYjcfCp6', 'tenant', 0, '2026-12-11 17:52:20', 1),
('30432374', 'Milton', 'Simanto', '', '+254703837018', NULL, '$2y$10$2aTTt3kXZEaM73QkGqhCwuTgx/inX.oxaA2Qp8H00hNBqvmswsDom', 'tenant', 0, '2026-12-11 20:08:09', 1);

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `cap_users_insert` BEFORE INSERT ON `users` FOR EACH ROW BEGIN
    IF NEW.first_name IS NOT NULL AND NEW.first_name <> '' THEN
        SET NEW.first_name = CONCAT(UPPER(LEFT(NEW.first_name,1)), SUBSTRING(NEW.first_name,2));
    END IF;
    IF NEW.surname IS NOT NULL AND NEW.surname <> '' THEN
        SET NEW.surname = CONCAT(UPPER(LEFT(NEW.surname,1)), SUBSTRING(NEW.surname,2));
    END IF;
    IF NEW.lastname IS NOT NULL AND NEW.lastname <> '' THEN
        SET NEW.lastname = CONCAT(UPPER(LEFT(NEW.lastname,1)), SUBSTRING(NEW.lastname,2));
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `cap_users_update` BEFORE UPDATE ON `users` FOR EACH ROW BEGIN
    IF NEW.first_name IS NOT NULL AND NEW.first_name <> '' THEN
        SET NEW.first_name = CONCAT(UPPER(LEFT(NEW.first_name,1)), SUBSTRING(NEW.first_name,2));
    END IF;
    IF NEW.surname IS NOT NULL AND NEW.surname <> '' THEN
        SET NEW.surname = CONCAT(UPPER(LEFT(NEW.surname,1)), SUBSTRING(NEW.surname,2));
    END IF;
    IF NEW.lastname IS NOT NULL AND NEW.lastname <> '' THEN
        SET NEW.lastname = CONCAT(UPPER(LEFT(NEW.lastname,1)), SUBSTRING(NEW.lastname,2));
    END IF;
END
$$
DELIMITER ;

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
-- Indexes for table `maintenance_messages`
--
ALTER TABLE `maintenance_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `request_id` (`request_id`);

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=462;

--
-- AUTO_INCREMENT for table `deposits`
--
ALTER TABLE `deposits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `deposit_payment_requests`
--
ALTER TABLE `deposit_payment_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `leases`
--
ALTER TABLE `leases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `maintenance_messages`
--
ALTER TABLE `maintenance_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `maintenance_requests`
--
ALTER TABLE `maintenance_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `move_out_notices`
--
ALTER TABLE `move_out_notices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `properties`
--
ALTER TABLE `properties`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=50;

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
-- Constraints for table `maintenance_messages`
--
ALTER TABLE `maintenance_messages`
  ADD CONSTRAINT `maintenance_messages_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `maintenance_requests` (`id`) ON DELETE CASCADE;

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
