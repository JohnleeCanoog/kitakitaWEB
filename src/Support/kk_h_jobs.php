<?php
/**
 * Job postings: browse, view, post, edit, close/reopen, delete, and apply.
 *
 * Rules from kitakita.sql that live here (the database cannot express them):
 *  - only employers with verification_status = 'verified' may post
 *  - students see only open jobs from verified, active employers
 *  - once any application is accepted, pay and schedule are locked
 *  - a student may have at most 2 pending applications
 *  - re-applying after a withdrawal re-uses the old application row
 *  - jobs are soft-deleted (job_status = 'deleted'), never removed from the table
 */

const MAX_PENDING = 2;
const PAY_BASES = ['hour', 'day', 'fixed'];
const WORK_TYPES = ['on_site', 'remote', 'off_site'];

function job_overview(int $jobId): ?array
{
    return row('SELECT * FROM v_job_overview WHERE job_id = ?', [$jobId]);
}

/** Number of students who hold a slot (accepted or completed). */
function slots_taken(int $jobId): int
{
    return (int) val("SELECT COUNT(*) FROM applications WHERE job_id = ? AND application_status IN ('accepted','completed')", [$jobId]);
}

/** Stops with 403 unless the employer has been verified by an admin. */
function require_verified_employer(array $user): void
{
    if ($user['verification_status'] === 'verified') {
        return;
    }
    if ($user['verification_status'] === 'rejected') {
        fail(403, 'Your verification was not approved. Please contact the KitaKita admin.');
    }
    fail(403, 'Only verified employers can post jobs. Your account is waiting for admin approval.');
}

/** Stops with 403 until the employer has filled in their business details and ID. */
function require_complete_profile(array $user): void
{
    if (profile_missing($user)) {
        fail(403, 'Please complete your profile first (' . implode(', ', profile_missing($user)) . ').', ['profile' => 'incomplete']);
    }
}

/** Job seekers may apply only after an admin checked their COR and school ID. */
function require_verified_student(array $user): void
{
    require_complete_profile($user);
    $status = $user['student_verification'];
    if ($status === 'verified') {
        return;
    }
    if ($status === 'expired') {
        fail(403, 'Your verification for this semester has ended. Upload your new COR in My profile to renew it.');
    }
    if ($status === 'rejected') {
        fail(403, 'Your COR / school ID was not approved' . ($user['student_note'] ? ': ' . $user['student_note'] : '')
            . '. Please upload clearer copies in your profile.');
    }
    fail(403, 'Your COR and school ID are still being reviewed by the admin. You can apply once you are verified.');
}

function job_is_public(array $job): bool
{
    return $job['job_status'] === 'open'
        && $job['verification_status'] === 'verified'
        && $job['employer_account_status'] === 'active';
}

/** Adds "my_application" to each job for a logged-in student (null if they have not applied). */
function attach_my_applications(array &$items, array $user): void
{
    if ($user['role'] !== 'student' || !$items) {
        return;
    }
    $ids = array_column($items, 'job_id');
    $found = rows(
        "SELECT job_id, application_id, application_status FROM applications
         WHERE student_id = ? AND application_status <> 'withdrawn' AND job_id IN (" . placeholders($ids) . ')',
        array_merge([$user['student_id']], $ids)
    );
    $byJob = [];
    foreach ($found as $r) {
        $byJob[(int) $r['job_id']] = ['application_id' => (int) $r['application_id'], 'status' => $r['application_status']];
    }
    foreach ($items as &$item) {
        $item['my_application'] = $byJob[$item['job_id']] ?? null;
    }
}

/**
 * GET /jobs   (any logged-in user)
 * Query: q, category_id, location, work_type (on_site|remote|off_site), sort (newest|pay), limit, offset
 * Returns only open jobs from verified employers whose account is active.
 * sort=pay compares daily pay: hourly pay counts as 8 hours, one-time pay as is.
 */

/** GET /jobs/provinces: provinces that currently have open jobs (for the location filter). */

/** GET /jobs/{id} */

/**
 * Validates job fields (used for both create and edit) and returns clean values.
 * $in must hold every field; for edits the caller merges the old values first.
 */
function validate_job(array $in, bool $requireConfirm, ?string $legacyLocation = null): array
{
    $v = new InputValidator($in);
    $d = [
        'title'         => $v->text('title', 4, 100),
        'category_id'   => $v->int('category_id', 1, 4294967295),
        'description'   => $v->text('description', 20, 2000, true, true),
        'requirements'  => $v->text('requirements', 1, 1000, false, true),
        'pay_amount'    => $v->number('pay_amount', 0.01, 99999999.99),
        'pay_basis'     => $v->enum('pay_basis', PAY_BASES),
        'work_type'     => $v->enum('work_type', WORK_TYPES, false, 'on_site'),
        'schedule_text' => $v->text('schedule_text', 1, 150),
        'starts_at'     => $v->datetime('starts_at'),
        'ends_at'       => $v->datetime('ends_at'),
        'slots'         => $v->int('slots', 1, 20, false, 1),
    ];
    // Address: Philippines > region > province > city/municipality > barangay > purok/street (+ map pin).
    // Remote jobs do not need one. Old jobs saved before addresses existed keep their text.
    $address = address_validate($v, $in, $d['work_type'] !== 'remote' && $legacyLocation === null);
    $d['location_text'] = $address['text'] ?? ($legacyLocation ?? 'Remote');
    $d['latitude'] = $address['latitude'] ?? null;
    $d['longitude'] = $address['longitude'] ?? null;
    foreach (['region', 'province', 'city', 'city_code', 'barangay', 'street'] as $k) {
        $d['address_' . $k] = $address[$k] ?? null;
    }
    if ($d['starts_at'] !== null && $d['ends_at'] !== null && $d['ends_at'] < $d['starts_at']) {
        $v->errors['ends_at'] ??= 'The end must not be before the start.';
    }
    if ($d['category_id'] !== null && !val('SELECT 1 FROM categories WHERE category_id = ?', [$d['category_id']])) {
        $v->errors['category_id'] ??= 'Unknown category.';
    }
    if ($requireConfirm && ($in['confirm_safe'] ?? false) !== true) {
        $v->errors['confirm_safe'] = 'You must confirm before posting.';
    }
    $v->done();
    return $d;
}

/** POST /jobs  (verified employers only). Send confirm_safe: true, like the checkbox on the form. */

/**
 * Keeps job_status in step with the number of accepted students after slots change:
 * a full open/closed job becomes 'filled' (pending applicants are marked rejected),
 * a 'filled' job that has free slots again becomes 'open'.
 */
function settle_job_fill(int $jobId): void
{
    $job = row('SELECT slots, job_status FROM job_postings WHERE job_id = ?', [$jobId]);
    $taken = slots_taken($jobId);
    if ($taken >= (int) $job['slots'] && in_array($job['job_status'], ['open', 'closed'], true)) {
        q("UPDATE job_postings SET job_status = 'filled' WHERE job_id = ?", [$jobId]);
        q("UPDATE applications SET application_status = 'rejected', decided_at = NOW() WHERE job_id = ? AND application_status = 'pending'", [$jobId]);
    } elseif ($taken < (int) $job['slots'] && $job['job_status'] === 'filled') {
        q("UPDATE job_postings SET job_status = 'open' WHERE job_id = ?", [$jobId]);
    }
}

/**
 * PUT /jobs/{id}  (the employer who owns it). Send only the fields you want to change.
 * After any student is accepted, pay_amount, pay_basis, schedule_text, starts_at and ends_at are locked.
 */

/** DELETE /jobs/{id}: hides the job (soft delete). Not allowed once a student has been accepted. */

/** POST /jobs/{id}/close: stop taking applications (can be reopened). */

/** POST /jobs/{id}/reopen */

function change_job_status(array $p, string $from, string $to, string $wrongStateMessage): array
{
    $user = require_user(['employer']);
    $id = (int) $p['id'];
    if ($to === 'open') {
        require_verified_employer($user);
    }
    transaction(function () use ($user, $id, $from, $to, $wrongStateMessage) {
        $job = row('SELECT job_status, slots FROM job_postings WHERE job_id = ? AND employer_id = ? FOR UPDATE', [$id, $user['employer_id']]);
        if ($job === null || $job['job_status'] === 'deleted') {
            fail(404, 'Job not found.');
        }
        if ($job['job_status'] === 'removed') {
            fail(409, 'An admin removed this job. Only an admin can restore it.');
        }
        if ($job['job_status'] !== $from) {
            fail(409, $wrongStateMessage);
        }
        if ($to === 'open' && slots_taken($id) >= (int) $job['slots']) {
            fail(409, 'All slots for this job are filled.');
        }
        q('UPDATE job_postings SET job_status = ? WHERE job_id = ?', [$to, $id]);
    });
    return fmt_job(job_overview($id));
}

/**
 * POST /jobs/{id}/apply  (students)
 * Checks, in order: job is open and its employer is verified + active; slots left;
 * not already applied (a withdrawn application is re-used); fewer than 2 pending.
 */
