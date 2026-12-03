-- Migration: 2026_12_03_member_photo_assets.sql
-- Purpose: Stores immutable original photo asset URLs and AI expression consent state for Phase 3.
-- Rollback: migrations/rollbacks/2026_12_03_member_photo_assets_rollback.sql

CREATE TABLE IF NOT EXISTS `member_photo_assets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `family_code` VARCHAR(64) NOT NULL,
  `member_id` VARCHAR(64) NOT NULL,
  `original_asset_url` VARCHAR(255) NOT NULL,
  `display_asset_url` VARCHAR(255) NOT NULL DEFAULT '',
  `ai_consent_status` ENUM('none','pending','granted','revoked') NOT NULL DEFAULT 'none',
  `consent_granted_by` VARCHAR(64) NOT NULL DEFAULT '',
  `consent_granted_at` TIMESTAMP NULL DEFAULT NULL,
  `expression_preset` ENUM('original','neutral','smile') NOT NULL DEFAULT 'original',
  `landmarks_json` JSON NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_family_member` (`family_code`, `member_id`),
  KEY `idx_family_consent` (`family_code`, `ai_consent_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
