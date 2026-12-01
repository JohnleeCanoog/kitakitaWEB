<?php
/**
 * Turns database rows into the JSON the client receives.
 * Numbers become real numbers, dates become ISO-8601 with the +08:00 offset
 * (e.g. 2026-10-28T18:10:00+08:00), and password hashes never leave the server.
 */

function iso(?string $datetime): ?string
{
    if ($datetime === null || $datetime === '') {
        return null;
    }
    $ts = strtotime($datetime);
    return $ts === false ? null : date('c', $ts);
}

function float_or_null($v): ?float
{
    return $v === null ? null : (float) $v;
}

/** Escapes % _ and \ so user text can be used safely inside LIKE '%...%'. */
function like_escape(string $s): string
{
    return addcslashes($s, '\\%_');
}

/** "a student" / "an employer" / "an admin". */
function with_article(string $role): string
{
    return (in_array($role[0] ?? '', ['a', 'e', 'i', 'o', 'u'], true) ? 'an ' : 'a ') . $role;
}

/** The logged-in user, as sent to the client. */
/** Whole years between a Y-m-d birth date and today (null when unknown). */
function age_of(?string $birthDate): ?int
{
    if (!$birthDate) {
        return null;
    }
    $b = date_create($birthDate);
    return $b ? (int) $b->diff(date_create('today'))->y : null;
}

/**
 * What a student/employer still has to fill in before they can use KitaKita
 * (["field" => "Label"], empty when the profile is complete). Admins never have anything missing.
 */
function profile_missing(array $u): array
{
    $missing = [];
    if ($u['role'] === 'student' && $u['student_id'] !== null) {
        if (!$u['birth_date']) $missing['birth_date'] = 'Birth date (age)';
        if (!trim((string) $u['student_bio'])) $missing['bio'] = 'Short background';
        if (!trim((string) $u['experience'])) $missing['experience'] = 'Experience';
        if (!val('SELECT 1 FROM student_skills WHERE student_id = ? LIMIT 1', [$u['student_id']])) $missing['skills'] = 'Skills';
    } elseif ($u['role'] === 'employer' && $u['employer_id'] !== null) {
        if (!trim((string) $u['contact_person'])) $missing['contact_person'] = 'Contact person';
        if (!trim((string) $u['employer_bio'])) $missing['bio'] = 'Business description';
        if (!$u['address_barangay']) $missing['address'] = 'Business address';
    } else {
        return [];
    }
    $have = array_column(rows('SELECT doc_type FROM user_documents WHERE user_id = ?', [$u['user_id']]), 'doc_type');
    foreach (DOC_REQUIRED[$u['role']] as $type) {
        if (!in_array($type, $have, true)) $missing[$type] = doc_label($type);
    }
    return $missing;
}

/** Address of a user's profile picture (relative to /api), or null. It changes whenever the picture changes. */
function avatar_url(?string $fileName, int $userId): ?string
{
    return $fileName ? 'avatars/' . $userId . '?v=' . substr($fileName, 0, 8) : null;
}

function fmt_user(array $u): array
{
    $out = [
        'user_id'        => (int) $u['user_id'],
        'role'           => $u['role'],
        'full_name'      => $u['full_name'],
        'avatar_url'     => avatar_url($u['avatar_name'] ?? null, (int) $u['user_id']),
        // Employers are known by their business name everywhere in the app.
        'display_name'   => ($u['role'] === 'employer' && !empty($u['employer_name'])) ? $u['employer_name'] : $u['full_name'],
        'email'          => $u['email'],
        // Where this account's password codes are e-mailed (masked). An admin's go to the recovery address.
        'code_email'     => ($to = otp_email_for($u)) === null ? null : email_mask($to),
        'contact_number' => $u['contact_number'],
        'mobile_number'  => !empty($u['mobile_number']) ? mobile_display($u['mobile_number']) : null,
        'mobile_verified'=> mobile_verified($u),
        'account_status' => $u['account_status'],
        'suspension_reason' => $u['account_status'] === 'suspended' ? ($u['suspension_reason'] ?? null) : null,
        'id_number_last4' => $u['id_number_last4'] ?? null,
        'created_at'     => iso($u['created_at']),
        'student'        => null,
        'employer'       => null,
    ];
    $missing = profile_missing($u);
    $out['profile_complete'] = !$missing;
    $out['profile_missing'] = array_values($missing);
    $out['documents'] = $u['role'] === 'admin' ? [] : documents_of((int) $u['user_id']);
    if ($u['role'] === 'student' && $u['student_id'] !== null) {
        $out['student'] = [
            'student_id'    => (int) $u['student_id'],
            'school'        => $u['school'],
            'course'        => $u['course'],
            'bio'           => $u['student_bio'],
            'location_text' => $u['student_location'],
            'latitude'      => float_or_null($u['student_lat']),
            'longitude'     => float_or_null($u['student_lng']),
            'birth_date'    => $u['birth_date'],
            'age'           => age_of($u['birth_date']),
            'experience'    => $u['experience'],
            'verification_status' => $u['student_verification'],
            'verification_note'   => $u['student_note'],
            'verification_expires_at' => iso($u['student_expires'] ?? null),
            // Renewal opens 30 days before the end of the semester's verification (and stays open once expired).
            'renew_open'          => $u['student_verification'] === 'expired' || ($u['student_verification'] === 'verified'
                && !empty($u['student_expires']) && strtotime($u['student_expires']) - time() <= RENEW_DAYS_BEFORE * 86400),
        ];
    }
    if ($u['role'] === 'employer' && $u['employer_id'] !== null) {
        $out['employer'] = [
            'employer_id'         => (int) $u['employer_id'],
            'employer_name'       => $u['employer_name'],
            'employer_type'       => $u['employer_type'],
            'bio'                 => $u['employer_bio'],
            'verification_status' => $u['verification_status'],
            'verification_note'   => $u['employer_note'],
            'contact_person'      => $u['contact_person'],
            'address'             => fmt_address($u, 'employer_lat', 'employer_lng'),
        ];
    }
    return $out;
}

/** address_* columns (+ coordinates) as one object, or null when no address is saved. */
function fmt_address(array $r, string $latKey = 'latitude', string $lngKey = 'longitude'): ?array
{
    if (empty($r['address_barangay'])) {
        return null;
    }
    return [
        'country'   => 'Philippines',
        'region'    => $r['address_region'],
        'province'  => $r['address_province'],
        'city'      => $r['address_city'],
        'city_code' => $r['address_city_code'],
        'barangay'  => $r['address_barangay'],
        'street'    => $r['address_street'],
        'latitude'  => float_or_null($r[$latKey] ?? null),
        'longitude' => float_or_null($r[$lngKey] ?? null),
        'text'      => address_text(['street' => $r['address_street'], 'barangay' => $r['address_barangay'],
                                     'city' => $r['address_city'], 'province' => $r['address_province']]),
    ];
}

/** Columns of v_job_overview, shaped for the client. */
function fmt_job(array $r): array
{
    return [
        'job_id'         => (int) $r['job_id'],
        'category_id'    => (int) $r['category_id'],
        'category_name'  => $r['category_name'],
        'title'          => $r['title'],
        'description'    => $r['description'],
        'requirements'   => $r['requirements'],
        'pay_amount'     => (float) $r['pay_amount'],
        'pay_basis'      => $r['pay_basis'],
        'work_type'      => $r['work_type'],
        'location_text'  => $r['location_text'],
        'address'        => fmt_address($r),
        'latitude'       => float_or_null($r['latitude']),
        'longitude'      => float_or_null($r['longitude']),
        'schedule_text'  => $r['schedule_text'],
        'starts_at'      => iso($r['starts_at']),
        'ends_at'        => iso($r['ends_at']),
        'slots'          => (int) $r['slots'],
        'slots_filled'   => (int) $r['slots_filled'],
        'slots_left'     => max(0, (int) $r['slots_left']),
        'job_status'     => $r['job_status'],
        'posted_at'      => iso($r['posted_at']),
        'employer'       => [
            'employer_id'   => (int) $r['employer_id'],
            'employer_name' => $r['employer_name'],
            'verified'      => $r['verification_status'] === 'verified',
            'avg_score'     => float_or_null($r['avg_score']),
            'rating_count'  => (int) $r['rating_count'],
        ],
    ];
}

/** {student_id => ['Excel','Canva']} for a list of students. */
function skills_for_students(array $studentIds): array
{
    if (!$studentIds) {
        return [];
    }
    $out = [];
    $found = rows(
        'SELECT ss.student_id, s.skill_name
         FROM student_skills ss JOIN skills s ON s.skill_id = ss.skill_id
         WHERE ss.student_id IN (' . placeholders($studentIds) . ')
         ORDER BY s.skill_name',
        array_values($studentIds)
    );
    foreach ($found as $r) {
        $out[(int) $r['student_id']][] = $r['skill_name'];
    }
    return $out;
}
