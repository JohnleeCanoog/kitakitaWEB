-- KitaKita core tables and views (first version; new installs use ../schema.sql).
-- =====================================================================
-- =====================================================================
-- 1. USERS  (one row per login: student, employer or admin)
-- =====================================================================
CREATE TABLE users (
  user_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name       VARCHAR(100) NOT NULL,        -- account holder's name
  email           VARCHAR(150) NOT NULL,        -- save in lowercase
  password_hash   VARCHAR(255) NOT NULL,        -- from password_hash()
  contact_number  VARCHAR(20)  NULL,
  mobile_number   CHAR(13)     NULL,            -- verified-by-SMS number, normalised: +639171234567
  mobile_verified_at DATETIME  NULL,            -- NULL = not verified yet (students/employers cannot log in)
  role            ENUM('student','employer','admin') NOT NULL,
  account_status  ENUM('active','suspended') NOT NULL DEFAULT 'active',
  failed_login_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,                -- temporary lock after repeated wrong passwords
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_mobile (mobile_number),   -- one account per mobile number (students AND employers)
  KEY idx_users_role_status (role, account_status)
) ENGINE=InnoDB;


-- =====================================================================
-- 1b. MOBILE_OTPS  (SMS one-time codes; only a hash of the code is stored)
-- =====================================================================
CREATE TABLE mobile_otps (
  otp_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         INT UNSIGNED NOT NULL,
  mobile_number   CHAR(13) NOT NULL,
  code_hash       VARCHAR(255) NOT NULL,
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at      DATETIME NOT NULL,
  consumed_at     DATETIME NULL,
  invalidated_at  DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (otp_id),
  KEY idx_otp_user_created (user_id, created_at),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 1c. AUTH_THROTTLE  (per-IP rate limits for log in, sign up and OTP)
-- =====================================================================
CREATE TABLE auth_throttle (
  hit_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bucket   VARCHAR(100) NOT NULL,
  hit_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (hit_id),
  KEY idx_throttle_bucket (bucket, hit_at)
) ENGINE=InnoDB;


-- =====================================================================
-- 2. STUDENT_PROFILES  (extra details for users with role = 'student')
-- =====================================================================
CREATE TABLE student_profiles (
  student_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  school         VARCHAR(150) NOT NULL,
  course         VARCHAR(100) NOT NULL,         -- e.g. 'BS Computer Science - 2B'
  bio            TEXT NULL,
  location_text  VARCHAR(150) NULL,
  latitude       DECIMAL(9,6) NULL,
  longitude      DECIMAL(9,6) NULL,
  PRIMARY KEY (student_id),
  UNIQUE KEY uq_student_user (user_id),         -- one profile per user
  CONSTRAINT fk_student_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT chk_student_lat CHECK (latitude  IS NULL OR latitude  BETWEEN -90  AND 90),
  CONSTRAINT chk_student_lng CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)
) ENGINE=InnoDB;


-- =====================================================================
-- 3. EMPLOYER_PROFILES  (extra details for users with role = 'employer')
-- =====================================================================
CREATE TABLE employer_profiles (
  employer_id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                   INT UNSIGNED NOT NULL,
  employer_name             VARCHAR(100) NOT NULL,   -- business / household name shown to students
  employer_type             ENUM('small_business','household','organization','other')
                            NOT NULL DEFAULT 'small_business',
  bio                       VARCHAR(500) NULL,       -- shown to job seekers
  verification_status       ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  verification_document_ref VARCHAR(255) NULL,       -- file name/path of the uploaded proof
  verified_by_admin_id      INT UNSIGNED NULL,       -- the admin who approved/rejected
  verified_at               DATETIME NULL,
  PRIMARY KEY (employer_id),
  UNIQUE KEY uq_employer_user (user_id),
  KEY idx_employer_verification (verification_status),
  CONSTRAINT fk_employer_user
    FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_employer_admin
    FOREIGN KEY (verified_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 4. CATEGORIES
-- =====================================================================
CREATE TABLE categories (
  category_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name  VARCHAR(60) NOT NULL,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_category_name (category_name)
) ENGINE=InnoDB;


-- =====================================================================
-- 5. SKILLS and STUDENT_SKILLS  (many-to-many)
-- =====================================================================
CREATE TABLE skills (
  skill_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  skill_name  VARCHAR(60) NOT NULL,
  PRIMARY KEY (skill_id),
  UNIQUE KEY uq_skill_name (skill_name)
) ENGINE=InnoDB;

CREATE TABLE student_skills (
  student_id  INT UNSIGNED NOT NULL,
  skill_id    INT UNSIGNED NOT NULL,
  PRIMARY KEY (student_id, skill_id),
  CONSTRAINT fk_ss_student
    FOREIGN KEY (student_id) REFERENCES student_profiles (student_id) ON DELETE CASCADE,
  CONSTRAINT fk_ss_skill
    FOREIGN KEY (skill_id) REFERENCES skills (skill_id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 6. AVAILABILITY  (the weekly time slots a student is free to work)
-- =====================================================================
CREATE TABLE availability (
  availability_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id       INT UNSIGNED NOT NULL,
  day_of_week      ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  start_time       TIME NOT NULL,
  end_time         TIME NOT NULL,
  PRIMARY KEY (availability_id),
  KEY idx_availability_student (student_id),
  CONSTRAINT fk_availability_student
    FOREIGN KEY (student_id) REFERENCES student_profiles (student_id) ON DELETE CASCADE,
  CONSTRAINT chk_availability_time CHECK (end_time > start_time)
) ENGINE=InnoDB;


-- =====================================================================
-- 7. JOB_POSTINGS
--    job_status: open    = students can apply
--                closed  = employer stopped taking applications (can reopen)
--                filled  = every slot taken
--                removed = taken down by an admin (employer cannot reopen)
--                deleted = hidden by the employer (soft delete)
-- =====================================================================
CREATE TABLE job_postings (
  job_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employer_id    INT UNSIGNED NOT NULL,
  category_id    INT UNSIGNED NOT NULL,
  title          VARCHAR(100) NOT NULL,
  description    TEXT NOT NULL,
  requirements   TEXT NULL,
  pay_amount     DECIMAL(10,2) NOT NULL,
  pay_basis      ENUM('hour','day','fixed') NOT NULL,        -- per hour / per day / one-time
  work_type      ENUM('on_site','remote','off_site') NOT NULL DEFAULT 'on_site',
  location_text  VARCHAR(150) NOT NULL,
  latitude       DECIMAL(9,6) NULL,
  longitude      DECIMAL(9,6) NULL,
  schedule_text  VARCHAR(150) NULL,                          -- e.g. 'Sat-Sun, 8:00 AM - 2:00 PM'
  starts_at      DATETIME NULL,
  ends_at        DATETIME NULL,
  slots          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  job_status     ENUM('open','closed','filled','removed','deleted') NOT NULL DEFAULT 'open',
  posted_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (job_id),
  KEY idx_job_status_posted (job_status, posted_at),
  KEY idx_job_category (category_id),
  KEY idx_job_employer (employer_id),
  CONSTRAINT fk_job_employer
    FOREIGN KEY (employer_id) REFERENCES employer_profiles (employer_id),
  CONSTRAINT fk_job_category
    FOREIGN KEY (category_id) REFERENCES categories (category_id),
  CONSTRAINT chk_job_pay   CHECK (pay_amount > 0),
  CONSTRAINT chk_job_slots CHECK (slots BETWEEN 1 AND 20),
  CONSTRAINT chk_job_dates CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at),
  CONSTRAINT chk_job_lat   CHECK (latitude  IS NULL OR latitude  BETWEEN -90  AND 90),
  CONSTRAINT chk_job_lng   CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)
) ENGINE=InnoDB;


-- =====================================================================
-- 8. APPLICATIONS
--    application_status: pending -> accepted -> completed
--                        pending -> rejected
--                        pending -> withdrawn (by the student)
-- =====================================================================
CREATE TABLE applications (
  application_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id              INT UNSIGNED NOT NULL,
  student_id          INT UNSIGNED NOT NULL,
  application_status  ENUM('pending','accepted','rejected','withdrawn','completed')
                      NOT NULL DEFAULT 'pending',
  applied_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_at          DATETIME NULL,        -- when the employer accepted/rejected
  completed_at        DATETIME NULL,        -- when the work was finished
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_application_job_student (job_id, student_id),   -- no duplicate applications
  KEY idx_application_student_status (student_id, application_status),
  CONSTRAINT fk_application_job
    FOREIGN KEY (job_id) REFERENCES job_postings (job_id),
  CONSTRAINT fk_application_student
    FOREIGN KEY (student_id) REFERENCES student_profiles (student_id)
) ENGINE=InnoDB;


-- =====================================================================
-- 9. RATINGS  (after the work is done, each side can rate the other)
--    Student rates employer: reviewer = student's user_id, reviewee = employer's user_id
--    Employer rates student: the other way round
-- =====================================================================
CREATE TABLE ratings (
  rating_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  INT UNSIGNED NOT NULL,
  reviewer_id     INT UNSIGNED NOT NULL,
  reviewee_id     INT UNSIGNED NOT NULL,
  score           TINYINT UNSIGNED NOT NULL,
  comment         VARCHAR(500) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (rating_id),
  UNIQUE KEY uq_rating_once (application_id, reviewer_id),     -- one rating per side
  KEY idx_rating_reviewee (reviewee_id),
  CONSTRAINT fk_rating_application
    FOREIGN KEY (application_id) REFERENCES applications (application_id),
  CONSTRAINT fk_rating_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES users (user_id),
  CONSTRAINT fk_rating_reviewee
    FOREIGN KEY (reviewee_id) REFERENCES users (user_id),
  CONSTRAINT chk_rating_score CHECK (score BETWEEN 1 AND 5),
  CONSTRAINT chk_rating_self  CHECK (reviewer_id <> reviewee_id)
) ENGINE=InnoDB;


-- =====================================================================
-- 10. REPORTS
--     Every report names the user being reported. If the report is about
--     a specific job, job_id is filled in too (and reported_user_id is
--     that job's employer). Reports about a person only leave job_id NULL.
--     moderation_action records what the admin did when closing it.
-- =====================================================================
CREATE TABLE reports (
  report_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reporter_id           INT UNSIGNED NOT NULL,
  reported_user_id      INT UNSIGNED NOT NULL,
  job_id                INT UNSIGNED NULL,
  reason                VARCHAR(100) NOT NULL,
  details               VARCHAR(500) NULL,
  report_status         ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
  moderation_action     ENUM('none','job_removed','user_suspended') NOT NULL DEFAULT 'none',
  reviewed_by_admin_id  INT UNSIGNED NULL,
  reported_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at           DATETIME NULL,
  PRIMARY KEY (report_id),
  KEY idx_report_status (report_status, reported_at),
  KEY idx_report_reported_user (reported_user_id),
  KEY idx_report_job (job_id),
  CONSTRAINT fk_report_reporter
    FOREIGN KEY (reporter_id) REFERENCES users (user_id),
  CONSTRAINT fk_report_reported
    FOREIGN KEY (reported_user_id) REFERENCES users (user_id),
  CONSTRAINT fk_report_job
    FOREIGN KEY (job_id) REFERENCES job_postings (job_id),
  CONSTRAINT fk_report_admin
    FOREIGN KEY (reviewed_by_admin_id) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT chk_report_self CHECK (reporter_id <> reported_user_id)
) ENGINE=InnoDB;


-- =====================================================================
-- STARTER DATA (needed by the forms; safe to keep in production)
-- =====================================================================
INSERT INTO categories (category_name) VALUES
  ('Food & Beverage'),
  ('Office Work'),
  ('Tutoring'),
  ('Digital & Creative'),
  ('Delivery & Errands'),
  ('Events'),
  ('Agriculture'),
  ('Retail'),
  ('Other');

INSERT INTO skills (skill_name) VALUES
  ('Excel'),
  ('Social media'),
  ('Basic design'),
  ('Canva'),
  ('Tutoring'),
  ('Math'),
  ('Filipino'),
  ('English'),
  ('Customer service'),
  ('Cashiering'),
  ('Cooking'),
  ('Data encoding');


-- =====================================================================
-- VIEWS  (ready-made queries so PHP stays short)
-- =====================================================================

-- Average rating each employer has received from students.
CREATE OR REPLACE VIEW v_employer_ratings AS
SELECT ep.employer_id,
       COUNT(r.rating_id)     AS rating_count,
       ROUND(AVG(r.score), 1) AS avg_score
FROM employer_profiles ep
LEFT JOIN ratings r ON r.reviewee_id = ep.user_id
GROUP BY ep.employer_id;

-- Everything a job card needs: category, employer, verification, rating
-- and live slot counts. Filter it in PHP, for example:
--   SELECT * FROM v_job_overview
--   WHERE job_status = 'open'
--     AND verification_status = 'verified'
--     AND employer_account_status = 'active'
--   ORDER BY posted_at DESC;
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
