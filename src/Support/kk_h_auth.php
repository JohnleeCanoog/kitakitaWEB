<?php
/**
 * Accounts: register, log in, log out, who am I, change password.
 */

/** A real bcrypt hash used to keep login timing the same when the email does not exist. */
const DUMMY_HASH = '$2y$10$VsL5XsJmW.ReRFbSksY7oucJljBiEYjw3m3wyA.nU3jZD8gKyF9pS';

const EMPLOYER_TYPES = ['small_business', 'household', 'organization', 'other'];

/**
 * POST /auth/register
 * Student:  { role:"student",  full_name, school, course, email, password, mobile_number }
 * Employer: { role:"employer", employer_name, mobile_number, bio, email, password,
 *             employer_type?, full_name? }
 * (contact_number is still accepted as another name for mobile_number.)
 *
 * The e-mail must have a valid format, a real domain with MX records, not be a throw-away
 * address, and not be used by any account. The mobile number must be a Philippine mobile
 * number that no other account uses. The new account cannot log in until the 6-digit SMS
 * code is verified: the response says verification_required and the browser is put in
 * the "waiting for OTP" state (see handlers/otp.php).
 */

/** GET /auth/check-email?email=...   Live check for the sign-up form: { valid, message } */

/** GET /auth/check-mobile?mobile=...   { valid, message, display } */

/**
 * POST /auth/login   { email, password, role? }
 * When "role" is sent it must match the account (the web page has Student / Employer / Admin tabs).
 *
 * - 5 wrong passwords in a row lock the account for 15 minutes (config "login").
 * - A student/employer whose mobile number is not verified is NOT logged in: the response is
 *   { verification_required: true, verification: {...} } and the browser goes to the OTP page.
 * - Admin accounts never need a mobile number.
 */

/** POST /auth/logout */

/** GET /auth/me: the current user (401 when not logged in). */

/** POST /me/password   { current_password, new_password } */
