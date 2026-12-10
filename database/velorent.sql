-- ============================================================================
-- VeloRent: Vehicle Rental & Intelligence Platform
-- Database Schema & Realistic Seed Data (MySQL 5.7+ / MariaDB 10.4+)
-- ============================================================================
-- Documented Demo Credentials (hashed with bcrypt $2y$10$, compatible with PHP password_verify()):
--   Admin Account   : admin@velorent.com     / Admin@VeloRent2026!
--   Customer Account: aarav.sharma@example.com (and all seeded customers) / Customer@2026!
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+05:30';

CREATE DATABASE IF NOT EXISTS `velorent_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `velorent_db`;

-- Disable FK checks cleanly during fresh table recreation
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `maintenance`;
DROP TABLE IF EXISTS `reviews`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `bookings`;
DROP TABLE IF EXISTS `vehicles`;
DROP TABLE IF EXISTS `locations`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. USERS
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(25) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 1B. LOGIN ATTEMPTS (Persistent Login Throttling)
-- ----------------------------------------------------------------------------
CREATE TABLE `login_attempts` (
  `attempt_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `portal` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `first_failed_at` DATETIME DEFAULT NULL,
  `locked_until` DATETIME DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`attempt_id`),
  UNIQUE KEY `uq_login_attempts_key` (`email`, `ip_address`, `portal`),
  KEY `idx_login_attempts_locked` (`locked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. CATEGORIES
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_name` VARCHAR(60) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` TEXT,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_categories_name` (`category_name`),
  UNIQUE KEY `uq_categories_slug` (`slug`),
  KEY `idx_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. LOCATIONS
-- ----------------------------------------------------------------------------
CREATE TABLE `locations` (
  `location_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `location_name` VARCHAR(120) NOT NULL,
  `city` VARCHAR(80) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(25) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`location_id`),
  UNIQUE KEY `uq_locations_city_address` (`city`, `address`),
  KEY `idx_locations_city` (`city`),
  KEY `idx_locations_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. VEHICLES
-- ----------------------------------------------------------------------------
CREATE TABLE `vehicles` (
  `vehicle_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `location_id` INT UNSIGNED NOT NULL,
  `vehicle_name` VARCHAR(120) NOT NULL,
  `brand` VARCHAR(60) NOT NULL,
  `model` VARCHAR(60) NOT NULL,
  `model_year` SMALLINT UNSIGNED NOT NULL DEFAULT 2024,
  `registration_number` VARCHAR(30) NOT NULL,
  `description` TEXT,
  `price_per_day` DECIMAL(10, 2) NOT NULL,
  `fuel_type` ENUM('Petrol', 'Diesel', 'Electric', 'Hybrid', 'CNG') NOT NULL DEFAULT 'Petrol',
  `transmission` ENUM('Manual', 'Automatic', 'CVT', 'Single-Speed') NOT NULL DEFAULT 'Automatic',
  `seating_capacity` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `image` VARCHAR(255) NOT NULL DEFAULT 'assets/images/vehicles/default-vehicle.jpg',
  `status` ENUM('available', 'rented', 'maintenance', 'inactive') NOT NULL DEFAULT 'available',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`vehicle_id`),
  UNIQUE KEY `uq_vehicles_registration` (`registration_number`),
  KEY `idx_vehicles_category` (`category_id`),
  KEY `idx_vehicles_location` (`location_id`),
  KEY `idx_vehicles_status` (`status`),
  KEY `idx_vehicles_price` (`price_per_day`),
  KEY `idx_vehicles_featured` (`is_featured`),
  KEY `idx_vehicles_fuel_trans` (`fuel_type`, `transmission`),
  CONSTRAINT `fk_vehicles_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_vehicles_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`location_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. BOOKINGS
-- ----------------------------------------------------------------------------
CREATE TABLE `bookings` (
  `booking_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_reference` VARCHAR(24) NOT NULL,
  `invoice_number` VARCHAR(32) DEFAULT NULL,
  `submission_token` VARCHAR(64) DEFAULT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `pickup_location_id` INT UNSIGNED NOT NULL,
  `return_location_id` INT UNSIGNED NOT NULL,
  `pickup_date` DATE NOT NULL,
  `return_date` DATE NOT NULL,
  `total_days` INT UNSIGNED NOT NULL,
  `daily_rate` DECIMAL(10, 2) NOT NULL,
  `total_amount` DECIMAL(10, 2) NOT NULL,
  `booking_status` ENUM('pending', 'confirmed', 'active', 'completed', 'cancelled', 'rejected') NOT NULL DEFAULT 'pending',
  `notes` VARCHAR(500) DEFAULT NULL,
  `cancelled_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  UNIQUE KEY `uq_bookings_reference` (`booking_reference`),
  UNIQUE KEY `uq_bookings_submission_token` (`submission_token`),
  UNIQUE KEY `uq_bookings_invoice_number` (`invoice_number`),
  KEY `idx_bookings_user` (`user_id`),
  KEY `idx_bookings_vehicle_dates` (`vehicle_id`, `booking_status`, `pickup_date`, `return_date`),
  KEY `idx_bookings_status` (`booking_status`),
  KEY `idx_bookings_pickup_date` (`pickup_date`),
  KEY `idx_bookings_created` (`created_at`),
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_pickup_loc` FOREIGN KEY (`pickup_location_id`) REFERENCES `locations` (`location_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_return_loc` FOREIGN KEY (`return_location_id`) REFERENCES `locations` (`location_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. PAYMENTS
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `payment_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(10, 2) NOT NULL,
  `payment_method` ENUM('demo_card', 'demo_upi', 'demo_netbanking', 'cash_at_pickup') NOT NULL DEFAULT 'demo_card',
  `payment_status` ENUM('pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded') NOT NULL DEFAULT 'pending',
  `transaction_reference` VARCHAR(64) NOT NULL,
  `is_demo` TINYINT(1) NOT NULL DEFAULT 1,
  `paid_at` DATETIME DEFAULT NULL,
  `recorded_by_admin_id` INT UNSIGNED DEFAULT NULL,
  `recorded_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uq_payments_tx_ref` (`transaction_reference`),
  KEY `idx_payments_booking` (`booking_id`),
  KEY `idx_payments_status` (`payment_status`),
  KEY `idx_payments_paid_at` (`paid_at`),
  KEY `idx_payments_recorded_admin` (`recorded_by_admin_id`),
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_payments_recorded_admin` FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. REVIEWS
-- ----------------------------------------------------------------------------
CREATE TABLE `reviews` (
  `review_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `booking_id` INT UNSIGNED DEFAULT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comment` TEXT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `uq_reviews_user_booking` (`user_id`, `booking_id`),
  KEY `idx_reviews_vehicle` (`vehicle_id`),
  KEY `idx_reviews_rating` (`rating`),
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_reviews_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. MAINTENANCE
-- ----------------------------------------------------------------------------
CREATE TABLE `maintenance` (
  `maintenance_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vehicle_id` INT UNSIGNED NOT NULL,
  `service_type` VARCHAR(80) NOT NULL DEFAULT 'Routine Service',
  `description` TEXT NOT NULL,
  `maintenance_date` DATE NOT NULL,
  `completion_date` DATE DEFAULT NULL,
  `cost` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `status` ENUM('scheduled', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`maintenance_id`),
  KEY `idx_maintenance_vehicle` (`vehicle_id`),
  KEY `idx_maintenance_status` (`status`),
  KEY `idx_maintenance_date` (`maintenance_date`),
  KEY `idx_maintenance_vehicle_dates` (`vehicle_id`, `status`, `maintenance_date`, `completion_date`),
  CONSTRAINT `fk_maintenance_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- ============================================================================

-- ----------------------------------------------------------------------------
-- SEED: USERS (1 Admin + 21 Customers)
-- Admin password    : Admin@VeloRent2026!
-- Customer password : Customer@2026!
-- ----------------------------------------------------------------------------
INSERT INTO `users` (`user_id`, `name`, `email`, `phone`, `password`, `role`, `status`, `created_at`) VALUES
(1,  'VeloRent Operations Admin', 'admin@velorent.com',          '+91-9800000001', '$2y$10$9DEPHvG1ZxpsL9ciWhTIXuJUczrlFipcbmqG5gBCkVHYpjpY5Te.e', 'admin',    'active', '2026-06-01 09:00:00'),
(2,  'Aarav Sharma',              'aarav.sharma@example.com',    '+91-9845011001', '$2y$10$WPHQ/OoYryufScnoJ3jMi.6H6.XVzD49FPM5lXIJKPkYLIIIQUnO.', 'customer', 'active', '2026-06-15 10:12:00'),
(3,  'Diya Nair',                 'diya.nair@example.com',       '+91-9845011002', '$2y$10$NqZPjB4e/noSsmK6xZ6GuOmFOPXryp80BHWntCrIcZJWHut2c8p/m', 'customer', 'active', '2026-06-18 14:30:00'),
(4,  'Rohan Kulkarni',            'rohan.kulkarni@example.com',  '+91-9845011003', '$2y$10$NqgjmxFgxiV2xRLuw2R2ROQvXiRlqGEjrPNvj/04Vh4tL6K8qV35a', 'customer', 'active', '2026-06-22 11:05:00'),
(5,  'Ananya Iyer',               'ananya.iyer@example.com',     '+91-9845011004', '$2y$10$7ql4Gkr.3rk2b7J9FlUrMuFL/Z3gNUq7INoBf7iQRaT2nK6Cio2/e', 'customer', 'active', '2026-07-02 16:40:00'),
(6,  'Vikramaditya Rao',          'vikram.rao@example.com',      '+91-9845011005', '$2y$10$ObP9X65mIgjCWsfdopTlDe066FBOJwNcxwOSdJcYujUgSMupS8Vf2', 'customer', 'active', '2026-07-08 09:20:00'),
(7,  'Meera Deshmukh',            'meera.deshmukh@example.com',  '+91-9845011006', '$2y$10$A00L7Ndbdk/hcaJvufxq1OgjLmA0LEdUOe2D2mX7Z8Pe9xfY3B0ri', 'customer', 'active', '2026-07-14 13:15:00'),
(8,  'Kabir Malhotra',            'kabir.malhotra@example.com',  '+91-9845011007', '$2y$10$4pUAm3nsuzG.7Iamr.eg8.4WrTlZbk2tf1WkCPy1YUUVnXPEj.Ul2', 'customer', 'active', '2026-07-21 17:50:00'),
(9,  'Sneha Krishnan',            'sneha.krishnan@example.com',  '+91-9845011008', '$2y$10$8PYEW6H.SsNrtW23/ZLB/O8zCqH5RrStdVBWd.aaDfi0nWGRPIN8u', 'customer', 'active', '2026-08-03 10:00:00'),
(10, 'Arjun Reddy',               'arjun.reddy@example.com',     '+91-9845011009', '$2y$10$PlQCWtgX9r5uZM7bRwwVwulnkKeph2MybSKBT82HbgSzecPR1WKtC', 'customer', 'active', '2026-08-11 12:30:00'),
(11, 'Pooja Verma',               'pooja.verma@example.com',     '+91-9845011010', '$2y$10$F3b6kX2OAitN.C56BASXxefWs1nBBBKzDZGEYId9.56BZ/YWtB2WK', 'customer', 'active', '2026-08-19 15:45:00'),
(12, 'Siddharth Menon',           'siddharth.menon@example.com', '+91-9845011011', '$2y$10$9I/4gUVu.4IT1kJA7ohQheSWOg0Jjs6I8EvOzVorysDgEi6No8Vnq', 'customer', 'active', '2026-09-01 09:10:00'),
(13, 'Nisha Chatterjee',          'nisha.chatterjee@example.com','+91-9845011012', '$2y$10$WHqMArlkCpdjJu2AiRhrN.NLNCKcFhLHlT2khaQ9ZezfC320EAGBW', 'customer', 'active', '2026-09-07 18:20:00'),
(14, 'Karanveer Singh',           'karanveer.singh@example.com', '+91-9845011013', '$2y$10$FF8FRUBFG6sIrNkNYIXByeHl24Cvz5ngL/R5.ZcHryxf9O.9Ja7KO', 'customer', 'active', '2026-09-14 11:25:00'),
(15, 'Rhea Kapoor',               'rhea.kapoor@example.com',     '+91-9845011014', '$2y$10$Jtu7MR9k3kKaXN16Uu/dS.Kn6IRi8EX4pEU5IEmVwzL/R1IlB0nLu', 'customer', 'active', '2026-09-23 14:05:00'),
(16, 'Aditya Joshi',              'aditya.joshi@example.com',    '+91-9845011015', '$2y$10$5AZ1UGGe.M8ghotzHYn7XucahgmDg5Ec/MfnifmWa2a/wW.O9KPwK', 'customer', 'active', '2026-10-02 10:50:00'),
(17, 'Tanvi Bhatia',              'tanvi.bhatia@example.com',    '+91-9845011016', '$2y$10$RIa/eZv0UPHlpPkz9fdjQOexhLHPm7DG5x6D0N3N/dKSxx.pv8emm', 'customer', 'active', '2026-10-10 16:15:00'),
(18, 'Nikhil Hegde',              'nikhil.hegde@example.com',    '+91-9845011017', '$2y$10$3iHR8YGnUS5meyCv0Hg/8.4qPMWuM1FA74FCU6erWzENkKh0wFZue', 'customer', 'active', '2026-10-18 13:40:00'),
(19, 'Ishita Banerjee',           'ishita.banerjee@example.com', '+91-9845011018', '$2y$10$zb7otEP45GWSAn71QT3.heioRMzCMws3ne8kzxpuKHe9DQob3ZeVy', 'customer', 'active', '2026-10-27 11:30:00'),
(20, 'Pranav Gokhale',            'pranav.gokhale@example.com',  '+91-9845011019', '$2y$10$WDPFDI6ARPMxyDvnc4XYxOCpelcfPyOieIqxA2vAHF/TZadi49Jw2', 'customer', 'active', '2026-11-05 09:45:00'),
(21, 'Shreya Patil',              'shreya.patil@example.com',    '+91-9845011020', '$2y$10$vIpfn7ptu8rcQOTg.py3C.5dJUGqqJ0wgf4Negf7gweklXJUDind6', 'customer', 'active', '2026-11-12 15:10:00'),
(22, 'Devansh Mehta',             'devansh.mehta@example.com',   '+91-9845011021', '$2y$10$d9ZHqEadGfc9hjy99vtAZOClKsYPYszSt2Fj.CssxFABucUMJnrSK', 'customer', 'active', '2026-11-20 12:00:00');

-- ----------------------------------------------------------------------------
-- SEED: CATEGORIES (3 Core Mobility Categories)
-- ----------------------------------------------------------------------------
INSERT INTO `categories` (`category_id`, `category_name`, `slug`, `description`) VALUES
(1, 'Cars',     'cars',     'Executive sedans, city hatchbacks, SUVs, and electric crossovers engineered for highway touring and urban comfort.'),
(2, 'Bikes',    'bikes',    'Performance streetfighters, highway cruisers, and adventure motorcycles built for spirited weekend rides and commuting.'),
(3, 'Scooters', 'scooters', 'Nimble automatic and electric scooters tailored for effortless short-distance urban mobility and traffic navigation.');

-- ----------------------------------------------------------------------------
-- SEED: LOCATIONS (6 City Mobility Hubs)
-- ----------------------------------------------------------------------------
INSERT INTO `locations` (`location_id`, `location_name`, `city`, `address`, `phone`, `is_active`) VALUES
(1, 'Indiranagar Flagship Hub',  'Bengaluru', '100 Feet Road, HAL 2nd Stage, Indiranagar, Bengaluru 560038',   '+91-80-41001001', 1),
(2, 'Kempegowda Airport Desk',   'Bengaluru', 'Arrival Terminal Forecourt, Devanahalli, Bengaluru 560300',     '+91-80-41001002', 1),
(3, 'Bandra Kurla Mobility Hub', 'Mumbai',    'G Block, Bandra Kurla Complex, Bandra East, Mumbai 400051',     '+91-22-42002001', 1),
(4, 'Connaught Place Studio',    'New Delhi', 'Outer Circle, Block M, Connaught Place, New Delhi 110001',      '+91-11-43003001', 1),
(5, 'HITEC City Station',        'Hyderabad', 'Madhapur Main Road, Cyber Towers Circle, Hyderabad 500081',     '+91-40-44004001', 1),
(6, 'Koregaon Park Lounge',      'Pune',      'Lane 7, Koregaon Park, Pune 411001',                            '+91-20-45005001', 1);

-- ----------------------------------------------------------------------------
-- SEED: VEHICLES (32 Fleet Units: 14 Cars, 10 Bikes, 8 Scooters)
-- ----------------------------------------------------------------------------
INSERT INTO `vehicles`
(`vehicle_id`, `category_id`, `location_id`, `vehicle_name`, `brand`, `model`, `model_year`, `registration_number`, `description`, `price_per_day`, `fuel_type`, `transmission`, `seating_capacity`, `image`, `status`, `is_featured`) VALUES
-- CARS (14)
(1,  1, 1, 'Hyundai Creta SX(O) Turbo',    'Hyundai',  'Creta SX(O)',       2025, 'KA-01-VR-1001', 'Panoramic sunroof, ventilated seats, ADAS suite, and crisp 1.5L turbo performance for long intercity drives.',          3600.00, 'Petrol',   'Automatic', 5, 'assets/images/vehicles/car-creta.jpg',      'available',   1),
(2,  1, 1, 'Tata Nexon.ev Empowered+',     'Tata',     'Nexon.ev LR',       2025, 'KA-01-VR-1002', 'Zero-emission electric SUV with 465 km certified range, fast DC charging, and digital cockpit.',                         3200.00, 'Electric', 'Automatic', 5, 'assets/images/vehicles/car-nexon-ev.jpg',   'available',   1),
(3,  1, 2, 'Toyota Innova Hycross ZX',     'Toyota',   'Innova Hycross',    2025, 'KA-03-VR-1003', 'Executive self-charging hybrid 7-seater with ottoman second-row captain chairs ideal for airport transfers.',            4800.00, 'Hybrid',   'CVT',       7, 'assets/images/vehicles/car-hycross.jpg',    'available',   1),
(4,  1, 2, 'Honda City e:HEV ZX',          'Honda',    'City Hybrid',       2024, 'KA-03-VR-1004', 'Refined strong-hybrid executive sedan delivering whisper-quiet city cruising and exceptional highway efficiency.',         3400.00, 'Hybrid',   'CVT',       5, 'assets/images/vehicles/car-city.jpg',       'available',   0),
(5,  1, 3, 'Mahindra XUV700 AX7L AWD',     'Mahindra', 'XUV700 AX7L',       2025, 'MH-02-VR-2001', 'Flagship 7-seat AWD SUV with dual HD displays, Sony 3D audio, and adaptive cruise control.',                            4600.00, 'Diesel',   'Automatic', 7, 'assets/images/vehicles/car-xuv700.jpg',     'available',   1),
(6,  1, 3, 'Volkswagen Virtus GT Plus',    'Volkswagen','Virtus GT',        2024, 'MH-02-VR-2002', 'German-engineered sport sedan with 1.5L TSI EVO engine, DSG gearbox, and precision chassis balance.',                   3500.00, 'Petrol',   'Automatic', 5, 'assets/images/vehicles/car-virtus.jpg',     'available',   0),
(7,  1, 3, 'Maruti Suzuki Swift ZXi+',     'Maruti',   'Swift ZXi+',        2025, 'MH-02-VR-2003', 'Agile urban hatchback with wireless CarPlay, compact footprint, and effortless city maneuverability.',                   1850.00, 'Petrol',   'Manual',    5, 'assets/images/vehicles/car-swift.jpg',      'available',   0),
(8,  1, 4, 'Skoda Kushaq Monte Carlo',     'Skoda',    'Kushaq 1.5 TSI',    2024, 'DL-01-VR-3001', 'Sharp European styling paired with a punchy 150 PS turbo-petrol drivetrain and 5-star Global NCAP safety.',              3300.00, 'Petrol',   'Automatic', 5, 'assets/images/vehicles/car-kushaq.jpg',     'available',   0),
(9,  1, 4, 'MG ZS EV Exclusive Pro',       'MG',       'ZS EV',             2025, 'DL-01-VR-3002', 'Refined all-electric crossover with panoramic skyroof, PM 2.5 air purifier, and Level-2 ADAS.',                          3700.00, 'Electric', 'Automatic', 5, 'assets/images/vehicles/car-zsev.jpg',       'available',   0),
(10, 1, 4, 'Kia Seltos GTX+ Diesel',       'Kia',      'Seltos GTX+',       2024, 'DL-01-VR-3003', 'Bold touring SUV featuring 360-degree camera, Bose acoustics, and torque-rich diesel automatic refinement.',              3550.00, 'Diesel',   'Automatic', 5, 'assets/images/vehicles/car-seltos.jpg',     'maintenance', 0),
(11, 1, 5, 'Hyundai i20 N Line N8',        'Hyundai',  'i20 N Line',        2024, 'TS-09-VR-4001', 'Sport-tuned hatchback with dual-tip exhaust note, paddle shifters, and crisp steering response.',                        2250.00, 'Petrol',   'Automatic', 5, 'assets/images/vehicles/car-i20n.jpg',       'available',   0),
(12, 1, 5, 'Tata Harrier Fearless+ Dark',  'Tata',     'Harrier Dark',      2025, 'TS-09-VR-4002', 'Commanding mid-size SUV built on the OMEGARC architecture with JBL sound and ventilated front seating.',                 4100.00, 'Diesel',   'Automatic', 5, 'assets/images/vehicles/car-harrier.jpg',    'available',   0),
(13, 1, 6, 'Maruti Suzuki Baleno Alpha',   'Maruti',   'Baleno Alpha',      2024, 'MH-12-VR-5001', 'Spacious premium hatchback with heads-up display, 360-view camera, and refined 4-cylinder K-Series engine.',            1950.00, 'Petrol',   'Automatic', 5, 'assets/images/vehicles/car-baleno.jpg',     'available',   0),
(14, 1, 6, 'Mahindra Thar Roxx AX5L 4x4', 'Mahindra', 'Thar Roxx',         2025, 'MH-12-VR-5002', 'Five-door off-road icon ready for Sahyadri mountain trails with crawl smart assist and locking differentials.',           4400.00, 'Diesel',   'Automatic', 5, 'assets/images/vehicles/car-thar.jpg',       'available',   0),

-- BIKES (10)
(15, 2, 1, 'Royal Enfield Himalayan 450',  'Royal Enfield', 'Himalayan 450',2025, 'KA-01-VR-6001', 'Liquid-cooled Sherpa 450 adventure tourer with Tripper Dash navigation and long-travel Showa suspension.',               1650.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-himalayan.jpg', 'available',   1),
(16, 2, 1, 'KTM 390 Duke Gen-3',           'KTM',      '390 Duke',          2025, 'KA-01-VR-6002', 'Razor-sharp naked streetfighter featuring cornering ABS, quickshifter+, and 399cc LC4c powerplant.',                    1750.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-duke390.jpg',   'available',   1),
(17, 2, 2, 'Royal Enfield Classic 350',    'Royal Enfield', 'Classic 350',  2024, 'KA-03-VR-6003', 'Timeless J-series thumper in Signals Marsh Grey offering relaxed ergonomics for scenic highway cruising.',               1150.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-classic350.jpg','available',   0),
(18, 2, 3, 'Triumph Speed 400',            'Triumph',  'Speed 400',         2025, 'MH-02-VR-6004', 'Modern British roadster with USD forks, ride-by-wire throttle, and agile urban-to-coastal poise.',                      1600.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-speed400.jpg',  'available',   0),
(19, 2, 3, 'Yamaha YZF-R15 V4 M',          'Yamaha',   'R15M V4',           2024, 'MH-02-VR-6005', 'Track-inspired supersport with VVA technology, traction control, and MotoGP-derived aerodynamics.',                       1300.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-r15m.jpg',      'available',   0),
(20, 2, 4, 'Royal Enfield Interceptor 650','Royal Enfield', 'Interceptor 650',2024,'DL-01-VR-6006','Parallel-twin 648cc retro roadster delivering silky torque and twin-megaphone exhaust character.',                      1950.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-int650.jpg',    'available',   0),
(21, 2, 4, 'Bajaj Dominar 400 Touring',    'Bajaj',    'Dominar 400',       2024, 'DL-01-VR-6007', 'Factory-fitted touring motorcycle with tall visor, luggage rack, and 40 PS highway cruising punch.',                      1250.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-dominar.jpg',   'maintenance', 0),
(22, 2, 5, 'TVS Apache RR 310 BTO',        'TVS',      'Apache RR 310',     2025, 'TS-09-VR-6008', 'Dynamic race-spec sport tourer with adjustable suspension, ride modes, and bi-LED twin projectors.',                     1550.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-rr310.jpg',     'available',   0),
(23, 2, 5, 'Honda CB350RS Heritage',       'Honda',    'CB350RS',           2024, 'TS-09-VR-6009', 'Scrambler-styled retro single with Honda Selectable Torque Control and effortless clutch action.',                      1200.00, 'Petrol',   'Manual',    2, 'assets/images/vehicles/bike-cb350rs.jpg',   'available',   0),
(24, 2, 6, 'Ultraviolette F77 Mach 2',     'Ultraviolette','F77 Mach 2',    2025, 'MH-12-VR-6010', 'Aerospace-inspired electric performance motorcycle with 323 km IDC range and 3-level regenerative braking.',             2100.00, 'Electric', 'Single-Speed', 2, 'assets/images/vehicles/bike-f77.jpg',   'available',   1),

-- SCOOTERS (8)
(25, 3, 1, 'Ather 450X Pro Pack 3.7kWh',   'Ather',    '450X Gen-3',      2025, 'KA-01-VR-7001', 'Performance electric urban scooter with Google Maps navigation, Warp mode, and park assist.',                            750.00,  'Electric', 'Single-Speed', 2, 'assets/images/vehicles/scooter-ather450x.jpg','available', 1),
(26, 3, 1, 'Honda Activa 6G H-Smart',      'Honda',    'Activa 6G',         2025, 'KA-01-VR-7002', 'Reliable everyday commuter scooter with silent ACG start, smart key, and generous under-seat storage.',                  500.00,  'Petrol',   'CVT',       2, 'assets/images/vehicles/scooter-activa.jpg', 'available',   0),
(27, 3, 2, 'TVS iQube ST Electric',        'TVS',      'iQube ST',          2025, 'KA-03-VR-7003', 'Plush family electric scooter with 150 km real-world range, TFT touchscreen, and 32L boot space.',                       700.00,  'Electric', 'Single-Speed', 2, 'assets/images/vehicles/scooter-iqube.jpg',  'available',   0),
(28, 3, 3, 'Vespa VXL 150 Matte Edition',  'Vespa',    'VXL 150',           2024, 'MH-02-VR-7004', 'Iconic Italian monocoque steel-body scooter combining retro elegance with crisp 150cc responsiveness.',                   850.00,  'Petrol',   'CVT',       2, 'assets/images/vehicles/scooter-vespa.jpg',  'available',   1),
(29, 3, 4, 'Suzuki Access 125 Ride Connect','Suzuki',  'Access 125',        2024, 'DL-01-VR-7005', 'Lightweight 125cc commuter featuring Bluetooth turn-by-turn alerts and class-leading fuel economy.',                      550.00,  'Petrol',   'CVT',       2, 'assets/images/vehicles/scooter-access.jpg', 'available',   0),
(30, 3, 5, 'Yamaha Aerox 155 Version S',   'Yamaha',   'Aerox 155',         2025, 'TS-09-VR-7006', 'Maxi-sport scooter powered by a liquid-cooled 155cc R15-derived engine with traction control.',                         900.00,  'Petrol',   'CVT',       2, 'assets/images/vehicles/scooter-aerox.jpg',  'available',   0),
(31, 3, 6, 'Ola S1 Pro Gen 2',             'Ola',      'S1 Pro',            2025, 'MH-12-VR-7007', 'High-range electric scooter with cruise control, twin-fork suspension, and fast Hypercharger compatibility.',             720.00,  'Electric', 'Single-Speed', 2, 'assets/images/vehicles/scooter-olas1.jpg',  'available',   0),
(32, 3, 6, 'Aprilia SXR 160 Touring',      'Aprilia',  'SXR 160',           2024, 'MH-12-VR-7008', 'Continental maxi-scooter ergonomics with plush dual-step seating and ABS front disc braking.',                           880.00,  'Petrol',   'CVT',       2, 'assets/images/vehicles/scooter-sxr160.jpg', 'maintenance', 0);

-- ----------------------------------------------------------------------------
-- SEED: BOOKINGS (26 Realistic Bookings Across Jul 2026 - Dec 2026)
-- Non-overlapping dates for active/confirmed/pending bookings per vehicle
-- ----------------------------------------------------------------------------
INSERT INTO `bookings`
(`booking_id`, `booking_reference`, `user_id`, `vehicle_id`, `pickup_location_id`, `return_location_id`, `pickup_date`, `return_date`, `total_days`, `daily_rate`, `total_amount`, `booking_status`, `notes`, `cancelled_at`, `created_at`) VALUES
(1,  'VR-202607-0001', 2,  1,  1, 1, '2026-07-05', '2026-07-08', 4, 3600.00, 14400.00, 'completed', 'Weekend trip to Coorg', NULL, '2026-07-02 10:15:00'),
(2,  'VR-202607-0002', 3,  25, 1, 1, '2026-07-12', '2026-07-14', 3, 750.00,  2250.00,  'completed', 'City commute trial', NULL, '2026-07-10 09:30:00'),
(3,  'VR-202607-0003', 4,  5,  3, 3, '2026-07-20', '2026-07-24', 5, 4600.00, 23000.00, 'completed', 'Family trip to Lonavala', NULL, '2026-07-17 14:20:00'),
(4,  'VR-202608-0004', 5,  15, 1, 1, '2026-08-03', '2026-08-06', 4, 1650.00, 6600.00,  'completed', 'Chikmagalur ride', NULL, '2026-08-01 11:00:00'),
(5,  'VR-202608-0005', 6,  3,  2, 1, '2026-08-14', '2026-08-17', 4, 4800.00, 19200.00, 'completed', 'Airport pickup for visiting guests', NULL, '2026-08-12 08:45:00'),
(6,  'VR-202608-0006', 7,  28, 3, 3, '2026-08-22', '2026-08-23', 2, 850.00,  1700.00,  'completed', 'Bandra coastal loop', NULL, '2026-08-20 17:10:00'),
(7,  'VR-202609-0007', 8,  8,  4, 4, '2026-09-04', '2026-09-07', 4, 3300.00, 13200.00, 'completed', 'Jaipur highway tour', NULL, '2026-09-02 12:00:00'),
(8,  'VR-202609-0008', 9,  2,  1, 1, '2026-09-11', '2026-09-13', 3, 3200.00, 9600.00,  'completed', 'EV highway experience', NULL, '2026-09-09 16:05:00'),
(9,  'VR-202609-0009', 10, 22, 5, 5, '2026-09-18', '2026-09-19', 2, 1550.00, 3100.00,  'completed', 'Early morning ride', NULL, '2026-09-16 19:00:00'),
(10, 'VR-202609-0010', 11, 7,  3, 3, '2026-09-25', '2026-09-27', 3, 1850.00, 5550.00,  'cancelled', 'Plans changed due to rain', '2026-09-24 10:00:00', '2026-09-22 13:20:00'),
(11, 'VR-202610-0011', 12, 12, 5, 5, '2026-10-03', '2026-10-06', 4, 4100.00, 16400.00, 'completed', 'Corporate offsite travel', NULL, '2026-10-01 09:40:00'),
(12, 'VR-202610-0012', 13, 16, 1, 1, '2026-10-10', '2026-10-12', 3, 1750.00, 5250.00,  'completed', 'Nandi Hills weekend', NULL, '2026-10-08 15:10:00'),
(13, 'VR-202610-0013', 14, 24, 6, 6, '2026-10-17', '2026-10-18', 2, 2100.00, 4200.00,  'completed', 'Electric superbike test', NULL, '2026-10-15 11:30:00'),
(14, 'VR-202610-0014', 15, 6,  3, 6, '2026-10-23', '2026-10-26', 4, 3500.00, 14000.00, 'completed', 'Mumbai to Pune expressway', NULL, '2026-10-20 14:50:00'),
(15, 'VR-202611-0015', 16, 9,  4, 4, '2026-11-02', '2026-11-05', 4, 3700.00, 14800.00, 'completed', 'NCR client visits', NULL, '2026-10-30 10:00:00'),
(16, 'VR-202611-0016', 17, 14, 6, 6, '2026-11-08', '2026-11-11', 4, 4400.00, 17600.00, 'completed', 'Mahabaleshwar trail trip', NULL, '2026-11-06 16:40:00'),
(17, 'VR-202611-0017', 18, 30, 5, 5, '2026-11-15', '2026-11-17', 3, 900.00,  2700.00,  'completed', 'Daily office commute', NULL, '2026-11-13 08:25:00'),
(18, 'VR-202611-0018', 19, 20, 4, 4, '2026-11-21', '2026-11-22', 2, 1950.00, 3900.00,  'rejected',  'License verification incomplete at submission', NULL, '2026-11-19 18:10:00'),
(19, 'VR-202611-0019', 20, 4,  2, 2, '2026-11-27', '2026-11-30', 4, 3400.00, 13600.00, 'completed', 'Mysuru heritage tour', NULL, '2026-11-25 12:15:00'),
(20, 'VR-202612-0020', 2,  1,  1, 1, '2026-12-08', '2026-12-12', 5, 3600.00, 18000.00, 'active',    'Ooty winter road trip', NULL, '2026-12-05 11:20:00'),
(21, 'VR-202612-0021', 4,  18, 3, 3, '2026-12-09', '2026-12-11', 3, 1600.00, 4800.00,  'active',    'Alibaug ferry ride', NULL, '2026-12-07 15:45:00'),
(22, 'VR-202612-0022', 6,  25, 1, 1, '2026-12-10', '2026-12-12', 3, 750.00,  2250.00,  'active',    'Tech summit shuttle', NULL, '2026-12-09 09:05:00'),
(23, 'VR-202612-0023', 8,  2,  1, 2, '2026-12-15', '2026-12-18', 4, 3200.00, 12800.00, 'confirmed', 'Drop at airport hub', NULL, '2026-12-08 14:30:00'),
(24, 'VR-202612-0024', 12, 15, 1, 1, '2026-12-19', '2026-12-22', 4, 1650.00, 6600.00,  'confirmed', 'Coastal Karnataka expedition', NULL, '2026-12-09 16:00:00'),
(25, 'VR-202612-0025', 21, 5,  3, 3, '2026-12-20', '2026-12-24', 5, 4600.00, 23000.00, 'pending',   'Holiday family travel', NULL, '2026-12-09 19:20:00'),
(26, 'VR-202612-0026', 22, 31, 6, 6, '2026-12-16', '2026-12-18', 3, 720.00,  2160.00,  'pending',   'Campus errands', NULL, '2026-12-10 08:15:00');

-- ----------------------------------------------------------------------------
-- SEED: PAYMENTS (Demo Payment Records Linked to Bookings)
-- ----------------------------------------------------------------------------
INSERT INTO `payments`
(`payment_id`, `booking_id`, `amount`, `payment_method`, `payment_status`, `transaction_reference`, `is_demo`, `paid_at`, `created_at`) VALUES
(1,  1,  14400.00, 'demo_card',       'paid',     'TXN-DEMO-202607-0001', 1, '2026-07-02 10:16:00', '2026-07-02 10:16:00'),
(2,  2,  2250.00,  'demo_upi',        'paid',     'TXN-DEMO-202607-0002', 1, '2026-07-10 09:31:00', '2026-07-10 09:31:00'),
(3,  3,  23000.00, 'demo_netbanking', 'paid',     'TXN-DEMO-202607-0003', 1, '2026-07-17 14:22:00', '2026-07-17 14:22:00'),
(4,  4,  6600.00,  'demo_upi',        'paid',     'TXN-DEMO-202608-0004', 1, '2026-08-01 11:02:00', '2026-08-01 11:02:00'),
(5,  5,  19200.00, 'demo_card',       'paid',     'TXN-DEMO-202608-0005', 1, '2026-08-12 08:46:00', '2026-08-12 08:46:00'),
(6,  6,  1700.00,  'demo_upi',        'paid',     'TXN-DEMO-202608-0006', 1, '2026-08-20 17:11:00', '2026-08-20 17:11:00'),
(7,  7,  13200.00, 'demo_card',       'paid',     'TXN-DEMO-202609-0007', 1, '2026-09-02 12:02:00', '2026-09-02 12:02:00'),
(8,  8,  9600.00,  'demo_netbanking', 'paid',     'TXN-DEMO-202609-0008', 1, '2026-09-09 16:07:00', '2026-09-09 16:07:00'),
(9,  9,  3100.00,  'demo_upi',        'paid',     'TXN-DEMO-202609-0009', 1, '2026-09-16 19:01:00', '2026-09-16 19:01:00'),
(10, 10, 5550.00,  'demo_card',       'refunded', 'TXN-DEMO-202609-0010', 1, '2026-09-22 13:21:00', '2026-09-22 13:21:00'),
(11, 11, 16400.00, 'demo_card',       'paid',     'TXN-DEMO-202610-0011', 1, '2026-10-01 09:42:00', '2026-10-01 09:42:00'),
(12, 12, 5250.00,  'demo_upi',        'paid',     'TXN-DEMO-202610-0012', 1, '2026-10-08 15:12:00', '2026-10-08 15:12:00'),
(13, 13, 4200.00,  'demo_upi',        'paid',     'TXN-DEMO-202610-0013', 1, '2026-10-15 11:32:00', '2026-10-15 11:32:00'),
(14, 14, 14000.00, 'demo_netbanking', 'paid',     'TXN-DEMO-202610-0014', 1, '2026-10-20 14:52:00', '2026-10-20 14:52:00'),
(15, 15, 14800.00, 'demo_card',       'paid',     'TXN-DEMO-202611-0015', 1, '2026-10-30 10:02:00', '2026-10-30 10:02:00'),
(16, 16, 17600.00, 'demo_card',       'paid',     'TXN-DEMO-202611-0016', 1, '2026-11-06 16:41:00', '2026-11-06 16:41:00'),
(17, 17, 2700.00,  'demo_upi',        'paid',     'TXN-DEMO-202611-0017', 1, '2026-11-13 08:27:00', '2026-11-13 08:27:00'),
(18, 18, 3900.00,  'demo_card',       'failed',   'TXN-DEMO-202611-0018', 1, NULL,                  '2026-11-19 18:11:00'),
(19, 19, 13600.00, 'demo_netbanking', 'paid',     'TXN-DEMO-202611-0019', 1, '2026-11-25 12:17:00', '2026-11-25 12:17:00'),
(20, 20, 18000.00, 'demo_card',       'paid',     'TXN-DEMO-202612-0020', 1, '2026-12-05 11:22:00', '2026-12-05 11:22:00'),
(21, 21, 4800.00,  'demo_upi',        'paid',     'TXN-DEMO-202612-0021', 1, '2026-12-07 15:46:00', '2026-12-07 15:46:00'),
(22, 22, 2250.00,  'demo_upi',        'paid',     'TXN-DEMO-202612-0022', 1, '2026-12-09 09:07:00', '2026-12-09 09:07:00'),
(23, 23, 12800.00, 'demo_card',       'paid',     'TXN-DEMO-202612-0023', 1, '2026-12-08 14:32:00', '2026-12-08 14:32:00'),
(24, 24, 6600.00,  'demo_upi',        'paid',     'TXN-DEMO-202612-0024', 1, '2026-12-09 16:02:00', '2026-12-09 16:02:00'),
(25, 25, 23000.00, 'cash_at_pickup',  'pending',  'TXN-DEMO-202612-0025', 1, NULL,                  '2026-12-09 19:21:00'),
(26, 26, 2160.00,  'demo_upi',        'pending',  'TXN-DEMO-202612-0026', 1, NULL,                  '2026-12-10 08:16:00');

-- ----------------------------------------------------------------------------
-- SEED: REVIEWS (Customer Feedback on Completed Rentals)
-- ----------------------------------------------------------------------------
INSERT INTO `reviews` (`review_id`, `user_id`, `vehicle_id`, `booking_id`, `rating`, `comment`, `created_at`) VALUES
(1,  2,  1,  1,  5, 'Immaculate Creta with responsive turbo acceleration and clean cabin. Pickup at Indiranagar took under 5 minutes.', '2026-07-09 11:00:00'),
(2,  3,  25, 2,  5, 'Ather 450X handled city traffic effortlessly and Warp mode made flyovers fun. Charged to 100% at pickup.', '2026-07-15 10:20:00'),
(3,  4,  5,  3,  5, 'XUV700 was rock steady on the ghats. Spacious third row and effortless highway overtaking.', '2026-07-25 09:40:00'),
(4,  5,  15, 4,  5, 'Himalayan 450 suspension soaked up broken estate roads with zero fatigue.', '2026-08-07 14:00:00'),
(5,  6,  3,  5,  4, 'Super comfortable airport pickup and hybrid fuel economy was impressive across 400 km.', '2026-08-18 12:30:00'),
(6,  8,  8,  7,  5, 'Kushaq DSG shifts smoothly and feels planted at triple-digit expressway speeds.', '2026-09-08 11:15:00'),
(7,  9,  2,  8,  5, 'Seamless EV experience. Fast-charged once en route and saved significantly on fuel.', '2026-09-14 16:45:00'),
(8,  12, 12, 11, 5, 'Harrier Dark edition looked sharp for our corporate meetings and drove comfortably.', '2026-10-07 10:30:00'),
(9,  13, 16, 12, 5, 'Duke 390 quickshifter is addictive on twisty morning climbs.', '2026-10-13 09:10:00'),
(10, 14, 24, 13, 4, 'Futuristic torque delivery on the F77 Mach 2. Definitely turning heads everywhere.', '2026-10-19 18:00:00'),
(11, 17, 14, 16, 5, 'Thar Roxx made rough trail stretches feel effortless while staying refined inside.', '2026-11-12 13:20:00');

-- ----------------------------------------------------------------------------
-- SEED: MAINTENANCE (Fleet Maintenance Logs)
-- ----------------------------------------------------------------------------
INSERT INTO `maintenance` (`maintenance_id`, `vehicle_id`, `service_type`, `description`, `maintenance_date`, `completion_date`, `cost`, `status`) VALUES
(1, 1,  'Periodic 10k Service',    'Synthetic engine oil replacement, air filter cleaning, and ADAS radar calibration.', '2026-07-28', '2026-07-29', 6400.00, 'completed'),
(2, 15, 'Chain & Brake Check',     'Chain tension adjustment, rear brake pad replacement, and spoke torque inspection.',   '2026-08-25', '2026-08-25', 2800.00, 'completed'),
(3, 5,  'Tire Alignment & Balance','Four-wheel laser alignment, rotation, and nitrogen top-up.',                         '2026-09-15', '2026-09-15', 3200.00, 'completed'),
(4, 25, 'Battery Diagnostics',     'BMS firmware update, belt tension inspection, and regenerative braking calibration.', '2026-10-12', '2026-10-12', 1450.00, 'completed'),
(5, 10, '60k Major Overhaul',      'Timing belt inspection, DPF regeneration, brake fluid flush, and suspension bushes.',  '2026-12-08', NULL,         14800.00,'in_progress'),
(6, 21, 'Touring Kit & Clutch',    'Clutch plate replacement, fork oil seal renewal, and luggage rack bolt torque.',     '2026-12-09', NULL,         5900.00, 'in_progress'),
(7, 32, 'CVT Belt & Variator',     'Drive belt replacement, roller weight cleaning, and front ABS sensor check.',        '2026-12-10', NULL,         3400.00, 'in_progress'),
(8, 3,  'Scheduled Cabin Refresh', 'Hybrid battery cooling filter cleaning and interior upholstery sanitization.',         '2026-12-26', NULL,         2900.00, 'scheduled');
