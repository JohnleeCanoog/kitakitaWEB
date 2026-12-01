<?php
/**
 * Who may do what. The user is re-loaded from the database on EVERY request, so suspending an
 * account or changing a verification status takes effect immediately.
 */

/** Loads a user plus whichever profile (student or employer) they have. */
function load_user(int $userId): ?array
{
    return row(
        'SELECT u.user_id, u.full_name, u.email, u.contact_number, u.mobile_number, u.mobile_verified_at,
                u.role, u.account_status, u.created_at, u.suspension_reason, u.id_number_last4, u.avatar_name,
                sp.student_id, sp.school, sp.course, sp.bio AS student_bio, sp.location_text AS student_location,
                sp.latitude AS student_lat, sp.longitude AS student_lng, sp.birth_date, sp.experience,
                ' . STUDENT_STATUS_SQL . ' AS student_verification, sp.verification_note AS student_note,
                sp.verification_expires_at AS student_expires,
                sp.profile_completed_at AS student_completed,
                ep.employer_id, ep.employer_name, ep.employer_type, ep.bio AS employer_bio, ep.verification_status,
                ep.contact_person, ep.address_region, ep.address_province, ep.address_city, ep.address_city_code,
                ep.address_barangay, ep.address_street, ep.latitude AS employer_lat, ep.longitude AS employer_lng,
                ep.verification_note AS employer_note, ep.profile_completed_at AS employer_completed
         FROM users u
         LEFT JOIN student_profiles  sp ON sp.user_id = u.user_id
         LEFT JOIN employer_profiles ep ON ep.user_id = u.user_id
         WHERE u.user_id = ?',
        [$userId]
    );
}

/** True when the account has an SMS-verified mobile number. Admins do not need one. */
function mobile_verified(array $user): bool
{
    if ($user['role'] === 'admin' || otp_channel() === 'none') {
        return true;                      // verification codes are switched off
    }
    // With e-mail codes (KK_OTP_CHANNEL=email) mobile_verified_at records when the code was confirmed.
    return !empty($user['mobile_verified_at']) && (otp_channel() === 'email' || !empty($user['mobile_number']));
}

/**
 * Handler guard. Returns the user, or stops with 401 / 403.
 * $roles = [] means any logged-in role.
 */
function require_user(array $roles = [], bool $allowSuspended = false): array
{
    $user = current_user();
    if ($user === null) {
        fail(401, 'Please log in to continue.');
    }
    if ($user['account_status'] === 'suspended' && !$allowSuspended) {
        // Restricted mode: the person stays logged in, but can only read why and send an appeal.
        fail(403, 'Your account is suspended. You can only see why and send an appeal from Account standing.', ['account' => 'suspended']);
    }
    if (!mobile_verified($user)) {
        // e.g. logged in before mobile verification existed: move them to the OTP step.
        start_pending_verification((int) $user['user_id']);
        fail(403, 'Please verify your mobile number to continue.', ['verification' => 'mobile_unverified']);
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        fail(403, 'You do not have access to this.');
    }
    return $user;
}

