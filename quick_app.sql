-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 05, 2025 at 08:48 PM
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
-- Database: `quick_app`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `email`, `password`, `created_at`) VALUES
(1, 'mika@admin.com', '$2y$10$YLRK.A9VZYQaia6mSgmk8.noEy16DymOmXk/J/O70a13HTSB1cpGa', '2025-12-06 02:26:53');

-- --------------------------------------------------------

--
-- Table structure for table `feedback`
--

CREATE TABLE `feedback` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `staff_branch` varchar(150) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) DEFAULT NULL,
  `message` text NOT NULL,
  `rating` tinyint(1) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `feedback`
--

INSERT INTO `feedback` (`id`, `staff_id`, `staff_branch`, `user_id`, `user_name`, `message`, `rating`, `is_read`, `created_at`) VALUES
(1, 0, 'ANNEX', 1, 'test', 'gfds', 4, 0, '2025-12-06 01:54:57'),
(2, 0, 'ANNEX', 1, 'test', 'kjgs', 2, 0, '2025-12-06 02:01:17'),
(3, 0, 'ANNEX', 1, 'test', 'waw', 3, 0, '2025-12-06 02:01:36'),
(4, 0, 'OZANAM', 1, 'test', 'qwertyu', 1, 0, '2025-12-06 02:02:01'),
(6, 0, 'ANNEX', 3, 'new', 'wawawawa', 5, 0, '2025-12-06 02:06:58');

-- --------------------------------------------------------

--
-- Table structure for table `feedbacks`
--

CREATE TABLE `feedbacks` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `target` varchar(20) NOT NULL DEFAULT 'robert',
  `rating` tinyint(1) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `feedbacks`
--

INSERT INTO `feedbacks` (`id`, `user_id`, `name`, `email`, `message`, `is_read`, `target`, `rating`, `created_at`) VALUES
(5, 1, 'test', '', 'gfds', 0, 'robert', 4, '2025-12-06 01:59:53'),
(6, 1, 'test', '', 'gfds', 0, 'sofia', 5, '2025-12-06 02:00:09'),
(7, 1, 'test', '', 'gfds', 0, 'staff_963876', 3, '2025-12-06 02:00:13'),
(8, 1, 'test', '', 'kjgs', 0, 'robert', 2, '2025-12-06 02:01:17'),
(10, 1, 'test', '', 'qwertyu', 0, 'sofia', 1, '2025-12-06 02:02:01'),
(11, 1, 'test', '', 'kk', 0, 'staff_710368', 3, '2025-12-06 02:02:37');

-- --------------------------------------------------------

--
-- Table structure for table `meals`
--

CREATE TABLE `meals` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `meals`
--

INSERT INTO `meals` (`id`, `name`, `description`, `image`, `created_at`) VALUES
(1, 'Afritada', 'Afritada - hearty tomato-based stew', '1764960120_Technological_University_of_the_Philippines_Seal.svg.png', '2025-11-30 20:19:22'),
(2, 'Menudo', 'Menudo - traditional pork stew with veggies', '1764505179_Screenshot_2025-01-24_103926.png', '2025-11-30 20:19:22'),
(3, 'Adobo', 'sdghjk', '1764505167_Screenshot_2024-12-31_220109.png', '2025-11-30 20:19:22'),
(4, 'Tortang Talong', 'Tortang Talong - grilled eggplant omelette', '1764505186_Screenshot_2025-01-30_155422.png', '2025-11-30 20:19:22'),
(5, 'Chicken', 'Chicken - classic fried or roasted chicken', '1764505175_Screenshot_2025-01-08_195914.png', '2025-11-30 20:19:22'),
(6, 'Shawarma Rice', 'Shawarma Rice - rice topped with shawarma-style chicken', '1764505183_Screenshot_2025-01-24_150355.png', '2025-11-30 20:19:22');

-- --------------------------------------------------------

--
-- Table structure for table `meal_images`
--

CREATE TABLE `meal_images` (
  `id` int(11) NOT NULL,
  `meal_name` varchar(255) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `meal_images`
--

INSERT INTO `meal_images` (`id`, `meal_name`, `filename`, `uploaded_at`) VALUES
(10, 'ANNEX', 'meal_1764956469_f6cc8e89_ANNEX.png', '2025-12-06 01:41:09'),
(11, 'OZANAM', 'meal_1764956489_5c630d3d_OZANAM.jpg', '2025-12-06 01:41:29');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) NOT NULL,
  `meal` varchar(255) NOT NULL,
  `pickup_time` varchar(50) NOT NULL,
  `source` varchar(50) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `claimed` tinyint(1) NOT NULL DEFAULT 0,
  `paid` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `orders`
--
DELIMITER $$
CREATE TRIGGER `trg_orders_after_delete` AFTER DELETE ON `orders` FOR EACH ROW UPDATE pickup_slots
SET reserved_count = GREATEST(reserved_count - COALESCE(OLD.quantity,1), 0)
WHERE slot_date = DATE(OLD.created_at) AND pickup_time = OLD.pickup_time
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `order_files`
--

CREATE TABLE `order_files` (
  `id` int(11) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `filename` varchar(255) NOT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `order_submissions`
--

CREATE TABLE `order_submissions` (
  `id` int(11) NOT NULL,
  `table_name` varchar(64) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `sent` tinyint(1) NOT NULL DEFAULT 0,
  `sent_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `file_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `order_submissions`
--

INSERT INTO `order_submissions` (`id`, `table_name`, `order_id`, `user_id`, `sent`, `sent_at`, `notes`, `file_id`) VALUES
(116, 'ozanam_orders', 19, 1, 1, '2025-12-06 01:25:32', NULL, NULL),
(117, 'ozanam_orders', 19, 1, 1, '2025-12-06 01:27:36', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `ozanam_meals`
--

CREATE TABLE `ozanam_meals` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `confirmed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ozanam_meals`
--

INSERT INTO `ozanam_meals` (`id`, `name`, `description`, `image`, `confirmed`, `created_at`) VALUES
(1, 'Coming soon', 'More items coming soon.', '1764505200_Screenshot_2025-01-08_195914.png', 0, '2025-11-30 20:20:00'),
(2, 'hgfdsa', 'More items coming soon.', '1764505204_Screenshot_2025-01-30_160949.png', 0, '2025-11-30 20:20:04'),
(3, 'lkuytfvcb', 'More items coming soon.', '1764505211_Screenshot_2025-01-31_235853.png', 0, '2025-11-30 20:20:11'),
(4, 'fghfhgf', 'More items coming soon.', '1764505218_Screenshot_2025-02-24_102250.png', 0, '2025-11-30 20:20:18');

-- --------------------------------------------------------

--
-- Table structure for table `ozanam_orders`
--

CREATE TABLE `ozanam_orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) NOT NULL,
  `meal` varchar(255) NOT NULL,
  `pickup_time` varchar(50) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `claimed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `paid` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ozanam_orders`
--

INSERT INTO `ozanam_orders` (`id`, `user_id`, `user_name`, `meal`, `pickup_time`, `quantity`, `claimed`, `created_at`, `paid`) VALUES
(19, 1, 'test', 'fghfhgf', '11:30', 2, 0, '2025-12-06 01:25:32', 0);

-- --------------------------------------------------------

--
-- Table structure for table `pending_staff_requests`
--

CREATE TABLE `pending_staff_requests` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `branch` varchar(150) DEFAULT NULL,
  `requested_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pickup_slots`
--

CREATE TABLE `pickup_slots` (
  `id` int(11) NOT NULL,
  `slot_date` date NOT NULL,
  `pickup_time` varchar(50) NOT NULL,
  `reserved_count` int(11) NOT NULL DEFAULT 0,
  `slot_limit` int(11) NOT NULL DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pickup_slots`
--

INSERT INTO `pickup_slots` (`id`, `slot_date`, `pickup_time`, `reserved_count`, `slot_limit`) VALUES
(12, '2025-11-30', '12:00', 0, 10),
(13, '2025-11-30', '13:30', 0, 10),
(14, '2025-11-30', '11:00', 0, 10),
(20, '2025-12-01', '12:30', 0, 10),
(21, '2025-12-01', '13:00', 0, 10),
(22, '2025-12-01', '14:00', 0, 10),
(24, '2025-12-01', '11:30', 0, 10),
(25, '2025-12-01', '11:00', 0, 10),
(40, '2025-12-03', '13:30', 0, 10),
(41, '2025-12-03', '12:30', 0, 10),
(44, '2025-12-03', '13:00', 0, 10),
(45, '2025-12-03', '14:00', 0, 10),
(50, '2025-12-03', '12:00', 0, 10),
(58, '2025-12-03', '11:00', 0, 10),
(70, '2025-12-04', '13:00', 0, 10),
(71, '2025-12-05', '11:00', 1, 10),
(72, '2025-12-05', '11:30', 1, 10),
(73, '2025-12-05', '13:00', 2, 10);

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `staff_name` varchar(150) DEFAULT NULL,
  `branch` varchar(150) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) DEFAULT NULL,
  `rating` int(11) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_custom_meals`
--

CREATE TABLE `staff_custom_meals` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff_custom_meals`
--

INSERT INTO `staff_custom_meals` (`id`, `staff_id`, `name`, `description`, `image`, `created_at`) VALUES
(2, 710368, 'jhr', 'hgr', NULL, '2025-12-03 17:58:48'),
(3, 710368, 'kjg', 'kjh', '20251203105855_staff_710368_Screenshot_2025-01-24_150254.png', '2025-12-03 17:58:55'),
(4, 963876, 'kijhy', 'kijt', NULL, '2025-12-03 17:59:37');

-- --------------------------------------------------------

--
-- Table structure for table `staff_custom_orders`
--

CREATE TABLE `staff_custom_orders` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) NOT NULL,
  `meal` varchar(255) NOT NULL,
  `pickup_time` varchar(50) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `claimed` tinyint(1) NOT NULL DEFAULT 0,
  `paid` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_profiles`
--

CREATE TABLE `staff_profiles` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `meal_card_count` int(11) NOT NULL DEFAULT 6,
  `branch` varchar(150) NOT NULL DEFAULT 'ANNEX',
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff_profiles`
--

INSERT INTO `staff_profiles` (`id`, `staff_id`, `name`, `email`, `password`, `meal_card_count`, `branch`, `created_at`) VALUES
(1, 710368, 'wawa', 'waw@tupc.edu.ph', '$2y$10$TzyCWhbob4v83wQ7UfzZQeYMiroExNEjsHDN5VVPwuFvEJYdA9a6e', 4, 'atake', '2025-12-03 17:05:10'),
(5, 861498, 'Chicken', 'chik@tupc.edu.ph', '$2y$10$2DsJcRvMBnbkxju04w2AQOmtKP.PSd1OmHO66kfn01dCkkV9edTcy', 2, 'ANTAK', '2025-12-06 02:04:21');

-- --------------------------------------------------------

--
-- Table structure for table `staff_qr_codes`
--

CREATE TABLE `staff_qr_codes` (
  `id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `uploaded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff_qr_codes`
--

INSERT INTO `staff_qr_codes` (`id`, `staff_id`, `filename`, `uploaded_at`) VALUES
(1, 963876, 'staff_qr_963876_1764956238.png', '2025-12-06 01:37:18'),
(2, 710368, 'staff_qr_710368_1764956222.png', '2025-12-06 01:37:02');

-- --------------------------------------------------------

--
-- Table structure for table `staff_users`
--

CREATE TABLE `staff_users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff_users`
--

INSERT INTO `staff_users` (`id`, `name`, `email`, `password`, `created_at`) VALUES
(1, 'robert', 'robert@tupc.edu.ph', 'canteenadmin1', '2025-11-30 20:17:40'),
(2, 'sofia', 'sofia@tupc.edu.ph', 'canteenadmin2', '2025-11-30 20:17:40'),
(4, 'max', 'max@tupc.edu.ph', 'canteenadmin3', '2025-12-03 14:01:39');

-- --------------------------------------------------------

--
-- Table structure for table `student_orders`
--

CREATE TABLE `student_orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_name` varchar(150) NOT NULL,
  `meal` varchar(255) NOT NULL,
  `pickup_time` varchar(50) NOT NULL,
  `source` varchar(50) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `paid` tinyint(1) NOT NULL DEFAULT 0,
  `forwarded` tinyint(1) NOT NULL DEFAULT 0,
  `forwarded_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_orders`
--

INSERT INTO `student_orders` (`id`, `user_id`, `user_name`, `meal`, `pickup_time`, `source`, `quantity`, `paid`, `forwarded`, `forwarded_at`, `created_at`) VALUES
(52, 1, 'test', 'Adobo', '11:00', NULL, 1, 0, 0, NULL, '2025-12-06 01:08:08'),
(53, 1, 'test', 'fghfhgf', '11:30', 'ozanam', 1, 0, 1, '2025-12-06 01:27:36', '2025-12-06 01:10:34'),
(54, 1, 'test', 'Afritada', '13:00', NULL, 2, 0, 0, NULL, '2025-12-06 03:30:45');

--
-- Triggers `student_orders`
--
DELIMITER $$
CREATE TRIGGER `trg_student_orders_after_delete` AFTER DELETE ON `student_orders` FOR EACH ROW UPDATE pickup_slots
SET reserved_count = GREATEST(reserved_count - COALESCE(OLD.quantity,1), 0)
WHERE slot_date = DATE(OLD.created_at) AND pickup_time = OLD.pickup_time
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `created_at`) VALUES
(1, 'test', 'test@tup.edu.ph', '$2y$10$bU2dNWhCVXFyStA.D2Kq7u2s1LOJUbZklXZeJv7quxDycYh/h1NZO', '2025-11-30 20:19:02'),
(2, 'mika', 'mika@tup.edu.ph', '$2y$10$XwnOWAK6FUigE6DL0beGPO0S/nZyue8DlHgSULHYurcWJEsx95VY2', '2025-12-01 23:01:03'),
(3, 'new', 'new@tup.edu.ph', '$2y$10$AgVPFUjJIi.HaFt4.O2m4.fyG0BxfnT6iJgcEvkO2ajODRICLgvVe', '2025-12-06 02:05:56');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `feedback`
--
ALTER TABLE `feedback`
  ADD PRIMARY KEY (`id`),
  ADD KEY `staff_id` (`staff_id`),
  ADD KEY `staff_branch` (`staff_branch`);

--
-- Indexes for table `feedbacks`
--
ALTER TABLE `feedbacks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `is_read` (`is_read`),
  ADD KEY `target` (`target`);

--
-- Indexes for table `meals`
--
ALTER TABLE `meals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `meal_images`
--
ALTER TABLE `meal_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `meal_name` (`meal_name`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `order_files`
--
ALTER TABLE `order_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `order_submissions`
--
ALTER TABLE `order_submissions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `file_id` (`file_id`);

--
-- Indexes for table `ozanam_meals`
--
ALTER TABLE `ozanam_meals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD UNIQUE KEY `name_2` (`name`);

--
-- Indexes for table `ozanam_orders`
--
ALTER TABLE `ozanam_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `pending_staff_requests`
--
ALTER TABLE `pending_staff_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `pickup_slots`
--
ALTER TABLE `pickup_slots`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slot_date` (`slot_date`,`pickup_time`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `staff_id` (`staff_id`),
  ADD KEY `branch` (`branch`);

--
-- Indexes for table `staff_custom_meals`
--
ALTER TABLE `staff_custom_meals`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_id` (`staff_id`,`name`),
  ADD KEY `staff_id_2` (`staff_id`);

--
-- Indexes for table `staff_custom_orders`
--
ALTER TABLE `staff_custom_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `staff_id` (`staff_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_id` (`staff_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `staff_id_2` (`staff_id`);

--
-- Indexes for table `staff_qr_codes`
--
ALTER TABLE `staff_qr_codes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `staff_id` (`staff_id`),
  ADD KEY `staff_id_2` (`staff_id`);

--
-- Indexes for table `staff_users`
--
ALTER TABLE `staff_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `student_orders`
--
ALTER TABLE `student_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `feedback`
--
ALTER TABLE `feedback`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `feedbacks`
--
ALTER TABLE `feedbacks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `meals`
--
ALTER TABLE `meals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `meal_images`
--
ALTER TABLE `meal_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `order_files`
--
ALTER TABLE `order_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT for table `order_submissions`
--
ALTER TABLE `order_submissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=118;

--
-- AUTO_INCREMENT for table `ozanam_meals`
--
ALTER TABLE `ozanam_meals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `ozanam_orders`
--
ALTER TABLE `ozanam_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `pending_staff_requests`
--
ALTER TABLE `pending_staff_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `pickup_slots`
--
ALTER TABLE `pickup_slots`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=74;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `staff_custom_meals`
--
ALTER TABLE `staff_custom_meals`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `staff_custom_orders`
--
ALTER TABLE `staff_custom_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `staff_qr_codes`
--
ALTER TABLE `staff_qr_codes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `staff_users`
--
ALTER TABLE `staff_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `student_orders`
--
ALTER TABLE `student_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=55;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
