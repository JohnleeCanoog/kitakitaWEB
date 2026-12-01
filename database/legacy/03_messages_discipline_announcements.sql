-- KitaKita update 3: messages, weekly availability (table already exists), warnings and strikes,
-- appeals, announcements and the admin activity log. Safe to run on a database that has data.

CREATE TABLE IF NOT EXISTS messages (
  message_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  sender_id      INT UNSIGNED NOT NULL,
  body           VARCHAR(1000) NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at        DATETIME NULL,
  PRIMARY KEY (message_id),
  KEY idx_msg_thread (application_id, message_id),
  KEY idx_msg_unread (application_id, sender_id, read_at),
  CONSTRAINT fk_msg_application FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
  announcement_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_id        INT UNSIGNED NULL,
  title           VARCHAR(150) NOT NULL,
  body            VARCHAR(1000) NOT NULL,
  audience        ENUM('all','students','employers') NOT NULL DEFAULT 'all',
  recipients      INT UNSIGNED NOT NULL DEFAULT 0,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (announcement_id),
  CONSTRAINT fk_ann_admin FOREIGN KEY (admin_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_log (
  log_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id INT UNSIGNED NULL,
  action        VARCHAR(60) NOT NULL,
  target_type   VARCHAR(30) NULL,
  target_id     INT UNSIGNED NULL,
  details       VARCHAR(500) NULL,
  ip_address    VARCHAR(45) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_log_created (created_at),
  KEY idx_log_action (action, created_at),
  CONSTRAINT fk_log_actor FOREIGN KEY (actor_user_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS strikes (
  strike_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             INT UNSIGNED NOT NULL,
  kind                ENUM('warning','strike') NOT NULL,
  reason              VARCHAR(500) NOT NULL,
  issued_by_admin_id  INT UNSIGNED NULL,
  issued_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status              ENUM('active','revoked') NOT NULL DEFAULT 'active',
  revoked_at          DATETIME NULL,
  revoked_by_admin_id INT UNSIGNED NULL,
  revoke_reason       VARCHAR(500) NULL,
  PRIMARY KEY (strike_id),
  KEY idx_strike_user (user_id, status),
  CONSTRAINT fk_strike_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_strike_issuer FOREIGN KEY (issued_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_strike_revoker FOREIGN KEY (revoked_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appeals (
  appeal_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             INT UNSIGNED NOT NULL,
  strike_id           INT UNSIGNED NOT NULL,
  message             VARCHAR(1500) NOT NULL,
  status              ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  submitted_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_by_admin_id INT UNSIGNED NULL,
  decided_at          DATETIME NULL,
  decision_reason     VARCHAR(500) NULL,
  PRIMARY KEY (appeal_id),
  KEY idx_appeal_status (status, submitted_at),
  KEY idx_appeal_user (user_id, appeal_id),
  CONSTRAINT fk_appeal_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_appeal_strike FOREIGN KEY (strike_id) REFERENCES strikes (strike_id) ON DELETE CASCADE,
  CONSTRAINT fk_appeal_admin FOREIGN KEY (decided_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;
