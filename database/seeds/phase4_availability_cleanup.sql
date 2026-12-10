-- ============================================================================
-- Cleanup Script for Optional Phase 4 Availability Test Seed Records
-- ============================================================================

USE `velorent_db`;

DELETE FROM `bookings` WHERE `booking_id` IN (9001, 9002, 9003);
DELETE FROM `maintenance` WHERE `maintenance_id` IN (9001, 9002);
