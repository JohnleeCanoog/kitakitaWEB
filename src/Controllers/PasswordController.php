<?php

namespace App\Controllers;

use App\Core\Request;
use InputValidator;

/**
 * Passwords are only ever changed after a 6-digit code that was e-mailed to the account's owner:
 *
 *   Forgot password (not logged in)            Change password (logged in: job seeker, employer, admin)
 *   1. POST /auth/password/forgot  { email }   1. POST /me/password/code
 *   2. POST /auth/password/verify  { otp }     2. POST /me/password  { otp, new_password }
 *   3. POST /auth/password/reset   { new_password }
 *
 * Codes: 6 random digits, stored only as a hash, valid 5 minutes, usable once, 5 wrong tries,
 * 60 seconds between codes and 5 codes an hour. After the password changes, every other browser
 * of that account is logged out, the owner is notified, and the action goes to the activity log.
 */
class PasswordController extends Controller
{
    /** The 6-digit code from the request, or '' when it is not 6 digits. */
    private function code(array $in): string
    {
        $code = is_string($in['otp'] ?? null) ? preg_replace('/\s+/', '', $in['otp']) : '';
        return preg_match('/^\d{' . otp_cfg('length') . '}$/', $code) ? $code : '';
    }

    /**
     * Saves the new password (bcrypt hash) and closes the door behind it.
     * $keepThisBrowser: true for "change password" (stay logged in here), false for "forgot password".
     */
    private function savePassword(array $user, string $password, string $action, bool $keepThisBrowser): void
    {
        $uid = (int) $user['user_id'];
        q('UPDATE users SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE user_id = ?', [password_make($password), $uid]);

        // Whoever knew the old password is logged out everywhere (session hijacking / shared computers).
        if ($keepThisBrowser) {
            session_regenerate();
            q('DELETE FROM sessions WHERE user_id = ? AND id <> ?', [$uid, session_id()]);
        } else {
            q('DELETE FROM sessions WHERE user_id = ?', [$uid]);
        }

        notify($uid, 'Password changed', 'Your password was changed using a code sent to your e-mail. If this was not you, use "Forgot password?" right away.');
        $to = otp_email_for($user);
        if ($to !== null) {
            mail_send_notice($to, $user['full_name'], 'Your KitaKita password was changed',
                'The password of your KitaKita account (' . $user['email'] . ') was changed on ' . date('F j, Y \a\t g:i A') . '. '
                . 'If this was you, you can ignore this e-mail. If it was not you, open KitaKita, choose "Forgot password?" and set a new password right away.');
        }
        log_activity($action, 'user', $uid, null, $uid);
    }

    /* ------------------------------ forgot password (not logged in) ------------------------------ */

    /** POST /auth/password/forgot { email }: e-mails a code and starts a reset session in this browser. */
    public function passwordForgot(Request $request)
    {
        throttle('forgot', 10, 900, 'Too many reset requests from this network. Please wait a few minutes.');
        $in = json_body();
        $email = email_normalize(is_string($in['email'] ?? null) ? $in['email'] : null);
        if ($email === null) {
            fail(422, EMAIL_MSG_INVALID, ['email' => EMAIL_MSG_INVALID]);
        }
        $user = row('SELECT user_id FROM users WHERE email = ?', [$email]);
        if ($user === null) {
            fail(404, 'We could not find an account with that email.', ['email' => 'No account uses this email.']);
        }

        session_regenerate();
        session_forget('reset_ok');
        session_put(['reset_uid' => (int) $user['user_id'], 'reset_since' => time()]);
        $sent = otp_issue((int) $user['user_id'], false, 'reset');
        if (!$sent['ok'] && $sent['status'] !== 429) {
            session_forget(['reset_uid', 'reset_since']);
            fail($sent['status'], $sent['message']);
        }
        $full = load_user((int) $user['user_id']);
        return [
            // 429 = a code was sent less than a minute ago: it is still good, so the code page opens anyway.
            'message'      => $sent['ok'] ? 'We sent a 6-digit code to ' . otp_destination($full, 'reset') . '.' : $sent['message'],
            'verification' => otp_payload($full, 'reset'),
        ];
    }

    /** POST /auth/password/resend */
    public function passwordResend(Request $request)
    {
        $user = reset_user();
        throttle('otp-send', 10, 600, 'Too many code requests from this network. Please wait a few minutes.');
        $sent = otp_issue((int) $user['user_id'], false, 'reset');
        if (!$sent['ok']) {
            fail($sent['status'], $sent['message']);
        }
        session_forget('reset_ok');
        return ['message' => 'A new code was sent to ' . otp_destination($user, 'reset') . '.', 'verification' => otp_payload($user, 'reset')];
    }

    /** POST /auth/password/verify { otp }: checks the code; only then may a new password be set. */
    public function passwordVerify(Request $request)
    {
        $user = reset_user();
        throttle('otp-verify', 30, 600, 'Too many attempts from this network. Please wait a few minutes.');
        $code = $this->code(json_body());
        if ($code === '') {
            fail(422, 'Enter the 6-digit code we sent you.', ['otp' => 'Enter the 6-digit code we sent you.']);
        }
        $result = otp_verify((int) $user['user_id'], $code, 'reset');
        if (!$result['ok']) {
            fail(422, $result['message'], ['otp' => $result['message']]);
        }
        session_put(['reset_ok' => time()]);
        return ['verified' => true, 'minutes' => otp_cfg('reset_minutes')];
    }

    /**
     * POST /auth/password/reset { new_password }         after /verify (the normal flow), or
     *                           { otp, new_password }    code and password in one request.
     */
    public function passwordReset(Request $request)
    {
        $user = reset_user();
        throttle('otp-verify', 30, 600, 'Too many attempts from this network. Please wait a few minutes.');
        $in = json_body();
        $v = new InputValidator($in);
        $password = $v->password('new_password');

        $okAt = session_get('reset_ok');
        $verified = is_int($okAt) && time() - $okAt <= otp_cfg('reset_minutes') * 60;
        if (is_int($okAt) && !$verified) {
            session_forget(['reset_uid', 'reset_since', 'reset_ok']);
            fail(401, 'You took too long to set the new password. Please start again.');
        }
        $code = '';
        if (!$verified) {
            $code = $this->code($in);
            if ($code === '') {
                $v->errors['otp'] = 'Enter the 6-digit code we sent you.';
            }
        }
        $v->done();

        if (!$verified) {
            $result = otp_verify((int) $user['user_id'], $code, 'reset');
            if (!$result['ok']) {
                fail(422, $result['message'], ['otp' => $result['message']]);
            }
        }
        $this->savePassword($user, $password, 'password.reset', false);
        session_forget(['reset_uid', 'reset_since', 'reset_ok']);
        return ['message' => 'Password changed! You can log in with your new password.', 'email' => $user['email']];
    }

    /* ------------------------------ change password (logged in) ------------------------------ */

    /** POST /me/password/code: e-mails the code needed to change the password. */
    public function changeCode(Request $request)
    {
        $user = require_user();
        throttle('otp-send', 10, 600, 'Too many code requests from this network. Please wait a few minutes.');
        $sent = otp_issue((int) $user['user_id'], false, 'change');
        if (!$sent['ok'] && $sent['status'] !== 429) {
            fail($sent['status'], $sent['message']);
        }
        return [
            'message'      => $sent['ok'] ? 'We sent a 6-digit code to ' . otp_destination($user, 'change') . '.' : $sent['message'],
            'verification' => otp_payload($user, 'change'),
        ];
    }

    /** POST /me/password { otp, new_password } */
    public function changePassword(Request $request)
    {
        $user = require_user();
        throttle('otp-verify', 30, 600, 'Too many attempts from this network. Please wait a few minutes.');
        $in = json_body();
        $v = new InputValidator($in);
        $new = $v->password('new_password');
        $code = $this->code($in);
        if ($code === '') {
            $v->errors['otp'] = 'Enter the 6-digit code we sent to your e-mail.';
        }
        $v->done();

        if (password_matches($new, (string) val('SELECT password_hash FROM users WHERE user_id = ?', [$user['user_id']]))) {
            fail(422, 'Please fix the highlighted fields.', ['new_password' => 'Choose a password that is different from your current one.']);
        }
        $result = otp_verify((int) $user['user_id'], $code, 'change');
        if (!$result['ok']) {
            fail(422, $result['message'], ['otp' => $result['message']]);
        }
        $this->savePassword($user, $new, 'password.changed', true);
        return ['changed' => true, 'message' => 'Password changed. Your other devices were logged out.'];
    }
}
