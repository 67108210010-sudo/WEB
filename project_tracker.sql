-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 27, 2026 at 10:47 AM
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
-- Database: `project_tracker`
--

-- --------------------------------------------------------

--
-- Table structure for table `activities`
--

CREATE TABLE `activities` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activities`
--

INSERT INTO `activities` (`id`, `name`) VALUES
(1, 'ประชุมชี้แจง'),
(2, 'อบรมให้ความรู้'),
(3, 'สำรวจพื้นที่'),
(4, 'ติดตามผล'),
(5, 'ประเมินผล'),
(6, 'จัดทำแผนงาน'),
(7, 'ดำเนินการก่อสร้าง/ปรับปรุง'),
(8, 'จัดซื้อวัสดุอุปกรณ์'),
(9, 'จัดทำรายงานสรุปผล'),
(10, 'ลงพื้นที่ติดตามความก้าวหน้า');

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(50) NOT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `comments`
--

CREATE TABLE `comments` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `content` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `comments`
--

INSERT INTO `comments` (`id`, `project_id`, `user_id`, `content`, `created_at`) VALUES
(6, 18, 5, 'Good', '2026-03-17 07:28:39'),
(7, 18, 5, 'GG', '2026-03-17 07:28:44'),
(8, 19, 5, 'Good', '2026-03-18 07:50:22');

-- --------------------------------------------------------

--
-- Table structure for table `districts`
--

CREATE TABLE `districts` (
  `id` int(11) NOT NULL,
  `province_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `districts`
--

INSERT INTO `districts` (`id`, `province_id`, `name`) VALUES
(1, 1, 'เมืองกระบี่'),
(2, 1, 'คลองท่อม'),
(3, 1, 'อ่าวลึก'),
(4, 2, 'เมืองสุราษฎร์ธานี'),
(5, 2, 'เกาะสมุย'),
(6, 2, 'เกาะพะงัน'),
(7, 1, 'เขาพนม'),
(8, 1, 'เกาะลันตา'),
(9, 1, 'ปลายพระยา'),
(10, 1, 'ลำทับ'),
(11, 1, 'เหนือคลอง'),
(12, 2, 'กาญจนดิษฐ์'),
(13, 2, 'ไชยา'),
(14, 2, 'ท่าฉาง'),
(15, 2, 'บ้านนาสาร'),
(16, 2, 'พุนพิน'),
(17, 2, 'ดอนสัก'),
(18, 2, 'วิภาวดี');

-- --------------------------------------------------------

--
-- Table structure for table `kpi_indicators`
--

CREATE TABLE `kpi_indicators` (
  `id` int(11) NOT NULL,
  `activity_id` int(11) NOT NULL COMMENT 'กิจกรรมที่สังกัด',
  `name` varchar(200) NOT NULL COMMENT 'ชื่อตัวชี้วัด เช่น จำนวนผู้เข้าร่วม',
  `unit` varchar(50) NOT NULL COMMENT 'หน่วยวัด เช่น คน, %, กม., บาท',
  `default_target` decimal(15,2) DEFAULT NULL COMMENT 'เป้าหมาย default (ปรับได้ต่อโครงการ)',
  `measure_type` enum('number','percent','text') NOT NULL DEFAULT 'number' COMMENT 'ประเภทการวัด: number=ตัวเลข, percent=ร้อยละ, text=บรรยาย',
  `sort_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kpi_indicators`
--

INSERT INTO `kpi_indicators` (`id`, `activity_id`, `name`, `unit`, `default_target`, `measure_type`, `sort_order`) VALUES
(1, 1, 'จำนวนผู้เข้าร่วมประชุม', 'คน', 30.00, 'number', 1),
(2, 1, 'ร้อยละผู้เข้าร่วมตามเป้าหมาย', '%', 80.00, 'percent', 2),
(3, 1, 'ร้อยละความพึงพอใจของผู้เข้าร่วม', '%', 80.00, 'percent', 3),
(4, 2, 'จำนวนผู้ผ่านการอบรม', 'คน', 25.00, 'number', 1),
(5, 2, 'ร้อยละผู้ผ่านการทดสอบหลังอบรม', '%', 70.00, 'percent', 2),
(6, 2, 'ร้อยละความพึงพอใจต่อหลักสูตร', '%', 80.00, 'percent', 3),
(7, 3, 'จำนวนพื้นที่ที่สำรวจ', 'แห่ง', 5.00, 'number', 1),
(8, 3, 'ความครอบคลุมพื้นที่เป้าหมาย', '%', 100.00, 'percent', 2),
(9, 4, 'จำนวนครั้งที่ติดตาม', 'ครั้ง', 4.00, 'number', 1),
(10, 4, 'ร้อยละโครงการที่บรรลุเป้าหมาย', '%', 80.00, 'percent', 2),
(11, 5, 'ร้อยละความสำเร็จตามแผนงาน', '%', 80.00, 'percent', 1),
(12, 5, 'จำนวนข้อเสนอแนะที่นำไปใช้', 'ข้อ', 3.00, 'number', 2),
(13, 6, 'จำนวนแผนงานที่จัดทำ', 'ฉบับ', 1.00, 'number', 1),
(14, 6, 'แผนงานผ่านการอนุมัติ', 'ฉบับ', 1.00, 'number', 2),
(15, 7, 'ปริมาณงานที่ดำเนินการ', '%', 100.00, 'percent', 1),
(16, 7, 'งบประมาณที่ใช้ไม่เกินแผน', '%', 100.00, 'percent', 2),
(17, 7, 'แล้วเสร็จตามกำหนดเวลา', 'ครั้ง', 1.00, 'number', 3),
(18, 8, 'รายการวัสดุที่จัดซื้อครบถ้วน', '%', 100.00, 'percent', 1),
(19, 8, 'ประหยัดงบเทียบราคากลาง', '%', 10.00, 'percent', 2),
(20, 9, 'รายงานจัดส่งตามกำหนด', 'ฉบับ', 1.00, 'number', 1),
(21, 9, 'ผู้รับผิดชอบรับทราบรายงาน', 'คน', 3.00, 'number', 2),
(22, 10, 'จำนวนครั้งลงพื้นที่', 'ครั้ง', 2.00, 'number', 1),
(23, 10, 'ร้อยละปัญหาที่แก้ไขได้', '%', 80.00, 'percent', 2);

-- --------------------------------------------------------

--
-- Table structure for table `projects`
--

CREATE TABLE `projects` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `province` varchar(100) DEFAULT NULL,
  `strategy` varchar(255) DEFAULT NULL,
  `districts` text DEFAULT NULL,
  `activities` text DEFAULT NULL,
  `status` enum('วางแผน','กำลังดำเนินการ','เสร็จสิ้น','ระงับ') DEFAULT 'วางแผน',
  `progress` int(11) DEFAULT 0 COMMENT 'เปอร์เซ็นต์ความคืบหน้า 0-100',
  `province_id` int(11) DEFAULT NULL,
  `district_id` int(11) DEFAULT NULL,
  `strategy_id` int(11) DEFAULT NULL,
  `sub_project_id` int(11) DEFAULT NULL,
  `activity_id` int(11) DEFAULT NULL,
  `custom_calculated_progress` int(11) DEFAULT 0,
  `districts_selected` text DEFAULT NULL,
  `activities_selected` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `budget` decimal(15,2) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `responsible_person` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `projects`
--

INSERT INTO `projects` (`id`, `name`, `description`, `province`, `strategy`, `districts`, `activities`, `status`, `progress`, `province_id`, `district_id`, `strategy_id`, `sub_project_id`, `activity_id`, `custom_calculated_progress`, `districts_selected`, `activities_selected`, `image_path`, `updated_at`, `created_at`, `budget`, `start_date`, `end_date`, `responsible_person`) VALUES
(16, 'โครงการโรงเรียนคุณภาพชุมชน', '', NULL, NULL, NULL, NULL, 'เสร็จสิ้น', 100, 1, 2, 3, 7, NULL, 0, NULL, NULL, 'uploads/projects/project_1957063396496391.jpg', '2026-03-20 07:58:38', '2026-03-17 06:55:37', NULL, NULL, NULL, NULL),
(17, 'โครงการตลาดเกษตรกร', '', NULL, NULL, NULL, NULL, 'ระงับ', 0, 1, 9, 2, 5, NULL, 0, NULL, NULL, 'uploads/projects/project_972907687af2184d.jpg', '2026-03-20 07:58:52', '2026-03-17 07:15:34', NULL, NULL, NULL, NULL),
(18, 'โครงการขยายระบบไฟฟ้าชุมชน', '', NULL, NULL, NULL, NULL, 'ระงับ', 0, 2, 12, 1, 3, NULL, 0, NULL, NULL, 'uploads/projects/project_11b3bbd124908557.jpg', '2026-03-20 07:58:47', '2026-03-17 07:24:00', NULL, NULL, NULL, NULL),
(19, 'โครงการท่องเที่ยวเชิงนิเวศ', '', NULL, NULL, NULL, NULL, 'เสร็จสิ้น', 100, 1, 3, 2, 6, NULL, 0, NULL, NULL, 'uploads/projects/project_755bf7b10f25ed64.jpg', '2026-03-20 07:58:31', '2026-03-17 07:48:30', NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `project_activities`
--

CREATE TABLE `project_activities` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `activity_id` int(11) DEFAULT NULL,
  `activity_name` varchar(255) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `kpi_target` varchar(500) DEFAULT NULL COMMENT 'เป้าหมาย KPI',
  `kpi_result` varchar(500) DEFAULT NULL COMMENT 'ผลลัพธ์ KPI จริง',
  `start_date` date DEFAULT NULL COMMENT 'วันเริ่มกิจกรรม',
  `end_date` date DEFAULT NULL COMMENT 'วันจบกิจกรรม',
  `status` enum('ยังไม่เริ่ม','กำลังดำเนินการ','เสร็จสิ้น','ยกเลิก') NOT NULL DEFAULT 'ยังไม่เริ่ม' COMMENT 'สถานะกิจกรรม',
  `budget_allocated` decimal(15,2) DEFAULT NULL COMMENT 'งบประมาณที่ได้รับจัดสรร (บาท)',
  `budget_used` decimal(15,2) DEFAULT NULL COMMENT 'งบประมาณที่ใช้จริง (บาท)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_files`
--

CREATE TABLE `project_files` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL COMMENT 'ชื่อไฟล์ต้นฉบับ',
  `file_path` varchar(500) NOT NULL COMMENT 'path ที่เก็บ',
  `file_size` int(11) NOT NULL COMMENT 'bytes',
  `file_type` varchar(100) NOT NULL COMMENT 'MIME type',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_images`
--

CREATE TABLE `project_images` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_kpi_results`
--

CREATE TABLE `project_kpi_results` (
  `id` int(11) NOT NULL,
  `project_activity_id` int(11) NOT NULL COMMENT 'FK → project_activities.id',
  `kpi_indicator_id` int(11) DEFAULT NULL COMMENT 'FK → kpi_indicators.id (NULL ถ้าเป็น custom KPI)',
  `indicator_name` varchar(200) NOT NULL COMMENT 'ชื่อตัวชี้วัด (copy มาเผื่อ indicator ถูกลบ)',
  `unit` varchar(50) NOT NULL DEFAULT '' COMMENT 'หน่วยวัด',
  `measure_type` enum('number','percent','text') NOT NULL DEFAULT 'number',
  `target_value` decimal(15,2) DEFAULT NULL COMMENT 'เป้าหมาย',
  `actual_value` decimal(15,2) DEFAULT NULL COMMENT 'ผลจริง',
  `actual_text` varchar(500) DEFAULT NULL COMMENT 'ผลจริงแบบข้อความ (สำหรับ measure_type=text)',
  `achievement_pct` decimal(5,2) GENERATED ALWAYS AS (case when `target_value` is null or `target_value` = 0 then NULL when `measure_type` = 'percent' then `actual_value` else least(round(`actual_value` / `target_value` * 100,2),999.99) end) STORED COMMENT 'ร้อยละความสำเร็จ (คำนวณอัตโนมัติ)',
  `note` text DEFAULT NULL COMMENT 'หมายเหตุ',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_likes`
--

CREATE TABLE `project_likes` (
  `project_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `project_likes`
--

INSERT INTO `project_likes` (`project_id`, `user_id`, `created_at`) VALUES
(18, 5, '2026-03-17 07:28:31'),
(19, 5, '2026-03-18 07:50:25');

-- --------------------------------------------------------

--
-- Table structure for table `project_logs`
--

CREATE TABLE `project_logs` (
  `id` int(11) NOT NULL,
  `project_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action` varchar(50) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `project_tags`
--

CREATE TABLE `project_tags` (
  `project_id` int(11) NOT NULL,
  `tag_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `provinces`
--

CREATE TABLE `provinces` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `provinces`
--

INSERT INTO `provinces` (`id`, `name`) VALUES
(1, 'กระบี่'),
(2, 'สุราษฎร์ธานี');

-- --------------------------------------------------------

--
-- Table structure for table `strategies`
--

CREATE TABLE `strategies` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `strategies`
--

INSERT INTO `strategies` (`id`, `name`) VALUES
(1, 'กลยุทธ์เชิงรุก'),
(2, 'กลยุทธ์เชิงรับ'),
(3, 'กลยุทธ์สร้างการมีส่วนร่วม');

-- --------------------------------------------------------

--
-- Table structure for table `sub_projects`
--

CREATE TABLE `sub_projects` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `strategy_id` int(11) DEFAULT NULL COMMENT 'กลยุทธ์ที่สังกัด'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sub_projects`
--

INSERT INTO `sub_projects` (`id`, `name`, `strategy_id`) VALUES
(1, 'โครงการพัฒนาแหล่งน้ำเพื่อการเกษตร', 1),
(2, 'โครงการก่อสร้างถนนชนบท', 1),
(3, 'โครงการขยายระบบไฟฟ้าชุมชน', 1),
(4, 'โครงการส่งเสริมอาชีพชุมชน', 2),
(5, 'โครงการตลาดเกษตรกร', 2),
(6, 'โครงการท่องเที่ยวเชิงนิเวศ', 2),
(7, 'โครงการโรงเรียนคุณภาพชุมชน', 3),
(8, 'โครงการศูนย์พัฒนาเด็กเล็ก', 3),
(9, 'โครงการทุนการศึกษานักเรียนยากจน', 3);

-- --------------------------------------------------------

--
-- Table structure for table `tags`
--

CREATE TABLE `tags` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `color` varchar(7) NOT NULL DEFAULT '#6c757d' COMMENT 'hex color เช่น #8B4513'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tags`
--

INSERT INTO `tags` (`id`, `name`, `color`) VALUES
(1, 'เร่งด่วน', '#dc3545'),
(2, 'งบประมาณสูง', '#fd7e14'),
(3, 'พัฒนาชุมชน', '#198754'),
(4, 'โครงสร้างพื้นฐาน', '#0d6efd'),
(5, 'การศึกษา', '#6610f2'),
(6, 'สาธารณสุข', '#20c997');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_expiry` datetime DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `fullname` varchar(100) DEFAULT NULL,
  `profile_pic` varchar(255) DEFAULT NULL,
  `role` enum('admin','user') DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `email_verified` tinyint(1) DEFAULT 0,
  `email_verify_token` varchar(64) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `reset_token`, `reset_expiry`, `email`, `avatar`, `fullname`, `profile_pic`, `role`, `created_at`, `email_verified`, `email_verify_token`) VALUES
(1, 'admin', '$2y$10$NG2h7DwA/fEQhboZzzjuR.8/hwdajtZYwpFik8EixdSZxhdIFQZqi', NULL, NULL, '67108210043@rpu.ac.th', 'uploads/avatars/avatar_1_69aa735f37114.png', '', NULL, 'admin', '2026-03-04 06:24:34', 0, NULL),
(4, 'dnaipuch', '$2y$10$8UjpBFCu9J7ugOUZ17.pwOsbww5i8eMi7c5WPKpTChLbVdJkjbes.', NULL, NULL, 'dnaipuch989@gmail.com', 'uploads/avatars/avatar_4_2302ce3778d3dac5.png', NULL, NULL, 'user', '2026-03-10 07:21:48', 0, NULL),
(5, 'eieiza555', '$2y$10$I4gOTMmfLzfLt9ZKHx4JiemmQaOzmNsJ2wn8PfIaKPBC1y4jqs4Y.', NULL, NULL, 'dnaipuch890@gmail.com', NULL, NULL, NULL, 'user', '2026-03-17 05:10:22', 0, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activities`
--
ALTER TABLE `activities`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `districts`
--
ALTER TABLE `districts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `province_id` (`province_id`);

--
-- Indexes for table `kpi_indicators`
--
ALTER TABLE `kpi_indicators`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kpi_activity` (`activity_id`);

--
-- Indexes for table `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_province` (`province_id`),
  ADD KEY `fk_district` (`district_id`),
  ADD KEY `fk_strategy` (`strategy_id`),
  ADD KEY `fk_sub_project` (`sub_project_id`),
  ADD KEY `fk_activity` (`activity_id`);

--
-- Indexes for table `project_activities`
--
ALTER TABLE `project_activities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`),
  ADD KEY `activity_id` (`activity_id`);

--
-- Indexes for table `project_files`
--
ALTER TABLE `project_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `project_images`
--
ALTER TABLE `project_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`);

--
-- Indexes for table `project_kpi_results`
--
ALTER TABLE `project_kpi_results`
  ADD PRIMARY KEY (`id`),
  ADD KEY `kpi_indicator_id` (`kpi_indicator_id`),
  ADD KEY `idx_pkr_pa` (`project_activity_id`);

--
-- Indexes for table `project_likes`
--
ALTER TABLE `project_likes`
  ADD PRIMARY KEY (`project_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `project_logs`
--
ALTER TABLE `project_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `project_id` (`project_id`);

--
-- Indexes for table `project_tags`
--
ALTER TABLE `project_tags`
  ADD PRIMARY KEY (`project_id`,`tag_id`),
  ADD KEY `tag_id` (`tag_id`);

--
-- Indexes for table `provinces`
--
ALTER TABLE `provinces`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `strategies`
--
ALTER TABLE `strategies`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sub_projects`
--
ALTER TABLE `sub_projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_sub_strategy` (`strategy_id`);

--
-- Indexes for table `tags`
--
ALTER TABLE `tags`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activities`
--
ALTER TABLE `activities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `districts`
--
ALTER TABLE `districts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `kpi_indicators`
--
ALTER TABLE `kpi_indicators`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `projects`
--
ALTER TABLE `projects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `project_activities`
--
ALTER TABLE `project_activities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `project_files`
--
ALTER TABLE `project_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `project_images`
--
ALTER TABLE `project_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `project_kpi_results`
--
ALTER TABLE `project_kpi_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `project_logs`
--
ALTER TABLE `project_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `provinces`
--
ALTER TABLE `provinces`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `strategies`
--
ALTER TABLE `strategies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sub_projects`
--
ALTER TABLE `sub_projects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `tags`
--
ALTER TABLE `tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `activity_logs_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `comments`
--
ALTER TABLE `comments`
  ADD CONSTRAINT `comments_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `districts`
--
ALTER TABLE `districts`
  ADD CONSTRAINT `districts_ibfk_1` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `kpi_indicators`
--
ALTER TABLE `kpi_indicators`
  ADD CONSTRAINT `kpi_indicators_ibfk_1` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_activity` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`),
  ADD CONSTRAINT `fk_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  ADD CONSTRAINT `fk_province` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`),
  ADD CONSTRAINT `fk_strategy` FOREIGN KEY (`strategy_id`) REFERENCES `strategies` (`id`),
  ADD CONSTRAINT `fk_sub_project` FOREIGN KEY (`sub_project_id`) REFERENCES `sub_projects` (`id`),
  ADD CONSTRAINT `projects_ibfk_1` FOREIGN KEY (`province_id`) REFERENCES `provinces` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `projects_ibfk_2` FOREIGN KEY (`strategy_id`) REFERENCES `strategies` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `project_activities`
--
ALTER TABLE `project_activities`
  ADD CONSTRAINT `project_activities_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_activities_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `activities` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `project_files`
--
ALTER TABLE `project_files`
  ADD CONSTRAINT `project_files_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_files_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_images`
--
ALTER TABLE `project_images`
  ADD CONSTRAINT `project_images_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_kpi_results`
--
ALTER TABLE `project_kpi_results`
  ADD CONSTRAINT `project_kpi_results_ibfk_1` FOREIGN KEY (`project_activity_id`) REFERENCES `project_activities` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_kpi_results_ibfk_2` FOREIGN KEY (`kpi_indicator_id`) REFERENCES `kpi_indicators` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `project_likes`
--
ALTER TABLE `project_likes`
  ADD CONSTRAINT `project_likes_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_likes_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_logs`
--
ALTER TABLE `project_logs`
  ADD CONSTRAINT `project_logs_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `project_tags`
--
ALTER TABLE `project_tags`
  ADD CONSTRAINT `project_tags_ibfk_1` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `project_tags_ibfk_2` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `sub_projects`
--
ALTER TABLE `sub_projects`
  ADD CONSTRAINT `fk_sub_strategy` FOREIGN KEY (`strategy_id`) REFERENCES `strategies` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
