-- KSPV Transport Billing & Fleet Management Schema
-- Safe to import into existing database (all tables use kspv_ prefix)

-- 1. Users (Admin, Manager, Driver)
CREATE TABLE IF NOT EXISTS `kspv_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `email` VARCHAR(120) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'manager', 'driver') NOT NULL DEFAULT 'driver',
    `license_number` VARCHAR(50) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Trucks / Lorries
CREATE TABLE IF NOT EXISTS `kspv_trucks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `lorry_number` VARCHAR(30) NOT NULL UNIQUE,
    `model` VARCHAR(100) DEFAULT NULL,
    `capacity_mt` DECIMAL(8,2) DEFAULT 0.00,
    `blackbuck_device_id` VARCHAR(100) DEFAULT NULL COMMENT 'For future Blackbuck GPS integration',
    `status` ENUM('available', 'on_trip', 'maintenance') NOT NULL DEFAULT 'available',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Customers / Parties
CREATE TABLE IF NOT EXISTS `kspv_customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT DEFAULT NULL,
    `gst_number` VARCHAR(30) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Trips & Billing
CREATE TABLE IF NOT EXISTS `kspv_trips` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `invoice_number` VARCHAR(40) NOT NULL UNIQUE,
    `invoice_date` DATE NOT NULL,
    `truck_id` INT NOT NULL,
    `driver_id` INT NOT NULL,
    `driver2_name` VARCHAR(120) DEFAULT NULL,
    `cleaner_name` VARCHAR(120) DEFAULT NULL,
    `customer_id` INT NOT NULL,
    `start_km` DECIMAL(10,1) DEFAULT 0.0,
    `end_km` DECIMAL(10,1) DEFAULT 0.0,
    `total_km` DECIMAL(10,1) DEFAULT 0.0,
    `total_diesel_liters` DECIMAL(10,2) DEFAULT 0.00,
    `from_place` VARCHAR(120) NOT NULL,
    `to_place` VARCHAR(120) NOT NULL,
    `material` VARCHAR(150) NOT NULL,
    `packages` INT DEFAULT 0,
    `actual_weight_mt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `charged_weight_mt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `rate_per_mt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `freight_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `additional_charges` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `gst_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `gst_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `advance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `balance_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `payment_status` ENUM('pending', 'partial', 'paid') NOT NULL DEFAULT 'pending',
    `trip_status` ENUM('active', 'completed', 'cancelled') NOT NULL DEFAULT 'active',
    `remarks` TEXT DEFAULT NULL,
    `started_at` DATETIME DEFAULT NULL,
    `ended_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_kspv_trips_truck` FOREIGN KEY (`truck_id`) REFERENCES `kspv_trucks`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_kspv_trips_driver` FOREIGN KEY (`driver_id`) REFERENCES `kspv_users`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_kspv_trips_customer` FOREIGN KEY (`customer_id`) REFERENCES `kspv_customers`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Expenses (Diesel, Toll, Maintenance, Driver Beta)
CREATE TABLE IF NOT EXISTS `kspv_expenses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `truck_id` INT NOT NULL,
    `trip_id` INT DEFAULT NULL,
    `category` ENUM('diesel', 'toll', 'maintenance', 'driver_beta', 'commission', 'loading', 'unloading', 'rto', 'insurance', 'pollution', 'fc_permit', 'road_tax', 'emi', 'other') NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `notes` VARCHAR(255) DEFAULT NULL,
    `expense_date` DATE NOT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_kspv_expenses_truck` FOREIGN KEY (`truck_id`) REFERENCES `kspv_trucks`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_kspv_expenses_trip` FOREIGN KEY (`trip_id`) REFERENCES `kspv_trips`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. GPS Logs (Ready for future Blackbuck API integration)
CREATE TABLE IF NOT EXISTS `kspv_gps_logs` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `truck_id` INT NOT NULL,
    `trip_id` INT DEFAULT NULL,
    `latitude` DECIMAL(10,7) NOT NULL,
    `longitude` DECIMAL(10,7) NOT NULL,
    `speed` DECIMAL(6,2) DEFAULT 0.00,
    `source` VARCHAR(50) DEFAULT 'blackbuck',
    `recorded_at` DATETIME NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_kspv_gps_truck_time` (`truck_id`, `recorded_at`),
    CONSTRAINT `fk_kspv_gps_truck` FOREIGN KEY (`truck_id`) REFERENCES `kspv_trucks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Lorry Document & Maintenance Reminders (Insurance, Pollution, FC, Tax, Service)
CREATE TABLE IF NOT EXISTS `kspv_truck_reminders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `truck_id` INT NOT NULL,
    `doc_type` ENUM('insurance', 'pollution', 'fc_permit', 'road_tax', 'emi', 'service', 'other') NOT NULL,
    `title` VARCHAR(120) DEFAULT NULL,
    `due_date` DATE NOT NULL,
    `last_paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `remind_days_before` INT NOT NULL DEFAULT 15,
    `status` ENUM('active', 'completed') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_kspv_rem_due` (`status`, `due_date`),
    CONSTRAINT `fk_kspv_rem_truck` FOREIGN KEY (`truck_id`) REFERENCES `kspv_trucks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Multi-Leg Loads per Trip Sheet
CREATE TABLE IF NOT EXISTS `kspv_trip_loads` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `trip_id` INT NOT NULL,
    `load_date` DATE DEFAULT NULL,
    `from_place` VARCHAR(120) NOT NULL,
    `to_place` VARCHAR(120) NOT NULL,
    `material` VARCHAR(150) NOT NULL,
    `weight_mt` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `freight_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `commission` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `loading` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `unloading` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT `fk_kspv_loads_trip` FOREIGN KEY (`trip_id`) REFERENCES `kspv_trips`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================================
-- DEFAULT ADMIN ACCOUNT (Password: password)
-- ==========================================================
INSERT IGNORE INTO `kspv_users` (`name`, `phone`, `email`, `password_hash`, `role`, `license_number`) VALUES
('KSPV Admin', '9999999999', 'admin@kspvtransport.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', NULL);
