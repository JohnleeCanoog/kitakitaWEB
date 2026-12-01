<?php
/**
 * Prints the SQL that adds an admin account, for hosting without SSH:
 *   php bin/admin-sql.php admin@yourschool.edu "a-strong-password"
 * Paste the printed line into phpMyAdmin > your database > SQL.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

[$_, $email, $password] = $argv + [null, null, null];
if (!filter_var((string) $email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 8) {
    echo 'Usage: php bin/admin-sql.php admin@example.com "password with 8+ characters"', PHP_EOL;
    exit(1);
}
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
printf("INSERT INTO users (full_name, email, password_hash, role, mobile_verified_at) VALUES ('KitaKita Admin', '%s', '%s', 'admin', NOW());\n",
    addslashes(strtolower($email)), $hash);
