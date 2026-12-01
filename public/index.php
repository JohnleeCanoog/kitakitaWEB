<?php
/**
 * KitaKita front controller: every request that is not a real file (style.css, script.js, images)
 * comes here. "/" shows the app; "/api/..." is the JSON API (routes in routes/api.php).
 */

// PHP's built-in server (php -S): let it send real files such as style.css itself.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../routes/api.php';

kk_handle_request();
