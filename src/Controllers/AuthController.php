<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class AuthController extends Controller
{
    /** GET /auth/csrf: the CSRF token for this browser's session. */
    public function csrf(Request $request)
    {
        return ['csrf_token' => csrf_token()];
    }

    public function register(Request $request)
    {
        $p = $request->params();
        $in = json_body();
        $role = $in['role'] ?? null;
        if (!in_array($role, ['student', 'employer'], true)) {
            fail(422, 'Choose whether you are a student or an employer.', ['role' => 'Must be "student" or "employer".']);
        }
        if (!array_key_exists('mobile_number', $in) && array_key_exists('contact_number', $in)) {
            $in['mobile_number'] = $in['contact_number'];
        }
        throttle('register', 10, 3600, 'Too many sign-ups from this network. Please try again later.');
    
        $v = new InputValidator($in);
        $email = $v->email();
        $password = $v->password();
        $mobile = $v->mobile('mobile_number');
        $school = $course = $employerName = $bio = $type = $fullName = null;
    
        if ($role === 'student') {
            $fullName = $v->text('full_name', 3, 100);
            $school = $v->text('school', 1, 150);
            $course = $v->text('course', 1, 100);
        } else {
            $employerName = $v->text('employer_name', 3, 100);
            $bio = $v->text('bio', 1, 500, true, true);
            $type = $v->enum('employer_type', EMPLOYER_TYPES, false, 'small_business');
            $fullName = $v->text('full_name', 3, 100, false);
        }
    
        // Server-side repeat of every check the form does live.
        $status = 422;
        if ($email !== null && ($problem = email_problem($email)) !== null) {
            $v->errors['email'] = $problem;
            $status = $problem === EMAIL_MSG_TAKEN ? 409 : 422;
        }
        if ($mobile !== null && mobile_taken($mobile)) {
            $v->errors['mobile_number'] = MOBILE_MSG_TAKEN;
            $status = 409;
        }
        if ($v->errors) {
            $first = reset($v->errors);
            fail($status, count($v->errors) === 1 ? $first : 'Please fix the highlighted fields.', $v->errors);
        }
    
        if ($role === 'employer' && $fullName === null) {
            $fullName = $employerName;        // the form only asks for the business name
        }
        $hash = password_make($password);
        // Employers' contact number is shown to students they hire, so it starts as the verified mobile.
        // Students keep contact_number empty (as before) so the SMS number is not shown to employers.
        $contact = $role === 'employer' ? mobile_display($mobile) : null;
    
        try {
            $userId = transaction(function () use ($role, $fullName, $email, $hash, $contact, $mobile, $school, $course, $employerName, $bio, $type) {
                q('INSERT INTO users (full_name, email, password_hash, contact_number, mobile_number, role) VALUES (?, ?, ?, ?, ?, ?)',
                    [$fullName, $email, $hash, $contact, $mobile, $role]);
                $id = insert_id();
                if ($role === 'student') {
                    q('INSERT INTO student_profiles (user_id, school, course) VALUES (?, ?, ?)', [$id, $school, $course]);
                } else {
                    q('INSERT INTO employer_profiles (user_id, employer_name, employer_type, bio) VALUES (?, ?, ?, ?)',
                        [$id, $employerName, $type, $bio]);
                }
                return $id;
            });
        } catch (PDOException $e) {
            if (is_duplicate($e)) {               // someone registered the same email/number a moment ago
                $isMobile = str_contains((string) ($e->errorInfo[2] ?? ''), 'uq_users_mobile');
                fail(409, $isMobile ? MOBILE_MSG_TAKEN : EMAIL_MSG_TAKEN,
                    $isMobile ? ['mobile_number' => MOBILE_MSG_TAKEN] : ['email' => EMAIL_MSG_TAKEN]);
            }
            throw $e;
        }
    
        if (otp_channel() === 'none') {
            // Verification codes are off: the account is active right away and the person is logged in.
            q('UPDATE users SET mobile_verified_at = NOW() WHERE user_id = ?', [$userId]);
            start_login($userId);
            response_status(201);
            return [
                'user_id' => $userId, 'role' => $role, 'verification_required' => false,
                'message' => 'Account created! Welcome to KitaKita.',
                'user'    => fmt_user(load_user($userId)),
            ];
        }
    
        start_pending_verification($userId);
        $sent = otp_issue($userId);
        $user = load_user($userId);
    
        response_status(201);
        return [
            'user_id'               => $userId,
            'role'                  => $role,
            'verification_required' => true,
            'sms_sent'              => $sent['ok'],
            'message'               => $sent['ok']
                ? 'Account created! We sent a 6-digit code to ' . otp_destination($user) . '.'
                : 'Account created, but we could not send the code yet. Tap "Resend OTP" in a moment.',
            'verification'          => otp_payload($user),
        ];
    }

    public function checkEmail(Request $request)
    {
        $p = $request->params();
        throttle('check', 120, 600, 'Too many checks. Please wait a few minutes.');
        $problem = email_problem(query_text('email'));
        return ['valid' => $problem === null, 'message' => $problem];
    }

    public function checkMobile(Request $request)
    {
        $p = $request->params();
        throttle('check', 120, 600, 'Too many checks. Please wait a few minutes.');
        $mobile = mobile_normalize(query_text('mobile'));
        if ($mobile === null) {
            return ['valid' => false, 'message' => MOBILE_MSG_INVALID, 'display' => null];
        }
        if (mobile_taken($mobile)) {
            return ['valid' => false, 'message' => MOBILE_MSG_TAKEN, 'display' => null];
        }
        return ['valid' => true, 'message' => null, 'display' => mobile_display($mobile)];
    }

    public function login(Request $request)
    {
        $p = $request->params();
        $in = json_body();
        // Both fields are required, plain strings of a sane length.
        $valid = is_string($in['email'] ?? null) && $in['email'] !== '' && mb_strlen($in['email']) <= 150
            && is_string($in['password'] ?? null) && $in['password'] !== '' && mb_strlen($in['password']) <= 200
            && (($in['role'] ?? null) === null || in_array($in['role'], ['student', 'employer', 'admin'], true));
        if (!$valid) {
            fail(422, 'Please enter your email and password.');
        }
        $email = strtolower(trim($in['email']));
        $password = $in['password'];
        $role = $in['role'] ?? null;
        throttle('login', 30, 900, 'Too many log in attempts from this network. Please wait a few minutes and try again.');
    
        $account = row(
            'SELECT user_id, role, account_status, password_hash, failed_login_attempts, mobile_number, mobile_verified_at,
                    (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
                    TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS lock_left
             FROM users WHERE email = ?',
            [$email]
        );
        // Always run password_verify, even for unknown emails, so response time doesn't reveal which emails exist.
        $passwordOk = password_matches($password, $account['password_hash'] ?? DUMMY_HASH);
        $login = (array) kk_config('login', []);
        $lockMinutes = (int) ($login['lock_minutes'] ?? 15);
    
        if ($account !== null && (int) $account['is_locked'] === 1) {
            $minutes = max(1, (int) ceil((int) $account['lock_left'] / 60));
            fail(423, "This account is temporarily locked because of too many failed log in attempts. Please try again in $minutes minute" . ($minutes === 1 ? '' : 's') . '.');
        }
        if ($account === null || !$passwordOk) {
            if ($account !== null) {
                $failures = (int) $account['failed_login_attempts'] + 1;
                if ($failures >= (int) ($login['max_failures'] ?? 5)) {
                    q('UPDATE users SET failed_login_attempts = 0, locked_until = NOW() + INTERVAL ? MINUTE WHERE user_id = ?',
                        [$lockMinutes, $account['user_id']]);
                    log_activity('auth.locked', 'user', (int) $account['user_id'], 'Too many failed log in attempts', (int) $account['user_id']);
                    fail(423, "Too many failed log in attempts. This account is locked for $lockMinutes minutes.");
                }
                q('UPDATE users SET failed_login_attempts = ? WHERE user_id = ?', [$failures, $account['user_id']]);
            }
            fail(401, 'Incorrect email or password.');
        }
        if ((int) $account['failed_login_attempts'] > 0) {
            q('UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE user_id = ?', [$account['user_id']]);
        }
        // The log in page only knows whether the person chose "Job Seeker" or "Employer". Admins type their
        // e-mail into either form; a job seeker in the employer form (or the reverse) gets a clear hint.
        if (is_string($role) && $role !== '' && $account['role'] !== $role && $account['role'] !== 'admin') {
            $label = $account['role'] === 'student' ? 'a job seeker' : 'an employer';
            fail(403, "This email belongs to $label account. Please go back and choose \"Log in as " . ($account['role'] === 'student' ? 'Job Seeker' : 'Employer') . '".');
        }
        if (password_outdated($account['password_hash'])) {
            q('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_make($password), $account['user_id']]);
        }
    
        $userId = (int) $account['user_id'];
        $user = load_user($userId);
        if (!mobile_verified($user)) {
            start_pending_verification($userId);
            $message = 'Please verify your account to finish logging in.';
            if (otp_destination($user) === null) {
                $message = 'Please add and verify your mobile number to finish logging in.';
            } elseif (otp_payload($user)['expires_in'] === null) {
                $sent = otp_issue($userId);          // no usable code yet: send one (cooldown still applies)
                if ($sent['ok']) {
                    $message = 'We sent a 6-digit code to ' . otp_destination($user) . '.';
                }
            }
            return ['verification_required' => true, 'message' => $message, 'verification' => otp_payload($user)];
        }
    
        start_login($userId);
        log_activity('auth.login', 'user', $userId, null, $userId);
        return ['user' => fmt_user($user)];
    }

    public function logout(Request $request)
    {
        $p = $request->params();
        end_session();
        return ['logged_out' => true];
    }

    public function me(Request $request)
    {
        $p = $request->params();
        return ['user' => fmt_user(require_user([], true))];
    }
}
