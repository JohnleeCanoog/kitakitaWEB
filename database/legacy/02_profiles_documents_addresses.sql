-- Profiles, documents, addresses, notifications (run by the Laravel migration).
-- =====================================================================
-- PROFILES, DOCUMENTS, ADDRESSES, NOTIFICATIONS, PASSWORD RESET
-- (same as migrations/2026_11_profiles_address.sql)
-- =====================================================================
-- ---------- job seekers: background, experience, age, admin verification ----------
ALTER TABLE student_profiles
  ADD COLUMN IF NOT EXISTS birth_date           DATE NULL AFTER course,           -- age is computed from this
  ADD COLUMN IF NOT EXISTS experience           TEXT NULL AFTER bio,              -- bio = short background
  ADD COLUMN IF NOT EXISTS verification_status  ENUM('unsubmitted','pending','verified','rejected') NOT NULL DEFAULT 'unsubmitted',
  ADD COLUMN IF NOT EXISTS verification_note    VARCHAR(255) NULL,                -- admin's reason when rejected
  ADD COLUMN IF NOT EXISTS verified_by_admin_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS verified_at          DATETIME NULL,
  ADD COLUMN IF NOT EXISTS profile_completed_at DATETIME NULL;

-- ---------- employers: contact person + business address with map pin ----------
ALTER TABLE employer_profiles
  ADD COLUMN IF NOT EXISTS contact_person       VARCHAR(100) NULL AFTER employer_type,
  ADD COLUMN IF NOT EXISTS address_region       VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS address_province     VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS address_city         VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS address_city_code    CHAR(10) NULL,
  ADD COLUMN IF NOT EXISTS address_barangay     VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS address_street       VARCHAR(150) NULL,                -- purok / street / building
  ADD COLUMN IF NOT EXISTS latitude             DECIMAL(9,6) NULL,
  ADD COLUMN IF NOT EXISTS longitude            DECIMAL(9,6) NULL,
  ADD COLUMN IF NOT EXISTS verification_note    VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS profile_completed_at DATETIME NULL;

-- ---------- job posts: structured address (country is always Philippines) ----------
ALTER TABLE job_postings
  MODIFY COLUMN location_text VARCHAR(255) NOT NULL,
  ADD COLUMN IF NOT EXISTS address_region    VARCHAR(100) NULL AFTER location_text,
  ADD COLUMN IF NOT EXISTS address_province  VARCHAR(100) NULL AFTER address_region,
  ADD COLUMN IF NOT EXISTS address_city      VARCHAR(100) NULL AFTER address_province,
  ADD COLUMN IF NOT EXISTS address_city_code CHAR(10) NULL AFTER address_city,
  ADD COLUMN IF NOT EXISTS address_barangay  VARCHAR(100) NULL AFTER address_city_code,
  ADD COLUMN IF NOT EXISTS address_street    VARCHAR(150) NULL AFTER address_barangay;
CREATE INDEX IF NOT EXISTS idx_job_province ON job_postings (address_province);

-- The job view lists j.* columns, so it must be re-created to include the new ones.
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

-- ---------- uploaded credentials (COR, school ID, valid ID, business permit) ----------
CREATE TABLE IF NOT EXISTS user_documents (
  document_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  doc_type       ENUM('cor','school_id','valid_id','business_permit') NOT NULL,
  original_name  VARCHAR(150) NOT NULL,
  stored_name    VARCHAR(100) NOT NULL,              -- random file name inside api/storage/uploads/
  mime_type      VARCHAR(50)  NOT NULL,
  size_bytes     INT UNSIGNED NOT NULL,
  uploaded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (document_id),
  UNIQUE KEY uq_document_type (user_id, doc_type),   -- uploading again replaces the old file
  CONSTRAINT fk_document_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- in-app notifications (the bell) ----------
CREATE TABLE IF NOT EXISTS notifications (
  notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  title           VARCHAR(150) NOT NULL,
  body            VARCHAR(255) NULL,
  link_view       VARCHAR(50)  NULL,                 -- which screen opens when it is clicked
  read_at         DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notification_user (user_id, read_at, created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- SMS codes are now also used for "forgot password" ----------
ALTER TABLE mobile_otps
  ADD COLUMN IF NOT EXISTS purpose ENUM('verify','reset') NOT NULL DEFAULT 'verify' AFTER mobile_number;
