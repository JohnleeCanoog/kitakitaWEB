<?php
/**
 * Account standing shared by admins, reports, strikes and appeals:
 *  - suspend / reactivate an account (and release what it was holding up)
 *  - close waiting applications with a reason when a job or an account goes away
 *  - one account per ID number (keyed hash, never the number itself)
 *  - low-rating flags for an admin to review (never an automatic penalty)
 */

const STRIKE_LIMIT = 3;              // the third ACTIVE strike suspends the account
const APPEAL_DAYS = 7;               // a warning, strike or suspension can be appealed for 7 days
const VERIFY_DAYS = 180;             // a job seeker's verification lasts one semester
const RENEW_DAYS_BEFORE = 30;        // ...and can be renewed 30 days before it ends
const FLAG_MIN_RATINGS = 3;          // a low-rating flag needs at least 3 ratings
const FLAG_THRESHOLD = 2.5;          // ...with an average below 2.5
const FLAG_RECHECK = 3;              // after a flag is closed, 3 more ratings before a new one

/** A verified job seeker whose 180 days are over shows as 'expired' (alias sp = student_profiles). */
const STUDENT_STATUS_SQL = "(CASE WHEN sp.verification_status = 'verified' AND sp.verification_expires_at IS NOT NULL AND sp.verification_expires_at < NOW() THEN 'expired' ELSE sp.verification_status END)";

/**
 * Takes every PENDING application of these jobs out of the queue, with a reason the job seeker sees.
 *   'rejected'  : final (the job is gone for good)
 *   'withdrawn' : the job seeker may apply again if the job or account comes back
 */
function close_pending_applications(array $jobIds, string $newStatus, string $reason): int
{
    $jobIds = array_values(array_unique(array_map('intval', $jobIds)));
    if (!$jobIds || !in_array($newStatus, ['rejected', 'withdrawn'], true)) {
        return 0;
    }
    $found = rows(
        "SELECT a.application_id, j.title, sp.user_id AS student_user_id
         FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN student_profiles sp ON sp.student_id = a.student_id
         WHERE a.job_id IN (" . placeholders($jobIds) . ") AND a.application_status = 'pending'",
        $jobIds
    );
    $closed = 0;
    foreach ($found as $a) {
        $n = q("UPDATE applications SET application_status = ?, status_reason = ?, decided_at = NOW()
                WHERE application_id = ? AND application_status = 'pending'",
            [$newStatus, mb_substr($reason, 0, 255), $a['application_id']])->rowCount();
        if ($n === 1) {
            $closed++;
            notify((int) $a['student_user_id'], 'Application closed', 'Your application for "' . $a['title'] . '" was closed: ' . $reason, 'student-applications');
        }
    }
    return $closed;
}

/** Job seekers who were already accepted are told that their job is gone (their application stays as it is). */
function notify_accepted_students(array $jobIds, string $message): void
{
    $jobIds = array_values(array_unique(array_map('intval', $jobIds)));
    if (!$jobIds) {
        return;
    }
    foreach (rows(
        "SELECT j.title, sp.user_id AS student_user_id
         FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN student_profiles sp ON sp.student_id = a.student_id
         WHERE a.job_id IN (" . placeholders($jobIds) . ") AND a.application_status = 'accepted'",
        $jobIds
    ) as $a) {
        notify((int) $a['student_user_id'], 'Job update', 'The job "' . $a['title'] . '" ' . $message, 'student-applications');
    }
}

/** A job taken down (by the admin or the employer): waiting applicants are closed, accepted ones are told. */
function release_job(int $jobId, string $reason): void
{
    close_pending_applications([$jobId], 'rejected', $reason);
    notify_accepted_students([$jobId], 'is no longer available. ' . $reason);
}

/**
 * Suspends an account. The person can still log in, but only to read the reason and appeal.
 *   employer: waiting applicants of all their jobs are withdrawn (told why; can apply again later)
 *   student : their own waiting applications are withdrawn
 */
function suspend_account(int $userId, string $reason, ?int $adminId): void
{
    $u = row('SELECT user_id, full_name, role, account_status FROM users WHERE user_id = ?', [$userId]);
    if ($u === null) {
        fail(404, 'User not found.');
    }
    if ($u['role'] === 'admin' || ($adminId !== null && $userId === $adminId)) {
        fail(403, 'Admin accounts cannot be suspended.');
    }
    if ($u['account_status'] === 'suspended') {
        fail(409, 'This account is already suspended.');
    }
    $reason = mb_substr(trim($reason) !== '' ? trim($reason) : 'Suspended by the admin.', 0, 500);
    q("UPDATE users SET account_status = 'suspended', suspended_at = NOW(), suspension_reason = ? WHERE user_id = ?", [$reason, $userId]);
    if ($u['role'] === 'employer') {
        $jobIds = array_column(rows('SELECT j.job_id FROM job_postings j JOIN employer_profiles ep ON ep.employer_id = j.employer_id WHERE ep.user_id = ?', [$userId]), 'job_id');
        close_pending_applications($jobIds, 'withdrawn', 'The employer account is not active right now.');
        notify_accepted_students($jobIds, 'is on hold because the employer account is not active right now.');
    } else {
        foreach (rows("SELECT a.application_id FROM applications a JOIN student_profiles sp ON sp.student_id = a.student_id
                       WHERE sp.user_id = ? AND a.application_status = 'pending'", [$userId]) as $a) {
            q("UPDATE applications SET application_status = 'withdrawn', status_reason = 'Your account was suspended.', decided_at = NOW() WHERE application_id = ?", [$a['application_id']]);
        }
    }
    notify($userId, 'Your account was suspended', $reason . ' You can appeal within ' . APPEAL_DAYS . ' days from Account standing.', 'standing');
    log_activity('user.suspended', 'user', $userId, $u['full_name'] . ': ' . $reason, $adminId);
}

function reactivate_account(int $userId, ?int $adminId, string $note = ''): void
{
    $u = row('SELECT full_name, account_status FROM users WHERE user_id = ?', [$userId]);
    if ($u === null) {
        fail(404, 'User not found.');
    }
    if ($u['account_status'] === 'active') {
        fail(409, 'This account is already active.');
    }
    q("UPDATE users SET account_status = 'active', suspended_at = NULL, suspension_reason = NULL WHERE user_id = ?", [$userId]);
    notify($userId, 'Your account is active again', $note !== '' ? mb_substr($note, 0, 200) : 'You can use KitaKita again.', 'standing');
    log_activity('user.reactivated', 'user', $userId, $u['full_name'] . ($note !== '' ? ': ' . $note : ''), $adminId);
}

function active_strike_count(int $userId): int
{
    return (int) val("SELECT COUNT(*) FROM strikes WHERE user_id = ? AND kind = 'strike' AND status = 'active'", [$userId]);
}

/** Records a warning or strike; the third active strike suspends the account. */
function issue_discipline(int $userId, string $kind, string $reason, ?int $adminId): array
{
    $target = row('SELECT user_id, full_name, role, account_status FROM users WHERE user_id = ?', [$userId]);
    if ($target === null) {
        fail(404, 'User not found.');
    }
    if ($target['role'] === 'admin') {
        fail(403, 'Admin accounts cannot be given warnings or strikes.');
    }
    q('INSERT INTO strikes (user_id, kind, reason, issued_by_admin_id) VALUES (?, ?, ?, ?)', [$userId, $kind, $reason, $adminId]);
    $id = insert_id();
    $active = active_strike_count($userId);
    notify($userId,
        $kind === 'warning' ? 'You received a warning' : "You received a strike ($active of " . STRIKE_LIMIT . ')',
        mb_substr($reason, 0, 200) . ' You can appeal within ' . APPEAL_DAYS . ' days.', 'standing');
    log_activity($kind . '.issued', 'user', $userId, $target['full_name'] . ': ' . $reason, $adminId);
    $suspended = false;
    if ($kind === 'strike' && $active >= STRIKE_LIMIT && $target['account_status'] === 'active') {
        suspend_account($userId, 'You reached ' . STRIKE_LIMIT . ' active strikes. Latest: ' . $reason, $adminId);
        $suspended = true;
    }
    return ['strike_id' => $id, 'kind' => $kind, 'active_strikes' => $active, 'limit' => STRIKE_LIMIT, 'suspended' => $suspended];
}

/* ------------------------------ one account per ID number ------------------------------ */

/** Letters and digits only, upper case: "2021-00123" and "202100123" are the same ID. */
function normalize_id_number(string $number): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number));
}

/** Keyed hash (the app key is the secret), so a leaked database does not reveal ID numbers. */
function id_number_hash(string $role, string $number): string
{
    return hash_hmac('sha256', $role . '|' . normalize_id_number($number), (string) (kk_config('app')['key'] ?? ''));
}

/** Another account (not this user) that uses the same ID number, or null. */
function id_number_owner(string $hash, int $exceptUserId): ?array
{
    return row('SELECT user_id, full_name, account_status FROM users WHERE id_number_hash = ? AND user_id <> ? LIMIT 1', [$hash, $exceptUserId]);
}

/* ------------------------------ low-rating flags ------------------------------ */

/** Called after every new rating. Opens a flag for admin review; nothing happens to the account by itself. */
function check_rating_flag(int $userId): void
{
    try {
        $u = row('SELECT full_name, role FROM users WHERE user_id = ?', [$userId]);
        if ($u === null || $u['role'] === 'admin') {
            return;
        }
        $stats = row('SELECT AVG(score) AS avg_score, COUNT(*) AS n FROM ratings WHERE reviewee_id = ?', [$userId]);
        $n = (int) $stats['n'];
        $avg = round((float) $stats['avg_score'], 2);
        if ($n < FLAG_MIN_RATINGS || $avg >= FLAG_THRESHOLD) {
            return;
        }
        if (val("SELECT 1 FROM account_flags WHERE user_id = ? AND status = 'open'", [$userId])) {
            return;
        }
        $last = val('SELECT MAX(rating_count) FROM account_flags WHERE user_id = ?', [$userId]);
        if ($last !== null && $n < (int) $last + FLAG_RECHECK) {
            return;
        }
        $reason = sprintf('Average rating %.2f from %d ratings (below %.1f).', $avg, $n, FLAG_THRESHOLD);
        q('INSERT INTO account_flags (user_id, reason, avg_score, rating_count) VALUES (?, ?, ?, ?)', [$userId, $reason, $avg, $n]);
        notify_admins('Low-rated account to review', $u['full_name'] . ': ' . $reason, 'admin-discipline');
        log_activity('flag.opened', 'user', $userId, $reason, null);
    } catch (Throwable $e) {
        error_log('KitaKita rating flag failed: ' . $e->getMessage());
    }
}
