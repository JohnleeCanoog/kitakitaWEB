<?php
/**
 * Makes a new APP_KEY and writes it into .env (only when .env has none yet).
 *   php bin/key.php            fills an empty APP_KEY
 *   php bin/key.php --show     only prints a new key
 * Keep the same key once the site has users: the stored ID-number checks and sessions depend on it.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$key = 'base64:' . base64_encode(random_bytes(32));
if (in_array('--show', $argv, true)) {
    echo $key, PHP_EOL;
    exit(0);
}
$env = dirname(__DIR__) . '/.env';
if (!is_file($env)) {
    copy(dirname(__DIR__) . '/.env.example', $env);
    echo "Made .env from .env.example", PHP_EOL;
}
$text = (string) file_get_contents($env);
if (preg_match('/^APP_KEY=(.+)$/m', $text, $m) && trim($m[1]) !== '') {
    echo "APP_KEY is already set. Not changed.", PHP_EOL;
    exit(0);
}
$text = preg_match('/^APP_KEY=.*$/m', $text) ? preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=' . $key, $text) : $text . PHP_EOL . 'APP_KEY=' . $key . PHP_EOL;
file_put_contents($env, $text);
echo "APP_KEY written to .env", PHP_EOL;
