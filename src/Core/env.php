<?php
/**
 * Reads the .env file into getenv()/$_ENV, so settings and passwords stay out of the code.
 *
 *   KEY=value
 *   KEY="value with spaces"
 *   MAIL_FROM_NAME="${APP_NAME}"     (uses a value defined above it)
 *   # comment
 *
 * Values already set by the web server or the hosting panel win over the file.
 */

function kk_load_env(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
            continue;
        }

        $quote = $value[0] ?? '';
        if (($quote === '"' || $quote === "'") && ($end = strrpos($value, $quote)) > 0) {
            $value = substr($value, 1, $end - 1);
            if ($quote === '"') {
                $value = str_replace(['\\n', '\\"'], ["\n", '"'], $value);
            }
        } else {
            $value = trim(preg_replace('/\s+#.*$/', '', $value));      // KEY=value   # comment
        }
        if ($quote !== "'") {
            $value = preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', fn($m) => (string) (kk_env_raw($m[1]) ?? ''), $value);
        }

        if (kk_env_raw($key) === null) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

function kk_env_raw(string $key): ?string
{
    if (array_key_exists($key, $_ENV)) {
        return (string) $_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER) && is_scalar($_SERVER[$key]) && !str_starts_with($key, 'HTTP_')) {
        return (string) $_SERVER[$key];
    }
    $v = getenv($key);
    return $v === false ? null : $v;
}

/**
 * A setting from the environment. "true"/"false"/"null"/"empty" (also in brackets) become
 * true / false / null / ''. Missing settings give $default.
 */
function env(string $key, $default = null)
{
    $v = kk_env_raw($key);
    if ($v === null) {
        return $default;
    }
    switch (strtolower($v)) {
        case 'true':  case '(true)':  return true;
        case 'false': case '(false)': return false;
        case 'null':  case '(null)':  return null;
        case 'empty': case '(empty)': return '';
    }
    return $v;
}
