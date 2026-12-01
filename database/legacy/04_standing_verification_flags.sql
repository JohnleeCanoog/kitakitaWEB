-- KitaKita update 4: reasons on rejected applications, verification expiry (renew each semester),
-- one account per ID number, low-rating flags, and appeals of a suspension. Keeps existing data.

ALTER TABLE applications
  ADD COLUMN IF NOT EXISTS status_reason VARCHAR(255) NULL AFTER application_status;

ALTER TABLE student_profiles
  ADD COLUMN IF NOT EXISTS verification_expires_at DATETIME NULL AFTER verified_at;

-- Students who are already verified get 180 days from today (or from when they were verified, if later).
UPDATE student_profiles
   SET verification_expires_at = GREATEST(COALESCE(verified_at, NOW()), NOW()) + INTERVAL 180 DAY
 WHERE verification_status = 'verified' AND verification_expires_at IS NULL;

-- The ID number itself is never stored: only a keyed hash (to find duplicates) and the last 4 characters.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS id_number_hash    CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS id_number_last4   VARCHAR(4) NULL,
  ADD COLUMN IF NOT EXISTS suspended_at      DATETIME NULL,
  ADD COLUMN IF NOT EXISTS suspension_reason VARCHAR(500) NULL;
CREATE INDEX IF NOT EXISTS idx_users_id_hash ON users (id_number_hash);

UPDATE users SET suspended_at = NOW(), suspension_reason = 'Suspended by the admin.'
 WHERE account_status = 'suspended' AND suspended_at IS NULL;

CREATE TABLE IF NOT EXISTS account_flags (
  flag_id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id              INT UNSIGNED NOT NULL,
  reason               VARCHAR(500) NOT NULL,
  avg_score            DECIMAL(3,2) NULL,
  rating_count         INT UNSIGNED NOT NULL DEFAULT 0,
  status               ENUM('open','dismissed','actioned') NOT NULL DEFAULT 'open',
  action_taken         ENUM('none','warning','strike') NOT NULL DEFAULT 'none',
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by_admin_id INT UNSIGNED NULL,
  reviewed_at          DATETIME NULL,
  review_note          VARCHAR(500) NULL,
  PRIMARY KEY (flag_id),
  KEY idx_flag_status (status, created_at),
  KEY idx_flag_user (user_id, flag_id),
  CONSTRAINT fk_flag_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_flag_admin FOREIGN KEY (reviewed_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- An appeal can now be about a strike OR about a suspension (then strike_id is empty).
ALTER TABLE appeals
  ADD COLUMN IF NOT EXISTS target ENUM('strike','suspension') NOT NULL DEFAULT 'strike' AFTER user_id,
  ADD COLUMN IF NOT EXISTS suspension_at DATETIME NULL AFTER strike_id;
ALTER TABLE appeals MODIFY strike_id INT UNSIGNED NULL;

-- Reports can now end in a warning or strike too.
ALTER TABLE reports
  MODIFY moderation_action ENUM('none','job_removed','user_suspended','warning','strike') NOT NULL DEFAULT 'none';
