-- ============================================================================
-- Migration 003: Phase 5 Booking Idempotency, Invoice Numbers & Payment Statuses
-- Safe, additive, and idempotent for MySQL 5.7+ / MariaDB 10.4+.
-- Preserves all existing bookings and payments records.
-- ============================================================================

USE `velorent_db`;

-- 1. Extend payments.payment_status ENUM safely while preserving all existing values
ALTER TABLE `payments`
  MODIFY COLUMN `payment_status`
  ENUM('pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded')
  NOT NULL DEFAULT 'pending';

-- 2. Add submission_token & invoice_number to bookings if they do not yet exist
DROP PROCEDURE IF EXISTS `vr_migrate_phase5`;
DELIMITER $$
CREATE PROCEDURE `vr_migrate_phase5`()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'bookings'
          AND COLUMN_NAME = 'submission_token'
    ) THEN
        ALTER TABLE `bookings`
          ADD COLUMN `submission_token` VARCHAR(64) DEFAULT NULL AFTER `booking_reference`,
          ADD UNIQUE KEY `uq_bookings_submission_token` (`submission_token`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'bookings'
          AND COLUMN_NAME = 'invoice_number'
    ) THEN
        ALTER TABLE `bookings`
          ADD COLUMN `invoice_number` VARCHAR(32) DEFAULT NULL AFTER `booking_reference`,
          ADD UNIQUE KEY `uq_bookings_invoice_number` (`invoice_number`);
    END IF;
END$$
DELIMITER ;

CALL `vr_migrate_phase5`();
DROP PROCEDURE IF EXISTS `vr_migrate_phase5`;
