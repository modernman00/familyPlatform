-- Living Motion Photo-to-Video Jobs & Heirloom Video Storage Migration (Additive)
CREATE TABLE IF NOT EXISTS `family_living_motion_jobs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(64) NOT NULL,
    `fam_code` VARCHAR(64) NOT NULL,
    `cache_key` VARCHAR(64) NOT NULL,
    `provider` VARCHAR(64) NOT NULL,
    `motion_preset` VARCHAR(40) NOT NULL,
    `status` VARCHAR(24) NOT NULL DEFAULT 'processing',
    `external_job_id` VARCHAR(191) NULL,
    `video_url` TEXT NULL,
    `poster_url` TEXT NULL,
    `audio_url` TEXT NULL,
    `keyframes_json` LONGTEXT NULL,
    `meta_json` LONGTEXT NULL,
    `error_message` TEXT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_job_id` (`job_id`),
    INDEX `idx_fam_user` (`fam_code`, `user_id`),
    INDEX `idx_fam_cache` (`fam_code`, `cache_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Note: family_living_heirlooms.video_url (TEXT NULL) and family_living_heirlooms.motion_preset (VARCHAR(40) NULL)
-- are added idempotently via INFORMATION_SCHEMA.COLUMNS in LivingMotionVideoService::ensureSchema().
