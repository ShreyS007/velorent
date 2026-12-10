-- ============================================================================
-- Optional Phase 4 Availability Edge-Case Test Seed Records
-- Uses isolated IDs (booking_id 9001-9004, maintenance_id 9001-9002)
-- Run ONLY in a test/demo environment; remove with phase4_availability_cleanup.sql
-- ============================================================================

USE `velorent_db`;

-- Vehicle 4 (Honda City e:HEV ZX) test bookings relative to Dec 2026:
-- 9001: Confirmed booking Dec 15-18 (blocks Dec 16-17; allows Dec 12-15 & Dec 18-20 same-day turnover)
-- 9002: Pending booking Dec 20-23 (must NOT block availability)
-- 9003: Cancelled booking Dec 24-26 (must NOT block availability)
INSERT INTO `bookings`
(`booking_id`, `booking_reference`, `user_id`, `vehicle_id`, `pickup_location_id`, `return_location_id`, `pickup_date`, `return_date`, `total_days`, `daily_rate`, `total_amount`, `booking_status`, `notes`)
VALUES
(9001, 'VR-TEST-9001', 2, 4, 2, 2, '2026-12-15', '2026-12-18', 3, 3400.00, 10200.00, 'confirmed', 'Phase 4 test confirmed overlap'),
(9002, 'VR-TEST-9002', 3, 4, 2, 2, '2026-12-20', '2026-12-23', 3, 3400.00, 10200.00, 'pending',   'Phase 4 test pending non-blocking'),
(9003, 'VR-TEST-9003', 4, 4, 2, 2, '2026-12-24', '2026-12-26', 2, 3400.00, 6800.00,  'cancelled', 'Phase 4 test cancelled non-blocking');

-- Vehicle 6 (Volkswagen Virtus GT Plus) scheduled maintenance with explicit completion_date:
-- 9001: Scheduled Dec 27-28 (blocks Dec 27-29; does NOT block Dec 20-23 or Dec 29-31)
-- 9002: Completed maintenance Dec 01-02 (must NOT block)
INSERT INTO `maintenance`
(`maintenance_id`, `vehicle_id`, `service_type`, `description`, `maintenance_date`, `completion_date`, `cost`, `status`)
VALUES
(9001, 6, 'Test Scheduled Service', 'Phase 4 test bounded maintenance window', '2026-12-27', '2026-12-28', 2500.00, 'scheduled'),
(9002, 6, 'Test Completed Service', 'Phase 4 test completed maintenance',       '2026-12-01', '2026-12-02', 1800.00, 'completed');
