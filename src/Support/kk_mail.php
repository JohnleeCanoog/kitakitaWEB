<?php
/**
 * E-mail through Gmail (free), with a tiny SMTP client: no extra package needed.
 * Used for one-time codes (password reset, password change, and sign-up when KK_OTP_CHANNEL=email).
 *
 * Settings (.env):
 *   GMAIL_ADDRESS=yourname@gmail.com
 *   GMAIL_APP_PASSWORD=abcd efgh ijkl mnop      (a Google "App password", not your normal password)
 *
 * Test it with:  php bin/mail-test.php
 * Gmail's free limit is about 500 e-mails a day. Codes and passwords are never written to the log.
 */

/** True when e-mail can be sent: Gmail address + App password are set (or the local "log" driver is on). */
function mail_ready(): bool
{
    $mail = (array) kk_config('mail', []);
    if (strtolower((string) ($mail['driver'] ?? 'smtp')) === 'log') {
        return kk_config('app_env') === 'local';
    }
    return trim((string) ($mail['username'] ?? '')) !== '' && (string) ($mail['password'] ?? '') !== '';
}

/** Remembers why the last e-mail failed (for the developer; it never contains the password or the code). */
function mail_fail(string $reason): bool
{
    $GLOBALS['kk_mail_last_error'] = $reason;
    error_log('KitaKita mail: ' . $reason);
    return false;
}

function mail_last_error(): ?string
{
    return $GLOBALS['kk_mail_last_error'] ?? null;
}

/** "juan.delacruz@gmail.com" -> "ju*********@gmail.com" (safe to show on screen). */
function email_mask(string $email): string
{
    [$name, $domain] = explode('@', $email, 2) + [1 => ''];
    $keep = mb_strlen($name) <= 2 ? 1 : 2;
    return mb_substr($name, 0, $keep) . str_repeat('*', max(3, mb_strlen($name) - $keep)) . '@' . $domain;
}

/** Sends a one-time code to an e-mail address. Returns true when the mail server accepted it. */
function mail_send_otp(string $to, string $name, string $code, int $minutes, string $purpose = 'verify'): bool
{
    $mail = (array) kk_config('mail', []);
    $what = ['reset' => 'password reset code', 'change' => 'password change code'][$purpose] ?? 'verification code';
    $subject = "Your KitaKita $what: $code";
    $text = "Hi $name,\r\n\r\nYour KitaKita $what is: $code\r\n\r\nIt expires in $minutes minutes and can be used once.\r\n"
          . "Never share this code with anyone. KitaKita will never ask you for it.\r\n"
          . "If you did not request it, you can ignore this e-mail: your password stays the same.\r\n\r\n- KitaKita";
    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:24px;color:#11303a">'
          . '<h2 style="color:#05606f;margin:0 0 16px">KitaKita</h2>'
          . "<p>Hi $safeName,</p><p>Your KitaKita $what is:</p>"
          . '<p style="font-size:32px;font-weight:bold;letter-spacing:8px;background:#e6f2f4;padding:16px;text-align:center;border-radius:12px">' . $code . '</p>'
          . "<p>It expires in <strong>$minutes minutes</strong> and can be used once.</p>"
          . '<p style="color:#5b7178;font-size:13px">Never share this code with anyone. KitaKita will never ask you for it. '
          . 'If you did not request it, you can ignore this e-mail: your password stays the same.</p></div>';

    if (strtolower((string) ($mail['driver'] ?? 'smtp')) === 'log') {
        if (kk_config('app_env') !== 'local') {
            return mail_fail('the "log" driver is only allowed when APP_ENV=local. Nothing was sent.');
        }
        $dir = storage_path('logs');
        $line = date('Y-m-d H:i:s') . "  to $to  |  $subject" . PHP_EOL;
        return @file_put_contents($dir . '/mail-outbox.log', $line, FILE_APPEND | LOCK_EX) !== false;
    }
    return smtp_send($mail, $to, $name, $subject, $text, $html);
}

/**
 * A short security notice ("your password was changed"). Best effort: a failure here never stops the action.
 */
function mail_send_notice(string $to, string $name, string $subject, string $message): bool
{
    try {
        $mail = (array) kk_config('mail', []);
        if (!mail_ready()) {
            return false;
        }
        $text = "Hi $name,\r\n\r\n$message\r\n\r\n- KitaKita";
        $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:24px;color:#11303a">'
              . '<h2 style="color:#05606f;margin:0 0 16px">KitaKita</h2>'
              . '<p>Hi ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p></div>';
        if (strtolower((string) ($mail['driver'] ?? 'smtp')) === 'log') {
            return @file_put_contents(storage_path('logs') . '/mail-outbox.log', date('Y-m-d H:i:s') . "  to $to  |  $subject" . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
        }
        return smtp_send($mail, $to, $name, $subject, $text, $html);
    } catch (Throwable $e) {
        return mail_fail('notice not sent: ' . $e->getMessage());
    }
}

/**
 * Minimal SMTP client: STARTTLS on port 587 (or SSL on 465), AUTH LOGIN, one recipient.
 * Server replies are logged when something fails (never the password, never the message).
 */
function smtp_send(array $cfg, string $to, string $toName, string $subject, string $text, string $html): bool
{
    $host = (string) ($cfg['host'] ?? 'smtp.gmail.com');
    $port = (int) ($cfg['port'] ?? 587);
    $user = (string) ($cfg['username'] ?? '');
    $pass = (string) ($cfg['password'] ?? '');
    if ($user === '' || $pass === '') {
        return mail_fail('GMAIL_ADDRESS or GMAIL_APP_PASSWORD is not set in .env.');
    }
    if (!extension_loaded('openssl')) {
        return mail_fail('the PHP openssl extension is off. Enable extension=openssl in php.ini.');
    }

    $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host];
    $ca = (string) ($cfg['ca_bundle'] ?? '');
    if ($ca === '' && !ini_get('openssl.cafile')) {
        foreach (['C:/xampp/apache/bin/curl-ca-bundle.crt', 'C:/xampp/php/extras/ssl/cacert.pem'] as $guess) {
            if (is_file($guess)) { $ca = $guess; break; }   // XAMPP ships a CA list; PHP just isn't told about it
        }
    }
    if ($ca !== '') {
        $ssl['cafile'] = $ca;
    }
    $implicitTls = $port === 465;
    $fp = @stream_socket_client(($implicitTls ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr,
        (int) ($cfg['timeout'] ?? 20), STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => $ssl]));
    if (!$fp) {
        return mail_fail("cannot connect to $host:$port ($errstr). Check your internet connection"
            . (stripos($errstr, 'certificate') !== false ? ' and set KK_MAIL_CA_BUNDLE in .env' : '') . '.');
    }
    stream_set_timeout($fp, (int) ($cfg['timeout'] ?? 20));

    $read = function () use ($fp): array {
        $all = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $all .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;    // last line of a multi-line reply
        }
        return [(int) substr($all, 0, 3), trim($all)];
    };
    $step = function (?string $command, array $expect, string $label) use ($fp, $read): bool {
        if ($command !== null) {
            fwrite($fp, $command . "\r\n");
        }
        [$code, $reply] = $read();
        if (!in_array($code, $expect, true)) {
            $reply = preg_replace('/\s+/', ' ', $reply);
            $hint = $code === 535 ? ' (wrong Gmail address or App password; use a 16-letter App password, not your normal password)' : '';
            return mail_fail("$label failed: $reply$hint");
        }
        return true;
    };

    $me = 'kitakita.local';
    $ok = $step(null, [220], 'connect') && $step("EHLO $me", [250], 'EHLO');
    if ($ok && !$implicitTls) {
        $ok = $step('STARTTLS', [220], 'STARTTLS');
        if ($ok && !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))) {
            $ok = mail_fail('TLS handshake failed (certificate problem?). Set KK_MAIL_CA_BUNDLE in .env.');
        }
        $ok = $ok && $step("EHLO $me", [250], 'EHLO after STARTTLS');
    }
    $ok = $ok && $step('AUTH LOGIN', [334], 'AUTH')
        && $step(base64_encode($user), [334], 'AUTH (username)')
        && $step(base64_encode($pass), [235], 'login')
        && $step("MAIL FROM:<$user>", [250], 'MAIL FROM')
        && $step("RCPT TO:<$to>", [250, 251], 'recipient')
        && $step('DATA', [354], 'DATA');

    if ($ok) {
        $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $fromName = (string) ($cfg['from_name'] ?? 'KitaKita');
        $boundary = 'kk_' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($user, '@') ?: '@kitakita.local', 1);
        $message = implode("\r\n", [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $enc($fromName) . " <$user>",
            'To: ' . $enc($toName) . " <$to>",
            'Subject: ' . $enc($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . "@$domain>",
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"$boundary\"",
            '',
            "--$boundary",
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($text), 76, "\r\n")),
            "--$boundary",
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            rtrim(chunk_split(base64_encode($html), 76, "\r\n")),
            "--$boundary--",
        ]);
        // Base64 lines never start with ".", so no dot-stuffing is needed.
        fwrite($fp, $message . "\r\n.\r\n");
        $ok = $step(null, [250], 'sending the message');
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}
