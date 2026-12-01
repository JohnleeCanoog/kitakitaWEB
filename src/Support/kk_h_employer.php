<?php
/**
 * Employer screens: dashboard, my postings, applicants.
 */

/**
 * Applicant rows for one employer. Withdrawn applications and deleted jobs are left out.
 * A student's contact number is shown only after they are accepted.
 */
function applicant_rows(int $employerId, int $employerUserId, ?int $jobId = null, ?string $status = null, ?int $limit = null): array
{
    $where = ["j.employer_id = ?", "a.application_status <> 'withdrawn'", "j.job_status <> 'deleted'"];
    $args = [$employerUserId, $employerId];
    if ($jobId !== null) {
        $where[] = 'j.job_id = ?';
        $args[] = $jobId;
    }
    if ($status !== null) {
        $where[] = 'a.application_status = ?';
        $args[] = $status;
    }
    $limitSql = $limit !== null ? 'LIMIT ' . (int) $limit : 'LIMIT 500';

    $found = rows(
        "SELECT a.application_id, a.application_status, a.status_reason, a.applied_at, a.decided_at, a.completed_at,
                j.job_id, j.title AS job_title,
                sp.student_id, sp.school, sp.course, sp.birth_date, sp.bio, " . STUDENT_STATUS_SQL . " AS student_verification,
                su.user_id AS student_user_id, su.full_name, su.avatar_name, su.contact_number, su.mobile_number,
                (SELECT COUNT(*) FROM user_documents d WHERE d.user_id = su.user_id) AS document_count,
                (SELECT r.score FROM ratings r WHERE r.application_id = a.application_id AND r.reviewer_id = ?) AS my_score
         FROM applications a
         JOIN job_postings j      ON j.job_id = a.job_id
         JOIN student_profiles sp ON sp.student_id = a.student_id
         JOIN users su            ON su.user_id = sp.user_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY (a.application_status = 'pending') DESC, a.applied_at DESC, a.application_id DESC
         $limitSql",
        $args
    );

    $skills = skills_for_students(array_unique(array_map(fn($r) => (int) $r['student_id'], $found)));
    return array_map(function ($r) use ($skills) {
        $holdsSlot = in_array($r['application_status'], ['accepted', 'completed'], true);
        return [
            'application_id' => (int) $r['application_id'],
            'status'         => $r['application_status'],
            'status_reason'  => $r['status_reason'],
            'applied_at'     => iso($r['applied_at']),
            'decided_at'     => iso($r['decided_at']),
            'completed_at'   => iso($r['completed_at']),
            'job'            => ['job_id' => (int) $r['job_id'], 'title' => $r['job_title']],
            'student'        => [
                'student_id'     => (int) $r['student_id'],
                'user_id'        => (int) $r['student_user_id'],
                'avatar_url'     => avatar_url($r['avatar_name'], (int) $r['student_user_id']),
                'full_name'      => $r['full_name'],
                'school'         => $r['school'],
                'course'         => $r['course'],
                'skills'         => $skills[(int) $r['student_id']] ?? [],
                'age'            => age_of($r['birth_date']),
                'bio'            => $r['bio'],
                'verified'       => $r['student_verification'] === 'verified',
                'document_count' => (int) $r['document_count'],
                // Students keep contact_number empty, so after hiring show the verified mobile instead.
                'contact_number' => $holdsSlot ? ($r['contact_number'] ?: ($r['mobile_number'] ? mobile_display($r['mobile_number']) : null)) : null,
            ],
            'my_rating' => $r['my_score'] === null ? null : (int) $r['my_score'],
            'can_rate'  => $r['application_status'] === 'completed' && $r['my_score'] === null,
        ];
    }, $found);
}

/** GET /employer/dashboard */

/** GET /employer/jobs: the employer's postings (deleted ones are hidden). */

/** GET /employer/applicants   Query: job_id, status */
