<?php
/**
 * Loads KitaKita: settings from .env, error handling, the time zone, the class loader and the helpers.
 * Used by public/index.php (the website), database/install.php and the scripts in bin/.
 */

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit("KitaKita needs PHP 8.1 or newer. This server runs PHP " . PHP_VERSION . ".\n");
}

$kkMissing = array_values(array_filter(['pdo_mysql', 'mbstring', 'openssl', 'json'], fn($ext) => !extension_loaded($ext)));
if ($kkMissing) {
    http_response_code(500);
    exit('KitaKita needs these PHP extensions: ' . implode(', ', $kkMissing)
        . '. Turn them on in php.ini (XAMPP: C:\\xampp\\php\\php.ini, remove the ; before extension=...), then restart Apache.' . "\n");
}
unset($kkMissing);

define('KK_ROOT', dirname(__DIR__));

require KK_ROOT . '/src/Core/env.php';
kk_load_env(KK_ROOT . '/.env');

$GLOBALS['kk_config'] = require KK_ROOT . '/config/config.php';

date_default_timezone_set((string) $GLOBALS['kk_config']['app']['timezone']);
mb_internal_encoding('UTF-8');

// Errors go to storage/logs/php-error.log; visitors only see them when APP_DEBUG=true.
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');        // web: details only in the JSON answer, when APP_DEBUG=true
ini_set('log_errors', '1');
if (is_dir(KK_ROOT . '/storage/logs') && is_writable(KK_ROOT . '/storage/logs')) {
    ini_set('error_log', KK_ROOT . '/storage/logs/php-error.log');
}
// A PHP warning or notice becomes an exception, so it is caught and logged instead of breaking the JSON.
set_error_handler(function (int $severity, string $message, string $file, int $line) {
    if (!(error_reporting() & $severity)) {
        return false;                       // silenced with @
    }
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        return true;                        // "deprecated" notices are only hints for future PHP versions
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Classes: App\Controllers\JobController -> src/Controllers/JobController.php
spl_autoload_register(function (string $class) {
    if (str_starts_with($class, 'App\\')) {
        $file = KK_ROOT . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require KK_ROOT . '/src/Core/Router.php';
require KK_ROOT . '/src/Core/session.php';
require KK_ROOT . '/src/Core/app.php';

// Business rules shared by the controllers.
foreach (['http', 'core', 'db', 'validate', 'format', 'auth', 'email_check', 'sms', 'mail', 'otp', 'address', 'documents', 'notify', 'standing', 'route',
          'h_auth', 'h_otp', 'h_password', 'h_profile', 'h_jobs', 'h_applications', 'h_employer', 'h_admin', 'h_reports'] as $kkFile) {
    if (is_file(KK_ROOT . "/src/Support/kk_$kkFile.php")) {
        require_once KK_ROOT . "/src/Support/kk_$kkFile.php";
    }
}
unset($kkFile);
