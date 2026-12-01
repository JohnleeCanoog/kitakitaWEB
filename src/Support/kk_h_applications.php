<?php
/**
 * Applications: the student's list, withdraw, the employer's decisions, completion and ratings.
 *
 * Life cycle (from kitakita.sql):
 *   pending -> accepted -> completed
 *   pending -> rejected
 *   pending -> withdrawn   (by the student)
 */

/**
 * GET /me/applications  (students)
 * "terms" and "employer_contact" are included only once the student is accepted,
 * because pay and schedule are locked from then on.
 */

/** POST /applications/{id}/withdraw  (the student who applied; only while pending) */

/** POST /applications/{id}/accept  (the employer who owns the job) */

/** POST /applications/{id}/reject */

/**
 * Accepting takes a slot. Taking the LAST slot marks the job 'filled' and rejects the other
 * pending applicants. All of it happens in one transaction, as the SQL header requires.
 */
function decide_application(int $applicationId, string $decision): array
{
    $user = require_user(['employer']);
    if ($decision === 'accepted') {
        require_verified_employer($user);
    }
    $owned = row(
        'SELECT a.job_id FROM applications a JOIN job_postings j ON j.job_id = a.job_id
         WHERE a.application_id = ? AND j.employer_id = ?',
        [$applicationId, $user['employer_id']]
    );
    if ($owned === null) {
        fail(404, 'Application not found.');
    }

    $reason = null;
    if ($decision === 'rejected') {
        $reason = json_body()['reason'] ?? null;
        $reason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
        if ($reason !== null && mb_strlen($reason) > 255) {
            fail(422, 'Please fix the highlighted fields.', ['reason' => 'Please keep the note under 255 characters.']);
        }
    }
    $info = row(
        'SELECT sp.user_id AS student_user_id, j.title, ep.employer_name FROM applications a
         JOIN student_profiles sp ON sp.student_id = a.student_id JOIN job_postings j ON j.job_id = a.job_id
         JOIN employer_profiles ep ON ep.employer_id = j.employer_id WHERE a.application_id = ?', [$applicationId]);
    $result = transaction(function () use ($applicationId, $decision, $owned, $reason) {
        $job = row('SELECT job_id, slots, job_status FROM job_postings WHERE job_id = ? FOR UPDATE', [$owned['job_id']]);
        $app = row('SELECT application_status FROM applications WHERE application_id = ? FOR UPDATE', [$applicationId]);
        if ($app['application_status'] !== 'pending') {
            fail(409, 'This application was already answered or withdrawn.');
        }

        if ($decision === 'rejected') {
            q("UPDATE applications SET application_status = 'rejected', status_reason = ?, decided_at = NOW() WHERE application_id = ?", [$reason, $applicationId]);
            return ['application_id' => $applicationId, 'status' => 'rejected'];
        }

        if (!in_array($job['job_status'], ['open', 'closed'], true)) {
            fail(409, $job['job_status'] === 'filled'
                ? 'All slots for this job are already filled.'
                : 'This job is not available any more.');
        }
        $taken = slots_taken((int) $job['job_id']);
        if ($taken >= (int) $job['slots']) {
            fail(409, 'All slots for this job are already filled.');
        }
        q("UPDATE applications SET application_status = 'accepted', decided_at = NOW() WHERE application_id = ?", [$applicationId]);

        $filled = ($taken + 1) >= (int) $job['slots'];
        $othersRejected = 0;
        if ($filled) {
            q("UPDATE job_postings SET job_status = 'filled' WHERE job_id = ?", [$job['job_id']]);
            $othersRejected = close_pending_applications([(int) $job['job_id']], 'rejected', 'All positions for this job were filled.');
        }
        return ['application_id' => $applicationId, 'status' => 'accepted', 'job_filled' => $filled,
                'others_rejected' => $othersRejected];
    });

    // Tell the job seeker(s) what happened (after the transaction succeeded).
    $job = '"' . $info['title'] . '"';
    if ($result['status'] === 'accepted') {
        notify((int) $info['student_user_id'], 'You were hired!', $info['employer_name'] . " accepted you for $job.", 'student-applications');
    } else {
        notify((int) $info['student_user_id'], 'Application update', $info['employer_name'] . " did not select you for $job." . ($reason ? " Note: $reason" : ''), 'student-applications');
    }
    unset($result['_others']);
    return $result;
}

/** POST /applications/{id}/complete  (the employer): the accepted student finished the work. */

/**
 * POST /applications/{id}/rating   { score: 1-5, comment? }
 * Either side of a COMPLETED job can rate the other, once. The student rates the employer
 * and the employer rates the student; the reviewee is worked out here, never taken from the client.
 */
