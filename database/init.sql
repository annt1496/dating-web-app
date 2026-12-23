-- ============================================================================
-- Dating Web App - MySQL / MariaDB Initialization & Seed Script
-- Compatible with XAMPP (MariaDB 10.4+) & Laragon (MySQL 8.0+)
-- Charset: utf8mb4_unicode_ci | Engine: InnoDB
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `dating_app`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `dating_app`;

-- Drop existing tables in reverse dependency order for clean re-import
DROP TABLE IF EXISTS `reports`;
DROP TABLE IF EXISTS `blocks`;
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `matches`;
DROP TABLE IF EXISTS `swipes`;
DROP TABLE IF EXISTS `user_photos`;
DROP TABLE IF EXISTS `profiles`;
DROP TABLE IF EXISTS `users`;

-- ----------------------------------------------------------------------------
-- 1. Table: users
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(255) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_active_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Table: profiles
-- ----------------------------------------------------------------------------
CREATE TABLE `profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `display_name` VARCHAR(100) NOT NULL,
  `birth_date` DATE NOT NULL,
  `gender` ENUM('male', 'female', 'non_binary', 'other') NOT NULL,
  `looking_for` ENUM('male', 'female', 'everyone') NOT NULL DEFAULT 'everyone',
  `bio` TEXT NULL,
  `interests` JSON NULL,
  `city` VARCHAR(100) NOT NULL DEFAULT '',
  `latitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `longitude` DECIMAL(10, 7) NULL DEFAULT NULL,
  `min_age_pref` TINYINT UNSIGNED NOT NULL DEFAULT 18,
  `max_age_pref` TINYINT UNSIGNED NOT NULL DEFAULT 45,
  `max_distance_km` SMALLINT UNSIGNED NOT NULL DEFAULT 50,
  `occupation` VARCHAR(120) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_profiles_user_id` (`user_id`),
  KEY `idx_profiles_gender_city` (`gender`, `city`),
  KEY `idx_profiles_birth_date` (`birth_date`),
  CONSTRAINT `fk_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Table: user_photos
-- ----------------------------------------------------------------------------
CREATE TABLE `user_photos` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `image_url` VARCHAR(500) NOT NULL,
  `cloudinary_public_id` VARCHAR(255) NULL DEFAULT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_photos_user_order` (`user_id`, `is_primary`, `sort_order`),
  CONSTRAINT `fk_user_photos_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Table: swipes
-- ----------------------------------------------------------------------------
CREATE TABLE `swipes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `swiper_id` INT UNSIGNED NOT NULL,
  `target_id` INT UNSIGNED NOT NULL,
  `action` ENUM('like', 'pass', 'super_like') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_swipes_pair` (`swiper_id`, `target_id`),
  KEY `idx_swipes_target_action` (`target_id`, `action`),
  CONSTRAINT `fk_swipes_swiper` FOREIGN KEY (`swiper_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_swipes_target` FOREIGN KEY (`target_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Table: matches
-- Convention: user_one_id < user_two_id to avoid duplicate pairs
-- ----------------------------------------------------------------------------
CREATE TABLE `matches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_one_id` INT UNSIGNED NOT NULL,
  `user_two_id` INT UNSIGNED NOT NULL,
  `status` ENUM('active', 'unmatched') NOT NULL DEFAULT 'active',
  `matched_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_matches_pair` (`user_one_id`, `user_two_id`),
  KEY `idx_matches_user_two` (`user_two_id`, `status`),
  CONSTRAINT `fk_matches_user_one` FOREIGN KEY (`user_one_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_matches_user_two` FOREIGN KEY (`user_two_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Table: messages
-- ----------------------------------------------------------------------------
CREATE TABLE `messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `match_id` INT UNSIGNED NOT NULL,
  `sender_id` INT UNSIGNED NOT NULL,
  `content` TEXT NOT NULL,
  `message_type` ENUM('text', 'image', 'icebreaker') NOT NULL DEFAULT 'text',
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `read_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_messages_match_created` (`match_id`, `created_at`),
  CONSTRAINT `fk_messages_match` FOREIGN KEY (`match_id`) REFERENCES `matches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_messages_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Table: blocks
-- ----------------------------------------------------------------------------
CREATE TABLE `blocks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `blocker_id` INT UNSIGNED NOT NULL,
  `blocked_id` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_blocks_pair` (`blocker_id`, `blocked_id`),
  CONSTRAINT `fk_blocks_blocker` FOREIGN KEY (`blocker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_blocks_blocked` FOREIGN KEY (`blocked_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Table: reports
-- ----------------------------------------------------------------------------
CREATE TABLE `reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reporter_id` INT UNSIGNED NOT NULL,
  `reported_id` INT UNSIGNED NOT NULL,
  `reason` ENUM('spam', 'harassment', 'fake_profile', 'inappropriate_content', 'other') NOT NULL,
  `description` TEXT NULL,
  `status` ENUM('pending', 'reviewed', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reports_status` (`status`, `created_at`),
  CONSTRAINT `fk_reports_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reports_reported` FOREIGN KEY (`reported_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA (12 Vietnamese sample users)
-- Default password for all sample accounts: Password@123
-- ============================================================================

INSERT INTO `users` (`id`, `email`, `password_hash`, `role`, `is_active`, `last_active_at`) VALUES
(1,  'minh.nguyen@example.com',  '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, NOW()),
(2,  'vy.le@example.com',        '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, NOW()),
(3,  'khang.tran@example.com',   '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(4,  'linh.pham@example.com',    '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(5,  'huy.vo@example.com',       '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(6,  'ngoc.hoang@example.com',   '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(7,  'dat.bui@example.com',      '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(8,  'trang.do@example.com',     '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(9,  'nam.dang@example.com',     '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(10, 'anh.vu@example.com',       '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(11, 'duc.ngo@example.com',      '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 5 HOUR)),
(12, 'my.huynh@example.com',     '$2y$10$.lw/JRYhN6RMFIf88DzE3ePfbuKvAbuYwXdrLJuHSPyc9zl8PrYd2', 'user', 1, DATE_SUB(NOW(), INTERVAL 10 MINUTE));

INSERT INTO `profiles`
(`user_id`, `display_name`, `birth_date`, `gender`, `looking_for`, `bio`, `interests`, `city`, `latitude`, `longitude`, `min_age_pref`, `max_age_pref`, `max_distance_km`, `occupation`) VALUES
(1,  'Nguyễn Hoàng Minh', '1999-04-12', 'male',       'female',   'Thích chạy bộ buổi sáng, cà phê sữa đá và những chuyến đi Đà Lạt cuối tuần.', '["Chạy bộ", "Cà phê", "Du lịch", "Công nghệ"]', 'TP. Hồ Chí Minh', 10.7768890, 106.7008060, 20, 30, 30, 'Backend Developer'),
(2,  'Lê Thảo Vy',        '2001-08-23', 'female',     'male',     'Mê vẽ tranh, nuôi 2 bé mèo và sưu tầm đĩa nhạc indie.', '["Thiết kế", "Mèo", "Nhạc Indie", "Trà sữa"]', 'TP. Hồ Chí Minh', 10.7825410, 106.6957120, 22, 32, 25, 'UI/UX Designer'),
(3,  'Trần Gia Khang',    '1997-11-05', 'male',       'female',   'Tìm một người cùng đi ăn đồ nướng và xem phim rạp vào tối thứ Sáu.', '["Ẩm thực", "Phim ảnh", "Gym", "Bóng đá"]', 'TP. Hồ Chí Minh', 10.8012340, 106.7123450, 20, 30, 40, 'Product Manager'),
(4,  'Phạm Khánh Linh',   '2000-02-19', 'female',     'male',     'Hướng ngoại nhẹ, thích đọc sách ở quán cà phê yên tĩnh và học nấu ăn.', '["Đọc sách", "Nấu ăn", "Yoga", "Cà phê"]', 'Hà Nội', 21.0285110, 105.8048170, 22, 34, 30, 'Content Marketing'),
(5,  'Võ Quang Huy',      '1996-07-30', 'male',       'female',   'Nhiếp ảnh gia tự do. Nếu bạn thích chụp ảnh film thì mình hợp nhau đấy.', '["Nhiếp ảnh", "Phượt", "Cà phê", "Âm nhạc"]', 'Đà Nẵng', 16.0544070, 108.2021670, 20, 32, 50, 'Photographer'),
(6,  'Hoàng Bảo Ngọc',    '2002-05-14', 'female',     'everyone', 'Thích biển, thích hoàng hôn và những cuộc trò chuyện chân thành.', '["Du lịch", "Bơi lội", "Acoustic", "Chụp ảnh"]', 'TP. Hồ Chí Minh', 10.7626220, 106.6601720, 21, 30, 25, 'Chuyên viên Nhân sự'),
(7,  'Bùi Tiến Đạt',      '1998-09-09', 'male',       'female',   'Thích chơi guitar và leo núi. Cuối tuần hay ghé các quán boardgame.', '["Guitar", "Trekking", "Boardgame", "Cầu lông"]', 'Hà Nội', 21.0362370, 105.7905830, 20, 29, 35, 'Kỹ sư Dữ liệu'),
(8,  'Đỗ Thùy Trang',     '1999-12-01', 'female',     'male',     'Yêu thú cưng, hay tự làm bánh ngọt ở nhà và thích nghe podcast.', '["Làm bánh", "Chó cưng", "Podcast", "Du lịch"]', 'TP. Hồ Chí Minh', 10.7901230, 106.6789010, 23, 33, 30, 'Chuyên viên Tài chính'),
(9,  'Đặng Hải Nam',      '1995-03-27', 'male',       'female',   'Làm việc nghiêm túc, sống tình cảm. Tìm mối quan hệ lâu dài.', '["Đọc sách", "Bơi lội", "Đầu tư", "Golf"]', 'Hà Nội', 21.0124560, 105.8234560, 22, 31, 40, 'Kiến trúc sư'),
(10, 'Vũ Minh Anh',       '2001-10-16', 'non_binary', 'everyone', 'Người yêu nghệ thuật, thích triển lãm tranh và trà chiều.', '["Nghệ thuật", "Triển lãm", "Thời trang", "Trà đạo"]', 'Đà Nẵng', 16.0677800, 108.2208300, 20, 35, 50, 'Graphic Designer'),
(11, 'Ngô Trung Đức',     '1998-01-22', 'male',       'female',   'Đam mê ẩm thực miền Tây và chạy xe đạp quanh công viên mỗi chiều.', '["Xe đạp", "Ẩm thực", "Phim tài liệu", "Cà phê"]', 'Cần Thơ', 10.0451620, 105.7468570, 20, 30, 50, 'Kinh doanh tự do'),
(12, 'Huỳnh Diễm My',     '2000-06-08', 'female',     'male',     'Dễ gần, hay cười. Thích đi xem concert và khám phá quán ăn vặt ngon.', '["Concert", "Ẩm thực", "TikTok", "Du lịch"]', 'TP. Hồ Chí Minh', 10.7540280, 106.6934500, 22, 32, 30, 'Digital Strategist');

INSERT INTO `user_photos` (`user_id`, `image_url`, `cloudinary_public_id`, `is_primary`, `sort_order`) VALUES
(1,  'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=800&auto=format&fit=crop', 'seed/user_1_1', 1, 0),
(1,  'https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?w=800&auto=format&fit=crop', 'seed/user_1_2', 0, 1),
(2,  'https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=800&auto=format&fit=crop', 'seed/user_2_1', 1, 0),
(2,  'https://images.unsplash.com/photo-1517841905240-472988babdf9?w=800&auto=format&fit=crop', 'seed/user_2_2', 0, 1),
(3,  'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=800&auto=format&fit=crop', 'seed/user_3_1', 1, 0),
(4,  'https://images.unsplash.com/photo-1524504388940-b1c1722653e1?w=800&auto=format&fit=crop', 'seed/user_4_1', 1, 0),
(5,  'https://images.unsplash.com/photo-1519085360753-af0119f7cbe7?w=800&auto=format&fit=crop', 'seed/user_5_1', 1, 0),
(6,  'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=800&auto=format&fit=crop', 'seed/user_6_1', 1, 0),
(7,  'https://images.unsplash.com/photo-1539571696357-5a69c17a67c6?w=800&auto=format&fit=crop', 'seed/user_7_1', 1, 0),
(8,  'https://images.unsplash.com/photo-1529626455594-4ff0802cfb7e?w=800&auto=format&fit=crop', 'seed/user_8_1', 1, 0),
(9,  'https://images.unsplash.com/photo-1492562080023-ab3db95bfbce?w=800&auto=format&fit=crop', 'seed/user_9_1', 1, 0),
(10, 'https://images.unsplash.com/photo-1531746020798-e6953c6e8e04?w=800&auto=format&fit=crop', 'seed/user_10_1', 1, 0),
(11, 'https://images.unsplash.com/photo-1488161628813-04466f872be2?w=800&auto=format&fit=crop', 'seed/user_11_1', 1, 0),
(12, 'https://images.unsplash.com/photo-1544005313-94ddf0286df2?w=800&auto=format&fit=crop', 'seed/user_12_1', 1, 0);

-- Sample Swipes (bao gồm cả mutual likes và one-way likes để test Discovery & Matching)
INSERT INTO `swipes` (`swiper_id`, `target_id`, `action`) VALUES
-- Match 1: User 1 <-> User 2
(1, 2, 'like'),
(2, 1, 'like'),
-- Match 2: User 1 <-> User 6
(1, 6, 'super_like'),
(6, 1, 'like'),
-- Match 3: User 3 <-> User 8
(3, 8, 'like'),
(8, 3, 'like'),
-- One-way swipes (nếu User 1 đăng nhập và Like User 12 -> sẽ Match ngay!)
(12, 1, 'like'),
(4, 7, 'like'),
(1, 3, 'pass');

-- Sample Matches (user_one_id < user_two_id)
INSERT INTO `matches` (`id`, `user_one_id`, `user_two_id`, `status`, `matched_at`) VALUES
(1, 1, 2, 'active', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 1, 6, 'active', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 3, 8, 'active', DATE_SUB(NOW(), INTERVAL 12 HOUR));

-- Sample Messages
INSERT INTO `messages` (`match_id`, `sender_id`, `content`, `message_type`, `is_read`, `read_at`, `created_at`) VALUES
(1, 1, 'Chào Vy, thấy bạn cũng thích nhạc Indie và mèo nên mình quẹt phải liền!', 'text', 1, DATE_SUB(NOW(), INTERVAL 47 HOUR), DATE_SUB(NOW(), INTERVAL 48 HOUR)),
(1, 2, 'Haha chào Minh! Cuối tuần bạn hay nghe band nào vậy?', 'text', 1, DATE_SUB(NOW(), INTERVAL 46 HOUR), DATE_SUB(NOW(), INTERVAL 47 HOUR)),
(1, 1, 'Dạo này mình hay nghe Cá Hồi Hoang với Chillies. Cuối tuần bạn rảnh đi cà phê không?', 'text', 0, NULL, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 6, 'Hi Minh, cảm ơn vì Super Like nha ✨', 'text', 1, DATE_SUB(NOW(), INTERVAL 20 HOUR), DATE_SUB(NOW(), INTERVAL 23 HOUR)),
(3, 3, 'Chào Trang, món bánh ngọt bạn tự làm nhìn ngon quá!', 'text', 0, NULL, DATE_SUB(NOW(), INTERVAL 5 HOUR));

-- Sample Safety Data (1 block, 1 report)
INSERT INTO `blocks` (`blocker_id`, `blocked_id`, `reason`) VALUES
(2, 11, 'Không muốn tiếp tục tương tác');

INSERT INTO `reports` (`reporter_id`, `reported_id`, `reason`, `description`, `status`) VALUES
(4, 11, 'spam', 'Gửi tin nhắn quảng cáo sản phẩm liên tục.', 'pending');

SET FOREIGN_KEY_CHECKS = 1;
