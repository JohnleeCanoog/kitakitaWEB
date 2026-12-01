<?php
/**
 * Profiles, plus the small public lookup lists the forms need.
 */

/** GET /health: is the API up and can it reach the database? (no login needed) */

/** GET /categories */

/** GET /skills */

/** The profile response: the user (plus skills for students). */
function profile_payload(array $user): array
{
    $out = ['user' => fmt_user($user)];
    if ($user['role'] === 'student') {
        $out['skills'] = skills_for_students([(int) $user['student_id']])[(int) $user['student_id']] ?? [];
    }
    return $out;
}

/** GET /me/profile */

/** Birth date "YYYY-MM-DD" for someone aged 15 to 100 (15 = minimum working age in the Labor Code). */
function birth_date_value(InputValidator $v, array $in): ?string
{
    $raw = is_string($in['birth_date'] ?? null) ? trim($in['birth_date']) : '';
    if ($raw === '') {
        $v->errors['birth_date'] ??= 'Please enter your birth date.';
        return null;
    }
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $v->errors['birth_date'] ??= 'Please use a valid date.';
        return null;
    }
    $age = age_of($raw);
    if ($age === null || $age < 15 || $age > 100 || $raw > date('Y-m-d')) {
        $v->errors['birth_date'] ??= 'You must be at least 15 years old to work.';
        return null;
    }
    return $raw;
}

/**
 * Called after a profile or document change. When everything required is filled in, the
 * profile is marked complete and the account goes to the admin's verification queue.
 * Changing a credential document of a verified/rejected account sends it back for review.
 */
function profile_after_change(int $userId, bool $documentChanged = false): void
{
    $u = load_user($userId);
    if ($u === null || !in_array($u['role'], ['student', 'employer'], true) || profile_missing($u)) {
        return;
    }
    $who = $u['role'] === 'employer' ? $u['employer_name'] : $u['full_name'];
    if ($u['role'] === 'student') {
        $status = $u['student_verification'];
        $firstTime = $u['student_completed'] === null;
        if ($firstTime) {
            q('UPDATE student_profiles SET profile_completed_at = NOW() WHERE student_id = ?', [$u['student_id']]);
        }
        $submit = $status === 'unsubmitted' || ($documentChanged && in_array($status, ['verified', 'rejected', 'expired'], true));
        if ($submit) {
            q("UPDATE student_profiles SET verification_status = 'pending', verification_note = NULL WHERE student_id = ?", [$u['student_id']]);
            notify_admins('Job seeker waiting for verification', "$who submitted their COR and school ID.", 'admin-verifications');
        }
        return;
    }
    $status = $u['verification_status'];
    $firstTime = $u['employer_completed'] === null;
    if ($firstTime) {
        q('UPDATE employer_profiles SET profile_completed_at = NOW() WHERE employer_id = ?', [$u['employer_id']]);
    }
    $resubmit = $documentChanged && in_array($status, ['verified', 'rejected'], true);
    if ($resubmit) {
        q("UPDATE employer_profiles SET verification_status = 'pending', verification_note = NULL WHERE employer_id = ?", [$u['employer_id']]);
    }
    if (($firstTime && $status === 'pending') || $resubmit) {
        notify_admins('Employer waiting for verification', "$who submitted their business details and ID.", 'admin-verifications');
    }
}

/**
 * PUT /me/profile   Only the fields you send are changed.
 * Student:  { full_name, school, course, birth_date, bio (short background), experience, skills, contact_number? }
 *           skills = ["Excel","Canva"] or "Excel, Canva". New skill names are added to the skills list.
 * Employer: { bio, contact_person, employer_type?, contact_number?,
 *             region, province, city, city_code, barangay, street, latitude?, longitude? }   (business address)
 */

/** POST /me/documents   multipart/form-data: doc_type (cor | school_id | valid_id | business_permit) + file */

/**
 * Everything an employer (or admin) may see about a job seeker: details, age, background,
 * experience, skills, verification, ratings and the uploaded COR / school ID.
 * The mobile number and e-mail are shown only once the employer accepted them (or to admins).
 */
function student_profile_data(int $studentId, array $viewer): array
{
    $s = row(
        'SELECT sp.*, ' . STUDENT_STATUS_SQL . ' AS status_now, u.user_id, u.full_name, u.email, u.contact_number, u.mobile_number, u.account_status, u.created_at, u.id_number_last4, u.avatar_name,
                (SELECT COUNT(*) FROM users d WHERE d.id_number_hash = u.id_number_hash AND d.user_id <> u.user_id) AS id_duplicates
         FROM student_profiles sp JOIN users u ON u.user_id = sp.user_id WHERE sp.student_id = ?',
        [$studentId]
    );
    if ($s === null || !can_view_documents($viewer, (int) $s['user_id'])) {
        fail(404, 'Job seeker not found.');
    }
    $isAdmin = $viewer['role'] === 'admin';
    $hired = $isAdmin || (int) $viewer['user_id'] === (int) $s['user_id'] || ($viewer['role'] === 'employer' && val(
        "SELECT 1 FROM applications a JOIN job_postings j ON j.job_id = a.job_id
         WHERE a.student_id = ? AND j.employer_id = ? AND a.application_status IN ('accepted','completed') LIMIT 1",
        [$studentId, $viewer['employer_id']]));
    $rating = row('SELECT COUNT(*) AS n, ROUND(AVG(score), 1) AS avg FROM ratings WHERE reviewee_id = ?', [$s['user_id']]);
    $reviews = rows(
        'SELECT r.score, r.comment, r.created_at, COALESCE(ep.employer_name, u.full_name) AS reviewer
         FROM ratings r JOIN users u ON u.user_id = r.reviewer_id LEFT JOIN employer_profiles ep ON ep.user_id = u.user_id
         WHERE r.reviewee_id = ? ORDER BY r.created_at DESC LIMIT 5',
        [$s['user_id']]
    );
    return [
        'student_id'          => (int) $s['student_id'],
        'user_id'             => (int) $s['user_id'],
        'full_name'           => $s['full_name'],
        'avatar_url'          => avatar_url($s['avatar_name'], (int) $s['user_id']),
        'school'              => $s['school'],
        'course'              => $s['course'],
        'birth_date'          => $s['birth_date'],
        'age'                 => age_of($s['birth_date']),
        'bio'                 => $s['bio'],
        'experience'          => $s['experience'],
        'skills'              => skills_for_students([(int) $s['student_id']])[(int) $s['student_id']] ?? [],
        'verification_status' => $s['status_now'],
        'verification_expires_at' => iso($s['verification_expires_at']),
        'id_number_last4'     => $isAdmin ? $s['id_number_last4'] : null,
        'id_duplicates'       => $isAdmin ? (int) $s['id_duplicates'] : 0,
        'verification_note'   => $s['verification_note'],
        'account_status'      => $s['account_status'],
        'joined_at'           => iso($s['created_at']),
        'completed_jobs'      => (int) val("SELECT COUNT(*) FROM applications WHERE student_id = ? AND application_status = 'completed'", [$studentId]),
        'rating'              => ['count' => (int) $rating['n'], 'average' => float_or_null($rating['avg'])],
        'reviews'             => array_map(fn($r) => ['score' => (int) $r['score'], 'comment' => $r['comment'],
                                                      'reviewer' => $r['reviewer'], 'created_at' => iso($r['created_at'])], $reviews),
        'contact'             => $hired ? ['email' => $s['email'],
                                           'mobile' => $s['mobile_number'] ? mobile_display($s['mobile_number']) : null] : null,
        'availability'        => \App\Controllers\AvailabilityController::of((int) $s['student_id']),
        'documents'           => documents_of((int) $s['user_id']),
    ];
}

/** GET /students/{student_id}: for employers the job seeker applied to, and admins. */
