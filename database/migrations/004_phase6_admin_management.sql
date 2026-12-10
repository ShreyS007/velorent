-- ============================================================================
-- Migration 004: Phase 6 Admin Management Support
-- Safe, additive, and idempotent for MySQL 5.7+ / MariaDB 10.4+.
-- Preserves all existing tables and seed records.
-- ============================================================================

USE `velorent_db`;

DROP PROCEDURE IF EXISTS `vr_migrate_phase6`;
DELIMITER $$
CREATE PROCEDURE `vr_migrate_phase6`()
BEGIN
    -- 1. Support activating/deactivating categories
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'categories'
          AND COLUMN_NAME = 'is_active'
    ) THEN
        ALTER TABLE `categories`
          ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `description`,
          ADD KEY `idx_categories_active` (`is_active`);
    END IF;

    -- 2. Log which admin recorded cash payment receipt and when
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'payments'
          AND COLUMN_NAME = 'recorded_by_admin_id'
    ) THEN
        ALTER TABLE `payments`
          ADD COLUMN `recorded_by_admin_id` INT UNSIGNED DEFAULT NULL AFTER `paid_at`,
          ADD COLUMN `recorded_at` DATETIME DEFAULT NULL AFTER `recorded_by_admin_id`,
          ADD KEY `idx_payments_recorded_admin` (`recorded_by_admin_id`),
          ADD CONSTRAINT `fk_payments_recorded_admin`
            FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `users` (`user_id`)
            ON UPDATE CASCADE ON DELETE SET NULL;
    END IF;
END$$
DELIMITER ;

CALL `vr_migrate_phase6`();
DROP PROCEDURE IF EXISTS `vr_migrate_phase6`;
