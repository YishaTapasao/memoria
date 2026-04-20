-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Apr 17, 2026 at 02:49 AM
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
-- Database: `time`
--

-- --------------------------------------------------------

--
-- Table structure for table `achievements`
--

CREATE TABLE `achievements` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `achievement_name` varchar(100) NOT NULL,
  `achievement_icon` varchar(50) NOT NULL,
  `description` text NOT NULL,
  `unlocked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `achievements`
--

INSERT INTO `achievements` (`id`, `user_id`, `achievement_name`, `achievement_icon`, `description`, `unlocked_at`) VALUES
(1, 8, 'First Seal', '🛡️', 'Seal your very first time capsule.', '2026-03-19 03:45:04'),
(2, 9, 'First Seal', '🛡️', 'Seal your very first time capsule.', '2026-03-19 03:47:55'),
(3, 8, 'Socialite', '👥', 'Add your first friend.', '2026-03-19 03:50:30'),
(4, 9, 'Socialite', '👥', 'Add your first friend.', '2026-03-19 04:04:10'),
(5, 10, 'First Seal', '🛡️', 'Seal your very first time capsule.', '2026-03-19 04:13:10'),
(6, 10, 'Map Pinner', '📌', 'Create a capsule with a geo-location.', '2026-03-19 04:13:10'),
(7, 11, 'First Seal', '🛡️', 'Seal your very first time capsule.', '2026-03-19 04:44:24'),
(8, 11, 'Map Pinner', '📌', 'Create a capsule with a geo-location.', '2026-03-19 04:44:24'),
(9, 9, 'Map Pinner', '📌', 'Create a capsule with a geo-location.', '2026-03-23 01:35:53'),
(10, 9, 'First Step', '👣', 'Log in 3 days in a row.', '2026-03-23 01:36:36'),
(11, 10, 'Memory Starter', '📝', 'Create 3 capsules.', '2026-03-23 02:07:39'),
(12, 8, 'First Step', '👣', 'Log in 3 days in a row.', '2026-03-23 03:50:14'),
(13, 8, 'Time Bender', '🔥', 'Logged in for 5 consecutive days!', '2026-03-25 14:17:01'),
(14, 8, 'Rising Star', '⭐', 'Earn 100 total legacy points.', '2026-03-25 14:17:01'),
(15, 8, 'Badge Collector', '🎖️', 'Earn 5 badges.', '2026-03-27 00:24:50'),
(16, 10, 'Socialite', '👥', 'Add your first friend.', '2026-03-27 23:20:18'),
(17, 11, 'Socialite', '👥', 'Add your first friend.', '2026-03-28 23:23:01'),
(18, 11, 'Memory Starter', '📝', 'Create 3 capsules.', '2026-03-28 23:23:01'),
(19, 11, 'First Step', '👣', 'Log in 3 days in a row.', '2026-03-30 02:54:54'),
(20, 11, 'Badge Collector', '🎖️', 'Earn 5 badges.', '2026-04-01 04:09:30'),
(21, 8, 'Memory Starter', '📝', 'Create 3 capsules.', '2026-04-08 06:29:32'),
(22, 9, 'Style Icon', '🎨', 'Use a non-default capsule design on a capsule.', '2026-04-10 05:51:34'),
(23, 9, 'Badge Collector', '🎖️', 'Earn 5 badges.', '2026-04-10 05:51:48'),
(24, 8, 'Team Player', '🤜', 'Invite your first collaborator to a capsule.', '2026-04-10 15:31:39'),
(25, 8, 'Style Icon', '🎨', 'Use a non-default capsule design on a capsule.', '2026-04-12 10:29:44'),
(26, 8, 'Map Pinner', '📌', 'Create a capsule with a geo-location.', '2026-04-13 04:58:49'),
(27, 9, 'Rising Star', '⭐', 'Earn 100 total legacy points.', '2026-04-13 05:00:10'),
(28, 9, 'Memory Starter', '📝', 'Create 3 capsules.', '2026-04-14 00:17:41'),
(29, 14, 'First Seal', '🛡️', 'Seal your very first time capsule.', '2026-04-14 09:34:52'),
(30, 14, 'Map Pinner', '📌', 'Create a capsule with a geo-location.', '2026-04-14 09:34:52'),
(31, 8, 'Time Messenger', '📬', 'Seal your first capsule with a recipient.', '2026-04-14 09:39:22'),
(32, 9, 'Team Player', '🤜', 'Invite your first collaborator to a capsule.', '2026-04-17 00:45:14');

-- --------------------------------------------------------

--
-- Table structure for table `chat_clears`
--

CREATE TABLE `chat_clears` (
  `user_id` int(11) NOT NULL,
  `target_id` int(11) NOT NULL,
  `chat_type` enum('direct','group') NOT NULL,
  `cleared_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `chat_clears`
--

INSERT INTO `chat_clears` (`user_id`, `target_id`, `chat_type`, `cleared_at`) VALUES
(8, 9, 'direct', '2026-03-23 10:08:07'),
(9, 2, 'group', '2026-03-23 10:36:26'),
(9, 3, 'group', '2026-03-23 10:36:03'),
(9, 4, 'group', '2026-03-23 10:36:19'),
(9, 5, 'group', '2026-03-23 10:36:16'),
(9, 6, 'group', '2026-03-23 10:42:08'),
(9, 8, 'direct', '2026-03-23 10:31:00'),
(9, 10, 'direct', '2026-03-23 10:24:57'),
(10, 11, 'direct', '2026-03-27 23:20:57');

-- --------------------------------------------------------

--
-- Table structure for table `friendships`
--

CREATE TABLE `friendships` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `friend_id` int(11) NOT NULL,
  `status` enum('pending','accepted') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `friendships`
--

INSERT INTO `friendships` (`id`, `user_id`, `friend_id`, `status`, `created_at`) VALUES
(1, 9, 8, 'accepted', '2026-03-19 03:48:06'),
(2, 9, 10, 'accepted', '2026-03-23 10:23:10'),
(3, 8, 10, 'accepted', '2026-03-23 10:46:38'),
(4, 11, 10, 'accepted', '2026-03-27 23:20:02');

-- --------------------------------------------------------

--
-- Table structure for table `group_chats`
--

CREATE TABLE `group_chats` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `group_chats`
--

INSERT INTO `group_chats` (`id`, `name`, `created_by`, `created_at`) VALUES
(8, 'rar', 8, '2026-03-23 11:14:44'),
(9, 'bsit memories', 9, '2026-04-14 09:46:08');

-- --------------------------------------------------------

--
-- Table structure for table `group_members`
--

CREATE TABLE `group_members` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `left_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `group_members`
--

INSERT INTO `group_members` (`id`, `group_id`, `user_id`, `joined_at`, `left_at`) VALUES
(19, 8, 8, '2026-03-23 11:14:44', NULL),
(20, 8, 9, '2026-03-23 11:14:44', NULL),
(21, 8, 10, '2026-03-23 11:14:44', NULL),
(22, 9, 9, '2026-04-14 09:46:08', NULL),
(23, 9, 10, '2026-04-14 09:46:08', NULL),
(24, 9, 8, '2026-04-14 09:46:08', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `group_messages`
--

CREATE TABLE `group_messages` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `sender_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `group_messages`
--

INSERT INTO `group_messages` (`id`, `group_id`, `sender_id`, `message`, `created_at`) VALUES
(30, 8, 8, 'waguri created the group.', '2026-03-23 11:14:44'),
(31, 8, 8, '📤 VAULT_SHARE:13:Us', '2026-03-23 11:14:51'),
(32, 8, 8, '📤 VAULT_SHARE:13:Us', '2026-04-14 00:34:16'),
(33, 8, 8, '📤 VAULT_SHARE:27:sMPLW', '2026-04-14 00:49:33'),
(34, 9, NULL, 'rintaro created the group.', '2026-04-14 09:46:08'),
(35, 9, 9, '📤 VAULT_SHARE:32:memory', '2026-04-14 09:48:47'),
(36, 9, 9, 'ohh meoriytrs natoi', '2026-04-14 09:48:54'),
(37, 9, 10, '📤 VAULT_SHARE:14:The Honored One', '2026-04-14 09:49:50');

-- --------------------------------------------------------

--
-- Table structure for table `group_vault_shares`
--

CREATE TABLE `group_vault_shares` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `shared_by` int(11) NOT NULL,
  `shared_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `group_vault_shares`
--

INSERT INTO `group_vault_shares` (`id`, `vault_id`, `group_id`, `shared_by`, `shared_at`) VALUES
(6, 13, 8, 8, '2026-03-23 11:14:51'),
(8, 27, 8, 8, '2026-04-14 00:49:33'),
(9, 32, 9, 9, '2026-04-14 09:48:47'),
(10, 14, 9, 10, '2026-04-14 09:49:50');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `sender_id`, `receiver_id`, `message`, `is_read`, `created_at`) VALUES
(15, 8, 9, 'hi', 1, '2026-03-23 11:54:37'),
(16, 8, 9, 'hello', 1, '2026-03-27 23:00:16'),
(17, 10, 11, 'hi', 1, '2026-03-27 23:21:10'),
(19, 9, 8, '🌟', 0, '2026-04-16 08:23:33');

-- --------------------------------------------------------

--
-- Table structure for table `mod_logs`
--

CREATE TABLE `mod_logs` (
  `id` int(11) NOT NULL,
  `mod_id` int(11) NOT NULL,
  `target_user_id` int(11) DEFAULT NULL,
  `target_vault_id` int(11) DEFAULT NULL,
  `action_taken` varchar(255) NOT NULL,
  `reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mod_logs`
--

INSERT INTO `mod_logs` (`id`, `mod_id`, `target_user_id`, `target_vault_id`, `action_taken`, `reason`, `created_at`) VALUES
(1, 13, 11, NULL, 'Escalated', 'Mod requested Admin to review for permanent ban.', '2026-04-01 07:04:28');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `actor_id` int(11) NOT NULL,
  `message` varchar(255) NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `actor_id`, `message`, `is_read`, `created_at`) VALUES
(19, 8, 9, 'rintaro sent you a friend request!', 1, '2026-03-19 03:48:06'),
(20, 9, 8, 'waguri accepted your friend request!', 1, '2026-03-19 03:48:37'),
(21, 9, 8, 'sent you a Time-Ping! ⚡', 1, '2026-03-19 03:48:40'),
(22, 9, 8, 'waguri shared a vault with you!', 1, '2026-03-19 03:50:49'),
(23, 10, 9, 'rintaro sent you a friend request!', 1, '2026-03-23 10:23:10'),
(24, 9, 10, 'saturo accepted your friend request!', 1, '2026-03-23 10:23:33'),
(25, 10, 8, 'waguri sent you a friend request!', 1, '2026-03-23 10:46:38'),
(26, 8, 10, 'saturo accepted your friend request!', 1, '2026-03-23 10:47:00'),
(27, 8, 9, 'sent you a Time-Ping! ⚡', 1, '2026-03-27 22:59:29'),
(28, 10, 11, 'john sent you a friend request!', 1, '2026-03-27 23:20:02'),
(29, 11, 10, 'saturo accepted your friend request!', 1, '2026-03-27 23:20:37'),
(30, 10, 11, 'john shared a vault with you!', 1, '2026-03-29 10:30:31'),
(31, 10, 11, 'john shared a vault with you!', 1, '2026-03-29 10:42:11'),
(32, 8, 8, 'Your plan has been upgraded to Pro ⭐!', 1, '2026-03-31 09:53:54'),
(33, 8, 8, 'Your plan has been upgraded to Standard (Free)!', 1, '2026-03-31 09:53:58'),
(34, 11, 12, 'System Notice: Your plan has been updated to Pro!', 1, '2026-04-01 04:09:19'),
(35, 11, 12, 'System Notice: Your plan has been updated to Standard!', 0, '2026-04-01 04:10:17'),
(36, 11, 12, 'System Notice: Your account status is now Banned.', 0, '2026-04-01 04:10:22'),
(37, 11, 12, 'System Notice: Your account status is now Active.', 0, '2026-04-01 04:10:48'),
(38, 11, 12, 'System Notice: Your plan has been updated to Pro!', 0, '2026-04-01 06:59:53'),
(39, 11, 12, 'System Notice: Your plan has been updated to Standard!', 0, '2026-04-02 08:32:26'),
(40, 8, 13, 'Support Update: A Moderator has successfully resolved your recent concern/ticket.', 1, '2026-04-02 09:16:06'),
(41, 9, 8, 'waguri shared a vault with you!', 1, '2026-04-09 23:53:30'),
(42, 9, 8, 'waguri invited you to collaborate on a vault!', 1, '2026-04-09 23:55:29'),
(43, 9, 8, 'waguri invited you to collaborate on a vault!', 1, '2026-04-10 00:12:41'),
(44, 9, 9, 'Your plan has been upgraded to Pro ⭐!', 1, '2026-04-10 05:50:34'),
(45, 8, 8, 'Your plan has been upgraded to Pro ⭐!', 1, '2026-04-12 05:11:08'),
(46, 8, 8, 'Your plan has been upgraded to Ultra 💎!', 1, '2026-04-12 05:12:01'),
(47, 9, 8, 'waguri invited you to collaborate on a vault!', 1, '2026-04-13 04:59:36'),
(48, 8, 9, 'rintaro uploaded 6 files to your vault \"SAMPLE\"', 1, '2026-04-13 22:50:29'),
(49, 9, 8, 'waguri shared a vault with you!', 1, '2026-04-14 00:09:30'),
(50, 8, 9, 'rintaro shared a vault with you!', 1, '2026-04-14 00:17:58'),
(51, 9, 8, 'waguri shared a vault with you!', 1, '2026-04-14 00:28:54'),
(52, 9, 8, 'waguri shared a vault with you!', 1, '2026-04-14 00:33:46'),
(53, 9, 8, 'waguri shared a vault with you!', 1, '2026-04-14 00:44:08'),
(54, 9, 8, 'waguri invited you to collaborate on a vault!', 1, '2026-04-14 09:36:15'),
(55, 8, 9, 'rintaro uploaded 7 files to your vault \"p\"', 1, '2026-04-14 09:37:29'),
(56, 10, 8, 'waguri has sealed a vault for you! It will unlock on Apr 15, 2026.', 1, '2026-04-14 09:39:22'),
(57, 9, 8, 'A vault you collaborated on has been sealed by waguri!', 1, '2026-04-14 09:39:22'),
(58, 8, 9, 'rintaro invited you to collaborate on a vault!', 1, '2026-04-16 08:16:02'),
(59, 10, 8, '🔓 A vault sealed for you is now open: \"p\"', 0, '2026-04-16 08:16:18'),
(60, 9, 8, '🔓 A vault you collaborated on is now open: \"p\"', 1, '2026-04-16 08:16:18'),
(61, 8, 8, 'Your plan has been upgraded to Pro ⭐!', 1, '2026-04-16 08:17:03');

-- --------------------------------------------------------

--
-- Table structure for table `post_saves`
--

CREATE TABLE `post_saves` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `saved_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `post_saves`
--

INSERT INTO `post_saves` (`id`, `vault_id`, `user_id`, `saved_at`) VALUES
(7, 22, 11, '2026-03-29 10:25:43');

-- --------------------------------------------------------

--
-- Table structure for table `reports`
--

CREATE TABLE `reports` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `reporter_id` int(11) NOT NULL,
  `reason` varchar(200) NOT NULL DEFAULT 'Inappropriate Content',
  `status` enum('pending','reviewed','dismissed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reports`
--

INSERT INTO `reports` (`id`, `vault_id`, `reporter_id`, `reason`, `status`, `created_at`) VALUES
(1, 22, 8, 'Spam / Advertising', 'dismissed', '2026-04-01 00:26:42'),
(4, 22, 9, 'Inappropriate Content', 'pending', '2026-04-02 14:39:55');

-- --------------------------------------------------------

--
-- Table structure for table `support_tickets`
--

CREATE TABLE `support_tickets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(100) NOT NULL,
  `message` text NOT NULL,
  `status` enum('open','resolved') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `support_tickets`
--

INSERT INTO `support_tickets` (`id`, `user_id`, `subject`, `message`, `status`, `created_at`) VALUES
(1, 8, 'General Inquiry', 'HI I HAVE CONCERN ABOUT THE NAVIGATIONS ITS TO LONG', 'resolved', '2026-04-01 00:35:52');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `avatar_path` varchar(255) DEFAULT NULL,
  `bio` varchar(300) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_login_date` date DEFAULT NULL,
  `streak_count` int(11) DEFAULT 0,
  `total_points` int(11) DEFAULT 0,
  `subscription_tier` enum('standard','pro','ultra') DEFAULT 'standard',
  `equipped_border` varchar(50) DEFAULT NULL,
  `equipped_title` varchar(100) DEFAULT NULL,
  `role` enum('user','moderator','admin') NOT NULL DEFAULT 'user',
  `account_status` enum('active','muted','banned') NOT NULL DEFAULT 'active',
  `escalated_for_ban` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `avatar_path`, `bio`, `created_at`, `last_login_date`, `streak_count`, `total_points`, `subscription_tier`, `equipped_border`, `equipped_title`, `role`, `account_status`, `escalated_for_ban`) VALUES
(8, 'waguri', 'waguri@gmail.com', '$2y$10$WnlFSrjc2jC8DBihP7Rg2O42XClPBss3GTmpv3lVG9zJPLNRJEN7S', 'uploads/avatar_8_1773891717.webp', NULL, '2026-03-19 03:39:43', '2026-04-16', 1, 350, 'pro', 'border-teal', 'The First Sealer', 'user', 'active', 0),
(9, 'rintaro', 'rintaro@gmail.com', '$2y$10$ifuETxnZxonDcoeAsXd2cuaVZQN5krb05WnJO0ZT.gP9eMgmr0WM2', 'uploads/avatar_9_1773892004.webp', NULL, '2026-03-19 03:46:06', '2026-04-17', 2, 130, 'pro', 'border-purple', 'The First Sealer', 'user', 'active', 0),
(10, 'saturo', 'saturo@gmail.com', '$2y$10$ed.pkXOwc1LPWtvLSl.cxOEdFkaFP.07zeW.ssdvISDryxs/PkwRK', 'uploads/avatar_10_1773893437.webp', NULL, '2026-03-19 04:09:45', '2026-04-14', 2, 70, 'standard', '', 'The First Sealer', 'user', 'active', 0),
(11, 'john', 'john@gmail.com', '$2y$10$1UEg4go6V/CZ2zUYNZ61Yews/Am0jQmxc6KYRzU6PukWP6/y1/ccG', 'uploads/avatar_11_1773895369.jpg', NULL, '2026-03-19 04:41:35', '2026-04-02', 2, 70, 'standard', '', 'The First Sealer', 'user', 'active', 0),
(12, 'admin', 'admin@gmail.com', '$2y$10$SLM94ZzCmYnnaGQfxFlBQu5s63S1ApVKIjlPzU0p0PUG74q/Deqw6', NULL, NULL, '2026-04-01 00:54:32', '2026-04-16', 1, 30, 'standard', NULL, NULL, 'admin', 'active', 0),
(13, 'moderator', 'mode@gmail.com', '$2y$10$QG/ve0qKTPv.xW7QjTsgj.b9yxQP29D.5jTkxSt4P/REH6PObamwS', NULL, NULL, '2026-04-01 03:12:17', '2026-04-01', 1, 10, 'standard', NULL, NULL, 'moderator', 'active', 0),
(14, 'yisha', 'yisha@gmail.com', '$2y$10$EQHyMTzkixFgMo4.HQQ7Ue7M26GPVdit2ReYRfQEPJn0sosd0J6iq', NULL, NULL, '2026-04-14 09:32:34', '2026-04-14', 1, 10, 'standard', '', 'The First Sealer', 'user', 'active', 0);

-- --------------------------------------------------------

--
-- Table structure for table `vaults`
--

CREATE TABLE `vaults` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `mood` varchar(50) DEFAULT 'Happy',
  `story` text DEFAULT NULL,
  `cover_path` varchar(255) DEFAULT NULL,
  `unlock_date` datetime NOT NULL,
  `target_lat` decimal(10,8) DEFAULT NULL,
  `target_lng` decimal(11,8) DEFAULT NULL,
  `visibility` enum('private','public','friends') DEFAULT 'private',
  `is_archived` tinyint(1) DEFAULT 0,
  `status` enum('draft','sealed','opened') NOT NULL DEFAULT 'draft',
  `sealed_at` timestamp NULL DEFAULT NULL,
  `capsule_color` varchar(20) NOT NULL DEFAULT '#FF6B5B',
  `capsule_design` varchar(50) NOT NULL DEFAULT 'default',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vaults`
--

INSERT INTO `vaults` (`id`, `user_id`, `title`, `mood`, `story`, `cover_path`, `unlock_date`, `target_lat`, `target_lng`, `visibility`, `is_archived`, `status`, `sealed_at`, `capsule_color`, `capsule_design`, `created_at`) VALUES
(11, 8, 'HI GUYS', 'Happy', 'Me on Highschool', 'uploads/1773891904_cover_waguri1.webp', '2026-03-20 11:43:00', NULL, NULL, 'public', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-19 03:45:04'),
(12, 9, 'Me as highschool', 'Angry', 'this is  me back then', 'uploads/1773892075_cover_rintaro1.webp', '2026-03-20 11:47:00', NULL, NULL, 'public', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-19 03:47:55'),
(13, 8, 'Us', 'Nostalgic', 'me and rintaro', 'uploads/1773892230_cover_waguririntaro.webp', '2026-03-20 11:49:00', NULL, NULL, 'private', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-19 03:50:30'),
(14, 10, 'The Honored One', 'Excited', 'the strongest character', 'uploads/1773893590_cover_saturo3.webp', '2026-03-20 12:13:00', 10.23066800, 123.73037600, 'public', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-19 04:13:10'),
(15, 11, 'MY CAT', 'Happy', 'SO THIS ARE MY CAT BACK THEN', 'uploads/1773895464_cover_cat5.jpg', '2026-03-20 12:44:00', 10.32128000, 123.87085000, 'private', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-19 04:44:24'),
(22, 11, 'public cat edit', 'Hopeful', 'public image of my cat', 'uploads/1774653353_87aeebf2_cover_cat1.jpg', '2026-03-29 07:15:00', NULL, NULL, 'public', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-27 23:15:53'),
(23, 11, 'friends cat', 'Happy', 'cat of meng', 'uploads/1774653587_239c9b55_cover_cat3.jpg', '2026-03-29 07:19:00', 10.76976800, 124.87060500, 'friends', 0, 'opened', NULL, '#FF6B5B', 'default', '2026-03-27 23:19:47'),
(26, 9, 'pastel', 'Happy', 'pastel', 'uploads/1775800294_0cc8847e_cover_saturo4.webp', '2026-04-11 13:51:00', NULL, NULL, 'private', 0, 'opened', '2026-04-10 05:51:48', '#5B8AF5', 'classic', '2026-04-10 05:51:34'),
(27, 8, 'sMPLW', 'Happy', 'SJNASNCAJ', 'uploads/1775989784_347e0f7b_cover_image2.jpg', '2026-04-13 18:29:00', NULL, NULL, 'private', 0, 'opened', '2026-04-12 10:29:56', '#FF5722', 'aurora', '2026-04-12 10:29:44'),
(29, 8, 'p', 'Happy', 'p', 'uploads/1776125517_110cd09a_cover_girl1.webp', '2026-04-15 08:11:00', NULL, NULL, 'public', 0, 'opened', '2026-04-14 09:39:22', '#222222', 'classic', '2026-04-14 00:11:57'),
(31, 14, 'dog', 'Happy', 'dog', 'uploads/1776159292_85294cd0_cover_dog4.jpg', '2026-04-21 17:33:00', 7.92268700, 123.90380900, 'friends', 0, 'draft', NULL, '#E91E8C', 'default', '2026-04-14 09:34:52'),
(32, 9, 'memory', 'Sad', 'jfsfsposfji', 'uploads/1776160075_1bdaabad_cover_cat2.jpg', '2026-05-14 17:47:00', 10.49739800, 123.98071300, 'friends', 0, 'sealed', '2026-04-14 09:48:37', '#E91E8C', 'midnight', '2026-04-14 09:47:55'),
(33, 9, 'daerfrg', 'Happy', 'thdthth', 'uploads/1776327290_ebbedf76_cover_saturo3.webp', '2026-04-23 16:14:00', NULL, NULL, 'friends', 0, 'draft', NULL, '#FF5722', 'midnight', '2026-04-16 08:14:50');

-- --------------------------------------------------------

--
-- Table structure for table `vault_collaborators`
--

CREATE TABLE `vault_collaborators` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `invited_by` int(11) NOT NULL,
  `invited_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_collaborators`
--

INSERT INTO `vault_collaborators` (`id`, `vault_id`, `user_id`, `invited_by`, `invited_at`) VALUES
(4, 29, 9, 8, '2026-04-14 09:36:15'),
(5, 33, 8, 9, '2026-04-16 08:16:02');

-- --------------------------------------------------------

--
-- Table structure for table `vault_comments`
--

CREATE TABLE `vault_comments` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comment` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_comments`
--

INSERT INTO `vault_comments` (`id`, `vault_id`, `user_id`, `comment`, `created_at`) VALUES
(4, 22, 11, 'hi', '2026-03-29 10:26:12'),
(5, 22, 11, 'nice', '2026-03-29 10:26:30'),
(6, 12, 8, 'hi', '2026-04-14 09:42:08'),
(7, 12, 8, 'nge bati', '2026-04-14 09:42:26');

-- --------------------------------------------------------

--
-- Table structure for table `vault_files`
--

CREATE TABLE `vault_files` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `uploaded_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_files`
--

INSERT INTO `vault_files` (`id`, `vault_id`, `file_name`, `file_path`, `uploaded_by`) VALUES
(30, 11, 'waguri.webp', 'uploads/1773891904_waguri.webp', 8),
(31, 11, 'waguri1.webp', 'uploads/1773891904_waguri1.webp', 8),
(32, 11, 'waguri2.webp', 'uploads/1773891904_waguri2.webp', 8),
(33, 12, 'rintaro.webp', 'uploads/1773892075_rintaro.webp', 9),
(34, 12, 'rintaro1.webp', 'uploads/1773892075_rintaro1.webp', 9),
(35, 12, 'rintaro2.webp', 'uploads/1773892075_rintaro2.webp', 9),
(36, 13, 'rintaro2.webp', 'uploads/1773892230_rintaro2.webp', 8),
(37, 13, 'waguri2.webp', 'uploads/1773892230_waguri2.webp', 8),
(38, 13, 'waguririntaro.webp', 'uploads/1773892230_waguririntaro.webp', 8),
(39, 13, 'waguririntaro1.webp', 'uploads/1773892230_waguririntaro1.webp', 8),
(40, 14, 'saturo.webp', 'uploads/1773893590_saturo.webp', 10),
(41, 14, 'saturo1.webp', 'uploads/1773893590_saturo1.webp', 10),
(42, 14, 'saturo2.webp', 'uploads/1773893590_saturo2.webp', 10),
(43, 14, 'saturo3.webp', 'uploads/1773893590_saturo3.webp', 10),
(44, 14, 'saturo4.webp', 'uploads/1773893590_saturo4.webp', 10),
(45, 15, 'cat1.jpg', 'uploads/1773895464_cat1.jpg', 11),
(46, 15, 'cat2.jpg', 'uploads/1773895464_cat2.jpg', 11),
(47, 15, 'cat3.jpg', 'uploads/1773895464_cat3.jpg', 11),
(48, 15, 'cat4.jpg', 'uploads/1773895464_cat4.jpg', 11),
(49, 15, 'cat5.jpg', 'uploads/1773895464_cat5.jpg', 11),
(98, 22, 'cat2.jpg', 'uploads/1774653353_1fec0ab3_cat2.jpg', 11),
(99, 22, 'cat3.jpg', 'uploads/1774653353_35c8b01c_cat3.jpg', 11),
(100, 22, 'cat2.jpg', 'uploads/1774653489_54e579d8_cat2.jpg', 11),
(101, 23, 'cat2.jpg', 'uploads/1774653587_13cc56a1_cat2.jpg', 11),
(102, 23, 'cat3.jpg', 'uploads/1774653587_10968c44_cat3.jpg', 11),
(116, 29, '998f41fc4c63e69c06b99a6e03629815.jpg', 'uploads/1776159449_8d05214c_998f41fc4c63e69c06b99a6e03629815.jpg', 9),
(117, 29, 'cat1.jpg', 'uploads/1776159449_57e91669_cat1.jpg', 9),
(118, 29, 'cat2.jpg', 'uploads/1776159449_9bbcfd2d_cat2.jpg', 9),
(119, 29, 'cat3.jpg', 'uploads/1776159449_2d430d73_cat3.jpg', 9),
(120, 29, 'cat4.jpg', 'uploads/1776159449_8ba1c25b_cat4.jpg', 9),
(121, 29, 'cat5.jpg', 'uploads/1776159449_f8f1f8e7_cat5.jpg', 9),
(122, 29, 'dog1.jpg', 'uploads/1776159449_3a2e188b_dog1.jpg', 9),
(123, 29, 'girl2 - Copy.webp', 'uploads/1776159500_0f2d603e_girl2 - Copy.webp', 8),
(124, 29, 'girl2.webp', 'uploads/1776159500_675c7604_girl2.webp', 8),
(125, 29, 'girl3.jpg', 'uploads/1776159500_fe515bc8_girl3.jpg', 8);

-- --------------------------------------------------------

--
-- Table structure for table `vault_likes`
--

CREATE TABLE `vault_likes` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_likes`
--

INSERT INTO `vault_likes` (`id`, `vault_id`, `user_id`, `created_at`) VALUES
(3, 14, 8, '2026-03-21 04:47:15'),
(4, 22, 11, '2026-03-29 10:25:26'),
(6, 12, 9, '2026-04-16 08:23:09');

-- --------------------------------------------------------

--
-- Table structure for table `vault_recipients`
--

CREATE TABLE `vault_recipients` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `added_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_recipients`
--

INSERT INTO `vault_recipients` (`id`, `vault_id`, `user_id`, `added_at`) VALUES
(2, 29, 10, '2026-04-14 09:38:39');

-- --------------------------------------------------------

--
-- Table structure for table `vault_shares`
--

CREATE TABLE `vault_shares` (
  `id` int(11) NOT NULL,
  `vault_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vault_shares`
--

INSERT INTO `vault_shares` (`id`, `vault_id`, `user_id`) VALUES
(12, 11, 9),
(13, 12, 8),
(10, 15, 10);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `achievements`
--
ALTER TABLE `achievements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `chat_clears`
--
ALTER TABLE `chat_clears`
  ADD PRIMARY KEY (`user_id`,`target_id`,`chat_type`);

--
-- Indexes for table `friendships`
--
ALTER TABLE `friendships`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_friendship` (`user_id`,`friend_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `friend_id` (`friend_id`);

--
-- Indexes for table `group_chats`
--
ALTER TABLE `group_chats`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `group_members`
--
ALTER TABLE `group_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `group_id` (`group_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `group_messages`
--
ALTER TABLE `group_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `group_id` (`group_id`),
  ADD KEY `sender_id` (`sender_id`);

--
-- Indexes for table `group_vault_shares`
--
ALTER TABLE `group_vault_shares`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_group_share` (`vault_id`,`group_id`),
  ADD KEY `group_id` (`group_id`),
  ADD KEY `shared_by` (`shared_by`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sender_id` (`sender_id`),
  ADD KEY `receiver_id` (`receiver_id`);

--
-- Indexes for table `mod_logs`
--
ALTER TABLE `mod_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mod_id` (`mod_id`),
  ADD KEY `target_user_id` (`target_user_id`),
  ADD KEY `target_vault_id` (`target_vault_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `notifications_ibfk_2` (`actor_id`);

--
-- Indexes for table `post_saves`
--
ALTER TABLE `post_saves`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_save` (`vault_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_report` (`vault_id`,`reporter_id`),
  ADD KEY `reporter_id` (`reporter_id`);

--
-- Indexes for table `support_tickets`
--
ALTER TABLE `support_tickets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `vaults`
--
ALTER TABLE `vaults`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_user_status` (`user_id`,`status`);

--
-- Indexes for table `vault_collaborators`
--
ALTER TABLE `vault_collaborators`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_collab` (`vault_id`,`user_id`),
  ADD KEY `vault_id` (`vault_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `vc_ibfk_3` (`invited_by`);

--
-- Indexes for table `vault_comments`
--
ALTER TABLE `vault_comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `vault_id` (`vault_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `vault_files`
--
ALTER TABLE `vault_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `vault_id` (`vault_id`),
  ADD KEY `vault_files_ibfk_2` (`uploaded_by`);

--
-- Indexes for table `vault_likes`
--
ALTER TABLE `vault_likes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_like` (`vault_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `vault_recipients`
--
ALTER TABLE `vault_recipients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_recipient` (`vault_id`,`user_id`),
  ADD KEY `vault_id` (`vault_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `vault_shares`
--
ALTER TABLE `vault_shares`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `vault_id` (`vault_id`,`user_id`),
  ADD KEY `user_id` (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `achievements`
--
ALTER TABLE `achievements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `friendships`
--
ALTER TABLE `friendships`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `group_chats`
--
ALTER TABLE `group_chats`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `group_members`
--
ALTER TABLE `group_members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `group_messages`
--
ALTER TABLE `group_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=38;

--
-- AUTO_INCREMENT for table `group_vault_shares`
--
ALTER TABLE `group_vault_shares`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `mod_logs`
--
ALTER TABLE `mod_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=62;

--
-- AUTO_INCREMENT for table `post_saves`
--
ALTER TABLE `post_saves`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `reports`
--
ALTER TABLE `reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `support_tickets`
--
ALTER TABLE `support_tickets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `vaults`
--
ALTER TABLE `vaults`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `vault_collaborators`
--
ALTER TABLE `vault_collaborators`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `vault_comments`
--
ALTER TABLE `vault_comments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `vault_files`
--
ALTER TABLE `vault_files`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=126;

--
-- AUTO_INCREMENT for table `vault_likes`
--
ALTER TABLE `vault_likes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `vault_recipients`
--
ALTER TABLE `vault_recipients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `vault_shares`
--
ALTER TABLE `vault_shares`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `achievements`
--
ALTER TABLE `achievements`
  ADD CONSTRAINT `achievements_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `friendships`
--
ALTER TABLE `friendships`
  ADD CONSTRAINT `friendships_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `friendships_ibfk_2` FOREIGN KEY (`friend_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `group_chats`
--
ALTER TABLE `group_chats`
  ADD CONSTRAINT `group_chats_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `group_members`
--
ALTER TABLE `group_members`
  ADD CONSTRAINT `group_members_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `group_chats` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_members_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `group_messages`
--
ALTER TABLE `group_messages`
  ADD CONSTRAINT `group_messages_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `group_chats` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_messages_ibfk_2` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `group_vault_shares`
--
ALTER TABLE `group_vault_shares`
  ADD CONSTRAINT `group_vault_shares_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_vault_shares_ibfk_2` FOREIGN KEY (`group_id`) REFERENCES `group_chats` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `group_vault_shares_ibfk_3` FOREIGN KEY (`shared_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `mod_logs`
--
ALTER TABLE `mod_logs`
  ADD CONSTRAINT `mod_logs_ibfk_1` FOREIGN KEY (`mod_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `mod_logs_ibfk_2` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `mod_logs_ibfk_3` FOREIGN KEY (`target_vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `post_saves`
--
ALTER TABLE `post_saves`
  ADD CONSTRAINT `post_saves_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `post_saves_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `reports`
--
ALTER TABLE `reports`
  ADD CONSTRAINT `reports_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `reports_ibfk_2` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `support_tickets`
--
ALTER TABLE `support_tickets`
  ADD CONSTRAINT `support_tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vaults`
--
ALTER TABLE `vaults`
  ADD CONSTRAINT `vaults_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vault_collaborators`
--
ALTER TABLE `vault_collaborators`
  ADD CONSTRAINT `vc_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vc_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vc_ibfk_3` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vault_comments`
--
ALTER TABLE `vault_comments`
  ADD CONSTRAINT `vault_comments_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vault_comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vault_files`
--
ALTER TABLE `vault_files`
  ADD CONSTRAINT `vault_files_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vault_files_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `vault_likes`
--
ALTER TABLE `vault_likes`
  ADD CONSTRAINT `vault_likes_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vault_likes_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vault_recipients`
--
ALTER TABLE `vault_recipients`
  ADD CONSTRAINT `vr_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vr_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `vault_shares`
--
ALTER TABLE `vault_shares`
  ADD CONSTRAINT `vault_shares_ibfk_1` FOREIGN KEY (`vault_id`) REFERENCES `vaults` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `vault_shares_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
