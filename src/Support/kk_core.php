<?php
/**
 * KitaKita core helpers: settings, file paths, the database (PDO prepared statements),
 * the JSON request body, password hashing, a small cache, and who is logged in.
 */

/* ------------------------------ settings and paths ------------------------------ */

/** A setting from config/config.php, e.g. kk_config('otp'). kk_config('debug') = APP_DEBUG. */
function kk_config(?string $key = null, $default = null)
{
    $config = $GLOBALS['kk_config'] ?? [];
    if ($key === 'debug') {
        return (bool) ($config['app']['debug'] ?? false);
    }
    if ($key === null) {
        return $config;
    }
    return array_key_exists($key, $config) ? $config[$key] : $default;
}

function base_path(string $path = ''): string
{
    return KK_ROOT . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function storage_path(string $path = ''): string
{
    return base_path('storage' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

function public_path(string $path = ''): string
{
    return base_path('public' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

function resource_path(string $path = ''): string
{
    return base_path('resources' . ($path !== '' ? '/' . ltrim($path, '/') : ''));
}

function upload_dir(): string
{
    return storage_path('uploads');     // outside public/: files can never be opened by URL
}

function address_dir(): string
{
    return public_path('assets/ph-address');
}

/* ------------------------------ database ------------------------------ */
/* Every query is a prepared statement: user input is never pasted into SQL (no SQL injection). */

/** The shared PDO connection (opened on first use). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = (array) kk_config('db', []);
    $dsn = $c['socket'] !== ''
        ? "mysql:unix_socket={$c['socket']};dbname={$c['database']};charset=utf8mb4"
        : "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,     // real prepared statements; numbers come back as numbers
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];
    if (!empty($c['ssl_ca'])) {
        $options[defined('Pdo\Mysql::ATTR_SSL_CA') ? constant('Pdo\Mysql::ATTR_SSL_CA') : PDO::MYSQL_ATTR_SSL_CA] = $c['ssl_ca'];
    }
    $pdo = new PDO($dsn, $c['username'], $c['password'], $options);
    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("SET time_zone = " . $pdo->quote((string) $c['timezone']));
    // Strict mode: MySQL refuses bad data instead of silently changing it.
    $pdo->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute(array_values($params));
    return $stmt;
}

/** First row or null. */
function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch(PDO::FETCH_ASSOC);
    return $r === false ? null : $r;
}

/** All rows. */
function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
}

/** First column of the first row, or null. */
function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert_id(): int
{
    return (int) db()->lastInsertId();
}

/**
 * Runs $fn inside a database transaction: everything is saved together, or nothing is
 * (rolled back if $fn throws). A transaction inside a transaction uses a savepoint.
 */
function transaction(callable $fn)
{
    static $depth = 0;
    $pdo = db();
    if ($depth === 0) {
        $pdo->beginTransaction();
    } else {
        $pdo->exec('SAVEPOINT kk_' . $depth);
    }
    $depth++;
    try {
        $result = $fn();
        $depth--;
        if ($depth === 0) {
            $pdo->commit();
        } else {
            $pdo->exec('RELEASE SAVEPOINT kk_' . $depth);
        }
        return $result;
    } catch (Throwable $e) {
        $depth--;
        if ($depth === 0) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } else {
            $pdo->exec('ROLLBACK TO SAVEPOINT kk_' . $depth);
        }
        throw $e;
    }
}

/* ------------------------------ request ------------------------------ */

/** The raw request body (read once). */
function request_body(): string
{
    static $raw = null;
    if ($raw === null) {
        $raw = (string) file_get_contents('php://input');
    }
    return $raw;
}

/**
 * Cleans the JSON input the same way for every endpoint: text is trimmed (except passwords)
 * and empty text becomes null.
 */
function clean_input(array $data): array
{
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $data[$key] = clean_input($value);
        } elseif (is_string($value)) {
            if (!in_array($key, ['password', 'current_password', 'password_confirmation'], true)) {
                $value = preg_replace('~^[\s\x{FEFF}\x{200B}\x{200E}]+|[\s\x{FEFF}\x{200B}\x{200E}]+$~u', '', $value) ?? $value;
            }
            $data[$key] = $value === '' ? null : $value;
        }
    }
    return $data;
}

/** The JSON body of the request as an array. */
function json_body(): array
{
    $raw = request_body();
    if (trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true, 64);
    if (json_last_error() !== JSON_ERROR_NONE) {
        fail(400, 'The request body is not valid JSON.');
    }
    if (!is_array($data) || ($data !== [] && array_is_list($data))) {
        fail(400, 'The request body must be a JSON object.');
    }
    return clean_input($data);
}

/** The visitor's IP address (REMOTE_ADDR; X-Forwarded-For only when TRUST_PROXY=true). */
function client_ip(): ?string
{
    if (kk_config('trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? null;
}

/** True when the site was opened over HTTPS. */
function request_is_secure(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    return kk_config('trust_proxy') && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/* ------------------------------ passwords ------------------------------ */

/** bcrypt hash of a password (cost from BCRYPT_ROUNDS, default 12). */
function password_make(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => password_cost()]);
}

function password_matches(string $password, ?string $hash): bool
{
    return $hash !== null && $hash !== '' && password_verify($password, $hash);
}

/** True when an old hash should be re-made with today's settings (done at log in). */
function password_outdated(string $hash): bool
{
    return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => password_cost()]);
}

function password_cost(): int
{
    return max(10, min(15, (int) env('BCRYPT_ROUNDS', 12)));
}

/* ------------------------------ cache (database table "cache") ------------------------------ */

function cache_get(string $key)
{
    try {
        $r = row('SELECT `value`, expiration FROM cache WHERE `key` = ?', ['kk:' . $key]);
    } catch (PDOException $e) {
        return null;                                   // no cache table: work without a cache
    }
    if ($r === null || (int) $r['expiration'] < time()) {
        return null;
    }
    return json_decode((string) $r['value'], true);
}

function cache_put(string $key, $value, int $seconds): void
{
    try {
        q('INSERT INTO cache (`key`, `value`, expiration) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), expiration = VALUES(expiration)',
            ['kk:' . $key, json_encode($value), time() + $seconds]);
        if (random_int(1, 100) === 1) {
            q('DELETE FROM cache WHERE expiration < ?', [time()]);
        }
    } catch (PDOException $e) {
        // caching is only a speed-up
    }
}

/* ------------------------------ who is logged in ------------------------------ */

/** The logged-in account (with its student/employer profile), or null. */
function current_user(): ?array
{
    $id = $_SESSION['uid'] ?? null;
    if (!is_int($id)) {
        return null;
    }
    $cache = &$GLOBALS['kk_user_cache'];
    if (!isset($cache) || $cache['id'] !== $id) {
        $cache = ['id' => $id, 'user' => load_user($id)];
    }
    return $cache['user'];
}

/** Logs the browser in as this user: new session ID (no session fixation) and a new CSRF token. */
function start_login(int $userId): void
{
    session_regenerate();
    $_SESSION['uid'] = $userId;
    csrf_regenerate();
    session_forget(['pending_uid', 'pending_since']);
    unset($GLOBALS['kk_user_cache']);
}

/** Logs out: the session is emptied, gets a new ID, and the CSRF token is replaced. */
function end_session(): void
{
    $_SESSION = [];
    session_regenerate();
    csrf_regenerate();
    unset($GLOBALS['kk_user_cache']);
}

/** "Half logged in": right password / new account, but still waiting for the one-time code. */
function start_pending_verification(int $userId): void
{
    unset($_SESSION['uid']);
    session_regenerate();
    session_put(['pending_uid' => $userId, 'pending_since' => time()]);
    unset($GLOBALS['kk_user_cache']);
}

/** The account waiting for OTP verification in this browser, or null. */
function pending_user(): ?array
{
    $id = session_get('pending_uid');
    $since = (int) session_get('pending_since', 0);
    $user = is_int($id) && time() - $since <= otp_cfg('pending_minutes') * 60 ? load_user($id) : null;
    if ($user === null || $user['account_status'] === 'suspended' || mobile_verified($user)) {
        session_forget(['pending_uid', 'pending_since']);
        return null;
    }
    return $user;
}

/** The account in the middle of "forgot password" in this browser, or 401. */
function reset_user(): array
{
    $id = session_get('reset_uid');
    $since = (int) session_get('reset_since', 0);
    $user = is_int($id) && time() - $since <= otp_cfg('pending_minutes') * 60 ? load_user($id) : null;
    if ($user === null) {
        session_forget(['reset_uid', 'reset_since', 'reset_ok']);
        fail(401, 'Your reset session has ended. Please start again.');
    }
    return $user;
}
