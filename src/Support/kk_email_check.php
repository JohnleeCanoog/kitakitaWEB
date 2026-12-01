<?php
/**
 * E-mail address checks for sign-up (separate from SMS verification).
 *
 *   email_problem('juan@gmial.con')   -> "This email domain does not exist. ..."
 *   email_problem('juan@gmail.com')   -> null  (fine)
 *
 * Order: format -> disposable list -> DNS (domain + MX records) -> already registered.
 * A DNS lookup that FAILS (no internet, DNS server timeout) never blocks anybody:
 * only a clear "this domain does not exist / has no mail server" answer does.
 */

const EMAIL_MSG_INVALID    = 'Please enter a valid email address.';
const EMAIL_MSG_NO_DOMAIN  = 'This email domain does not exist. Please use a valid email address.';
const EMAIL_MSG_NO_MAIL    = 'This email domain cannot receive emails. Please use a valid email address.';
const EMAIL_MSG_DISPOSABLE = 'Temporary or disposable email addresses are not allowed. Please use your personal or school email.';
const EMAIL_MSG_TAKEN      = 'This email address is already registered. Please use another email address.';

/** Lower-cased, trimmed address, or null when the format is wrong. */
function email_normalize(?string $email): ?string
{
    if (!is_string($email)) {
        return null;
    }
    $email = strtolower(trim($email));
    if ($email === '' || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    $domain = substr($email, strrpos($email, '@') + 1);
    // Needs a real-looking public domain: at least one dot and a letters-only TLD (no IP addresses).
    if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
        return null;
    }
    return $email;
}

function email_domain(string $email): string
{
    return substr($email, strrpos($email, '@') + 1);
}

function email_is_disposable(string $domain): bool
{
    static $list = null;
    if ($list === null) {
        $list = [];
        $file = resource_path('data/disposable_domains.txt');
        foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            $line = strtolower(trim($line));
            if ($line !== '' && $line[0] !== '#') {
                $list[$line] = true;
            }
        }
    }
    // mailinator.com, and any sub-domain of it
    $parts = explode('.', $domain);
    for ($i = 0; $i < count($parts) - 1; $i++) {
        if (isset($list[implode('.', array_slice($parts, $i))])) {
            return true;
        }
    }
    return false;
}

/**
 * What DNS says about a mail domain:
 *   'mx'        has at least one usable MX record            -> OK
 *   'no_mail'   the domain exists but has no (or a "null") MX -> reject
 *   'no_domain' the domain does not exist                     -> reject
 *   'error'     the lookup itself failed                      -> allow (never punish users for DNS trouble)
 */
function email_domain_status(string $domain): string
{
    static $cache = [];
    if (isset($cache[$domain])) {
        return $cache[$domain];
    }
    $overrides = (array) (kk_config('email_check')['dns_overrides'] ?? []);
    if (isset($overrides[$domain])) {
        return $cache[$domain] = (string) $overrides[$domain];
    }
    if (!function_exists('dns_get_record')) {
        return $cache[$domain] = 'error';
    }

    // dns_get_record() returns false when the lookup fails (timeout, no network)
    // and an empty array when the server answers "no such record / no such domain".
    $mx = @dns_get_record($domain, DNS_MX);
    if ($mx === false) {
        error_log("KitaKita email check: MX lookup failed for $domain (allowed)");
        return $cache[$domain] = 'error';
    }
    $usable = array_filter($mx, fn($r) => isset($r['target']) && trim((string) $r['target'], '. ') !== '');
    if ($usable) {
        return $cache[$domain] = 'mx';
    }
    if ($mx) {
        return $cache[$domain] = 'no_mail';                // only a "null MX" (RFC 7505): explicitly no mail
    }

    // No MX records: does the domain exist at all?
    $any = @dns_get_record($domain, DNS_A);
    if ($any === false) {
        return $cache[$domain] = 'error';
    }
    if (!$any) {
        $any = @dns_get_record($domain, DNS_AAAA) ?: (@dns_get_record($domain, DNS_NS) ?: []);
    }
    return $cache[$domain] = $any ? 'no_mail' : 'no_domain';
}

/** Is this address already used by any account (student, employer or admin)? */
function email_taken(string $email, ?int $exceptUserId = null): bool
{
    return (bool) val('SELECT 1 FROM users WHERE email = ? AND user_id <> ? LIMIT 1', [$email, $exceptUserId ?? 0]);
}

/**
 * null when the address can be used for a NEW account, otherwise the message to show.
 * $checkTaken = false skips the duplicate check (used when only the format/domain matters).
 */
function email_problem(?string $email, bool $checkTaken = true): ?string
{
    $email = email_normalize($email);
    if ($email === null) {
        return EMAIL_MSG_INVALID;
    }
    $settings = (array) kk_config('email_check', []);
    $domain = email_domain($email);

    if (($settings['disposable'] ?? true) && email_is_disposable($domain)) {
        return EMAIL_MSG_DISPOSABLE;
    }
    if ($settings['dns'] ?? true) {
        $status = email_domain_status($domain);
        if ($status === 'no_domain') {
            return EMAIL_MSG_NO_DOMAIN;
        }
        if ($status === 'no_mail') {
            return EMAIL_MSG_NO_MAIL;
        }
    }
    if ($checkTaken && email_taken($email)) {
        return EMAIL_MSG_TAKEN;
    }
    return null;
}
