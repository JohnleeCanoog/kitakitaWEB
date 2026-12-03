-- Add check-in tracking to applications
ALTER TABLE `applications` ADD COLUMN `checked_in_at` datetime DEFAULT NULL AFTER `decided_at`;
