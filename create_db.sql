CREATE DATABASE IF NOT EXISTS quick_app CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE quick_app;

-- ===== AUTHENTICATION TABLES =====

-- Users (Students)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Admins
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Staff Profiles (Approved Staff)
CREATE TABLE IF NOT EXISTS `staff_profiles` (
    `staff_id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150),
    `email` VARCHAR(150) UNIQUE,
    `password` VARCHAR(255),
    `branch` VARCHAR(150),
    `meal_card_count` INT NOT NULL DEFAULT 6,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pending Staff Registration Requests
CREATE TABLE IF NOT EXISTS `pending_staff_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `branch` VARCHAR(150),
    `requested_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== MEALS TABLES =====

-- Meals (ANNEX/Main)
CREATE TABLE IF NOT EXISTS `meals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL UNIQUE,
    `description` TEXT NOT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- OZANAM Meals
CREATE TABLE IF NOT EXISTS `ozanam_meals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL UNIQUE,
    `description` TEXT NOT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Staff Custom Meals
CREATE TABLE IF NOT EXISTS `staff_custom_meals` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `description` TEXT,
    `image` VARCHAR(255),
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== ORDER TABLES =====

-- Orders (ANNEX)
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) NOT NULL,
    `meal` VARCHAR(255) NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `source` VARCHAR(50),
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- OZANAM Orders
CREATE TABLE IF NOT EXISTS `ozanam_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) NOT NULL,
    `meal` VARCHAR(255) NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `claimed` TINYINT(1) NOT NULL DEFAULT 0,
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Student Orders (Staging - before staff approval)
CREATE TABLE IF NOT EXISTS `student_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) NOT NULL,
    `meal` VARCHAR(255) NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `source` VARCHAR(50) DEFAULT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `paid` TINYINT(1) NOT NULL DEFAULT 0,
    `forwarded` TINYINT(1) NOT NULL DEFAULT 0,
    `forwarded_at` DATETIME NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Staff Custom Orders
CREATE TABLE IF NOT EXISTS `staff_custom_orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) NOT NULL,
    `meal` VARCHAR(255) NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`staff_id`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== FILE & SUBMISSION TRACKING =====

-- Order Files (uploaded documents/images)
CREATE TABLE IF NOT EXISTS `order_files` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `table_name` VARCHAR(64) NOT NULL,
    `order_id` INT NOT NULL,
    `user_id` INT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`order_id`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Order Submissions (tracking sent orders)
CREATE TABLE IF NOT EXISTS `order_submissions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `table_name` VARCHAR(64) NOT NULL,
    `order_id` INT NOT NULL,
    `user_id` INT NULL,
    `sent` TINYINT(1) NOT NULL DEFAULT 0,
    `sent_at` DATETIME NULL,
    `notes` TEXT,
    INDEX(`order_id`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== QR CODE & IMAGE TABLES =====

-- Meal Images (ANNEX/OZANAM QR Codes)
CREATE TABLE IF NOT EXISTS `meal_images` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `meal_name` VARCHAR(255) NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`meal_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Staff QR Codes (GCash QR per staff member)
CREATE TABLE IF NOT EXISTS `staff_qr_codes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `staff_id` (`staff_id`),
    INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== FEEDBACK & REVIEWS =====

-- Feedbacks (central feedback table)
CREATE TABLE IF NOT EXISTS `feedbacks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `name` VARCHAR(150),
    `email` VARCHAR(150),
    `message` TEXT,
    `rating` INT,
    `target` VARCHAR(64),
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`target`),
    INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Feedback (legacy - per-staff feedback)
CREATE TABLE IF NOT EXISTS `feedback` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT DEFAULT 0,
    `staff_branch` VARCHAR(150) DEFAULT NULL,
    `user_id` INT NULL,
    `user_name` VARCHAR(150) DEFAULT NULL,
    `message` TEXT NOT NULL,
    `rating` TINYINT(1) DEFAULT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`staff_id`),
    INDEX(`staff_branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reviews (student reviews of staff/branches)
CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT,
    `branch` VARCHAR(150),
    `user_name` VARCHAR(150),
    `rating` INT,
    `comment` TEXT,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX(`branch`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== SLOT MANAGEMENT =====

-- Pickup Slots (manage reservation limits per time)
CREATE TABLE IF NOT EXISTS `pickup_slots` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slot_date` DATE NOT NULL,
    `pickup_time` VARCHAR(50) NOT NULL,
    `reserved_count` INT NOT NULL DEFAULT 0,
    `slot_limit` INT NOT NULL DEFAULT 10,
    UNIQUE KEY(`slot_date`, `pickup_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== LEGACY STAFF USERS (optional - for backward compatibility) =====

-- Staff Users (legacy - built-in staff: robert, sofia, max)
CREATE TABLE IF NOT EXISTS `staff_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert legacy staff accounts (plaintext passwords as provided)
INSERT IGNORE INTO `staff_users` (name, email, password) VALUES
  ('robert', 'robert@tupc.edu.ph', 'canteenadmin1'),
  ('sofia',  'sofia@tupc.edu.ph',  'canteenadmin2'),
  ('max',    'max@tupc.edu.ph',    'canteenadmin3');

-- 2) NEW STAFF REGISTRATION (staff_profiles with hashed passwords & branch)
CREATE TABLE IF NOT EXISTS `staff_profiles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id` INT NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(255) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `meal_card_count` INT NOT NULL DEFAULT 6,
  `branch` VARCHAR(150) NOT NULL DEFAULT 'ANNEX',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) MAIN MEALS (ANNEX page 1)
CREATE TABLE IF NOT EXISTS `meals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL UNIQUE,
  `description` TEXT NOT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `meals` (name, description) VALUES
  ('Afritada','Afritada - hearty tomato-based stew'),
  ('Menudo','Menudo - traditional pork stew with veggies'),
  ('Adobo','Adobo - savory marinated pork/chicken'),
  ('Tortang Talong','Tortang Talong - grilled eggplant omelette'),
  ('Chicken','Chicken - classic fried or roasted chicken'),
  ('Shawarma Rice','Shawarma Rice - rice topped with shawarma-style chicken');

-- 4) OZANAM MEALS (page 2)
CREATE TABLE IF NOT EXISTS `ozanam_meals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL UNIQUE,
  `description` TEXT NOT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `confirmed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5) STAFF-CUSTOMIZED MEALS (each registered staff can have their own meals)
CREATE TABLE IF NOT EXISTS `staff_custom_meals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id` INT NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `image` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`staff_id`, `name`),
  INDEX (`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6) ORDERS TABLES (staff-visible orders)
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `source` VARCHAR(50) DEFAULT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ozanam_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7) STUDENT STAGING ORDERS (student_orders used by reservation system)
CREATE TABLE IF NOT EXISTS `student_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `source` VARCHAR(50) DEFAULT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `forwarded` TINYINT(1) NOT NULL DEFAULT 0,
  `forwarded_at` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8) CUSTOM STAFF ORDERS (each registered staff gets their own orders table)
CREATE TABLE IF NOT EXISTS `staff_custom_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `staff_id` INT NOT NULL,
  `user_id` INT NULL,
  `user_name` VARCHAR(150) NOT NULL,
  `meal` VARCHAR(255) NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(`staff_id`),
  INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9) FILE & SUBMISSION TRACKING
CREATE TABLE IF NOT EXISTS `order_files` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_name` VARCHAR(64) NOT NULL,
  `order_id` INT NOT NULL,
  `user_id` INT NULL,
  `filename` VARCHAR(255) NOT NULL,
  `uploaded_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(`order_id`),
  INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `order_submissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `table_name` VARCHAR(64) NOT NULL,
  `order_id` INT NOT NULL,
  `user_id` INT NULL,
  `sent` TINYINT(1) NOT NULL DEFAULT 0,
  `sent_at` DATETIME NULL,
  `notes` TEXT,
  INDEX(`order_id`),
  INDEX(`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10) PICKUP SLOTS (for enforcing per-time limits on reservations)
CREATE TABLE IF NOT EXISTS `pickup_slots` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `slot_date` DATE NOT NULL,
  `pickup_time` VARCHAR(50) NOT NULL,
  `reserved_count` INT NOT NULL DEFAULT 0,
  `slot_limit` INT NOT NULL DEFAULT 10,
  UNIQUE KEY `ux_slot` (`slot_date`, `pickup_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11) FEEDBACK TABLE (optional, for student feedback)
CREATE TABLE IF NOT EXISTS `feedbacks` (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150),
        email VARCHAR(150),
        message TEXT,
        rating INT,
        target VARCHAR(32),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12) IDEMPOTENT COLUMN ADDITIONS (ensure all required columns exist)
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `source` VARCHAR(50) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `quantity` INT NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE `ozanam_orders`
  ADD COLUMN IF NOT EXISTS `quantity` INT NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `claimed` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE `student_orders`
  ADD COLUMN IF NOT EXISTS `quantity` INT NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `paid` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `forwarded` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `forwarded_at` DATETIME NULL;

ALTER TABLE `order_submissions`
  ADD COLUMN IF NOT EXISTS `file_id` INT NULL;

-- 13) CLEAN UP NULL QUANTITIES (set sensible defaults)
UPDATE `orders` SET quantity = 1 WHERE quantity IS NULL;
UPDATE `ozanam_orders` SET quantity = 1 WHERE quantity IS NULL;
UPDATE `student_orders` SET quantity = 1 WHERE quantity IS NULL;
UPDATE `staff_custom_orders` SET quantity = 1 WHERE quantity IS NULL;

-- 14) OPTIONAL: DATABASE TRIGGERS (commented out — requires TRIGGER privileges which many hosts deny)
-- Uncomment if you have sufficient DB user privileges and want DB-level consistency enforcement.

-- DROP TRIGGER IF EXISTS trg_orders_after_delete;
-- DELIMITER //
-- CREATE TRIGGER trg_orders_after_delete
-- AFTER DELETE ON orders
-- FOR EACH ROW
-- BEGIN
--   UPDATE pickup_slots
--   SET reserved_count = GREATEST(reserved_count - COALESCE(OLD.quantity,1), 0)
--   WHERE slot_date = DATE(OLD.created_at) AND pickup_time = OLD.pickup_time;
-- END//
-- DELIMITER ;

-- DROP TRIGGER IF EXISTS trg_student_orders_after_delete;
-- DELIMITER //
-- CREATE TRIGGER trg_student_orders_after_delete
-- AFTER DELETE ON student_orders
-- FOR EACH ROW
-- BEGIN
--   UPDATE pickup_slots
--   SET reserved_count = GREATEST(reserved_count - COALESCE(OLD.quantity,1), 0)
--   WHERE slot_date = DATE(OLD.created_at) AND pickup_time = OLD.pickup_time;
-- END//
-- DELIMITER ;

-- 15) NOTES:
-- - This script is fully idempotent. Run it multiple times without side effects.
-- - If your MySQL version does not support "ADD COLUMN IF NOT EXISTS", manually check SHOW COLUMNS and alter only missing columns.
-- - Database triggers are commented out because many shared hosts deny TRIGGER privileges. PHP will handle pickup_slots updates on DELETE operations.
-- - Always back up your database before running schema migrations.
-- - Staff accounts use hashed passwords in staff_profiles (password_hash in PHP). Legacy staff_users uses plain text (for compatibility).