-- =====================================================================
-- KitaKita SAMPLE DATA  (for development and testing only)
--
-- Loaded by: php database/install.php --demo  (or import after schema.sql). Same demo data the prototype
-- (script.js) used, so the PHP version can be compared screen by screen.
-- Do NOT import this on a live site: the demo passwords are public.
--
-- Demo logins
--   admin    admin@gmail.com      admin   (type it in either log in form)
--   student  maria@kitakita.ph    student123   (also paolo@, ana@)
--   employer hub@kitakita.ph      employer123  (also lopez@, greenleaf@,
--                                               quickmove@, reyes@)
--   All demo students/employers are already mobile-verified, so they
--   skip the SMS OTP page. Accounts you create yourself do not.
--
-- Ids used below
--   users: 1 admin | 2-4 students (Maria, Paolo, Ana) | 5-9 employers
--   categories: 1 Food & Beverage, 2 Office Work, 3 Tutoring,
--               4 Digital & Creative, 5 Delivery & Errands, 6 Events,
--               7 Agriculture, 8 Retail, 9 Other
-- =====================================================================


-- ---------- users ----------
INSERT INTO users (user_id, full_name, email, password_hash, contact_number, role, account_status, created_at) VALUES
  (1, 'KitaKita Admin',        'admin@gmail.com',       '$2y$10$R2R4ZVaEEVYSYi/G4HNqBuPpDR78saT/fhJ7p4DkGReOVCELo7B6O', NULL,            'admin',    'active', NOW() - INTERVAL 90 DAY),

  (2, 'Maria Santos',          'maria@kitakita.ph',     '$2y$10$lSiOeamEduUrWgXGCdjyI.5Y42D17VAtn9F2H.gzRhSJ3qEoUfQmm', NULL,            'student',  'active', NOW() - INTERVAL 30 DAY),
  (3, 'Paolo Reyes',           'paolo@kitakita.ph',     '$2y$10$lSiOeamEduUrWgXGCdjyI.5Y42D17VAtn9F2H.gzRhSJ3qEoUfQmm', NULL,            'student',  'active', NOW() - INTERVAL 25 DAY),
  (4, 'Ana Villanueva',        'ana@kitakita.ph',       '$2y$10$lSiOeamEduUrWgXGCdjyI.5Y42D17VAtn9F2H.gzRhSJ3qEoUfQmm', NULL,            'student',  'active', NOW() - INTERVAL 12 DAY),

  (5, 'Campus Coffee Hub',     'hub@kitakita.ph',       '$2y$10$561r96y03eFtgQWuBrxBJu9aznJ/Dla0U.L7MyYuEX0Ykri.BbGHG', '0917 111 2222', 'employer', 'active', NOW() - INTERVAL 60 DAY),
  (6, 'Lopez Print & Copy',    'lopez@kitakita.ph',     '$2y$10$561r96y03eFtgQWuBrxBJu9aznJ/Dla0U.L7MyYuEX0Ykri.BbGHG', '0918 333 4444', 'employer', 'active', NOW() - INTERVAL 2 DAY),
  (7, 'GreenLeaf Farm Supply', 'greenleaf@kitakita.ph', '$2y$10$561r96y03eFtgQWuBrxBJu9aznJ/Dla0U.L7MyYuEX0Ykri.BbGHG', '0919 555 6666', 'employer', 'active', NOW() - INTERVAL 45 DAY),
  (8, 'QuickMove Errands',     'quickmove@kitakita.ph', '$2y$10$561r96y03eFtgQWuBrxBJu9aznJ/Dla0U.L7MyYuEX0Ykri.BbGHG', '0920 777 8888', 'employer', 'active', NOW() - INTERVAL 40 DAY),
  (9, 'Reyes Learning Center', 'reyes@kitakita.ph',     '$2y$10$561r96y03eFtgQWuBrxBJu9aznJ/Dla0U.L7MyYuEX0Ykri.BbGHG', '0921 999 0000', 'employer', 'active', NOW() - INTERVAL 50 DAY);

-- ---------- student profiles ----------
INSERT INTO student_profiles (student_id, user_id, school, course) VALUES
  (1, 2, 'Sample State University', 'BS Computer Science - 2B'),
  (2, 3, 'Sample State University', 'BS Education - 3A'),
  (3, 4, 'Sample College',          'BS Business Admin - 1C');

-- ---------- student skills (looked up by name) ----------
INSERT INTO student_skills (student_id, skill_id)
SELECT 1, skill_id FROM skills WHERE skill_name IN ('Excel', 'Social media', 'Basic design');
INSERT INTO student_skills (student_id, skill_id)
SELECT 2, skill_id FROM skills WHERE skill_name IN ('Tutoring', 'Math', 'Filipino');
INSERT INTO student_skills (student_id, skill_id)
SELECT 3, skill_id FROM skills WHERE skill_name IN ('Customer service', 'Cashiering');

-- ---------- employer profiles ----------
INSERT INTO employer_profiles
  (employer_id, user_id, employer_name, employer_type, bio, verification_status, verified_by_admin_id, verified_at) VALUES
  (1, 5, 'Campus Coffee Hub',     'small_business', 'Neighborhood coffee shop near campus. We hire students for weekend and event shifts.',  'verified', 1,    NOW() - INTERVAL 58 DAY),
  (2, 6, 'Lopez Print & Copy',    'small_business', 'Small printing shop that needs help during enrollment season.',                        'pending',  NULL, NULL),
  (3, 7, 'GreenLeaf Farm Supply', 'small_business', 'Supplier of farm goods and fresh produce to the local market.',                       'verified', 1,    NOW() - INTERVAL 43 DAY),
  (4, 8, 'QuickMove Errands',     'small_business', 'Errand and light delivery service around the city.',                                   'verified', 1,    NOW() - INTERVAL 38 DAY),
  (5, 9, 'Reyes Learning Center', 'organization',   'After-school tutorial center for grade school and high school students.',              'verified', 1,    NOW() - INTERVAL 48 DAY);

-- ---------- job postings ----------
INSERT INTO job_postings
  (job_id, employer_id, category_id, title, description, pay_amount, pay_basis, work_type, location_text, schedule_text, slots, job_status, posted_at) VALUES
  (1, 1, 1, 'Barista Assistant (Weekend)',
      'Help prepare drinks, keep the counter clean, and assist customers during busy weekend hours. We will train you. Neat appearance and a friendly attitude required.',
      450, 'day', 'on_site', 'Near campus', 'Sat-Sun, 8:00 AM - 2:00 PM', 2, 'open', NOW() - INTERVAL 2 DAY),
  (2, 1, 4, 'Social Media Content Helper',
      'Create 8 simple posts (photo + caption) for our weekly promos. You can work from home using your phone or laptop. Basic Canva skills are a plus.',
      1500, 'fixed', 'remote', 'Remote', 'Flexible, due within 1 week', 1, 'open', NOW() - INTERVAL 4 DAY),
  (3, 3, 2, 'Inventory Data Encoder',
      'Encode delivery receipts and stock counts into a spreadsheet. Accuracy matters more than speed. Computer and Excel basics required.',
      120, 'hour', 'on_site', 'Barangay market', 'Weekdays, 1:00 PM - 5:00 PM', 2, 'open', NOW() - INTERVAL 8 DAY),
  (4, 5, 3, 'Grade 7 Math Tutor',
      'Tutor small groups of Grade 7 students in Math. Lesson plans are provided. Ideal for education or math-related courses.',
      180, 'hour', 'on_site', 'City center', 'Mon / Wed / Fri, 4:00 PM - 6:00 PM', 2, 'open', NOW() - INTERVAL 1 DAY),
  (5, 4, 5, 'Delivery Assistant',
      'Ride along with our rider to hand over parcels and collect payments. You must be comfortable walking and communicating with customers.',
      400, 'day', 'off_site', 'City center', 'Weekends, flexible hours', 3, 'open', NOW() - INTERVAL 5 DAY),
  (6, 1, 6, 'Event Staff - School Fair',
      'Booth setup, guiding visitors, and light cleanup during our school fair booth. One-day work with free lunch.',
      500, 'day', 'on_site', 'Near campus', 'Saturday, 7:00 AM - 5:00 PM', 5, 'open', NOW() - INTERVAL 1 DAY),
  (7, 3, 7, 'Farm Product Packer',
      'Sort, weigh and pack vegetables and fruits for delivery to stores. Gloves and aprons are provided.',
      400, 'day', 'on_site', 'Barangay market', 'Mon-Fri, 8:00 AM - 12:00 PM', 2, 'open', NOW() - INTERVAL 6 DAY),
  (8, 4, 9, 'Roof Repair Helper',
      'Carry materials up to the roof and help with repairs. Bring your own shoes. No equipment provided.',
      600, 'day', 'off_site', 'Various sites', 'Weekdays', 2, 'open', NOW() - INTERVAL 3 DAY);

-- ---------- applications ----------
INSERT INTO applications (application_id, job_id, student_id, application_status, applied_at, decided_at) VALUES
  (1, 1, 1, 'pending',  NOW() - INTERVAL 3 DAY, NULL),                  -- Maria  -> Barista
  (2, 3, 1, 'accepted', NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 5 DAY),-- Maria  -> Data Encoder (hired)
  (3, 1, 2, 'pending',  NOW() - INTERVAL 2 DAY, NULL),                  -- Paolo  -> Barista
  (4, 2, 2, 'rejected', NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 3 DAY),-- Paolo  -> Social Media Helper
  (5, 1, 3, 'pending',  NOW() - INTERVAL 1 DAY, NULL),                  -- Ana    -> Barista
  (6, 4, 2, 'pending',  NOW() - INTERVAL 1 DAY, NULL);                  -- Paolo  -> Math Tutor

-- ---------- reports ----------
INSERT INTO reports (report_id, reporter_id, reported_user_id, job_id, reason, details, report_status, reported_at) VALUES
  (1, 2, 8, 8,    'Unsafe or hazardous work',          'Roof work with no safety gear.',                                  'open', NOW() - INTERVAL 1 DAY),
  (2, 3, 8, NULL, 'Asked for payment or fees upfront', 'Asked me to pay for a "uniform" before starting.',               'open', NOW() - INTERVAL 2 DAY);

-- Ratings start empty: they only exist once an application is 'completed'.

-- ---------- demo mobile numbers (already marked as SMS-verified) ----------
-- So the demo accounts log in without an SMS. New sign-ups still need the OTP.
UPDATE users SET mobile_number = '+639950000002' WHERE user_id = 2;
UPDATE users SET mobile_number = '+639950000003' WHERE user_id = 3;
UPDATE users SET mobile_number = '+639950000004' WHERE user_id = 4;
UPDATE users SET mobile_number = CONCAT('+63', SUBSTRING(REPLACE(contact_number, ' ', ''), 2)) WHERE role = 'employer';
UPDATE users SET mobile_verified_at = created_at WHERE role <> 'admin';


-- ---------- complete profiles (so the demo accounts skip the "complete your profile" step) ----------
UPDATE student_profiles SET birth_date = '2005-03-14',
  bio = 'Second-year Computer Science student. I enjoy working with spreadsheets and helping customers.',
  experience = 'Part-time encoder at a printing shop (summer 2025). Volunteer at our college IT help desk.',
  verification_status = 'verified', verified_by_admin_id = 1, verified_at = NOW() - INTERVAL 29 DAY,
  profile_completed_at = NOW() - INTERVAL 30 DAY WHERE student_id = 1;
UPDATE student_profiles SET birth_date = '2004-08-02',
  bio = 'Education major who loves teaching Math and English to kids.',
  experience = 'Peer tutor for two semesters. Sunday school teacher.',
  verification_status = 'verified', verified_by_admin_id = 1, verified_at = NOW() - INTERVAL 24 DAY,
  profile_completed_at = NOW() - INTERVAL 25 DAY WHERE student_id = 2;
UPDATE student_profiles SET birth_date = '2007-01-20',
  bio = 'First-year Business Administration student, friendly and fast learner.',
  experience = 'No work experience yet. Helped in our family sari-sari store.',
  verification_status = 'verified', verified_by_admin_id = 1, verified_at = NOW() - INTERVAL 11 DAY,
  profile_completed_at = NOW() - INTERVAL 12 DAY WHERE student_id = 3;

UPDATE employer_profiles SET contact_person = 'Jose Ramos', address_region = 'Region VII (Central Visayas)', address_province = 'Cebu',
  address_city = 'City of Cebu', address_city_code = '30600', address_barangay = 'Talamban', address_street = 'Gov. M. Cuenco Ave.',
  latitude = 10.353000, longitude = 123.913000, profile_completed_at = NOW() - INTERVAL 59 DAY WHERE employer_id = 1;
UPDATE employer_profiles SET contact_person = 'Liza Lopez', address_region = 'Region VII (Central Visayas)', address_province = 'Cebu',
  address_city = 'City of Cebu', address_city_code = '30600', address_barangay = 'Lahug', address_street = 'Salinas Drive',
  latitude = 10.329600, longitude = 123.899000, profile_completed_at = NOW() - INTERVAL 1 DAY WHERE employer_id = 2;
UPDATE employer_profiles SET contact_person = 'Mario Cruz', address_region = 'Region VII (Central Visayas)', address_province = 'Cebu',
  address_city = 'City of Cebu', address_city_code = '30600', address_barangay = 'Ermita', address_street = 'Carbon Market, M.C. Briones St.',
  latitude = 10.292500, longitude = 123.899000, profile_completed_at = NOW() - INTERVAL 44 DAY WHERE employer_id = 3;
UPDATE employer_profiles SET contact_person = 'Ben Tan', address_region = 'Region VII (Central Visayas)', address_province = 'Cebu',
  address_city = 'City of Cebu', address_city_code = '30600', address_barangay = 'Mabolo', address_street = 'Juan Luna Ave.',
  latitude = 10.317000, longitude = 123.915000, profile_completed_at = NOW() - INTERVAL 39 DAY WHERE employer_id = 4;
UPDATE employer_profiles SET contact_person = 'Carmen Reyes', address_region = 'Region VII (Central Visayas)', address_province = 'Cebu',
  address_city = 'City of Cebu', address_city_code = '30600', address_barangay = 'Guadalupe', address_street = 'V. Rama Ave.',
  latitude = 10.322000, longitude = 123.886000, profile_completed_at = NOW() - INTERVAL 49 DAY WHERE employer_id = 5;

-- ---------- job addresses + map pins (job 2 is remote, so it has none) ----------
UPDATE job_postings j JOIN employer_profiles ep ON ep.employer_id = j.employer_id
SET j.address_region = ep.address_region, j.address_province = ep.address_province, j.address_city = ep.address_city,
    j.address_city_code = ep.address_city_code, j.address_barangay = ep.address_barangay, j.address_street = ep.address_street,
    j.latitude = ep.latitude, j.longitude = ep.longitude,
    j.location_text = CONCAT(ep.address_street, ', ', ep.address_barangay, ', ', ep.address_city, ', ', ep.address_province)
WHERE j.work_type <> 'remote';

-- ---------- sample credentials (placeholder images in api/storage/uploads/sample/) ----------
INSERT INTO user_documents (user_id, doc_type, original_name, stored_name, mime_type, size_bytes) VALUES
  (2, 'cor', 'maria-cor.png', 'sample/maria-cor.png', 'image/png', 30000),
  (2, 'school_id', 'maria-school-id.png', 'sample/maria-school-id.png', 'image/png', 30000),
  (3, 'cor', 'paolo-cor.png', 'sample/paolo-cor.png', 'image/png', 30000),
  (3, 'school_id', 'paolo-school-id.png', 'sample/paolo-school-id.png', 'image/png', 30000),
  (4, 'cor', 'ana-cor.png', 'sample/ana-cor.png', 'image/png', 30000),
  (4, 'school_id', 'ana-school-id.png', 'sample/ana-school-id.png', 'image/png', 30000),
  (5, 'valid_id', 'hub-valid-id.png', 'sample/hub-valid-id.png', 'image/png', 30000),
  (5, 'business_permit', 'hub-business-permit.png', 'sample/hub-business-permit.png', 'image/png', 30000),
  (6, 'valid_id', 'lopez-valid-id.png', 'sample/lopez-valid-id.png', 'image/png', 30000),
  (6, 'business_permit', 'lopez-business-permit.png', 'sample/lopez-business-permit.png', 'image/png', 30000),
  (7, 'valid_id', 'greenleaf-valid-id.png', 'sample/greenleaf-valid-id.png', 'image/png', 30000),
  (7, 'business_permit', 'greenleaf-business-permit.png', 'sample/greenleaf-business-permit.png', 'image/png', 30000),
  (8, 'valid_id', 'quickmove-valid-id.png', 'sample/quickmove-valid-id.png', 'image/png', 30000),
  (9, 'valid_id', 'reyes-valid-id.png', 'sample/reyes-valid-id.png', 'image/png', 30000),
  (9, 'business_permit', 'reyes-business-permit.png', 'sample/reyes-business-permit.png', 'image/png', 30000);

-- ---------- a few notifications for the bell ----------
INSERT INTO notifications (user_id, title, body, link_view, created_at) VALUES
  (2, 'You were hired!', 'GreenLeaf Farm Supply accepted you for "Inventory Data Encoder".', 'student-applications', NOW() - INTERVAL 5 DAY),
  (5, 'New applicant', 'Ana Villanueva applied for "Barista Assistant (Weekend)".', 'employer-applicants', NOW() - INTERVAL 1 DAY);
