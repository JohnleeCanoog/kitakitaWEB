-- =====================================================================
-- KitaKita database: every table, view and lookup list.
--
-- Works on MariaDB 10.4+ (XAMPP) and MySQL 8+ (most hosting).
-- Easiest: run  php database/install.php  (it also creates the admin).
-- phpMyAdmin: open your database > Import > choose this file.
--
-- Later changes to the database go in database/updates/ as new files.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- application tables ----------
CREATE TABLE `account_flags` (
  `flag_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `reason` varchar(500) NOT NULL,
  `avg_score` decimal(3,2) DEFAULT NULL,
  `rating_count` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('open','dismissed','actioned') NOT NULL DEFAULT 'open',
  `action_taken` enum('none','warning','strike') NOT NULL DEFAULT 'none',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_by_admin_id` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_note` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`flag_id`),
  KEY `idx_flag_status` (`status`,`created_at`),
  KEY `idx_flag_user` (`user_id`,`flag_id`),
  KEY `fk_flag_admin` (`reviewed_by_admin_id`),
  CONSTRAINT `fk_flag_admin` FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_flag_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `activity_log` (
  `log_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `actor_user_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(60) NOT NULL,
  `target_type` varchar(30) DEFAULT NULL,
  `target_id` int(10) unsigned DEFAULT NULL,
  `details` varchar(500) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`log_id`),
  KEY `idx_log_created` (`created_at`),
  KEY `idx_log_action` (`action`,`created_at`),
  KEY `fk_log_actor` (`actor_user_id`),
  CONSTRAINT `fk_log_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `announcements` (
  `announcement_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `body` varchar(1000) NOT NULL,
  `audience` enum('all','students','employers') NOT NULL DEFAULT 'all',
  `recipients` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`announcement_id`),
  KEY `fk_ann_admin` (`admin_id`),
  CONSTRAINT `fk_ann_admin` FOREIGN KEY (`admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `appeals` (
  `appeal_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `target` enum('strike','suspension') NOT NULL DEFAULT 'strike',
  `strike_id` int(10) unsigned DEFAULT NULL,
  `suspension_at` datetime DEFAULT NULL,
  `message` varchar(1500) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `submitted_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_by_admin_id` int(10) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `decision_reason` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`appeal_id`),
  KEY `idx_appeal_status` (`status`,`submitted_at`),
  KEY `idx_appeal_user` (`user_id`,`appeal_id`),
  KEY `fk_appeal_strike` (`strike_id`),
  KEY `fk_appeal_admin` (`decided_by_admin_id`),
  CONSTRAINT `fk_appeal_admin` FOREIGN KEY (`decided_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appeal_strike` FOREIGN KEY (`strike_id`) REFERENCES `strikes` (`strike_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appeal_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `applications` (
  `application_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `application_status` enum('pending','accepted','rejected','withdrawn','completed') NOT NULL DEFAULT 'pending',
  `status_reason` varchar(255) DEFAULT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  `decided_at` datetime DEFAULT NULL,
  `checked_in_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`application_id`),
  UNIQUE KEY `uq_application_job_student` (`job_id`,`student_id`),
  KEY `idx_application_student_status` (`student_id`,`application_status`),
  CONSTRAINT `fk_application_job` FOREIGN KEY (`job_id`) REFERENCES `job_postings` (`job_id`),
  CONSTRAINT `fk_application_student` FOREIGN KEY (`student_id`) REFERENCES `student_profiles` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `auth_throttle` (
  `hit_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bucket` varchar(100) NOT NULL,
  `hit_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`hit_id`),
  KEY `idx_throttle_bucket` (`bucket`,`hit_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `availability` (
  `availability_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  PRIMARY KEY (`availability_id`),
  KEY `idx_availability_student` (`student_id`),
  CONSTRAINT `fk_availability_student` FOREIGN KEY (`student_id`) REFERENCES `student_profiles` (`student_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_availability_time` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
  `category_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category_name` varchar(60) NOT NULL,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_category_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employer_profiles` (
  `employer_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `employer_name` varchar(100) NOT NULL,
  `employer_type` enum('small_business','household','organization','other') NOT NULL DEFAULT 'small_business',
  `contact_person` varchar(100) DEFAULT NULL,
  `bio` varchar(500) DEFAULT NULL,
  `verification_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `verification_document_ref` varchar(255) DEFAULT NULL,
  `verified_by_admin_id` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `address_region` varchar(100) DEFAULT NULL,
  `address_province` varchar(100) DEFAULT NULL,
  `address_city` varchar(100) DEFAULT NULL,
  `address_city_code` char(10) DEFAULT NULL,
  `address_barangay` varchar(100) DEFAULT NULL,
  `address_street` varchar(150) DEFAULT NULL,
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `verification_note` varchar(255) DEFAULT NULL,
  `profile_completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`employer_id`),
  UNIQUE KEY `uq_employer_user` (`user_id`),
  KEY `idx_employer_verification` (`verification_status`),
  KEY `fk_employer_admin` (`verified_by_admin_id`),
  CONSTRAINT `fk_employer_admin` FOREIGN KEY (`verified_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_employer_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `job_postings` (
  `job_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `employer_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `requirements` text DEFAULT NULL,
  `pay_amount` decimal(10,2) NOT NULL,
  `pay_basis` enum('hour','day','fixed') NOT NULL,
  `work_type` enum('on_site','remote','off_site') NOT NULL DEFAULT 'on_site',
  `location_text` varchar(255) NOT NULL,
  `address_region` varchar(100) DEFAULT NULL,
  `address_province` varchar(100) DEFAULT NULL,
  `address_city` varchar(100) DEFAULT NULL,
  `address_city_code` char(10) DEFAULT NULL,
  `address_barangay` varchar(100) DEFAULT NULL,
  `address_street` varchar(150) DEFAULT NULL,
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `schedule_text` varchar(150) DEFAULT NULL,
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `slots` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `job_status` enum('open','closed','filled','removed','deleted') NOT NULL DEFAULT 'open',
  `posted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`job_id`),
  KEY `idx_job_status_posted` (`job_status`,`posted_at`),
  KEY `idx_job_category` (`category_id`),
  KEY `idx_job_employer` (`employer_id`),
  KEY `idx_job_province` (`address_province`),
  CONSTRAINT `fk_job_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`),
  CONSTRAINT `fk_job_employer` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles` (`employer_id`),
  CONSTRAINT `chk_job_pay` CHECK (`pay_amount` > 0),
  CONSTRAINT `chk_job_slots` CHECK (`slots` between 1 and 20),
  CONSTRAINT `chk_job_dates` CHECK (`starts_at` is null or `ends_at` is null or `ends_at` >= `starts_at`),
  CONSTRAINT `chk_job_lat` CHECK (`latitude` is null or `latitude` between -90 and 90),
  CONSTRAINT `chk_job_lng` CHECK (`longitude` is null or `longitude` between -180 and 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
  `message_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `sender_id` int(10) unsigned NOT NULL,
  `body` varchar(1000) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`message_id`),
  KEY `idx_msg_thread` (`application_id`,`message_id`),
  KEY `idx_msg_unread` (`application_id`,`sender_id`,`read_at`),
  KEY `fk_msg_sender` (`sender_id`),
  CONSTRAINT `fk_msg_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`application_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mobile_otps` (
  `otp_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `mobile_number` char(13) NOT NULL,
  `purpose` enum('verify','reset','change') NOT NULL DEFAULT 'verify',
  `code_hash` varchar(255) NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `invalidated_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`otp_id`),
  KEY `idx_otp_user_created` (`user_id`,`created_at`),
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `notifications` (
  `notification_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `title` varchar(150) NOT NULL,
  `body` varchar(255) DEFAULT NULL,
  `link_view` varchar(50) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`),
  KEY `idx_notification_user` (`user_id`,`read_at`,`created_at`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ratings` (
  `rating_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `application_id` int(10) unsigned NOT NULL,
  `reviewer_id` int(10) unsigned NOT NULL,
  `reviewee_id` int(10) unsigned NOT NULL,
  `score` tinyint(3) unsigned NOT NULL,
  `comment` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rating_id`),
  UNIQUE KEY `uq_rating_once` (`application_id`,`reviewer_id`),
  KEY `idx_rating_reviewee` (`reviewee_id`),
  KEY `fk_rating_reviewer` (`reviewer_id`),
  CONSTRAINT `fk_rating_application` FOREIGN KEY (`application_id`) REFERENCES `applications` (`application_id`),
  CONSTRAINT `fk_rating_reviewee` FOREIGN KEY (`reviewee_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_rating_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_rating_score` CHECK (`score` between 1 and 5),
  CONSTRAINT `chk_rating_self` CHECK (`reviewer_id` <> `reviewee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reports` (
  `report_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reporter_id` int(10) unsigned NOT NULL,
  `reported_user_id` int(10) unsigned NOT NULL,
  `job_id` int(10) unsigned DEFAULT NULL,
  `reason` varchar(100) NOT NULL,
  `details` varchar(500) DEFAULT NULL,
  `report_status` enum('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  `moderation_action` enum('none','job_removed','user_suspended','warning','strike') NOT NULL DEFAULT 'none',
  `reviewed_by_admin_id` int(10) unsigned DEFAULT NULL,
  `reported_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`report_id`),
  KEY `idx_report_status` (`report_status`,`reported_at`),
  KEY `idx_report_reported_user` (`reported_user_id`),
  KEY `idx_report_job` (`job_id`),
  KEY `fk_report_reporter` (`reporter_id`),
  KEY `fk_report_admin` (`reviewed_by_admin_id`),
  CONSTRAINT `fk_report_admin` FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_report_job` FOREIGN KEY (`job_id`) REFERENCES `job_postings` (`job_id`),
  CONSTRAINT `fk_report_reported` FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_report_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `chk_report_self` CHECK (`reporter_id` <> `reported_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `skills` (
  `skill_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `skill_name` varchar(60) NOT NULL,
  PRIMARY KEY (`skill_id`),
  UNIQUE KEY `uq_skill_name` (`skill_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `strikes` (
  `strike_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `kind` enum('warning','strike') NOT NULL,
  `reason` varchar(500) NOT NULL,
  `issued_by_admin_id` int(10) unsigned DEFAULT NULL,
  `issued_at` datetime NOT NULL DEFAULT current_timestamp(),
  `status` enum('active','revoked') NOT NULL DEFAULT 'active',
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by_admin_id` int(10) unsigned DEFAULT NULL,
  `revoke_reason` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`strike_id`),
  KEY `idx_strike_user` (`user_id`,`status`),
  KEY `fk_strike_issuer` (`issued_by_admin_id`),
  KEY `fk_strike_revoker` (`revoked_by_admin_id`),
  CONSTRAINT `fk_strike_issuer` FOREIGN KEY (`issued_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_strike_revoker` FOREIGN KEY (`revoked_by_admin_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_strike_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_profiles` (
  `student_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `school` varchar(150) NOT NULL,
  `course` varchar(100) NOT NULL,
  `birth_date` date DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `experience` text DEFAULT NULL,
  `location_text` varchar(150) DEFAULT NULL,
  `latitude` decimal(9,6) DEFAULT NULL,
  `longitude` decimal(9,6) DEFAULT NULL,
  `verification_status` enum('unsubmitted','pending','verified','rejected') NOT NULL DEFAULT 'unsubmitted',
  `verification_note` varchar(255) DEFAULT NULL,
  `verified_by_admin_id` int(10) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `verification_expires_at` datetime DEFAULT NULL,
  `profile_completed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `uq_student_user` (`user_id`),
  CONSTRAINT `fk_student_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_student_lat` CHECK (`latitude` is null or `latitude` between -90 and 90),
  CONSTRAINT `chk_student_lng` CHECK (`longitude` is null or `longitude` between -180 and 180)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `student_skills` (
  `student_id` int(10) unsigned NOT NULL,
  `skill_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`student_id`,`skill_id`),
  KEY `fk_ss_skill` (`skill_id`),
  CONSTRAINT `fk_ss_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`skill_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ss_student` FOREIGN KEY (`student_id`) REFERENCES `student_profiles` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `user_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `mobile_number` char(13) DEFAULT NULL,
  `mobile_verified_at` datetime DEFAULT NULL,
  `role` enum('student','employer','admin') NOT NULL,
  `account_status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `failed_login_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `id_number_hash` char(64) DEFAULT NULL,
  `id_number_last4` varchar(4) DEFAULT NULL,
  `suspended_at` datetime DEFAULT NULL,
  `suspension_reason` varchar(500) DEFAULT NULL,
  `avatar_name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_mobile` (`mobile_number`),
  KEY `idx_users_role_status` (`role`,`account_status`),
  KEY `idx_users_id_hash` (`id_number_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_documents` (
  `document_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `doc_type` enum('cor','school_id','valid_id','business_permit') NOT NULL,
  `original_name` varchar(150) NOT NULL,
  `stored_name` varchar(100) NOT NULL,
  `mime_type` varchar(50) NOT NULL,
  `size_bytes` int(10) unsigned NOT NULL,
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`document_id`),
  UNIQUE KEY `uq_document_type` (`user_id`,`doc_type`),
  CONSTRAINT `fk_document_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- log in sessions, cache, applied updates ----------
CREATE TABLE IF NOT EXISTS `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `file` varchar(190) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`file`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- views ----------
CREATE OR REPLACE VIEW v_employer_ratings AS
SELECT ep.employer_id,
       COUNT(r.rating_id)     AS rating_count,
       ROUND(AVG(r.score), 1) AS avg_score
FROM employer_profiles ep
LEFT JOIN ratings r ON r.reviewee_id = ep.user_id
GROUP BY ep.employer_id;

CREATE OR REPLACE VIEW v_job_overview AS
SELECT j.*,
       c.category_name,
       ep.employer_name,
       ep.verification_status,
       u.account_status                       AS employer_account_status,
       COALESCE(a.taken, 0)                   AS slots_filled,
       CAST(j.slots AS SIGNED) - COALESCE(a.taken, 0) AS slots_left,
       er.avg_score,
       COALESCE(er.rating_count, 0)           AS rating_count
FROM job_postings j
JOIN categories        c  ON c.category_id = j.category_id
JOIN employer_profiles ep ON ep.employer_id = j.employer_id
JOIN users             u  ON u.user_id = ep.user_id
LEFT JOIN (
    SELECT job_id, COUNT(*) AS taken
    FROM applications
    WHERE application_status IN ('accepted','completed')
    GROUP BY job_id
) a ON a.job_id = j.job_id
LEFT JOIN v_employer_ratings er ON er.employer_id = j.employer_id;

-- ---------- lookup lists ----------
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (1,'Food & Beverage');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (2,'Office Work');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (3,'Tutoring');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (4,'Digital & Creative');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (5,'Delivery & Errands');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (6,'Events');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (7,'Agriculture');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (8,'Retail');
INSERT INTO `categories` (`category_id`, `category_name`) VALUES (9,'Other');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (1,'Excel');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (2,'Social media');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (3,'Basic design');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (4,'Canva');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (5,'Tutoring');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (6,'Math');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (7,'Filipino');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (8,'English');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (9,'Customer service');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (10,'Cashiering');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (11,'Cooking');
INSERT INTO `skills` (`skill_id`, `skill_name`) VALUES (12,'Data encoding');

SET FOREIGN_KEY_CHECKS = 1;
