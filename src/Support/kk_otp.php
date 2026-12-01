<?php
/**
 * One-time codes (SMS OTP) and simple rate limits.
 *
 * Rules (numbers come from config.php "otp"):
 *  - 6 random digits from random_int() (cryptographically secure)
 *  - only password_hash() of the code is stored
 *  - expires after 5 minutes, works once, 5 wrong tries then it is burned
 *  - a new code invalidates every older code of that account
 *  - 60 s between codes, at most 5 codes per account per hour
 */

/** "sms" or "email": where codes are sent (KK_OTP_CHANNEL). */
function otp_channel(): string
{
    $c = strtolower((string) kk_config('otp_channel'));
    return in_array($c, ['email', 'sms'], true) ? $c : 'none';
}

/**
 * How a code of this kind is delivered.
 * Password codes ("reset" = forgot password, "change" = change password) ALWAYS go by e-mail,
 * even when sign-up verification (KK_OTP_CHANNEL) is off.
 */
function otp_channel_for(string $purpose): string
{
    return in_array($purpose, ['reset', 'change'], true) ? 'email' : otp_channel();
}

/**
 * The e-mail address this person's codes go to, or null when there is none.
 * An admin's codes go to the recovery address from .env, never to the log-in e-mail:
 * the default admin@gmail.com is not a mailbox the site owner controls.
 */
function otp_email_for(array $user): ?string
{
    if (($user['role'] ?? '') !== 'admin') {
        return $user['email'];
    }
    $recovery = strtolower(trim((string) kk_config('admin_recovery_email')));
    return filter_var($recovery, FILTER_VALIDATE_EMAIL) ? $recovery : null;
}

/** Where this person's code goes, masked for the screen ("+63 9** *** 4567" or "ju****@gmail.com"), or null. */
function otp_destination(array $user, string $purpose = 'verify'): ?string
{
    if (otp_channel_for($purpose) === 'email') {
        $to = otp_email_for($user);
        return $to === null ? null : email_mask($to);
    }
    return !empty($user['mobile_number']) ? mobile_mask($user['mobile_number']) : null;
}

function otp_cfg(string $key): int
{
    $defaults = ['length' => 6, 'ttl_seconds' => 300, 'resend_seconds' => 60, 'max_attempts' => 5,
                 'max_per_hour' => 5, 'pending_minutes' => 30, 'reset_minutes' => 10];
    return (int) ((kk_config('otp') ?? [])[$key] ?? $defaults[$key]);
}

/** Seconds until this account may ask for another code (0 = now). */
function otp_resend_wait(int $userId, string $purpose = 'verify'): int
{
    // 60 s between codes of the same kind; the hourly cap counts every code of the account.
    $age = val('SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM mobile_otps WHERE user_id = ? AND purpose = ? ORDER BY otp_id DESC LIMIT 1', [$userId, $purpose]);
    $wait = $age === null ? 0 : max(0, otp_cfg('resend_seconds') - (int) $age);

    $count = (int) val('SELECT COUNT(*) FROM mobile_otps WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$userId]);
    if ($count >= otp_cfg('max_per_hour')) {
        $hourWait = (int) val(
            'SELECT TIMESTAMPDIFF(SECOND, NOW(), MIN(created_at) + INTERVAL 1 HOUR) FROM mobile_otps
             WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$userId]);
        $wait = max($wait, $hourWait, 1);
    }
    return $wait;
}

/** What the OTP page needs to know. Never contains the code. */
function otp_payload(array $user, string $purpose = 'verify'): array
{
    $active = row(
        'SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS expires_in, attempts FROM mobile_otps
         WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL AND invalidated_at IS NULL AND expires_at > NOW()
         ORDER BY otp_id DESC LIMIT 1',
        [$user['user_id'], $purpose]
    );
    $where = otp_destination($user, $purpose);
    return [
        'role'          => $user['role'],
        'channel'       => otp_channel_for($purpose),     // "sms" or "email"
        'has_mobile'    => $where !== null,               // false only for an old SMS account without a number
        'mobile_masked' => $where,                        // masked number or e-mail address
        'code_length'   => otp_cfg('length'),
        'expires_in'    => $active ? max(0, (int) $active['expires_in']) : null,   // null = no usable code right now
        'attempts_left' => $active ? max(0, otp_cfg('max_attempts') - (int) $active['attempts']) : null,
        'resend_in'     => otp_resend_wait((int) $user['user_id'], $purpose),
    ];
}

/**
 * Creates a new code for the account's current mobile number and texts it.
 * Returns ['ok' => true] or ['ok' => false, 'status' => 429|502|422, 'message' => '...'].
 * $ignoreCooldown is only used right after the person corrects their number.
 */
function otp_issue(int $userId, bool $ignoreCooldown = false, string $purpose = 'verify'): array
{
    $channel = otp_channel_for($purpose);
    $local = kk_config('app_env') === 'local';      // on your own computer the message also says how to fix it
    $result = transaction(function () use ($userId, $ignoreCooldown, $purpose, $channel, $local) {
        // Locking the user row makes two quick clicks wait for each other (no duplicate SMS).
        $who = row('SELECT mobile_number, email, full_name, role FROM users WHERE user_id = ? FOR UPDATE', [$userId]);
        $mobile = $who['mobile_number'];
        if ($mobile === null && $channel === 'sms') {
            return ['ok' => false, 'status' => 422, 'message' => 'Please enter your mobile number first.'];
        }
        $emailTo = $channel === 'email' ? otp_email_for($who) : null;
        if ($channel === 'email' && $emailTo === null) {
            return ['ok' => false, 'status' => 503, 'message' => 'Codes for the admin account have nowhere to go yet.'
                . ($local ? ' Add KK_ADMIN_RECOVERY_EMAIL (or GMAIL_ADDRESS) to .env.' : ' Please contact the system administrator.')];
        }
        if ($channel === 'email' && !mail_ready()) {
            return ['ok' => false, 'status' => 503, 'message' => 'Sending codes by e-mail is not set up yet.'
                . ($local ? ' Add GMAIL_ADDRESS and GMAIL_APP_PASSWORD to .env, then run: php bin/mail-test.php'
                          : ' Please contact the KitaKita admin.')];
        }
        $wait = otp_resend_wait($userId, $purpose);
        $count = (int) val('SELECT COUNT(*) FROM mobile_otps WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$userId]);
        $hourCapHit = $count >= otp_cfg('max_per_hour');
        if ($wait > 0 && (!$ignoreCooldown || $hourCapHit)) {
            return ['ok' => false, 'status' => 429, 'retry_in' => $wait, 'message' => $hourCapHit
                ? 'You have requested too many codes. Please try again in ' . (int) ceil($wait / 60) . ' minute(s).'
                : "Please wait $wait seconds before requesting a new code."];
        }

        q('UPDATE mobile_otps SET invalidated_at = NOW() WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL AND invalidated_at IS NULL', [$userId, $purpose]);

        $length = otp_cfg('length');
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        q('INSERT INTO mobile_otps (user_id, mobile_number, purpose, code_hash, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? SECOND)',
            [$userId, (string) $mobile, $purpose, password_make($code), otp_cfg('ttl_seconds')]);
        return ['ok' => true, 'otp_id' => insert_id(), 'mobile' => $mobile, 'email' => $emailTo, 'name' => $who['full_name'], 'code' => $code];
    });
    if (!$result['ok']) {
        return $result;
    }

    $minutes = (int) ceil(otp_cfg('ttl_seconds') / 60);
    $sent = $channel === 'email'
        ? mail_send_otp($result['email'], $result['name'], $result['code'], $minutes, $purpose)
        : sms_send_otp($result['mobile'], $result['code'], $minutes, $purpose);
    unset($result['code']);
    if (!$sent) {
        // Not delivered: remove it so it neither works nor counts against the cooldown.
        q('DELETE FROM mobile_otps WHERE otp_id = ?', [$result['otp_id']]);
        $why = $channel === 'email' && $local && mail_last_error() ? ' (' . mail_last_error() . ')' : '';
        return ['ok' => false, 'status' => 502, 'message' => 'We could not send the ' . ($channel === 'email' ? 'e-mail' : 'SMS') . ' right now. Please try again in a moment.' . $why];
    }
    return ['ok' => true];
}

/**
 * Checks a code. On success the code is used up and the mobile number is marked verified.
 * Returns ['ok' => true] or ['ok' => false, 'message' => '...', 'attempts_left' => n|null].
 */
function otp_verify(int $userId, string $code, string $purpose = 'verify'): array
{
    return transaction(function () use ($userId, $code, $purpose) {
        $mobile = val('SELECT mobile_number FROM users WHERE user_id = ? FOR UPDATE', [$userId]);
        $otp = row(
            'SELECT otp_id, mobile_number, code_hash, attempts, expires_at <= NOW() AS expired FROM mobile_otps
             WHERE user_id = ? AND purpose = ? AND consumed_at IS NULL AND invalidated_at IS NULL
             ORDER BY otp_id DESC LIMIT 1 FOR UPDATE',
            [$userId, $purpose]
        );
        $burn = fn() => q('UPDATE mobile_otps SET invalidated_at = NOW() WHERE otp_id = ?', [$otp['otp_id']]);

        // SMS codes are tied to the number they were sent to (changing the number burns them).
        $wrongNumber = otp_channel_for($purpose) === 'sms' && $otp !== null && $otp['mobile_number'] !== $mobile;
        if ($otp === null || $wrongNumber) {
            if ($otp !== null) {
                $burn();
            }
            return ['ok' => false, 'attempts_left' => null, 'message' => 'There is no active code. Tap "Resend OTP" to get a new one.'];
        }
        if ((int) $otp['expired'] === 1) {
            $burn();
            return ['ok' => false, 'attempts_left' => null, 'message' => 'This code has expired. Tap "Resend OTP" to get a new one.'];
        }
        $max = otp_cfg('max_attempts');
        if ((int) $otp['attempts'] >= $max) {
            $burn();
            return ['ok' => false, 'attempts_left' => 0, 'message' => 'Too many incorrect attempts. Please request a new code.'];
        }
        if (!password_matches($code, $otp['code_hash'])) {
            $attempts = (int) $otp['attempts'] + 1;
            q('UPDATE mobile_otps SET attempts = ? WHERE otp_id = ?', [$attempts, $otp['otp_id']]);
            $left = $max - $attempts;
            if ($left <= 0) {
                $burn();
                return ['ok' => false, 'attempts_left' => 0, 'message' => 'Too many incorrect attempts. Please request a new code.'];
            }
            return ['ok' => false, 'attempts_left' => $left,
                    'message' => "Incorrect code. You have $left attempt" . ($left === 1 ? '' : 's') . ' left.'];
        }

        q('UPDATE mobile_otps SET consumed_at = NOW() WHERE otp_id = ?', [$otp['otp_id']]);
        if ($purpose === 'verify') {
            q('UPDATE users SET mobile_verified_at = NOW() WHERE user_id = ?', [$userId]);
        }
        return ['ok' => true];
    });
}

/* ------------------------------ rate limits ------------------------------ */

/** Short, non-reversible key for the caller's IP address (REMOTE_ADDR only; proxy headers can be faked). */
function client_key(): string
{
    return substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli')), 0, 32);
}

/**
 * Allows at most $max calls of $name per IP in $windowSeconds, otherwise stops with 429.
 * Example: throttle('login', 30, 900, 'Too many log in attempts...');
 */
function throttle(string $name, int $max, int $windowSeconds, string $message): void
{
    $bucket = $name . ':' . client_key();
    if (random_int(1, 200) === 1) {
        q('DELETE FROM auth_throttle WHERE hit_at < NOW() - INTERVAL 1 DAY');
    }
    $count = (int) val('SELECT COUNT(*) FROM auth_throttle WHERE bucket = ? AND hit_at > NOW() - INTERVAL ? SECOND', [$bucket, $windowSeconds]);
    if ($count >= $max) {
        fail(429, $message);
    }
    q('INSERT INTO auth_throttle (bucket) VALUES (?)', [$bucket]);
}
