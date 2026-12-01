<?php
/**
 * Log in sessions and CSRF tokens, with plain PHP sessions.
 *
 *  - Sessions are stored in the database table "sessions" (one row per browser). That is what lets
 *    "change password" log out every other browser of the account, and it works the same on XAMPP
 *    and on a hosting server.
 *  - The data in a row is encrypted (AES-256-GCM with APP_KEY) when SESSION_ENCRYPT=true.
 *  - The cookie is HttpOnly, SameSite=Lax, Secure on HTTPS, and ends when the browser closes.
 *  - 2 hours without any request (SESSION_LIFETIME) and the session is over.
 */

final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private int $lifetimeSeconds, private bool $encrypt)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $r = row('SELECT payload, last_activity FROM sessions WHERE id = ?', [$id]);
        if ($r === null || (int) $r['last_activity'] < time() - $this->lifetimeSeconds) {
            return '';
        }
        return $this->decode((string) $r['payload']);
    }

    public function write(string $id, string $data): bool
    {
        $userId = $_SESSION['uid'] ?? null;
        q('INSERT INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), ip_address = VALUES(ip_address), user_agent = VALUES(user_agent),
                                   payload = VALUES(payload), last_activity = VALUES(last_activity)',
            [$id, is_int($userId) ? $userId : null, client_ip(), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
             $this->encode($data), time()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        q('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return q('DELETE FROM sessions WHERE last_activity < ?', [time() - $this->lifetimeSeconds])->rowCount();
    }

    /** With session.use_strict_mode, an unknown session ID sent by a browser is never accepted (no session fixation). */
    public function validateId(string $id): bool
    {
        return val('SELECT 1 FROM sessions WHERE id = ? AND last_activity >= ?', [$id, time() - $this->lifetimeSeconds]) !== null;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    private function key(): string
    {
        $key = (string) (kk_config('app')['key'] ?? '');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }
        return hash('sha256', 'kk-session|' . $key, true);
    }

    private function encode(string $data): string
    {
        if (!$this->encrypt || !function_exists('openssl_encrypt')) {
            return 'p:' . base64_encode($data);
        }
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($data, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag);
        return 'e:' . base64_encode($iv . $tag . $cipher);
    }

    private function decode(string $payload): string
    {
        $type = substr($payload, 0, 2);
        $bytes = base64_decode(substr($payload, 2), true);
        if ($bytes === false) {
            return '';
        }
        if ($type === 'p:') {
            return $bytes;
        }
        if ($type === 'e:' && strlen($bytes) > 28 && function_exists('openssl_decrypt')) {
            $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16));
            return $plain === false ? '' : $plain;
        }
        return '';                                   // unreadable (e.g. a session from the old Laravel version)
    }
}

/** Starts this browser's session. Called once per request by the front controller. */
function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $s = (array) kk_config('session', []);
    $lifetime = max(1, (int) ($s['lifetime'] ?? 120)) * 60;
    $secure = $s['secure'] === null ? request_is_secure() : (bool) $s['secure'];

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.gc_probability', '2');
    ini_set('session.gc_divisor', '100');
    ini_set('session.serialize_handler', 'php_serialize');
    session_cache_limiter('');                      // our own Cache-Control headers are used

    session_set_save_handler(new DbSessionHandler($lifetime, (bool) ($s['encrypt'] ?? true)), false);
    session_name((string) ($s['cookie'] ?? 'KKSESSID'));
    session_set_cookie_params([
        'lifetime' => !empty($s['expire_on_close']) ? 0 : $lifetime,
        'path'     => (string) ($s['path'] ?? '/'),
        'domain'   => (string) ($s['domain'] ?? ''),
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => ucfirst(strtolower((string) ($s['same_site'] ?? 'lax'))),
    ]);
    session_start();
}

function session_get(string $key, $default = null)
{
    return $_SESSION[$key] ?? $default;
}

function session_put(array $values): void
{
    foreach ($values as $k => $v) {
        $_SESSION[$k] = $v;
    }
}

function session_forget(string|array $keys): void
{
    foreach ((array) $keys as $k) {
        unset($_SESSION[$k]);
    }
}

/** New session ID for the same data (the old ID stops working). */
function session_regenerate(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/* ------------------------------ CSRF ------------------------------ */

/** This browser's CSRF token (created on first use). The page sends it back in the X-CSRF-Token header. */
function csrf_token(): string
{
    if (!is_string($_SESSION['_token'] ?? null) || strlen($_SESSION['_token']) < 40) {
        $_SESSION['_token'] = bin2hex(random_bytes(20));
    }
    return $_SESSION['_token'];
}

function csrf_regenerate(): void
{
    $_SESSION['_token'] = bin2hex(random_bytes(20));
}

/** Stops with 419 when a request that changes data does not carry this session's CSRF token. */
function csrf_verify(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_token'] ?? '');
    $known = $_SESSION['_token'] ?? '';
    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        fail(419, 'Your session has expired or the security token is missing. Please refresh the page and try again.', ['csrf' => 'invalid']);
    }
}
