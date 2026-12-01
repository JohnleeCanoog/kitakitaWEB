<?php
/**
 * Checks the Gmail settings in .env by sending a test e-mail.
 *   php bin/mail-test.php                  to your own Gmail (GMAIL_ADDRESS)
 *   php bin/mail-test.php someone@x.com    ...or to another address
 * When it fails it says why.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../src/bootstrap.php';

function say(string $line): void
{
    echo $line, PHP_EOL;
}

$to = $argv[1] ?? null;
$mail = (array) kk_config('mail', []);
$from = trim((string) ($mail['username'] ?? ''));
$driver = strtolower((string) ($mail['driver'] ?? 'smtp'));
say('Mail driver : ' . $driver . ($driver === 'log' ? '  (nothing is really sent; see storage/logs/mail-outbox.log)' : ''));
say('Gmail       : ' . ($from !== '' ? $from : '(GMAIL_ADDRESS is empty)'));
say('App password: ' . (($mail['password'] ?? '') !== '' ? 'set (' . strlen((string) $mail['password']) . ' characters)' : '(GMAIL_APP_PASSWORD is empty)'));
say('Admin codes : ' . (otp_email_for(['role' => 'admin', 'email' => '']) ?? '(no address: set KK_ADMIN_RECOVERY_EMAIL or GMAIL_ADDRESS)'));
if (!mail_ready()) {
    say('Not ready. Put GMAIL_ADDRESS and GMAIL_APP_PASSWORD in .env, save the file, and run this again.');
    exit(1);
}
$to = $to ?: $from;
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    say("\"$to\" is not a valid e-mail address.");
    exit(1);
}
say("Sending a test e-mail to $to ...");
$ok = mail_send_notice($to, 'KitaKita tester', 'KitaKita test e-mail',
    'This is a test from your KitaKita website. If you can read it, password codes can be sent.');
if ($ok) {
    say('SENT. Check the inbox (and the Spam folder) of ' . $to . '.');
    exit(0);
}
say('NOT SENT: ' . (mail_last_error() ?? 'unknown reason'));
if (str_contains((string) mail_last_error(), '535') || str_contains((string) mail_last_error(), 'App password')) {
    say('Fix: GMAIL_APP_PASSWORD must be a 16-letter Google "App password" (Google Account > Security > 2-Step Verification > App passwords),');
    say('     not the password you use to open Gmail.');
}
exit(1);
