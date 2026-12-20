-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 20, 2026 at 07:44 AM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.5.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `portfolio_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `achievements`
--

CREATE TABLE `achievements` (
  `id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `title` varchar(200) NOT NULL,
  `award_label` varchar(120) DEFAULT NULL,
  `organizer` varchar(200) DEFAULT NULL,
  `event_name` varchar(200) DEFAULT NULL,
  `location` varchar(200) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `date_received` date DEFAULT NULL,
  `date_label` varchar(80) DEFAULT NULL,
  `verification_url` varchar(500) DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `achievements`
--

INSERT INTO `achievements` (`id`, `category_id`, `title`, `award_label`, `organizer`, `event_name`, `location`, `description`, `date_received`, `date_label`, `verification_url`, `is_featured`, `sort_order`, `status`, `deleted_at`, `created_at`, `updated_at`) VALUES
(3, 5, 'System Deployment Award – Qualiserv Hiring and Recruitment System', 'Certificate of Recognition', 'Qualiserv Security Agency Inc.', 'Capstone Research Deployment', 'Central Park Avenue, Talomo District, Davao City', 'Received a Certificate of Recognition for successfully developing and deploying the \"Qualiserv Hiring and Recruitment System\" for Qualiserv Security Agency Inc. Built as a collaborative capstone project to streamline applicant tracking, hiring workflows, and recruitment management.', '2026-10-30', 'October 2026', NULL, 1, 1, 'published', NULL, '2026-12-13 13:02:04', '2026-12-13 13:02:04'),
(4, 3, 'Network Support and Security', 'Cisco Networking Academy', 'Cisco Networking Academy', NULL, 'Online', 'Earned a student-level credential from Cisco Networking Academy demonstrating proficiency in network troubleshooting methodologies, help desk best practices, endpoint threat and vulnerability analysis, and configuring secure user network access.', '2026-12-12', 'December 2026', 'https://www.credly.com/badges/c465f9d0-650d-47f7-b7cf-5982511103ac/public_url', 0, 2, 'published', NULL, '2026-12-13 13:13:16', '2026-12-13 13:13:46'),
(5, 3, 'Network Addressing and Basic Troubleshooting', 'Certificate of Course Completion', 'Cisco Networking Academy', NULL, 'Online', 'Earned a student-level credential from Cisco Networking Academy covering physical, data link, and network layer protocols, IPv6 addressing implementation, Cisco router and switch fundamentals, and basic network connectivity troubleshooting.', '2026-12-12', 'December 2026', 'https://www.credly.com/badges/e4a30bbb-5e52-4c1a-b5f8-c07515ea3b89/public_url', 0, 3, 'published', NULL, '2026-12-13 13:19:09', '2026-12-13 13:19:09'),
(6, 3, 'Networking Devices and Basic Configuration', 'Certificate of Course Completion', 'Cisco Networking Academy', NULL, 'Online', 'Earned a student-level credential from Cisco Networking Academy demonstrating proficiency in hierarchical network design, IPv4 subnetting, Ethernet switching, ARP, DNS, DHCP, transport layer protocols, and configuring simple computer networks using Cisco IOS.', '2026-12-05', 'December 2026', 'https://www.credly.com/badges/76c002e1-722f-419f-871a-cdb9b260a3a7/public_url', 0, 4, 'published', NULL, '2026-12-13 13:23:49', '2026-12-13 13:23:49');

-- --------------------------------------------------------

--
-- Table structure for table `achievement_attachments`
--

CREATE TABLE `achievement_attachments` (
  `id` int(10) UNSIGNED NOT NULL,
  `achievement_id` int(10) UNSIGNED NOT NULL,
  `media_id` int(10) UNSIGNED NOT NULL,
  `attachment_type` enum('certificate_image','certificate_pdf','photo','supporting') NOT NULL DEFAULT 'supporting',
  `caption` varchar(255) DEFAULT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `achievement_attachments`
--

INSERT INTO `achievement_attachments` (`id`, `achievement_id`, `media_id`, `attachment_type`, `caption`, `is_public`, `sort_order`, `created_at`) VALUES
(2, 3, 15, 'certificate_image', NULL, 1, 1, '2026-12-13 13:02:04'),
(3, 4, 16, 'certificate_pdf', NULL, 1, 1, '2026-12-13 13:13:16'),
(4, 5, 17, 'certificate_pdf', NULL, 1, 1, '2026-12-13 13:19:09'),
(5, 6, 18, 'certificate_pdf', NULL, 1, 1, '2026-12-13 13:23:49');

-- --------------------------------------------------------

--
-- Table structure for table `achievement_categories`
--

CREATE TABLE `achievement_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `achievement_categories`
--

INSERT INTO `achievement_categories` (`id`, `name`, `slug`, `sort_order`) VALUES
(1, 'Hackathon', 'hackathon', 1),
(2, 'Competition Award', 'competition-award', 2),
(3, 'Certification', 'certification', 3),
(4, 'Technical Training', 'technical-training', 4),
(5, 'Academic Recognition', 'academic-recognition', 5),
(6, 'Other', 'other', 6);

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` int(10) UNSIGNED DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `admin_id`, `action`, `entity_type`, `entity_id`, `description`, `ip_address`, `created_at`) VALUES
(132, 1, 'activity_deleted', NULL, NULL, 'Deleted 6 selected activity entries', '::1', '2026-12-20 07:24:22'),
(133, 1, 'media_delete', 'media', 12, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:26:42'),
(134, 1, 'media_delete', 'media', 13, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:26:52'),
(135, 1, 'media_delete', 'media', 11, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:03'),
(136, 1, 'media_delete', 'media', 10, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:13'),
(137, 1, 'media_delete', 'media', 9, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:21'),
(138, 1, 'media_delete', 'media', 8, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:31'),
(139, 1, 'media_delete', 'media', 7, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:43'),
(140, 1, 'media_delete', 'media', 6, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:49'),
(141, 1, 'media_delete', 'media', 5, 'Deleted a file (recycle bin)', '::1', '2026-12-20 07:27:56');

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(60) NOT NULL,
  `email` varchar(190) NOT NULL,
  `display_name` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `session_version` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `password_changed_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `email`, `display_name`, `password_hash`, `session_version`, `password_changed_at`, `last_login_at`, `last_login_ip`, `created_at`, `updated_at`) VALUES
(1, 'jonymar_barrete', 'jonymarbarrete88@gmail.com', 'Gwapo', '$2y$12$dMawr.2qJZfwQ8gTRip79.gJ5Be1DTulYmQqDL4w8Xjt5WHLDHPmq', 2, '2026-12-01 11:09:52', '2026-12-20 07:22:10', '::1', '2026-12-01 10:51:46', '2026-12-20 07:22:10');

-- --------------------------------------------------------

--
-- Table structure for table `contact_messages`
--

CREATE TABLE `contact_messages` (
  `id` int(10) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `inquiry_type` varchar(40) NOT NULL DEFAULT 'general',
  `status` enum('unread','read','replied','archived','spam') NOT NULL DEFAULT 'unread',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `replied_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `id` int(10) UNSIGNED NOT NULL,
  `doc_type` enum('resume','cv') NOT NULL,
  `title` varchar(200) NOT NULL,
  `description` varchar(500) DEFAULT NULL,
  `version_label` varchar(60) DEFAULT NULL,
  `media_id` int(10) UNSIGNED DEFAULT NULL,
  `download_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `documents`
--

INSERT INTO `documents` (`id`, `doc_type`, `title`, `description`, `version_label`, `media_id`, `download_count`, `sort_order`, `status`, `deleted_at`, `created_at`, `updated_at`) VALUES
(3, 'resume', 'OJT Resume', 'An ATS-friendly OJT resume highlighting my education, technical skills, experience, and qualifications in a clean, professional, and organized format.', '2026', 20, 1, 2, 'published', NULL, '2026-12-14 00:05:08', '2026-12-14 13:09:45'),
(4, 'cv', 'Curicculum Vitae (CV)', 'A comprehensive professional CV presenting my educational background, technical skills, work experience, projects, and achievements in a clear and organized format.', '2026', 21, 1, 3, 'published', NULL, '2026-12-14 00:08:44', '2026-12-20 07:25:35');

-- --------------------------------------------------------

--
-- Table structure for table `education`
--

CREATE TABLE `education` (
  `id` int(10) UNSIGNED NOT NULL,
  `institution` varchar(200) NOT NULL,
  `program` varchar(200) DEFAULT NULL,
  `level` varchar(80) DEFAULT NULL,
  `location` varchar(160) DEFAULT NULL,
  `start_label` varchar(60) DEFAULT NULL,
  `end_label` varchar(60) DEFAULT NULL,
  `status_label` varchar(80) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'published',
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `education`
--

INSERT INTO `education` (`id`, `institution`, `program`, `level`, `location`, `start_label`, `end_label`, `status_label`, `description`, `sort_order`, `status`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 'St. John Paul II College of Davao', 'Bachelor of Science in Information Technology (BSIT)', 'Bachelor\'s Degree', 'Ecoland Drive, Matina, Davao City', '2023', 'Expected 2027', '4th Year · In progress', 'Focusing on web and application development, database management, and modern UI/UX design. Actively building responsive web apps and software projects in preparation for industry roles.', 1, 'published', NULL, '2026-11-23 01:23:21', '2026-12-13 12:41:51');

-- --------------------------------------------------------

--
-- Table structure for table `experiences`
--

CREATE TABLE `experiences` (
  `id` int(10) UNSIGNED NOT NULL,
  `entry_type` enum('employment','freelance') NOT NULL DEFAULT 'employment',
  `position_title` varchar(160) NOT NULL,
  `organization` varchar(200) DEFAULT NULL,
  `employment_type` varchar(80) DEFAULT NULL,
  `location` varchar(160) DEFAULT NULL,
  `date_label` varchar(80) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT 0,
  `summary` text DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'published',
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `experiences`
--

INSERT INTO `experiences` (`id`, `entry_type`, `position_title`, `organization`, `employment_type`, `location`, `date_label`, `start_date`, `end_date`, `is_current`, `summary`, `sort_order`, `status`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 'employment', 'IT Staff', 'Qualiserv Security Agency Inc.', 'Full time', 'Central Park Avenue, Talomo District, Davao City', '2020 - Present', NULL, NULL, 1, 'Responsible for managing the company\'s day-to-day IT operations, providing technical support, maintaining business systems, and handling administrative documentation. Serves as the primary IT personnel in the office, supporting technology-related needs and helping improve operational efficiency through system development and maintenance.', 1, 'published', NULL, '2026-11-23 01:23:21', '2026-12-13 23:46:02'),
(3, 'employment', 'Assistant Chef', 'Reel Place Resort', NULL, 'Lorega, Kitaotao, Bukidnon', '2019 - 2020', NULL, NULL, 0, 'Supported daily kitchen operations by assisting with food preparation, ingredient handling, cooking activities, and meal presentation. Worked alongside kitchen personnel to maintain food quality, cleanliness, sanitation, and efficient food service operations.', 3, 'published', NULL, '2026-11-23 01:23:21', '2026-12-13 23:49:13'),
(4, 'employment', 'Construction Worker', 'Kisan Lu Lands and Development, Inc.', 'Full time', 'Brgy. Tacunan, Tugbok District, Davao City', '2019 - 2020', NULL, NULL, 0, 'Participated in general construction activities by assisting skilled workers, preparing materials, handling tools and equipment, and maintaining an organized worksite. Supported daily construction operations while following workplace instructions and safety procedures to help complete assigned project tasks.', 4, 'published', NULL, '2026-11-23 01:23:21', '2026-12-13 23:54:42'),
(5, 'freelance', 'Freelance Full-Stack Developer', NULL, 'Freelance / Project-based', NULL, NULL, NULL, NULL, 1, 'Developing websites, applications, and other software projects for clients.', 1, 'published', NULL, '2026-11-23 01:23:21', '2026-11-23 01:23:21');

-- --------------------------------------------------------

--
-- Table structure for table `experience_highlights`
--

CREATE TABLE `experience_highlights` (
  `id` int(10) UNSIGNED NOT NULL,
  `experience_id` int(10) UNSIGNED NOT NULL,
  `body` varchar(400) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `experience_highlights`
--

INSERT INTO `experience_highlights` (`id`, `experience_id`, `body`, `sort_order`) VALUES
(19, 1, 'Provide technical support and troubleshoot computer hardware, software, printers, and office equipment.', 1),
(20, 1, 'Administer, maintain, and manage the company\'s Hiring and Recruitment System.', 2),
(21, 1, 'Designed and developed the agency\'s recruitment management system.', 3),
(22, 1, 'Prepare official documents, duty detail orders, reports, and administrative records.', 4),
(23, 1, 'Assist in preparing employee payslips and payroll-related documentation.', 5),
(24, 1, 'Manage daily IT operations and address technical concerns raised by office personnel.', 6),
(25, 1, 'Maintain system functionality and support recruitment-related processes.', 7),
(26, 1, 'Identify opportunities to improve administrative workflows through technology.', 8),
(27, 1, 'Assist with the planning and development of additional management systems.', 9),
(28, 3, 'Assisted chefs with daily food preparation and kitchen activities.', 1),
(29, 3, 'Prepared, washed, cut, and organized ingredients.', 2),
(30, 3, 'Assisted in cooking and meal preparation.', 3),
(31, 3, 'Supported food plating and presentation.', 4),
(32, 3, 'Maintained cleanliness and sanitation of kitchen workstations.', 5),
(33, 3, 'Followed proper food handling and storage procedures.', 6),
(34, 3, 'Monitored and organized kitchen supplies and ingredients.', 7),
(35, 3, 'Coordinated with kitchen staff to ensure efficient food service.', 8),
(36, 4, 'Assisted with general construction and building activities.', 1),
(37, 4, 'Prepared and organized construction materials and equipment.', 2),
(38, 4, 'Transported and handled tools and building supplies.', 3),
(39, 4, 'Supported skilled workers in completing assigned tasks.', 4),
(40, 4, 'Assisted with worksite preparation and maintenance.', 5),
(41, 4, 'Maintained cleanliness and organization of construction areas.', 6),
(42, 4, 'Followed workplace safety procedures and instructions.', 7),
(43, 4, 'Collaborated with team members to complete daily construction activities.', 8);

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `username` varchar(190) DEFAULT NULL,
  `was_successful` tinyint(1) NOT NULL DEFAULT 0,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `ip_address`, `username`, `was_successful`, `attempted_at`) VALUES
(1, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-01 10:53:09'),
(2, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-01 11:21:25'),
(3, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-01 21:31:50'),
(4, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-06 22:30:52'),
(5, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-08 10:40:46'),
(7, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-08 16:58:24'),
(8, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-08 20:56:44'),
(9, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-10 00:21:37'),
(10, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-13 12:17:11'),
(11, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-13 14:09:52'),
(12, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-13 19:08:55'),
(13, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-13 23:36:47'),
(14, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-14 01:02:04'),
(15, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-14 02:21:08'),
(16, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-14 13:07:58'),
(17, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-15 00:42:23'),
(18, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-15 01:37:57'),
(19, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-18 10:29:45'),
(20, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-18 20:06:27'),
(21, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-19 05:31:08'),
(22, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-19 20:35:18'),
(23, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-19 22:05:51'),
(24, '::1', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 1, '2026-12-20 07:22:10');

-- --------------------------------------------------------

--
-- Table structure for table `mail_log`
--

CREATE TABLE `mail_log` (
  `id` int(10) UNSIGNED NOT NULL,
  `mail_type` varchar(40) NOT NULL,
  `recipient` varchar(190) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `status` enum('sent','failed') NOT NULL,
  `error_message` varchar(500) DEFAULT NULL,
  `related_type` varchar(40) DEFAULT NULL,
  `related_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `mail_log`
--

INSERT INTO `mail_log` (`id`, `mail_type`, `recipient`, `subject`, `status`, `error_message`, `related_type`, `related_id`, `created_at`) VALUES
(1, 'test', 'jonymarbarrete88@gmail.com', 'Portfolio test email', 'sent', NULL, NULL, NULL, '2026-12-01 10:18:12'),
(2, 'test', 'jonymarbarrete88@gmail.com', 'Portfolio test email', 'sent', NULL, NULL, NULL, '2026-12-01 10:19:09'),
(3, 'message', 'jonymarbarrete88@gmail.com', '[Portfolio] New message from Baba Yaga', 'sent', NULL, 'contact_message', 1, '2026-12-01 10:23:47'),
(4, 'password_reset', 'jonymarbarrete88@gmail.com', 'Reset your admin password', 'sent', NULL, 'admin', 1, '2026-12-01 11:03:56'),
(5, 'password_reset', 'jonymarbarrete88@gmail.com', 'Reset your admin password', 'sent', NULL, 'admin', 1, '2026-12-01 11:06:52'),
(6, 'password_reset', 'jonymarbarrete88@gmail.com', 'Reset your admin password', 'sent', NULL, 'admin', 1, '2026-12-01 11:09:18'),
(7, 'security', 'jonymarbarrete88@gmail.com', '[Portfolio] Your admin password was changed', 'sent', NULL, NULL, NULL, '2026-12-01 11:09:57'),
(8, 'review_verification', 'jonymarbarrete88@gmail.com', 'Please confirm your review', 'sent', NULL, 'review', 14, '2026-12-13 14:09:29'),
(9, 'review_verification', 'admcore@gmail.com', 'Please confirm your review', 'sent', NULL, 'review', 15, '2026-12-13 14:11:06'),
(10, 'review', 'jonymarbarrete88@gmail.com', '[Portfolio] New review awaiting moderation', 'sent', NULL, 'review', 14, '2026-12-13 14:11:49'),
(11, 'review_verification', 'admcore135@gmail.com', 'Please confirm your review', 'sent', NULL, 'review', 16, '2026-12-13 14:13:58'),
(12, 'review', 'jonymarbarrete88@gmail.com', '[Portfolio] New review awaiting moderation', 'sent', NULL, 'review', 16, '2026-12-13 14:14:33'),
(13, 'review_verification', 'jonymar_barrete@sjp2cd.edu.ph', 'Please confirm your review', 'sent', NULL, 'review', 17, '2026-12-13 19:07:45'),
(14, 'review', 'jonymarbarrete88@gmail.com', '[Portfolio] New review awaiting moderation', 'sent', NULL, 'review', 17, '2026-12-13 19:08:12'),
(15, 'review_verification', 'admindominateprinting@gmail.com', 'Please confirm your review', 'sent', NULL, 'review', 18, '2026-12-14 02:26:01'),
(16, 'review', 'jonymarbarrete88@gmail.com', '[Portfolio] New review awaiting moderation', 'sent', NULL, 'review', 18, '2026-12-14 02:26:51'),
(17, 'review', 'jonymarbarrete88@gmail.com', '[Portfolio] New review awaiting moderation', 'sent', NULL, 'review', 19, '2026-12-14 13:13:04');

-- --------------------------------------------------------

--
-- Table structure for table `media`
--

CREATE TABLE `media` (
  `id` int(10) UNSIGNED NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_name` varchar(120) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL,
  `width` int(10) UNSIGNED DEFAULT NULL,
  `height` int(10) UNSIGNED DEFAULT NULL,
  `alt_text` varchar(255) DEFAULT NULL,
  `folder` varchar(60) NOT NULL DEFAULT 'general',
  `visibility` enum('public','private') NOT NULL DEFAULT 'public',
  `uploaded_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `media`
--

INSERT INTO `media` (`id`, `original_name`, `stored_name`, `mime_type`, `file_size`, `width`, `height`, `alt_text`, `folder`, `visibility`, `uploaded_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(5, 'Screenshot 2026-02-03 154450.png', 'c04cdf9b498f5279f19657ed6383d138.png', 'image/png', 529380, 879, 425, 'Qualiserv Security Agency Inc. Hiring And Recruitment System thumbnail', 'projects', 'public', 1, '2026-12-10 00:36:50', '2026-12-20 07:27:56', '2026-12-20 07:27:56'),
(6, 'Screenshot 2026-09-18 021919.png', 'ca6889ee42dee27f923d65283f03fcb9.png', 'image/png', 1458135, 1913, 892, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:53', '2026-12-20 07:27:49', '2026-12-20 07:27:49'),
(7, 'Screenshot 2026-09-18 022703.png', 'e5356d8650b17a7afe07cf0625dc3a51.png', 'image/png', 434927, 1919, 887, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:54', '2026-12-20 07:27:43', '2026-12-20 07:27:43'),
(8, 'Screenshot 2026-09-18 023942.png', 'e5befedb0c7f161c2533593f799f5324.png', 'image/png', 442750, 1919, 888, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:55', '2026-12-20 07:27:30', '2026-12-20 07:27:30'),
(9, 'Screenshot 2026-09-18 024229.png', 'e837ae998944c4998b57319db1b45dcd.png', 'image/png', 485156, 1919, 893, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:56', '2026-12-20 07:27:21', '2026-12-20 07:27:21'),
(10, 'Screenshot 2026-09-18 024309.png', 'e3bf66bf2d7cc61550a30479668d9cc3.png', 'image/png', 422656, 1919, 886, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:57', '2026-12-20 07:27:13', '2026-12-20 07:27:13'),
(11, 'Screenshot 2026-09-18 032314.png', '1f62e08e603515c7a1ad97e1b400f11e.png', 'image/png', 402351, 1919, 944, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:58', '2026-12-20 07:27:03', '2026-12-20 07:27:03'),
(12, 'Screenshot 2026-09-18 032632.png', 'c158024253aeec10b518e18ac58371f6.png', 'image/png', 358494, 1919, 947, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:36:59', '2026-12-20 07:26:42', '2026-12-20 07:26:42'),
(13, 'Screenshot 2026-09-18 032947.png', '4e173b97c025c137cd9f7ab60f360734.png', 'image/png', 296475, 1918, 946, 'Qualiserv Security Agency Inc. Hiring And Recruitment System screenshot', 'projects', 'public', 1, '2026-12-10 00:37:00', '2026-12-20 07:26:52', '2026-12-20 07:26:52'),
(14, 'JonyMar_Barrete.pdf', '89cf0085b103a282108bcd41dfe8bdf7.pdf', 'application/pdf', 155065, NULL, NULL, NULL, 'documents', 'private', 1, '2026-12-10 00:48:14', '2026-12-10 00:48:14', NULL),
(15, 'System Deployment Award.jpg', '85859c7d609e0e865b5af13f0af8d1cd.jpg', 'image/jpeg', 269256, 2000, 1414, 'System Deployment Award – Qualiserv Hiring and Recruitment System certificate', 'achievements', 'public', 1, '2026-12-13 13:02:04', '2026-12-13 13:02:04', NULL),
(16, 'NetworkSupportandSecurityUpdate20261213-21-3ok4o0.pdf', '3c5e171217da065f5d817de146e36e83.pdf', 'application/pdf', 1058252, NULL, NULL, NULL, 'achievements', 'public', 1, '2026-12-13 13:13:16', '2026-12-13 13:13:16', NULL),
(17, 'NetworkAddressingandBasicTroubleshootingUpdate20261213-21-6qpvod.pdf', '4f0c8e3b91d7220f23312067c15c2023.pdf', 'application/pdf', 1121788, NULL, NULL, NULL, 'achievements', 'public', 1, '2026-12-13 13:19:09', '2026-12-13 13:19:09', NULL),
(18, 'NetworkingDevicesandBasicConfigUpdate20261206-21.pdf', 'f08318ca34230ea0b68c020e8468cfab.pdf', 'application/pdf', 1165283, NULL, NULL, NULL, 'achievements', 'public', 1, '2026-12-13 13:23:49', '2026-12-13 13:23:49', NULL),
(19, 'System Deployment Award.jpg', '2391ab669c88e63a964341726cdda67d.jpg', 'image/jpeg', 269256, 2000, 1414, 'Jony Mar S. Barrete | Full-Stack Developer', 'profile', 'public', 1, '2026-12-13 13:29:43', '2026-12-13 13:29:43', NULL),
(20, 'Barrete\'s Resume.pdf', 'cac13ef49a49d5bbae4f1421da55ef47.pdf', 'application/pdf', 118944, NULL, NULL, NULL, 'documents', 'private', 1, '2026-12-14 00:05:08', '2026-12-14 00:05:08', NULL),
(21, 'CV.pdf', '9bcd33489cf46df0db34d46774eefd99.pdf', 'application/pdf', 244743, NULL, NULL, NULL, 'documents', 'private', 1, '2026-12-14 00:08:43', '2026-12-14 00:08:43', NULL),
(22, 'chatgpt.png', '1dff6c6be40f8a52938470b2494b3d8b.png', 'image/png', 38130, 512, 512, 'ChatGPT icon', 'skills', 'public', 1, '2026-12-15 01:54:23', '2026-12-15 01:54:23', NULL),
(23, 'xampp.png', 'e0edb65a12bbda8e7f19048f35e7d0c6.png', 'image/png', 18332, 512, 512, 'XAMPP icon', 'skills', 'public', 1, '2026-12-15 01:56:26', '2026-12-15 01:56:26', NULL),
(24, 'xampp.png', 'c6c52003adb5427b9ce134c54e6f8ebe.png', 'image/png', 4217, 128, 128, 'XAMPP icon', 'skills', 'public', 1, '2026-12-15 01:58:10', '2026-12-15 01:58:10', NULL),
(25, 'chatgpt.png', 'aac4344f809cf94c6c69ac855a5df494.png', 'image/png', 7298, 128, 128, 'ChatGPT icon', 'skills', 'public', 1, '2026-12-15 01:58:36', '2026-12-15 01:58:36', NULL),
(26, 'devicon--claude.png', 'c85da91fd6046413c913c9f21ddeaf93.png', 'image/png', 6984, 128, 128, 'Claude icon', 'skills', 'public', 1, '2026-12-15 02:00:10', '2026-12-15 02:00:10', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `message_replies`
--

CREATE TABLE `message_replies` (
  `id` int(10) UNSIGNED NOT NULL,
  `message_id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED DEFAULT NULL,
  `subject` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `delivery_status` enum('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `error_message` varchar(500) DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `type` varchar(40) NOT NULL,
  `title` varchar(200) NOT NULL,
  `body` varchar(300) DEFAULT NULL,
  `link_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification_preferences`
--

CREATE TABLE `notification_preferences` (
  `id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED NOT NULL,
  `event_type` varchar(40) NOT NULL,
  `email_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `push_enabled` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_preferences`
--

INSERT INTO `notification_preferences` (`id`, `admin_id`, `event_type`, `email_enabled`, `push_enabled`) VALUES
(1, 1, 'message', 1, 1),
(2, 1, 'review', 1, 1),
(3, 1, 'security', 1, 1);

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `requested_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `slug` varchar(220) NOT NULL,
  `summary` varchar(400) DEFAULT NULL,
  `overview` text DEFAULT NULL,
  `problem` text DEFAULT NULL,
  `solution` text DEFAULT NULL,
  `responsibilities` text DEFAULT NULL,
  `development_process` text DEFAULT NULL,
  `outcomes` text DEFAULT NULL,
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `origin_id` int(10) UNSIGNED DEFAULT NULL,
  `platform` varchar(120) DEFAULT NULL,
  `progress_status` enum('planning','in_progress','completed','maintained','on_hold') NOT NULL DEFAULT 'completed',
  `client_name` varchar(160) DEFAULT NULL,
  `is_confidential` tinyint(1) NOT NULL DEFAULT 0,
  `project_date_label` varchar(80) DEFAULT NULL,
  `thumbnail_media_id` int(10) UNSIGNED DEFAULT NULL,
  `live_url` varchar(500) DEFAULT NULL,
  `github_url` varchar(500) DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  `published_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_categories`
--

CREATE TABLE `project_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `kind` enum('type','origin') NOT NULL DEFAULT 'type',
  `name` varchar(80) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `project_categories`
--

INSERT INTO `project_categories` (`id`, `kind`, `name`, `slug`, `description`, `sort_order`, `is_active`, `created_at`) VALUES
(1, 'type', 'Web Application', 'web-application', NULL, 10, 1, '2026-11-23 01:23:20'),
(2, 'type', 'Mobile Application', 'mobile-application', NULL, 20, 1, '2026-11-23 01:23:20'),
(3, 'type', 'Desktop Application', 'desktop-application', NULL, 30, 1, '2026-11-23 01:23:20'),
(4, 'type', 'Management System', 'management-system', NULL, 40, 1, '2026-11-23 01:23:20'),
(5, 'origin', 'Client Project', 'client-project', NULL, 1, 1, '2026-11-23 01:23:20'),
(6, 'origin', 'Academic Project', 'academic-project', NULL, 2, 1, '2026-11-23 01:23:20'),
(7, 'origin', 'Personal Project', 'personal-project', NULL, 3, 1, '2026-11-23 01:23:20');

-- --------------------------------------------------------

--
-- Table structure for table `project_images`
--

CREATE TABLE `project_images` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `media_id` int(10) UNSIGNED NOT NULL,
  `caption` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_links`
--

CREATE TABLE `project_links` (
  `id` int(10) UNSIGNED NOT NULL,
  `project_id` int(10) UNSIGNED NOT NULL,
  `label` varchar(80) NOT NULL,
  `url` varchar(500) NOT NULL,
  `link_type` enum('live','github','download','demo','docs','other') NOT NULL DEFAULT 'other',
  `sort_order` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_skills`
--

CREATE TABLE `project_skills` (
  `project_id` int(10) UNSIGNED NOT NULL,
  `skill_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `push_deliveries`
--

CREATE TABLE `push_deliveries` (
  `id` int(10) UNSIGNED NOT NULL,
  `notification_id` int(10) UNSIGNED NOT NULL,
  `subscription_id` int(10) UNSIGNED NOT NULL,
  `status` enum('sent','failed','expired') NOT NULL,
  `http_status` smallint(5) UNSIGNED DEFAULT NULL,
  `error` varchar(300) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `push_subscriptions`
--

CREATE TABLE `push_subscriptions` (
  `id` int(10) UNSIGNED NOT NULL,
  `admin_id` int(10) UNSIGNED NOT NULL,
  `endpoint` text NOT NULL,
  `endpoint_hash` char(64) NOT NULL,
  `p256dh` varchar(255) NOT NULL,
  `auth_key` varchar(255) NOT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `last_used_at` datetime DEFAULT NULL,
  `expired_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_limits`
--

CREATE TABLE `rate_limits` (
  `id` int(10) UNSIGNED NOT NULL,
  `bucket` varchar(80) NOT NULL,
  `identifier_hash` char(64) NOT NULL,
  `hits` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `window_start` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rate_limits`
--

INSERT INTO `rate_limits` (`id`, `bucket`, `identifier_hash`, `hits`, `window_start`) VALUES
(3, 'reset_ip', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', 3, '2026-12-01 11:03:50'),
(4, 'reset_login', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 3, '2026-12-01 11:03:50'),
(9, 'review_ip', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', 1, '2026-12-14 13:12:59'),
(10, 'review_email', '24046bea710aabc6e30f6f81c9d5b14580d521d0e1add491c458219438ce39a4', 3, '2026-12-13 14:09:24'),
(12, 'review_email', 'a4b3a4c319de9ea3d4fb2d53f2a776ff6b8c2a1e170c1ec03f200d8c2bd5f94e', 1, '2026-12-13 14:11:01'),
(14, 'review_email', 'cb730fa5fc57894be829a70811d2936bb0848214e350dfefc59e83e2688c5a93', 2, '2026-12-13 14:13:53'),
(20, 'review_email', '96d71fa985c9415355d8b438aeceac9db067753f65608d654ff4518274e850ff', 1, '2026-12-13 19:07:38'),
(28, 'review_email', '99998b77286af146a13b6cb31ce009bddee07530d1fa8c2bf1502e868e1bf70b', 1, '2026-12-14 02:25:55'),
(30, 'jv_ip_min', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', 3, '2026-12-20 07:25:05'),
(31, 'jv_ip_day', 'eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', 5, '2026-12-19 22:07:15');

-- --------------------------------------------------------

--
-- Table structure for table `recycle_bin`
--

CREATE TABLE `recycle_bin` (
  `id` int(10) UNSIGNED NOT NULL,
  `entity_type` varchar(40) NOT NULL,
  `entity_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `deleted_by` int(10) UNSIGNED DEFAULT NULL,
  `deleted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `purge_after` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `recycle_bin`
--

INSERT INTO `recycle_bin` (`id`, `entity_type`, `entity_id`, `title`, `deleted_by`, `deleted_at`, `purge_after`) VALUES
(9, 'media', 12, 'Screenshot 2026-09-18 032632.png', 1, '2026-12-20 07:26:42', '2027-01-19 07:26:42'),
(10, 'media', 13, 'Screenshot 2026-09-18 032947.png', 1, '2026-12-20 07:26:52', '2027-01-19 07:26:52'),
(11, 'media', 11, 'Screenshot 2026-09-18 032314.png', 1, '2026-12-20 07:27:03', '2027-01-19 07:27:03'),
(12, 'media', 10, 'Screenshot 2026-09-18 024309.png', 1, '2026-12-20 07:27:13', '2027-01-19 07:27:13'),
(13, 'media', 9, 'Screenshot 2026-09-18 024229.png', 1, '2026-12-20 07:27:21', '2027-01-19 07:27:21'),
(14, 'media', 8, 'Screenshot 2026-09-18 023942.png', 1, '2026-12-20 07:27:30', '2027-01-19 07:27:30'),
(15, 'media', 7, 'Screenshot 2026-09-18 022703.png', 1, '2026-12-20 07:27:43', '2027-01-19 07:27:43'),
(16, 'media', 6, 'Screenshot 2026-09-18 021919.png', 1, '2026-12-20 07:27:49', '2027-01-19 07:27:49'),
(17, 'media', 5, 'Screenshot 2026-02-03 154450.png', 1, '2026-12-20 07:27:56', '2027-01-19 07:27:56');

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `id` int(10) UNSIGNED NOT NULL,
  `reviewer_name` varchar(120) NOT NULL,
  `reviewer_email` varchar(190) NOT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL,
  `comment` text NOT NULL,
  `status` enum('unverified','pending','approved','rejected','archived') NOT NULL DEFAULT 'unverified',
  `admin_response` text DEFAULT NULL,
  `responded_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ;

--
-- Dumping data for table `reviews`
--

INSERT INTO `reviews` (`id`, `reviewer_name`, `reviewer_email`, `rating`, `comment`, `status`, `admin_response`, `responded_at`, `verified_at`, `approved_at`, `ip_address`, `deleted_at`, `created_at`, `updated_at`) VALUES
(14, 'Jonymar Barrete', 'jonymarbarrete88@gmail.com', 5, 'so good oh yeah oh yeah', 'approved', 'thank you sir', '2026-12-13 14:12:28', '2026-12-13 14:11:45', '2026-12-13 14:12:39', '::1', NULL, '2026-12-13 14:09:24', '2026-12-13 14:12:39'),
(15, 'Jony Mar Salvador Barrete', 'admcore@gmail.com', 5, 'hahahahahha', 'approved', 'okay', '2026-12-14 13:08:54', '2026-12-14 12:54:46', '2026-12-14 13:09:00', '::1', NULL, '2026-12-13 14:11:01', '2026-12-14 13:09:00'),
(16, 'Jony Mar Salvador Barrete', 'admcore135@gmail.com', 5, 'ahahahah shsshhhh', 'approved', 'thank you po', '2026-12-13 14:15:08', '2026-12-13 14:14:28', '2026-12-13 14:15:10', '::1', NULL, '2026-12-13 14:13:53', '2026-12-13 14:15:10'),
(17, 'Jony Mar Barrete', 'jonymar_barrete@sjp2cd.edu.ph', 5, 'hahahahha bleehh', 'approved', 'thanks', '2026-12-13 19:10:35', '2026-12-13 19:08:06', '2026-12-13 19:10:09', '::1', NULL, '2026-12-13 19:07:38', '2026-12-13 19:10:35'),
(18, 'Jonymar Barrete', 'admindominateprinting@gmail.com', 4, 'HAAHHAHAHHAHHHA', 'approved', 'thanks', '2026-12-14 02:28:19', '2026-12-14 02:26:47', '2026-12-14 02:28:24', '::1', NULL, '2026-12-14 02:25:55', '2026-12-14 02:28:24'),
(19, 'Jonymar Barrete', 'jonymarbarrete88@gmail.com', 5, 'ahahahahha', 'approved', NULL, NULL, NULL, '2026-12-14 13:13:49', '::1', NULL, '2026-12-14 13:12:59', '2026-12-14 13:13:49');

-- --------------------------------------------------------

--
-- Table structure for table `review_verifications`
--

CREATE TABLE `review_verifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `review_id` int(10) UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `review_verifications`
--

INSERT INTO `review_verifications` (`id`, `review_id`, `token_hash`, `expires_at`, `used_at`, `created_at`) VALUES
(1, 14, '75556cf0b8eb409e780f0305c95a8a0ad20c738ba24fbad36c1f1a7eeb34f45b', '2026-12-14 14:09:24', '2026-12-13 14:11:45', '2026-12-13 14:09:24'),
(2, 15, 'bf0f844ee50216e230ed7a19113744f64c1200d938772cff7846350bd7221d1f', '2026-12-14 14:11:01', NULL, '2026-12-13 14:11:01'),
(3, 16, '73feb20e7ba81ae196ec7d3db63a66e5a760f913ad8bf0c1de94d58adc2288c1', '2026-12-14 14:13:53', '2026-12-13 14:14:28', '2026-12-13 14:13:53'),
(4, 17, '04f001b07b1c84b4cf26e919c6d4342d34fe4998a8b7f739781eade300417d16', '2026-12-14 19:07:38', '2026-12-13 19:08:06', '2026-12-13 19:07:38'),
(5, 18, '9561d05ef37303f4bcd777e303cca6dbcf413b1f8a2160e92c1efbbc808a45b3', '2026-12-15 02:25:55', '2026-12-14 02:26:47', '2026-12-14 02:25:55');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` mediumtext DEFAULT NULL,
  `setting_group` varchar(50) NOT NULL DEFAULT 'general',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `updated_at`) VALUES
('availability_status', 'available', 'availability', '2026-11-28 23:48:07'),
('availability_text', 'Available for freelance projects', 'availability', '2026-11-23 01:23:20'),
('brand_text', 'JMB', 'general', '2026-12-15 02:04:38'),
('copyright_name', 'Jony Mar S. Barrete', 'general', '2026-11-23 01:23:20'),
('default_theme', 'porcelain-light', 'theme', '2026-11-23 01:23:20'),
('follow_os_theme', '1', 'theme', '2026-11-23 01:23:20'),
('full_name', 'Jony Mar S. Barrete', 'hero', '2026-11-23 01:23:20'),
('hero_accent_word', 'functional', 'hero', '2026-11-28 23:48:07'),
('hero_specialization', 'Specializing in Web Development · Frontend & Backend', 'hero', '2026-11-23 01:23:20'),
('hero_statement', 'Building functional, responsive, and user-focused digital experiences through modern web technologies.', 'hero', '2026-11-23 01:23:20'),
('hero_style', 'blob', 'hero', '2026-12-14 02:21:33'),
('jarvis_birthdate', '2002-06-17', 'jarvis', '2026-12-18 10:08:52'),
('jarvis_enabled', '1', 'jarvis', '2026-12-18 10:08:52'),
('jarvis_facts', 'Religion: Catholic.\nHometown and current home: Davao City, Davao del Sur, Philippines.\nIdol in Marvel: Iron Man. Jony loves the character, and that is why this assistant is named Jarvis.\nJony has held several jobs outside IT. They taught him hard work, discipline and how to stay calm and productive under pressure. They are not part of his software career.\nHe is a Hackathon Champion.\nHe develops both frontend and backend, builds websites and standalone applications, and takes freelance projects from clients.\nThe best way to reach Jony is the contact form or the email on this website.', 'jarvis', '2026-12-19 20:40:39'),
('jarvis_greeting', 'Good day. I am Jarvis, Jony\'s virtual assistant. Ask me anything about his skills, projects or experience.', 'jarvis', '2026-12-18 10:08:52'),
('jarvis_starters', 'What does Jony build?\nShow me his projects\nHow can I contact Jony?', 'jarvis', '2026-12-18 10:47:47'),
('last_trash_purge', '{\"at\":\"2026-12-19 20:35:19\",\"purged\":0,\"source\":\"automatic\"}', 'system', '2026-12-19 20:35:19'),
('location_text', 'Barangay Salaysay, Marilog District, Davao City, Davao del Sur 8000', 'contact', '2026-11-23 01:23:20'),
('meta_description', 'Portfolio of Jony Mar S. Barrete, a Full-Stack Developer specializing in web development. Explore projects, skills, experience, and achievements.', 'seo', '2026-11-23 01:23:20'),
('og_description', 'Building functional, responsive, and user-focused digital experiences through modern web technologies.', 'seo', '2026-11-23 01:23:20'),
('og_image', '', 'seo', '2026-12-13 13:30:18'),
('og_title', 'Jony Mar S. Barrete | Full-Stack Developer', 'seo', '2026-11-23 01:23:20'),
('phone_primary', '09914369538', 'contact', '2026-11-23 01:23:20'),
('phone_secondary', '09077687294', 'contact', '2026-11-23 01:23:20'),
('professional_title', 'Full-Stack Developer', 'hero', '2026-11-23 01:23:20'),
('public_email', 'jonymarbarrete88@gmail.com', 'contact', '2026-11-23 01:23:20'),
('show_missing_placeholders', '0', 'general', '2026-12-13 13:32:02'),
('show_phone_publicly', '1', 'contact', '2026-11-23 01:23:20'),
('site_title', 'Jony Mar S. Barrete | Full-Stack Developer', 'general', '2026-11-23 01:23:20');

-- --------------------------------------------------------

--
-- Table structure for table `site_content`
--

CREATE TABLE `site_content` (
  `id` int(10) UNSIGNED NOT NULL,
  `content_key` varchar(60) NOT NULL,
  `title` varchar(255) DEFAULT NULL,
  `subtitle` varchar(255) DEFAULT NULL,
  `body` mediumtext DEFAULT NULL,
  `extra` text DEFAULT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `site_content`
--

INSERT INTO `site_content` (`id`, `content_key`, `title`, `subtitle`, `body`, `extra`, `is_published`, `updated_at`) VALUES
(1, 'about', 'Building for the web, *front to back*.', 'About me', 'I\'m a Full-Stack Developer who specializes in web development, working across both frontend and backend to build websites and web applications that are functional, responsive, and easy to use. I also develop standalone applications and take on freelance projects for clients.\n\nEvery job I have held taught me the value of hard work, discipline, and staying calm under pressure. I bring that same work ethic into everything I build.\n\nI enjoy solving problems, learning new tools, and finding better ways to create meaningful digital solutions. I\'m a Hackathon Champion, and I\'m always working on growing as a developer.', 'Now | IT Staff, Qualiserv Security Agency Inc.\nStudying | Bachelor of Science in Information Technology (BSIT), St. John Paul II College of Davao · 4th Year · In progress\nBased in | Barangay Salaysay, Marilog District, Davao City, Davao del Sur 8000\nOpen to | Available for freelance projects', 1, '2026-12-19 20:37:46'),
(2, 'currently', 'Currently', NULL, 'Working as IT Staff at Qualiserv Security Agency Inc., taking on freelance projects for clients, and completing my BSIT degree at St. John Paul II College of Davao.', NULL, 1, '2026-11-23 01:23:20'),
(3, 'skills', 'Tools I *build* with', 'Technical skills', 'A snapshot of the languages, frameworks, and tools I work with. I keep learning and adding to this list as I grow as a developer.', NULL, 1, '2026-11-28 23:59:43'),
(4, 'experience', 'A path built on *adaptability*', 'Professional experience', 'Hard work, discipline, and the ability to stay calm under pressure are the habits I carry from every role. Today I apply them to IT support and software development.', NULL, 1, '2026-12-19 20:37:30'),
(5, 'freelance', 'Freelance *development*', 'Independent work', 'Alongside my employment history, I take on project-based work for clients.', NULL, 1, '2026-11-28 23:59:43'),
(6, 'education', 'Education & *certifications*', 'Education', 'Where I study, and the training and certifications I add along the way.', NULL, 1, '2026-11-29 00:11:00'),
(7, 'achievements', 'Achievements & *recognition*', 'Achievements', 'Competitions, certifications, and milestones from my journey as a developer.', NULL, 1, '2026-11-29 00:11:00'),
(8, 'projects', 'Selected *projects*', 'Projects', 'Websites, applications, and systems I have built, from client work to personal and academic projects.', NULL, 1, '2026-11-29 00:54:30'),
(9, 'resume', 'Resume & *CV*', 'Resume & CV', 'View or download my latest resume and curriculum vitae as PDF files.', NULL, 1, '2026-11-29 12:27:18'),
(10, 'reviews', 'Client reviews & *feedback*', 'Reviews', 'Worked with me or reviewed my work? Share your rating and feedback below. Reviews appear after email verification and approval.', NULL, 1, '2026-11-29 12:27:18'),
(11, 'contact', 'Let\'s build something *together*', 'Contact', 'Have a project in mind, a question, or an opportunity? Send me a message and I will get back to you.', NULL, 1, '2026-11-29 12:27:18');

-- --------------------------------------------------------

--
-- Table structure for table `skills`
--

CREATE TABLE `skills` (
  `id` int(10) UNSIGNED NOT NULL,
  `category_id` int(10) UNSIGNED DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `icon_class` varchar(100) DEFAULT NULL,
  `icon_media_id` int(10) UNSIGNED DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `proficiency_note` varchar(120) DEFAULT NULL,
  `is_featured` tinyint(1) NOT NULL DEFAULT 0,
  `in_marquee` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` enum('draft','published','archived') NOT NULL DEFAULT 'published',
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `skills`
--

INSERT INTO `skills` (`id`, `category_id`, `name`, `slug`, `icon_class`, `icon_media_id`, `description`, `proficiency_note`, `is_featured`, `in_marquee`, `sort_order`, `status`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'HTML5', 'html5', 'devicon-html5-plain', NULL, NULL, NULL, 1, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-12-15 01:49:11'),
(2, 1, 'CSS3', 'css3', 'devicon-css3-plain', NULL, NULL, NULL, 1, 1, 2, 'published', NULL, '2026-11-23 01:23:20', '2026-12-15 01:49:32'),
(3, 1, 'JavaScript', 'javascript', 'devicon-javascript-plain', NULL, NULL, NULL, 1, 1, 3, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(4, 1, 'Bootstrap', 'bootstrap', 'devicon-bootstrap-plain', NULL, NULL, NULL, 1, 1, 4, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(5, 1, 'React', 'react', 'devicon-react-original', NULL, NULL, NULL, 1, 1, 5, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(6, 1, 'TypeScript', 'typescript', 'devicon-typescript-plain', NULL, NULL, NULL, 1, 1, 6, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(7, 2, 'PHP', 'php', 'devicon-php-plain', NULL, NULL, NULL, 1, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(8, 2, 'Java', 'java', 'devicon-java-plain', NULL, NULL, NULL, 0, 1, 2, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(9, 2, 'Node.js', 'nodejs', 'devicon-nodejs-plain', NULL, NULL, NULL, 0, 1, 3, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(10, 2, 'Laravel', 'laravel', 'devicon-laravel-original', NULL, NULL, 'Basic', 0, 1, 4, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(11, 2, 'Python', 'python', 'devicon-python-plain', NULL, NULL, NULL, 0, 1, 5, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(12, 3, 'Kotlin', 'kotlin', 'devicon-kotlin-plain', NULL, NULL, NULL, 0, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(13, 3, 'C++', 'cpp', 'devicon-cplusplus-plain', NULL, NULL, NULL, 0, 1, 2, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(14, 4, 'XML', 'xml', 'bi bi-code-slash', NULL, NULL, NULL, 0, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(15, 5, 'MySQL', 'mysql', 'devicon-mysql-plain', NULL, NULL, NULL, 1, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(16, 5, 'Firebase', 'firebase', 'devicon-firebase-plain', NULL, NULL, NULL, 0, 1, 2, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(17, 6, 'WordPress', 'wordpress', 'devicon-wordpress-plain', NULL, NULL, NULL, 0, 1, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(18, 7, 'XAMPP', 'xampp', 'devicon-xampp-original', 24, NULL, NULL, 1, 0, 1, 'published', NULL, '2026-11-23 01:23:20', '2026-12-15 01:58:11'),
(19, 7, 'ChatGPT', 'chatgpt', 'bi bi-chat-dots', 25, NULL, NULL, 1, 0, 2, 'published', NULL, '2026-11-23 01:23:20', '2026-12-15 01:58:37'),
(20, 7, 'Claude', 'claude', 'bi bi-anthropic', 26, NULL, NULL, 1, 0, 3, 'published', NULL, '2026-11-23 01:23:20', '2026-12-15 02:00:10');

-- --------------------------------------------------------

--
-- Table structure for table `skill_categories`
--

CREATE TABLE `skill_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `skill_categories`
--

INSERT INTO `skill_categories` (`id`, `name`, `slug`, `description`, `sort_order`, `is_published`, `created_at`) VALUES
(1, 'Frontend Development', 'frontend-development', NULL, 1, 1, '2026-11-23 01:23:20'),
(2, 'Backend Development', 'backend-development', NULL, 2, 1, '2026-11-23 01:23:20'),
(3, 'Application Development', 'application-development', NULL, 3, 1, '2026-11-23 01:23:20'),
(4, 'Markup & Data Formats', 'markup-data-formats', NULL, 4, 1, '2026-11-23 01:23:20'),
(5, 'Databases & Backend Services', 'databases-backend-services', NULL, 5, 1, '2026-11-23 01:23:20'),
(6, 'Content Management', 'content-management', NULL, 6, 1, '2026-11-23 01:23:20'),
(7, 'Development Tools & Environments', 'development-tools', NULL, 7, 1, '2026-11-23 01:23:20');

-- --------------------------------------------------------

--
-- Table structure for table `social_links`
--

CREATE TABLE `social_links` (
  `id` int(10) UNSIGNED NOT NULL,
  `platform` varchar(40) NOT NULL,
  `label` varchar(120) NOT NULL,
  `url` varchar(500) NOT NULL,
  `icon_class` varchar(80) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `social_links`
--

INSERT INTO `social_links` (`id`, `platform`, `label`, `url`, `icon_class`, `sort_order`, `is_published`, `created_at`, `updated_at`) VALUES
(1, 'github', 'GitHub', 'https://github.com/barsss404', 'bi bi-github', 1, 1, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(2, 'linkedin', 'LinkedIn', 'https://www.linkedin.com/in/jonymar-barrete-520733387/', 'bi bi-linkedin', 2, 1, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(3, 'facebook', 'Facebook', 'https://www.facebook.com/jonymar.barrete.1', 'bi bi-facebook', 3, 1, '2026-11-23 01:23:20', '2026-11-23 01:23:20'),
(4, 'instagram', 'Instagram', 'https://www.instagram.com/jnmr_brrte/', 'bi bi-instagram', 4, 1, '2026-11-23 01:23:20', '2026-11-23 01:23:20');

-- --------------------------------------------------------

--
-- Table structure for table `themes`
--

CREATE TABLE `themes` (
  `id` int(10) UNSIGNED NOT NULL,
  `slug` varchar(40) NOT NULL,
  `name` varchar(80) NOT NULL,
  `color_scheme` enum('light','dark') NOT NULL DEFAULT 'light',
  `tokens` text NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `themes`
--

INSERT INTO `themes` (`id`, `slug`, `name`, `color_scheme`, `tokens`, `is_default`, `is_active`, `sort_order`, `updated_at`) VALUES
(1, 'porcelain-light', 'Porcelain Light', 'light', '{\"bg\":\"#FAF8F4\",\"surface\":\"#FFFFFF\",\"text\":\"#0F1530\",\"muted\":\"#5B607A\",\"accent\":\"#4F46E5\",\"accent2\":\"#1B2250\",\"border\":\"#E6E1D6\",\"on_accent\":\"#FFFFFF\"}', 1, 1, 1, '2026-11-23 01:23:20'),
(2, 'midnight-dark', 'Midnight Dark', 'dark', '{\"bg\":\"#0B1120\",\"surface\":\"#121A2E\",\"text\":\"#EEF2F7\",\"muted\":\"#9AA6BD\",\"accent\":\"#5EEAD4\",\"accent2\":\"#A7F3D0\",\"border\":\"#1F2A44\",\"on_accent\":\"#0B1120\"}', 0, 1, 2, '2026-11-23 01:23:20'),
(3, 'lavender-dream', 'Lavender Dream', 'light', '{\"bg\":\"#F4F0FB\",\"surface\":\"#FFFFFF\",\"text\":\"#2A1F4D\",\"muted\":\"#6B5F8F\",\"accent\":\"#7C3AED\",\"accent2\":\"#A78BFA\",\"border\":\"#E2D9F3\",\"on_accent\":\"#FFFFFF\"}', 0, 1, 3, '2026-11-23 01:23:20'),
(4, 'ocean-blue', 'Ocean Blue', 'light', '{\"bg\":\"#EAF4FC\",\"surface\":\"#FFFFFF\",\"text\":\"#0A2A4A\",\"muted\":\"#4B6A88\",\"accent\":\"#0369A1\",\"accent2\":\"#0EA5E9\",\"border\":\"#CFE3F3\",\"on_accent\":\"#FFFFFF\"}', 0, 1, 4, '2026-11-23 01:23:20'),
(5, 'warm-sand', 'Warm Sand', 'light', '{\"bg\":\"#F6EFE4\",\"surface\":\"#FFFBF5\",\"text\":\"#3E2F23\",\"muted\":\"#7A6652\",\"accent\":\"#8A5A33\",\"accent2\":\"#C29A6B\",\"border\":\"#E5D8C3\",\"on_accent\":\"#FFFFFF\"}', 0, 1, 5, '2026-11-23 01:23:20');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `achievements`
--
ALTER TABLE `achievements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_achievements_public` (`status`,`deleted_at`,`sort_order`),
  ADD KEY `idx_achievements_category` (`category_id`);

--
-- Indexes for table `achievement_attachments`
--
ALTER TABLE `achievement_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_achievement_attachments` (`achievement_id`,`sort_order`),
  ADD KEY `fk_achievement_att_media` (`media_id`);

--
-- Indexes for table `achievement_categories`
--
ALTER TABLE `achievement_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_achievement_categories_slug` (`slug`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_activity_logs_created` (`created_at`),
  ADD KEY `idx_activity_logs_admin` (`admin_id`);

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_admins_username` (`username`),
  ADD UNIQUE KEY `uq_admins_email` (`email`);

--
-- Indexes for table `contact_messages`
--
ALTER TABLE `contact_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_contact_messages_status` (`status`,`deleted_at`,`created_at`),
  ADD KEY `idx_contact_messages_email` (`email`);

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documents_public` (`status`,`deleted_at`,`doc_type`),
  ADD KEY `fk_documents_media` (`media_id`);

--
-- Indexes for table `education`
--
ALTER TABLE `education`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_education_public` (`status`,`deleted_at`,`sort_order`);

--
-- Indexes for table `experiences`
--
ALTER TABLE `experiences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_experiences_public` (`status`,`deleted_at`,`entry_type`,`sort_order`);

--
-- Indexes for table `experience_highlights`
--
ALTER TABLE `experience_highlights`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_experience_highlights` (`experience_id`,`sort_order`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_login_attempts_ip` (`ip_address`,`attempted_at`),
  ADD KEY `idx_login_attempts_user` (`username`,`attempted_at`);

--
-- Indexes for table `mail_log`
--
ALTER TABLE `mail_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_mail_log_created` (`created_at`),
  ADD KEY `idx_mail_log_related` (`related_type`,`related_id`);

--
-- Indexes for table `media`
--
ALTER TABLE `media`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_media_stored_name` (`stored_name`),
  ADD KEY `idx_media_folder` (`folder`),
  ADD KEY `idx_media_deleted` (`deleted_at`),
  ADD KEY `fk_media_admin` (`uploaded_by`);

--
-- Indexes for table `message_replies`
--
ALTER TABLE `message_replies`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_message_replies_message` (`message_id`,`created_at`),
  ADD KEY `fk_message_replies_admin` (`admin_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_unread` (`is_read`,`created_at`);

--
-- Indexes for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notification_prefs` (`admin_id`,`event_type`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  ADD KEY `idx_password_resets_admin` (`admin_id`),
  ADD KEY `idx_password_resets_expires` (`expires_at`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_projects_slug` (`slug`),
  ADD KEY `idx_projects_public` (`status`,`deleted_at`,`sort_order`),
  ADD KEY `idx_projects_category` (`category_id`),
  ADD KEY `idx_projects_origin` (`origin_id`),
  ADD KEY `idx_projects_featured` (`is_featured`),
  ADD KEY `fk_projects_thumbnail` (`thumbnail_media_id`);

--
-- Indexes for table `project_categories`
--
ALTER TABLE `project_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_project_categories_slug` (`slug`),
  ADD KEY `idx_project_categories_kind` (`kind`,`sort_order`);

--
-- Indexes for table `project_images`
--
ALTER TABLE `project_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project_images_project` (`project_id`,`sort_order`),
  ADD KEY `fk_project_images_media` (`media_id`);

--
-- Indexes for table `project_links`
--
ALTER TABLE `project_links`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_project_links_project` (`project_id`,`sort_order`);

--
-- Indexes for table `project_skills`
--
ALTER TABLE `project_skills`
  ADD PRIMARY KEY (`project_id`,`skill_id`),
  ADD KEY `idx_project_skills_skill` (`skill_id`);

--
-- Indexes for table `push_deliveries`
--
ALTER TABLE `push_deliveries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_push_deliveries_notification` (`notification_id`),
  ADD KEY `idx_push_deliveries_subscription` (`subscription_id`);

--
-- Indexes for table `push_subscriptions`
--
ALTER TABLE `push_subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_push_subscriptions_endpoint` (`endpoint_hash`),
  ADD KEY `idx_push_subscriptions_admin` (`admin_id`);

--
-- Indexes for table `rate_limits`
--
ALTER TABLE `rate_limits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rate_limits` (`bucket`,`identifier_hash`),
  ADD KEY `idx_rate_limits_window` (`window_start`);

--
-- Indexes for table `recycle_bin`
--
ALTER TABLE `recycle_bin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_recycle_bin_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_recycle_bin_purge` (`purge_after`),
  ADD KEY `fk_recycle_bin_admin` (`deleted_by`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reviews_public` (`status`,`deleted_at`,`approved_at`),
  ADD KEY `idx_reviews_email` (`reviewer_email`);

--
-- Indexes for table `review_verifications`
--
ALTER TABLE `review_verifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_review_verifications_token` (`token_hash`),
  ADD KEY `idx_review_verifications_review` (`review_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`setting_key`),
  ADD KEY `idx_settings_group` (`setting_group`);

--
-- Indexes for table `site_content`
--
ALTER TABLE `site_content`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_site_content_key` (`content_key`);

--
-- Indexes for table `skills`
--
ALTER TABLE `skills`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_skills_slug` (`slug`),
  ADD KEY `idx_skills_public` (`status`,`deleted_at`,`category_id`,`sort_order`),
  ADD KEY `fk_skills_category` (`category_id`),
  ADD KEY `idx_skills_icon` (`icon_media_id`);

--
-- Indexes for table `skill_categories`
--
ALTER TABLE `skill_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_skill_categories_slug` (`slug`);

--
-- Indexes for table `social_links`
--
ALTER TABLE `social_links`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_social_links_order` (`is_published`,`sort_order`);

--
-- Indexes for table `themes`
--
ALTER TABLE `themes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_themes_slug` (`slug`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `achievements`
--
ALTER TABLE `achievements`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `achievement_attachments`
--
ALTER TABLE `achievement_attachments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `achievement_categories`
--
ALTER TABLE `achievement_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=142;

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `contact_messages`
--
ALTER TABLE `contact_messages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `documents`
--
ALTER TABLE `documents`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `education`
--
ALTER TABLE `education`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `experiences`
--
ALTER TABLE `experiences`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `experience_highlights`
--
ALTER TABLE `experience_highlights`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `mail_log`
--
ALTER TABLE `mail_log`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `media`
--
ALTER TABLE `media`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `message_replies`
--
ALTER TABLE `message_replies`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `project_categories`
--
ALTER TABLE `project_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `project_images`
--
ALTER TABLE `project_images`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `project_links`
--
ALTER TABLE `project_links`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `push_deliveries`
--
ALTER TABLE `push_deliveries`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `push_subscriptions`
--
ALTER TABLE `push_subscriptions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rate_limits`
--
ALTER TABLE `rate_limits`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=90;

--
-- AUTO_INCREMENT for table `recycle_bin`
--
ALTER TABLE `recycle_bin`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `review_verifications`
--
ALTER TABLE `review_verifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `site_content`
--
ALTER TABLE `site_content`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `skills`
--
ALTER TABLE `skills`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `skill_categories`
--
ALTER TABLE `skill_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `social_links`
--
ALTER TABLE `social_links`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `themes`
--
ALTER TABLE `themes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `achievements`
--
ALTER TABLE `achievements`
  ADD CONSTRAINT `fk_achievements_category` FOREIGN KEY (`category_id`) REFERENCES `achievement_categories` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `achievement_attachments`
--
ALTER TABLE `achievement_attachments`
  ADD CONSTRAINT `fk_achievement_att_achievement` FOREIGN KEY (`achievement_id`) REFERENCES `achievements` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_achievement_att_media` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `fk_activity_logs_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `fk_documents_media` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `experience_highlights`
--
ALTER TABLE `experience_highlights`
  ADD CONSTRAINT `fk_experience_highlights_exp` FOREIGN KEY (`experience_id`) REFERENCES `experiences` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `media`
--
ALTER TABLE `media`
  ADD CONSTRAINT `fk_media_admin` FOREIGN KEY (`uploaded_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `message_replies`
--
ALTER TABLE `message_replies`
  ADD CONSTRAINT `fk_message_replies_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_message_replies_message` FOREIGN KEY (`message_id`) REFERENCES `contact_messages` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notification_preferences`
--
ALTER TABLE `notification_preferences`
  ADD CONSTRAINT `fk_notification_prefs_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_password_resets_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_projects_category` FOREIGN KEY (`category_id`) REFERENCES `project_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_projects_origin` FOREIGN KEY (`origin_id`) REFERENCES `project_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_projects_thumbnail` FOREIGN KEY (`thumbnail_media_id`) REFERENCES `media` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `project_images`
--
ALTER TABLE `project_images`
  ADD CONSTRAINT `fk_project_images_media` FOREIGN KEY (`media_id`) REFERENCES `media` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_project_images_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_links`
--
ALTER TABLE `project_links`
  ADD CONSTRAINT `fk_project_links_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_skills`
--
ALTER TABLE `project_skills`
  ADD CONSTRAINT `fk_project_skills_project` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_project_skills_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `push_deliveries`
--
ALTER TABLE `push_deliveries`
  ADD CONSTRAINT `fk_push_deliveries_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_push_deliveries_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `push_subscriptions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `push_subscriptions`
--
ALTER TABLE `push_subscriptions`
  ADD CONSTRAINT `fk_push_subscriptions_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `recycle_bin`
--
ALTER TABLE `recycle_bin`
  ADD CONSTRAINT `fk_recycle_bin_admin` FOREIGN KEY (`deleted_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `review_verifications`
--
ALTER TABLE `review_verifications`
  ADD CONSTRAINT `fk_review_verifications_review` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `skills`
--
ALTER TABLE `skills`
  ADD CONSTRAINT `fk_skills_category` FOREIGN KEY (`category_id`) REFERENCES `skill_categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_skills_icon_media` FOREIGN KEY (`icon_media_id`) REFERENCES `media` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
