-- ============================================================================
-- Migration 002: Phase 4 Discovery & Maintenance Availability Indexes
-- Preserves all existing tables and data in velorent_db.
-- Run via phpMyAdmin or MySQL CLI before testing Phase 4.
-- ============================================================================

USE `velorent_db`;

ALTER TABLE `vehicles`
  ADD INDEX `idx_vehicles_fuel_trans` (`fuel_type`, `transmission`);

ALTER TABLE `maintenance`
  ADD INDEX `idx_maintenance_vehicle_dates` (`vehicle_id`, `status`, `maintenance_date`, `completion_date`);
