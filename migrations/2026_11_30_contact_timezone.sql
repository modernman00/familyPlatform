-- ==============================================================================
-- Add optional IANA timezone and Sunday digest weekly deduplication marker
-- to `contact` so Sunday trivia and digest dispatches target each user's
-- local afternoon window without duplicate sends.
-- ==============================================================================
SET @s_tz = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `contact` ADD COLUMN `timezone` VARCHAR(64) NULL DEFAULT NULL AFTER `country`, ALGORITHM=INSTANT',
  'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contact' AND COLUMN_NAME = 'timezone');
PREPARE stmt_tz FROM @s_tz; EXECUTE stmt_tz; DEALLOCATE PREPARE stmt_tz;

SET @s_digest = (SELECT IF(COUNT(*) = 0,
  'ALTER TABLE `contact` ADD COLUMN `last_sunday_digest_week` VARCHAR(12) NULL DEFAULT NULL AFTER `timezone`, ALGORITHM=INSTANT',
  'DO 0')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contact' AND COLUMN_NAME = 'last_sunday_digest_week');
PREPARE stmt_digest FROM @s_digest; EXECUTE stmt_digest; DEALLOCATE PREPARE stmt_digest;
