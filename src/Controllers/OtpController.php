<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class OtpController extends Controller
{
    public function otpStatus(Request $request)
    {
        $p = $request->params();
        return otp_payload(require_pending());
    }

    public function otpVerify(Request $request)
    {
        $p = $request->params();
        $user = require_pending();
        throttle('otp-verify', 30, 600, 'Too many attempts from this network. Please wait a few minutes.');
        $in = json_body();
        $code = is_string($in['otp'] ?? null) ? preg_replace('/\s+/', '', $in['otp']) : (is_int($in['otp'] ?? null) ? (string) $in['otp'] : '');
        $length = otp_cfg('length');
        if (!preg_match('/^\d{' . $length . '}$/', $code)) {
            fail(422, "Please enter the $length-digit code we sent you.", ['otp' => "Enter all $length digits."]);
        }
    
        $result = otp_verify((int) $user['user_id'], $code);
        if (!$result['ok']) {
            fail(422, $result['message'], ['otp' => $result['message']]);
        }
    
        start_login((int) $user['user_id']);
        $fresh = load_user((int) $user['user_id']);
        return [
            'verified' => true,
            'message'  => $fresh['role'] === 'employer'
                ? 'Account verified! An admin will review your business before you can post jobs.'
                : 'Account verified! Welcome to KitaKita.',
            'user'     => fmt_user($fresh),
        ];
    }

    public function otpResend(Request $request)
    {
        $p = $request->params();
        $user = require_pending();
        throttle('otp-send', 10, 600, 'Too many code requests from this network. Please wait a few minutes.');
        $result = otp_issue((int) $user['user_id']);
        if (!$result['ok']) {
            fail($result['status'], $result['message']);
        }
        return ['message' => 'A new code was sent to ' . otp_destination($user) . '.', 'verification' => otp_payload($user)];
    }

    public function otpChangeMobile(Request $request)
    {
        $p = $request->params();
        $user = require_pending();
        throttle('otp-send', 10, 600, 'Too many code requests from this network. Please wait a few minutes.');
        $v = new InputValidator(json_body());
        $mobile = $v->mobile('mobile_number');
        $v->done();
    
        if ($mobile === $user['mobile_number']) {
            fail(422, 'That is already the number on your account. Use "Resend OTP" if the code did not arrive.',
                ['mobile_number' => 'Same as the current number.']);
        }
        if (mobile_taken($mobile, (int) $user['user_id'])) {
            fail(409, MOBILE_MSG_TAKEN, ['mobile_number' => MOBILE_MSG_TAKEN]);
        }
        try {
            transaction(function () use ($user, $mobile) {
                q('UPDATE users SET mobile_number = ?, mobile_verified_at = NULL WHERE user_id = ?', [$mobile, $user['user_id']]);
                if ($user['role'] === 'employer') {       // employers' public contact number follows the verified one
                    q('UPDATE users SET contact_number = ? WHERE user_id = ?', [mobile_display($mobile), $user['user_id']]);
                }
                q('UPDATE mobile_otps SET invalidated_at = NOW() WHERE user_id = ? AND consumed_at IS NULL AND invalidated_at IS NULL',
                    [$user['user_id']]);
            });
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                fail(409, MOBILE_MSG_TAKEN, ['mobile_number' => MOBILE_MSG_TAKEN]);
            }
            throw $e;
        }
    
        $fresh = load_user((int) $user['user_id']);
        $result = otp_issue((int) $user['user_id'], true);   // a corrected number does not wait for the 60 s cooldown
        return [
            'message'      => $result['ok']
                ? 'Mobile number updated. We sent a new code to ' . mobile_mask($mobile) . '.'
                : 'Mobile number updated. ' . $result['message'],
            'sms_sent'     => $result['ok'],
            'verification' => otp_payload($fresh),
        ];
    }

    public function otpChangeEmail(Request $request)
    {
        $p = $request->params();
        $user = require_pending();
        if (otp_channel() !== 'email') {
            fail(409, 'Codes are sent by SMS. Change your mobile number instead.');
        }
        throttle('otp-send', 10, 600, 'Too many code requests from this network. Please wait a few minutes.');
        $in = json_body();
        $email = email_normalize(is_string($in['email'] ?? null) ? $in['email'] : null);
        if ($email === null) {
            fail(422, EMAIL_MSG_INVALID, ['email' => EMAIL_MSG_INVALID]);
        }
        if ($email === $user['email']) {
            fail(422, 'That is already the e-mail on your account. Use "Resend OTP" if the code did not arrive (check Spam too).',
                ['email' => 'Same as the current e-mail.']);
        }
        $problem = email_problem($email);
        if ($problem !== null) {
            fail($problem === EMAIL_MSG_TAKEN ? 409 : 422, $problem, ['email' => $problem]);
        }
        try {
            transaction(function () use ($user, $email) {
                q('UPDATE users SET email = ?, mobile_verified_at = NULL WHERE user_id = ?', [$email, $user['user_id']]);
                q('UPDATE mobile_otps SET invalidated_at = NOW() WHERE user_id = ? AND consumed_at IS NULL AND invalidated_at IS NULL', [$user['user_id']]);
            });
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                fail(409, EMAIL_MSG_TAKEN, ['email' => EMAIL_MSG_TAKEN]);
            }
            throw $e;
        }
        $fresh = load_user((int) $user['user_id']);
        $result = otp_issue((int) $user['user_id'], true);
        return [
            'message'      => $result['ok'] ? 'E-mail updated. We sent a new code to ' . email_mask($email) . '.' : 'E-mail updated. ' . $result['message'],
            'sms_sent'     => $result['ok'],
            'verification' => otp_payload($fresh),
        ];
    }
}
