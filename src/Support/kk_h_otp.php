<?php
/**
 * SMS OTP verification of the mobile number.
 *
 * Only the browser that just signed up, or that logged in with the right password but an
 * unverified number, can use these (see start_pending_verification() in auth.php).
 */

/** The account waiting for verification, or 401. */
function require_pending(): array
{
    $user = pending_user();
    if ($user === null) {
        fail(401, 'Your verification session has ended. Please log in again.');
    }
    return $user;
}

/** GET /auth/otp/status */

/** POST /auth/otp/verify   { otp: "123456" }  On success the person is logged in. */

/** POST /auth/otp/resend   (60-second cooldown; every older code stops working) */

/**
 * POST /auth/otp/change-mobile   { mobile_number }
 * For a mistyped number (or an older account with none). Old codes stop working
 * and a new code goes to the new number.
 */

/**
 * POST /auth/otp/change-email   { email }   (only when codes are sent by e-mail)
 * For a mistyped e-mail address: old codes stop working and a new code goes to the new address.
 */
