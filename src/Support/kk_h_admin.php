<?php
/**
 * Admin screens: dashboard numbers, employer verification, reports, users, job posts.
 * Every handler here is admin-only.
 */

/** GET /admin/stats */

/* ------------------------------ employer verification ------------------------------ */

function fmt_employer_row(array $r): array
{
    return [
        'employer_id'               => (int) $r['employer_id'],
        'user_id'                   => (int) $r['user_id'],
        'employer_name'             => $r['employer_name'],
        'employer_type'             => $r['employer_type'],
        'bio'                       => $r['bio'],
        'email'                     => $r['email'],
        'contact_number'            => $r['contact_number'],
        'account_status'            => $r['account_status'],
        'joined_at'                 => iso($r['created_at']),
        'verification_status'       => $r['verification_status'],
        'verification_document_ref' => $r['verification_document_ref'],
        'verified_at'               => iso($r['verified_at']),
        'verification_note'         => $r['verification_note'],
        'contact_person'            => $r['contact_person'],
        'address'                   => fmt_address($r),
        'profile_complete'          => $r['profile_completed_at'] !== null,
        'documents'                 => documents_of((int) $r['user_id']),
        'id_number_last4'           => $r['id_number_last4'] ?? null,
        'id_duplicates'             => (int) ($r['id_duplicates'] ?? 0),
    ];
}

/** GET /admin/employers   Query: status = pending (default) | verified | rejected | all */

/** POST /admin/employers/{employer_id}/approve */

/** POST /admin/employers/{employer_id}/reject */

/** The optional reason the admin types when rejecting ({ note }). */
function rejection_note(): ?string
{
    $v = new InputValidator(json_body());
    $note = $v->text('note', 3, 255, false);
    $v->done();
    return $note;
}

function set_employer_verification(int $employerId, string $status): array
{
    $admin = require_user(['admin']);
    $emp = row('SELECT user_id, employer_name, profile_completed_at FROM employer_profiles WHERE employer_id = ?', [$employerId]);
    if ($emp === null) {
        fail(404, 'Employer not found.');
    }
    if ($status === 'verified' && $emp['profile_completed_at'] === null) {
        fail(409, 'This employer has not finished their profile (business address and ID) yet.');
    }
    $hash = val('SELECT id_number_hash FROM users WHERE user_id = ?', [$emp['user_id']]);
    if ($status === 'verified' && $hash !== null) {
        $other = row("SELECT u.full_name FROM users u JOIN employer_profiles ep ON ep.user_id = u.user_id
                      WHERE u.id_number_hash = ? AND u.user_id <> ? AND ep.verification_status = 'verified' LIMIT 1", [$hash, $emp['user_id']]);
        if ($other !== null) {
            fail(409, 'Another verified account (' . $other['full_name'] . ') already uses this ID number. One person can have only one account.');
        }
    }
    $note = $status === 'rejected' ? rejection_note() : null;
    q('UPDATE employer_profiles SET verification_status = ?, verification_note = ?, verified_by_admin_id = ?, verified_at = NOW() WHERE employer_id = ?',
        [$status, $note, $admin['user_id'], $employerId]);
    log_activity('verification.' . $status, 'employer', $employerId, $emp['employer_name'] . ($note ? ': ' . $note : ''));
    $status === 'verified'
        ? notify((int) $emp['user_id'], 'Your business is verified!', 'You can now post jobs on KitaKita.', 'employer-post')
        : notify((int) $emp['user_id'], 'Verification not approved', $note ?? 'Please check your business details and ID, then upload them again.', 'profile');
    return fmt_employer_row(row(
        'SELECT ep.*, u.email, u.contact_number, u.account_status, u.created_at
         FROM employer_profiles ep JOIN users u ON u.user_id = ep.user_id WHERE ep.employer_id = ?',
        [$employerId]
    ));
}

/* ------------------------------ job seeker verification ------------------------------ */

/** GET /admin/students   Query: status = pending (default) | verified | rejected | unsubmitted | all */

/** POST /admin/students/{student_id}/approve */

/** POST /admin/students/{student_id}/reject   { note? } */

function set_student_verification(int $studentId, string $status): array
{
    $admin = require_user(['admin']);
    $s = row('SELECT user_id, profile_completed_at FROM student_profiles WHERE student_id = ?', [$studentId]);
    if ($s === null) {
        fail(404, 'Job seeker not found.');
    }
    if ($status === 'verified' && $s['profile_completed_at'] === null) {
        fail(409, 'This job seeker has not uploaded their COR and school ID yet.');
    }
    $note = $status === 'rejected' ? rejection_note() : null;
    $s2 = row('SELECT u.id_number_hash FROM users u WHERE u.user_id = ?', [$s['user_id']]);
    if ($status === 'verified' && $s2['id_number_hash'] !== null) {
        $other = row("SELECT u.full_name FROM users u JOIN student_profiles sp ON sp.user_id = u.user_id
                      WHERE u.id_number_hash = ? AND u.user_id <> ? AND sp.verification_status = 'verified' LIMIT 1", [$s2['id_number_hash'], $s['user_id']]);
        if ($other !== null) {
            fail(409, 'Another verified account (' . $other['full_name'] . ') already uses this school ID number. One person can have only one account.');
        }
    }
    q('UPDATE student_profiles SET verification_status = ?, verification_note = ?, verified_by_admin_id = ?, verified_at = NOW(),
                                   verification_expires_at = IF(? = \'verified\', NOW() + INTERVAL ' . VERIFY_DAYS . ' DAY, NULL) WHERE student_id = ?',
        [$status, $note, $admin['user_id'], $status, $studentId]);
    log_activity('verification.' . $status, 'student', $studentId, $note);
    $status === 'verified'
        ? notify((int) $s['user_id'], 'You are verified!', 'Your COR and school ID were approved. You can apply for jobs for the next ' . VERIFY_DAYS . ' days (one semester).', 'student-jobs')
        : notify((int) $s['user_id'], 'Verification not approved', $note ?? 'Please upload clearer copies of your COR and school ID.', 'profile');
    return student_profile_data($studentId, $admin);
}

/* ---------------------------------- applications ---------------------------------- */

/** GET /admin/applications   Query: status, limit, offset */

/* ----------------------------------- reports ----------------------------------- */

/** GET /admin/reports   Query: status = open (default) | resolved | dismissed | all */

/** POST /admin/reports/{id}/dismiss: nothing wrong was found. */

/** POST /admin/reports/{id}/remove-job: take the reported job down (job reports only). */

/** POST /admin/reports/{id}/suspend-user: suspend the reported user (the employer, for job reports). */

function close_report(int $reportId, string $action): array
{
    $admin = require_user(['admin']);
    return transaction(function () use ($reportId, $action, $admin) {
        $report = row('SELECT * FROM reports WHERE report_id = ? FOR UPDATE', [$reportId]);
        if ($report === null) {
            fail(404, 'Report not found.');
        }
        if ($report['report_status'] !== 'open') {
            fail(409, 'This report was already closed.');
        }

        $status = 'resolved';
        $moderation = 'none';
        if ($action === 'dismiss') {
            $status = 'dismissed';
        } elseif ($action === 'remove_job') {
            if ($report['job_id'] === null) {
                fail(409, 'This report is not about a job.');
            }
            $job = row('SELECT job_status FROM job_postings WHERE job_id = ? FOR UPDATE', [$report['job_id']]);
            if ($job['job_status'] === 'deleted') {
                fail(409, 'The employer already deleted this job. You can suspend the employer instead.');
            }
            q("UPDATE job_postings SET job_status = 'removed' WHERE job_id = ?", [$report['job_id']]);
            release_job((int) $report['job_id'], 'The job was taken down by the KitaKita admin.');
            $moderation = 'job_removed';
        } elseif ($action === 'warning' || $action === 'strike') {
            $reason = json_body()['reason'] ?? null;
            $reason = is_string($reason) ? trim($reason) : '';
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
                fail(422, 'Please fix the highlighted fields.', ['reason' => 'Please write 5 to 500 characters.']);
            }
            issue_discipline((int) $report['reported_user_id'], $action, $reason, (int) $admin['user_id']);
            $moderation = $action;
        } else {
            $user = row('SELECT account_status FROM users WHERE user_id = ?', [$report['reported_user_id']]);
            if ($user['account_status'] !== 'suspended') {
                suspend_account((int) $report['reported_user_id'], 'Suspended after a report: ' . $report['reason'] . '.', (int) $admin['user_id']);
            }
            $moderation = 'user_suspended';
        }
        q('UPDATE reports SET report_status = ?, moderation_action = ?, reviewed_by_admin_id = ?, reviewed_at = NOW() WHERE report_id = ?',
            [$status, $moderation, $admin['user_id'], $reportId]);
        log_activity('report.' . $status, 'report', $reportId, $moderation);
        return ['report_id' => $reportId, 'status' => $status, 'moderation_action' => $moderation];
    });
}

/* ------------------------------------ users ------------------------------------ */

/** GET /admin/users   Query: q, role (student|employer), status (active|suspended), limit, offset */

/** GET /admin/users/{id}: everything about one account, including documents. */

/** POST /admin/users/{id}/unlock: clears a temporary log in lock (too many wrong passwords). */

/** POST /admin/users/{id}/suspend: the person can no longer log in, and their jobs disappear from browse. */

/** POST /admin/users/{id}/reactivate */

function set_account_status(int $userId, string $status): array
{
    $admin = require_user(['admin']);
    $in = json_body();
    $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
    if (mb_strlen($reason) > 500) {
        fail(422, 'Please fix the highlighted fields.', ['reason' => 'Please keep the reason under 500 characters.']);
    }
    if ($status === 'suspended') {
        suspend_account($userId, $reason, (int) $admin['user_id']);
    } else {
        reactivate_account($userId, (int) $admin['user_id'], $reason);
    }
    return ['user_id' => $userId, 'account_status' => $status];
}

/* ---------------------------------- job posts ---------------------------------- */

/** GET /admin/jobs   Query: status, q, limit, offset (jobs deleted by their employer are not listed) */

/** POST /admin/jobs/{id}/remove: takes the job down; the employer cannot reopen it. */

/**
 * POST /admin/jobs/{id}/restore
 * The database does not remember whether the job was open or closed before removal,
 * so a restored job comes back 'open' (or 'filled' when every slot is taken).
 */
