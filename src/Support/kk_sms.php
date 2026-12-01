<?php
/**
 * Philippine mobile numbers + sending SMS (Semaphore).
 *
 * Numbers are stored in one format, +639171234567, so "0917 123 4567",
 * "+63 917-123-4567" and "9171234567" are all recognised as the same number.
 */

const MOBILE_MSG_INVALID = 'Please enter a valid Philippine mobile number (e.g. 0917 123 4567).';
const MOBILE_MSG_TAKEN   = 'This mobile number is already registered. Please use another mobile number.';

/** "+639171234567" or null when it is not a Philippine mobile number. */
function mobile_normalize($raw): ?string
{
    if (!is_string($raw)) {
        return null;
    }
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/^[0-9 +().\-]{10,20}$/', $raw)) {
        return null;
    }
    $digits = preg_replace('/\D/', '', $raw);
    if (preg_match('/^639\d{9}$/', $digits)) {
        return '+' . $digits;
    }
    if (preg_match('/^09\d{9}$/', $digits)) {
        return '+63' . substr($digits, 1);
    }
    if (preg_match('/^9\d{9}$/', $digits)) {
        return '+63' . $digits;
    }
    return null;
}

/** +639171234567 -> "0917 123 4567" (how Filipinos usually write it). */
function mobile_display(string $e164): string
{
    $local = '0' . substr($e164, 3);
    return substr($local, 0, 4) . ' ' . substr($local, 4, 3) . ' ' . substr($local, 7);
}

/** +639171234567 -> "+63 9** *** 4567" (safe to show on screen). */
function mobile_mask(string $e164): string
{
    return '+63 9** *** ' . substr($e164, -4);
}

function mobile_taken(string $e164, ?int $exceptUserId = null): bool
{
    return (bool) val('SELECT 1 FROM users WHERE mobile_number = ? AND user_id <> ? LIMIT 1', [$e164, $exceptUserId ?? 0]);
}

/**
 * Sends a one-time code by SMS. Returns true when the gateway accepted it.
 * The code is only ever placed in the outgoing message: it is never logged
 * (except by the "log" driver, which exists only for local testing).
 */
function sms_send_otp(string $e164, string $code, int $minutes, string $purpose = 'verify'): bool
{
    $sms = (array) kk_config('sms', []);
    $driver = strtolower((string) ($sms['driver'] ?? 'semaphore'));
    $what = $purpose === 'reset' ? 'password reset code' : 'verification code';
    $text = "Your KitaKita $what is {otp}. It expires in $minutes minutes. Never share this code with anyone.";

    if ($driver === 'log') {
        if (kk_config('app_env') !== 'local') {
            error_log('KitaKita SMS: the "log" driver is only allowed when KK_APP_ENV=local. Nothing was sent.');
            return false;
        }
        $dir = storage_path('logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $line = date('Y-m-d H:i:s') . "  to " . mobile_display($e164) . "  |  " . str_replace('{otp}', $code, $text) . PHP_EOL;
        return @file_put_contents($dir . '/sms-outbox.log', $line, FILE_APPEND | LOCK_EX) !== false;
    }

    if ($driver === 'textbee') {
        return textbee_send($sms, $e164, str_replace('{otp}', $code, $text));
    }
    if ($driver !== 'semaphore') {
        error_log("KitaKita SMS: unknown driver \"$driver\". Use textbee, semaphore or log.");
        return false;
    }
    return semaphore_send($sms, $e164, $code, $text);
}

/**
 * textbee.dev: your own Android phone (with the textbee app) sends the SMS using its SIM.
 * POST {base}/gateway/send-sms  header x-api-key  body { recipients: ["+639..."], message, deviceId? }
 * HTTP 200 = accepted and queued on the phone. Nothing about the code is logged.
 */
function textbee_send(array $sms, string $e164, string $message): bool
{
    $apiKey = (string) ($sms['textbee_key'] ?? '');
    if ($apiKey === '') {
        error_log('KitaKita SMS: TEXTBEE_API_KEY is not set. See .env.example.');
        return false;
    }
    if (!function_exists('curl_init')) {
        error_log('KitaKita SMS: the PHP cURL extension is off. Enable extension=curl in php.ini.');
        return false;
    }
    $body = ['recipients' => [$e164], 'message' => $message];
    if (!empty($sms['textbee_device'])) {
        $body['deviceId'] = (string) $sms['textbee_device'];
    }
    $ch = curl_init(rtrim((string) ($sms['textbee_url'] ?? 'https://api.textbee.dev/api/v1'), '/') . '/gateway/send-sms');
    $opts = [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json', 'x-api-key: ' . $apiKey],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => (int) ($sms['timeout'] ?? 15),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (!empty($sms['ca_bundle'])) {
        $opts[CURLOPT_CAINFO] = (string) $sms['ca_bundle'];
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($raw === false) {
        error_log('KitaKita SMS: could not reach textbee (' . curl_error($ch) . ')');
        return false;
    }
    $json = json_decode((string) $raw, true);
    if ($status >= 200 && $status < 300 && (($json['data']['success'] ?? false) === true)) {
        return true;
    }
    // The error text never contains the code (it is only in our request), so it is safe to log.
    $reason = is_array($json) ? (string) ($json['error'] ?? $json['message'] ?? '') : '';
    $hint = [401 => 'wrong or revoked API key', 404 => 'unknown device ID', 429 => 'daily/monthly limit of your textbee plan reached'][$status] ?? '';
    error_log("KitaKita SMS: textbee did not accept the message (HTTP $status" . ($hint ? ", $hint" : '') . ($reason !== '' ? ': ' . mb_substr($reason, 0, 200) : '') . ')');
    return false;
}

/** POST to Semaphore (https://semaphore.co/docs). */
function semaphore_send(array $sms, string $e164, string $code, string $text): bool
{
    $apiKey = (string) ($sms['api_key'] ?? '');
    if ($apiKey === '') {
        error_log('KitaKita SMS: SEMAPHORE_API_KEY is not set. See .env.example.');
        return false;
    }
    $route = in_array($sms['route'] ?? 'otp', ['otp', 'priority', 'messages'], true) ? $sms['route'] : 'otp';
    $fields = [
        'apikey'  => $apiKey,
        'number'  => '0' . substr($e164, 3),        // 09171234567
        'message' => $route === 'otp' ? $text : str_replace('{otp}', $code, $text),
    ];
    if ($route === 'otp') {
        $fields['code'] = $code;                    // the OTP route puts OUR code where {otp} is
    }
    if (!empty($sms['sender_name'])) {
        $fields['sendername'] = (string) $sms['sender_name'];
    }

    $url = rtrim((string) ($sms['base_url'] ?? 'https://api.semaphore.co/api/v4/'), '/') . '/' . $route;
    $status = 0;
    $body = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => (int) ($sms['timeout'] ?? 15),
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if (!empty($sms['ca_bundle'])) {
            $opts[CURLOPT_CAINFO] = (string) $sms['ca_bundle'];
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($body === false) {
            error_log('KitaKita SMS: could not reach Semaphore (' . curl_error($ch) . ')');
        }
    } else {
        error_log('KitaKita SMS: the PHP cURL extension is off. Enable extension=curl in php.ini.');
        return false;
    }
    if ($body === false) {
        return false;
    }

    // Success = a JSON list of messages with a message_id. Errors come back as an object
    // like {"number":["..."]}. Only the HTTP status and the error KEYS are logged, never the body
    // (a successful OTP response echoes the code).
    $json = json_decode((string) $body, true);
    if ($status >= 200 && $status < 300 && is_array($json) && isset($json[0]['message_id'])) {
        $state = strtolower((string) ($json[0]['status'] ?? ''));
        if (!in_array($state, ['failed', 'refunded'], true)) {
            return true;
        }
    }
    $keys = is_array($json) && $json !== [] && array_keys($json) !== range(0, count($json) - 1) ? implode(',', array_keys($json)) : 'n/a';
    error_log("KitaKita SMS: Semaphore did not accept the message (HTTP $status, error fields: $keys)");
    return false;
}