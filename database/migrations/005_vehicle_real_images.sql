-- ============================================================================
-- Migration 005: Upgrade Vehicle Placeholder SVGs to Real Vehicle Photographs
-- Safe, additive, and idempotent for existing velorent_db databases.
-- ============================================================================

USE `velorent_db`;

UPDATE `vehicles`
SET `image` = REPLACE(`image`, '.svg', '.jpg')
WHERE `image` LIKE 'assets/images/vehicles/%.svg';
