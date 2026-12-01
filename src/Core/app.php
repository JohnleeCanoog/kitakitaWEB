<?php
/**
 * What happens to every request (called from public/index.php):
 *
 *   security headers -> find the route -> start the session -> CSRF check (POST/PUT/DELETE)
 *   -> session tied to this browser -> API guard (origin + JSON only) -> login / role check
 *   -> controller -> JSON answer { ok: true, data: ... } or { ok: false, error: { message, fields } }
 */

use App\Core\FileResponse;
use App\Core\Request;
use App\Core\Route;

function kk_handle_request(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $path = kk_request_path();
    $isApi = $path === '/api' || str_starts_with($path, '/api/');

    kk_security_headers($path);

    if (!$isApi) {
        kk_handle_page($method, $path);
        return;
    }

    header('Cache-Control: no-store, private');
    kk_cors_headers();
    if ($method === 'OPTIONS') {
        http_response_code(204);
        return;
    }

    try {
        [$route, $found] = Route::match($method, $path);
        if ($route === null) {
            if ($found) {
                header('Allow: ' . implode(', ', $found));
                fail(405, "This endpoint does not accept $method requests.");
            }
            fail(404, 'Unknown endpoint.');
        }
        $request = new Request($method, $path, $found);

        session_boot();
        if (!$request->isMethodSafe()) {
            csrf_verify();
        }
        kk_bind_session_to_browser();
        kk_run_middleware($route->middleware, $request);

        [$class, $action] = $route->action;
        $args = array_map(fn($v) => ctype_digit((string) $v) ? (int) $v : $v, array_values($request->params()));
        $result = (new $class())->$action($request, ...$args);

        if ($result instanceof FileResponse) {
            kk_session_close();
            $result->send();
            return;
        }
        kk_session_close();
        kk_json(response_status(), ['ok' => true, 'data' => $result]);
    } catch (ApiError $e) {
        kk_session_close();
        kk_json($e->status, ['ok' => false, 'error' => ['message' => $e->getMessage(), 'fields' => (object) $e->fields]]);
    } catch (Throwable $e) {
        kk_log_exception($e);
        kk_session_close();
        kk_json(500, ['ok' => false, 'error' => [
            'message' => kk_config('debug') ? $e->getMessage() : 'Something went wrong on the server. Please try again.',
            'fields'  => (object) [],
        ]]);
    }
}

/** The single page of the app (views/app.php). */
function kk_handle_page(string $method, string $path): void
{
    if (!in_array($method, ['GET', 'HEAD'], true) || !in_array($path, ['/', '/index.php'], true)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "404 Not Found";
        return;
    }
    try {
        session_boot();
        kk_bind_session_to_browser();
        $csrf = csrf_token();
        kk_session_close();
    } catch (Throwable $e) {
        kk_log_exception($e);
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo kk_config('debug')
            ? 'KitaKita could not start: ' . $e->getMessage()
            : 'KitaKita could not start. Check that MySQL is running and the database settings in .env are correct.';
        return;
    }
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, private');
    if ($method === 'GET') {
        require base_path('views/app.php');
    }
}

/**
 * The request path inside the app, e.g. "/api/jobs/5", whether the app sits at the site root
 * or in a folder such as http://localhost/kitakita/ (XAMPP).
 */
function kk_request_path(): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = '/' . ltrim(rawurldecode($path), '/');
    if (PHP_SAPI !== 'cli-server') {
        $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        // public/index.php reached through the .htaccess in the project folder: /kitakita/public -> /kitakita
        $candidates = [$base];
        if (basename($base) === 'public') {
            $candidates[] = rtrim(dirname($base), '/');
        }
        foreach ($candidates as $prefix) {
            if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
                $path = substr($path, strlen($prefix)) ?: '/';
                break;
            }
        }
    }
    $path = preg_replace('#/+#', '/', $path);
    return $path === '/' ? '/' : rtrim($path, '/');
}

/** Middleware listed on each route in routes/api.php. */
function kk_run_middleware(array $names, Request $request): void
{
    foreach ($names as $name) {
        [$name, $args] = array_pad(explode(':', $name, 2), 2, '');
        $args = $args === '' ? [] : explode(',', $args);
        switch ($name) {
            case 'api.guard':
                kk_guard_api_request($request);
                break;
            case 'api.envelope':
                break;                                   // every API answer is wrapped in { ok, data }
            case 'auth':
                if (!is_int($_SESSION['uid'] ?? null) || current_user() === null) {
                    fail(401, 'Please log in to continue.');
                }
                break;
            case 'role':
                // "+suspended" in the list lets a suspended account through (only for Account standing / appeals).
                $allowSuspended = in_array('+suspended', $args, true);
                require_user(array_values(array_filter($args, fn($r) => $r !== '+suspended')), $allowSuspended);
                break;
            default:
                throw new LogicException("Unknown middleware \"$name\".");
        }
    }
}

/**
 * Extra request checks for the API, on top of the CSRF token check:
 *  - a request coming from another website (Origin header) is refused,
 *  - anything that changes data must be JSON (or a marked file upload), which a plain HTML form
 *    on another site cannot send.
 */
function kk_guard_api_request(Request $request): void
{
    if ($request->isMethodSafe()) {
        return;
    }
    $origin = $request->header('Origin');
    if ($origin !== null && !in_array($origin, (array) kk_config('allowed_origins'), true)) {
        $parts = parse_url($origin);
        $host = ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if ($host === '' || strcasecmp($host, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
            fail(403, 'This request came from a website that is not allowed.');
        }
    }
    $type = (string) $request->header('Content-Type');
    $isUpload = stripos($type, 'multipart/form-data') === 0 && $request->header('X-KitaKita-Upload') === '1';
    if (!$isUpload && stripos($type, 'application/json') !== 0) {
        fail(415, 'Send requests with the header Content-Type: application/json (even when the body is empty).');
    }
}

/**
 * Session hijacking protection: a session only works in the browser it was created in.
 * If a stolen session cookie is used from another browser/device, the session is emptied.
 */
function kk_bind_session_to_browser(): void
{
    $fingerprint = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $known = $_SESSION['kk_browser'] ?? null;
    if (is_string($known) && !hash_equals($known, $fingerprint)) {
        end_session();
    }
    $_SESSION['kk_browser'] = $fingerprint;
}

/**
 * Security headers on every response:
 *  - Content-Security-Policy: scripts may only come from this site and the listed CDNs, so injected
 *    <script> tags or inline scripts never run (XSS), and nobody can frame the site (clickjacking).
 *  - nosniff / frame / referrer headers.
 */
function kk_security_headers(string $path): void
{
    // Uploaded documents may be shown inside this site's own viewer (same origin only);
    // every other page cannot be framed at all.
    $ownFrame = str_starts_with($path, '/api/documents/');
    $cdn = 'https://cdn.jsdelivr.net https://unpkg.com';
    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self' $cdn",                                       // no inline scripts, no eval
        "style-src 'self' 'unsafe-inline' $cdn https://fonts.googleapis.com",
        "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net",
        "img-src 'self' data: blob: https://*.openstreetmap.org https://unpkg.com",
        "connect-src 'self' https://nominatim.openstreetmap.org",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        $ownFrame ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
    ]);
    header('Content-Security-Policy: ' . $csp);
    header('X-Frame-Options: ' . ($ownFrame ? 'SAMEORIGIN' : 'DENY'));
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(self)');
    if (request_is_secure()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header_remove('X-Powered-By');
}

/** Lets the websites listed in KK_ALLOWED_ORIGINS call the API with the user's cookie. */
function kk_cors_headers(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    if (is_string($origin) && in_array($origin, (array) kk_config('allowed_origins'), true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept, X-CSRF-Token, X-KitaKita-Upload');
        header('Access-Control-Max-Age: 600');
        header('Vary: Origin');
    }
}

function kk_json(int $status, array $body): void
{
    // Same shape as before: objects that are empty become [] in "data" (only "fields" stays {}).
    if (isset($body['data'])) {
        $body['data'] = json_decode(json_encode($body['data'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION), true);
    }
    kk_status($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * Sets the HTTP status with a full status line. Apache answers 500 instead of a status it does not
 * know (such as 419) unless the line names it, so the reason text is always sent.
 */
function kk_status(int $status): void
{
    $text = [
        200 => 'OK', 201 => 'Created', 204 => 'No Content', 400 => 'Bad Request', 401 => 'Unauthorized',
        403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 409 => 'Conflict', 410 => 'Gone',
        413 => 'Payload Too Large', 415 => 'Unsupported Media Type', 419 => 'Page Expired', 422 => 'Unprocessable Content',
        423 => 'Locked', 429 => 'Too Many Requests', 500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable',
    ][$status] ?? 'Status';
    $protocol = (string) ($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1');
    if (!preg_match('#^HTTP/\d(\.\d)?$#', $protocol)) {
        $protocol = 'HTTP/1.1';
    }
    header("$protocol $status $text", true, $status);
}

function kk_session_close(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

/** Writes an unexpected error to storage/logs/app.log (never shown to visitors when APP_DEBUG=false). */
function kk_log_exception(Throwable $e): void
{
    $line = sprintf("[%s] %s: %s in %s:%d\nUser: %s  %s %s\n%s\n\n",
        date('Y-m-d H:i:s'), get_class($e), $e->getMessage(), $e->getFile(), $e->getLine(),
        is_int($_SESSION['uid'] ?? null) ? $_SESSION['uid'] : '-', $_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['REQUEST_URI'] ?? '',
        $e->getTraceAsString());
    @file_put_contents(storage_path('logs/app.log'), $line, FILE_APPEND | LOCK_EX);
}
