-- ============================================================================
-- Migration 001: Persistent Login Throttling Table
-- Preserves all existing tables and data in velorent_db.
-- Run via phpMyAdmin or MySQL CLI before testing Phase 3 login throttling.
-- ============================================================================

USE `velorent_db`;

CREATE TABLE IF NOT EXISTS `login_attempts` (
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
