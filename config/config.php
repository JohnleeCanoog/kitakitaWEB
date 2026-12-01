<?php
/**
 * KitaKita settings. Passwords and keys come from .env (never upload .env to GitHub).
 * Read a setting in the code with kk_config('otp'), kk_config('app')['debug'], ...
 */
return [
    'app' => [
        'name'     => env('APP_NAME', 'KitaKita'),
        'env'      => env('APP_ENV', 'production'),       // "local" on your computer, "production" on a live site
        'debug'    => (bool) env('APP_DEBUG', false),      // true shows error details in API answers: never on a live site
        'key'      => (string) env('APP_KEY', ''),         // secret for hashing ID numbers and encrypting sessions
        'url'      => env('APP_URL', 'http://localhost'),
        'timezone' => env('APP_TIMEZONE', 'Asia/Manila'),
    ],

    'db' => [
        'host'     => env('DB_HOST', '127.0.0.1'),
        'port'     => (int) env('DB_PORT', 3306),
        'socket'   => (string) env('DB_SOCKET', ''),
        'database' => env('DB_DATABASE', 'kitakita'),
        'username' => env('DB_USERNAME', 'root'),
        'password' => (string) env('DB_PASSWORD', ''),
        'timezone' => env('DB_TIMEZONE', '+08:00'),        // NOW() in SQL = Philippine time, same as PHP
        'ssl_ca'   => env('DB_SSL_CA'),                     // some online MySQL hosts require SSL
    ],

    // Log in sessions are kept in the "sessions" table (so "log out other browsers" works).
    'session' => [
        'cookie'          => env('SESSION_COOKIE', 'KKSESSID'),
        'lifetime'        => (int) env('SESSION_LIFETIME', 120),      // minutes of inactivity before logging out
        'expire_on_close' => (bool) env('SESSION_EXPIRE_ON_CLOSE', true),
        'encrypt'         => (bool) env('SESSION_ENCRYPT', true),
        'path'            => env('SESSION_PATH', '/'),
        'domain'          => env('SESSION_DOMAIN') ?: '',
        'secure'          => env('SESSION_SECURE_COOKIE'),             // null = automatic (on when the site uses HTTPS)
        'same_site'       => env('SESSION_SAME_SITE', 'lax'),
    ],

    // Behind a proxy or load balancer (some hosts, Cloudflare): set TRUST_PROXY=true so HTTPS is detected.
    'trust_proxy' => (bool) env('TRUST_PROXY', false),

    // "local" on your own computer, "production" on a live site (same as APP_ENV).
    'app_env' => env('KK_APP_ENV', env('APP_ENV', 'production')),

    // Websites (other than this one) that may call the API from a browser. Normally empty.
    'allowed_origins' => array_values(array_filter(explode(',', (string) env('KK_ALLOWED_ORIGINS', '')))),

    // ---- verification codes at sign-up ----
    // none = off (default) | email = Gmail | sms = SMS gateway
    // (Password codes, for "Forgot password" and "Change password", ALWAYS go by e-mail, whatever this says.)
    'otp_channel' => env('KK_OTP_CHANNEL', 'none'),

    // Password codes for an ADMIN account are sent here instead of to the admin's log-in e-mail
    // (the default admin@gmail.com is not a mailbox you own). Default: the Gmail that sends the codes.
    'admin_recovery_email' => env('KK_ADMIN_RECOVERY_EMAIL') ?: env('GMAIL_ADDRESS'),

    'mail' => [
        'driver'    => env('KK_MAIL_DRIVER', 'smtp'),        // smtp = really send | log = local testing (storage/logs/mail-outbox.log)
        'host'      => env('KK_MAIL_HOST', 'smtp.gmail.com'),
        'port'      => (int) env('KK_MAIL_PORT', 587),        // 587 = STARTTLS, 465 = SSL
        'username'  => env('GMAIL_ADDRESS'),
        'password'  => str_replace(' ', '', (string) env('GMAIL_APP_PASSWORD', '')),
        'from_name' => env('KK_MAIL_FROM_NAME', 'KitaKita'),
        'ca_bundle' => env('KK_MAIL_CA_BUNDLE', env('KK_SMS_CA_BUNDLE')),
        'timeout'   => 20,
    ],

    // Travel distance and time to a job (OSRM, free, no API key). Point OSRM_BASE_URL at your own server for heavy use.
    'routing' => [
        'base_url'  => env('OSRM_BASE_URL', 'https://router.project-osrm.org'),
        'timeout'   => 6,
        'cache_min' => 60,
        'ca_bundle' => env('KK_ROUTING_CA_BUNDLE', env('KK_SMS_CA_BUNDLE')),
    ],

    'sms' => [
        'driver'         => env('KK_SMS_DRIVER', 'semaphore'),   // semaphore | textbee | log (local testing: storage/logs/sms-outbox.log)
        'api_key'        => env('SEMAPHORE_API_KEY'),
        'sender_name'    => env('SEMAPHORE_SENDER_NAME'),
        'route'          => env('SEMAPHORE_ROUTE', 'otp'),
        'base_url'       => env('SEMAPHORE_BASE_URL', 'https://api.semaphore.co/api/v4/'),
        'ca_bundle'      => env('KK_SMS_CA_BUNDLE'),
        'timeout'        => 15,
        'textbee_key'    => env('TEXTBEE_API_KEY'),
        'textbee_device' => env('TEXTBEE_DEVICE_ID'),
        'textbee_url'    => env('TEXTBEE_BASE_URL', 'https://api.textbee.dev/api/v1'),
    ],

    'otp' => [
        'length'          => 6,
        'ttl_seconds'     => 300,     // a code expires after 5 minutes
        'resend_seconds'  => 60,
        'max_attempts'    => 5,       // wrong tries allowed per code
        'max_per_hour'    => 5,
        'pending_minutes' => 30,
        'reset_minutes'   => 10,      // after the code is accepted, time allowed to type the new password
    ],

    // ---- brute-force protection ----
    'login' => [
        'max_failures' => 5,          // wrong passwords in a row before the account is locked
        'lock_minutes' => 15,
    ],

    // ---- e-mail checks at sign-up ----
    'email_check' => [
        'dns'           => (bool) env('KK_EMAIL_DNS_CHECK', true),
        'disposable'    => true,
        'dns_overrides' => (array) json_decode((string) env('KK_DNS_OVERRIDES', '{}'), true),   // testing aid only
    ],
];
