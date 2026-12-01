<?php
/**
 * KitaKita database installer (run it from the command line, never from the browser).
 *
 *   php database/install.php                 create the database and tables, apply new updates, create the admin
 *   php database/install.php --demo          ...and add the demo accounts, jobs and applications
 *   php database/install.php --fresh --demo  DELETE EVERYTHING in the database and start over with demo data
 *   php database/install.php --status        show which updates are applied
 *
 * XAMPP on Windows:  C:\xampp\php\php.exe database\install.php --demo
 *
 * How the database grows over time:
 *   database/schema.sql      the starting point: every table of this version (never edit it for a change)
 *   database/updates/*.sql   every later change, as a new file; each runs once, in name order, on new and
 *                            old databases alike (recorded in the schema_migrations table)
 *   database/legacy/*.sql    the original update files, only used to bring an older database up to date
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../src/bootstrap.php';

$args = array_slice($argv, 1);
$fresh = in_array('--fresh', $args, true);
$demo = in_array('--demo', $args, true);
$statusOnly = in_array('--status', $args, true);
foreach ($args as $a) {
    if (!in_array($a, ['--fresh', '--demo', '--status', '--yes'], true)) {
        out("Unknown option $a. Use --demo, --fresh or --status.");
        exit(1);
    }
}

$c = kk_config('db');
out("KitaKita database installer");
out("Database : {$c['database']} on {$c['host']}:{$c['port']} as {$c['username']}");

// 1. The database itself (on hosting it usually exists already and cannot be created from here).
try {
    $server = new PDO(
        $c['socket'] !== '' ? "mysql:unix_socket={$c['socket']};charset=utf8mb4" : "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4",
        $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    out("Cannot connect to MySQL: " . $e->getMessage());
    out("Check that MySQL is running (XAMPP Control Panel > MySQL > Start) and DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD in .env.");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_\-$]+$/', (string) $c['database'])) {
    out("DB_DATABASE may only contain letters, numbers, _ - and $.");
    exit(1);
}
try {
    $server->exec("CREATE DATABASE IF NOT EXISTS `{$c['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // no permission to create databases: fine if it already exists
}
try {
    db();
} catch (PDOException $e) {
    out("Cannot open the database {$c['database']}: " . $e->getMessage());
    exit(1);
}

if ($statusOnly) {
    show_status();
    exit(0);
}

// 2. --fresh: remove every table and view.
if ($fresh) {
    if (kk_config('app_env') === 'production' && !in_array('--yes', $args, true)) {
        out("APP_ENV is production. --fresh deletes every account and job. Add --yes if you really mean it.");
        exit(1);
    }
    drop_everything();
    out("Removed every table and view.");
}

// 3. Tables.
$hasUsers = table_exists('users');
system_tables();
if (!$hasUsers) {
    run_sql_file(__DIR__ . '/schema.sql');
    mark_applied('schema.sql');
    out("Created all tables (database/schema.sql).");
} else {
    upgrade_older_database();
}

// 4. Updates added after this version.
foreach (update_files() as $file) {
    $name = 'updates/' . basename($file);
    if (!is_applied($name)) {
        run_sql_file($file);
        mark_applied($name);
        out("Applied $name");
    }
}

// 5. Demo data (only into an empty database).
if ($demo) {
    if ((int) val('SELECT COUNT(*) FROM users') > 0) {
        out("Demo data skipped: the database already has accounts. Use --fresh --demo to start over.");
    } else {
        seed_demo();
        out("Added the demo data. Log ins: admin@gmail.com / admin, maria@kitakita.ph / student123, hub@kitakita.ph / employer123");
        out("Do not use the demo data on a live site: those passwords are public.");
    }
}

// 6. The admin account.
ensure_admin();

out("Done. Open the site in your browser.");

/* ======================================================================== */

function out(string $line): void
{
    fwrite(STDOUT, $line . PHP_EOL);
}

function table_exists(string $table): bool
{
    return val('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]) > 0;
}

/** Runs the statements of a .sql file one by one (an error in any statement stops the installer). */
function run_sql_file(string $path): void
{
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($path));
    foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $statement) {
        if (trim($statement) === '') {
            continue;
        }
        try {
            db()->exec($statement);
        } catch (PDOException $e) {
            out("Error in " . basename($path) . ": " . $e->getMessage());
            out("Statement: " . mb_substr(trim($statement), 0, 300));
            exit(1);
        }
    }
}

/** Tables the PHP code itself needs: sessions, cache, and the list of applied updates. */
function system_tables(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `file` varchar(190) NOT NULL, `applied_at` datetime NOT NULL DEFAULT current_timestamp(), PRIMARY KEY (`file`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS `sessions` (
        `id` varchar(255) NOT NULL, `user_id` bigint(20) unsigned DEFAULT NULL, `ip_address` varchar(45) DEFAULT NULL,
        `user_agent` text DEFAULT NULL, `payload` longtext NOT NULL, `last_activity` int(11) NOT NULL,
        PRIMARY KEY (`id`), KEY `sessions_user_id_index` (`user_id`), KEY `sessions_last_activity_index` (`last_activity`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS `cache` (
        `key` varchar(255) NOT NULL, `value` mediumtext NOT NULL, `expiration` int(11) NOT NULL,
        PRIMARY KEY (`key`), KEY `cache_expiration_index` (`expiration`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function is_applied(string $name): bool
{
    return val('SELECT 1 FROM schema_migrations WHERE file = ?', [$name]) !== null;
}

function mark_applied(string $name): void
{
    q('INSERT IGNORE INTO schema_migrations (file) VALUES (?)', [$name]);
}

function update_files(): array
{
    $files = glob(__DIR__ . '/updates/*.sql') ?: [];
    sort($files, SORT_STRING);
    return $files;
}

/**
 * A database made by the Laravel version (it has a "migrations" table) or an older KitaKita:
 * apply the original update files it is still missing.
 */
function upgrade_older_database(): void
{
    if (is_applied('schema.sql')) {
        return;                                    // made by this installer: only updates/ matter
    }
    $legacy = [
        '01_core_tables.sql'                         => '2026_11_01_000001_create_kitakita_tables',
        '02_profiles_documents_addresses.sql'        => '2026_11_13_000002_add_profiles_documents_addresses',
        '03_messages_discipline_announcements.sql'   => '2026_11_16_000003_add_messages_discipline_announcements',
        '04_standing_verification_flags.sql'         => '2026_11_16_000004_add_standing_verification_flags',
        '05_password_codes.sql'                      => '2026_11_17_000005_add_password_change_codes',
        '06_profile_pictures.sql'                    => '2026_11_17_000006_add_profile_pictures',
    ];
    $laravel = table_exists('migrations') ? array_column(rows('SELECT migration FROM migrations'), 'migration') : null;
    out($laravel !== null ? "Found a database from the Laravel version: keeping all its data." : "Found an existing KitaKita database: keeping all its data.");

    foreach ($legacy as $file => $migration) {
        $done = $laravel !== null ? in_array($migration, $laravel, true) : $file === '01_core_tables.sql' || legacy_looks_applied($file);
        if (!$done) {
            run_sql_file(__DIR__ . '/legacy/' . $file);
            out("Applied legacy/$file");
        }
    }
    mark_applied('schema.sql');                    // the database now matches schema.sql; updates/ run next
}

/** Without Laravel's list: a legacy update is applied when the column it adds is there. */
function legacy_looks_applied(string $file): bool
{
    $marker = [
        '02_profiles_documents_addresses.sql'      => ['student_profiles', 'birth_date'],
        '03_messages_discipline_announcements.sql' => ['messages', null],
        '04_standing_verification_flags.sql'       => ['users', 'id_number_hash'],
        '05_password_codes.sql'                    => null,
        '06_profile_pictures.sql'                  => ['users', 'avatar_name'],
    ][$file] ?? null;
    if ($marker === null) {
        return str_contains((string) val("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mobile_otps' AND column_name = 'purpose'"), "'change'");
    }
    [$table, $column] = $marker;
    if ($column === null) {
        return table_exists($table);
    }
    return val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column]) > 0;
}

function drop_everything(): void
{
    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (rows("SELECT table_name AS n, table_type AS t FROM information_schema.tables WHERE table_schema = DATABASE()") as $r) {
        db()->exec(($r['t'] === 'VIEW' ? 'DROP VIEW IF EXISTS `' : 'DROP TABLE IF EXISTS `') . str_replace('`', '', $r['n']) . '`');
    }
    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/** Demo data for presentations: an admin, 3 job seekers, 5 employers, jobs and applications. */
function seed_demo(): void
{
    run_sql_file(__DIR__ . '/demo_data.sql');

    // Verification lasts one semester (180 days). For the demo:
    //   maria: verified for the whole semester; paolo: ends in 20 days (renewal is open); ana: ended 3 days ago.
    q("UPDATE student_profiles SET verification_expires_at = NOW() + INTERVAL 180 DAY WHERE verification_status = 'verified'");
    q("UPDATE student_profiles sp JOIN users u ON u.user_id = sp.user_id SET sp.verification_expires_at = NOW() + INTERVAL 20 DAY WHERE u.email = 'paolo@kitakita.ph'");
    q("UPDATE student_profiles sp JOIN users u ON u.user_id = sp.user_id SET sp.verification_expires_at = NOW() - INTERVAL 3 DAY WHERE u.email = 'ana@kitakita.ph'");

    // Sample ID numbers (only a keyed hash and the last 4 characters are stored).
    $ids = [
        'maria@kitakita.ph' => '2023-00145', 'paolo@kitakita.ph' => '2022-01877', 'ana@kitakita.ph' => '2021-00932',
        'hub@kitakita.ph' => 'N01-23-456789', 'greenleaf@kitakita.ph' => 'N02-19-112233', 'quickmove@kitakita.ph' => 'N03-20-445566',
        'reyes@kitakita.ph' => 'N04-18-778899',
    ];
    foreach ($ids as $email => $number) {
        $user = row('SELECT user_id, role FROM users WHERE email = ?', [$email]);
        if ($user !== null) {
            q('UPDATE users SET id_number_hash = ?, id_number_last4 = ? WHERE user_id = ?',
                [id_number_hash($user['role'], $number), substr(normalize_id_number($number), -4), $user['user_id']]);
        }
    }
}

/** Makes sure an admin exists. Uses KK_ADMIN_EMAIL and KK_ADMIN_PASSWORD from .env. */
function ensure_admin(): void
{
    if ((int) val("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) {
        return;
    }
    $email = strtolower(trim((string) env('KK_ADMIN_EMAIL', 'admin@gmail.com')));
    $password = (string) env('KK_ADMIN_PASSWORD', '');
    $made = false;
    if ($password === '') {
        $password = substr(strtr(base64_encode(random_bytes(12)), '+/', 'kK'), 0, 14);
        $made = true;
    }
    q("INSERT INTO users (full_name, email, password_hash, role, mobile_verified_at) VALUES ('KitaKita Admin', ?, ?, 'admin', NOW())",
        [$email, password_make($password)]);
    out("Created the admin account: $email");
    out($made ? "Its password is: $password   (write it down; change it after logging in)" : "Its password is the KK_ADMIN_PASSWORD in .env.");
}

function show_status(): void
{
    if (!table_exists('schema_migrations')) {
        out("No KitaKita tables yet. Run: php database/install.php");
        return;
    }
    foreach (rows('SELECT file, applied_at FROM schema_migrations ORDER BY applied_at, file') as $r) {
        out("  applied  {$r['applied_at']}  {$r['file']}");
    }
    foreach (update_files() as $file) {
        if (!is_applied('updates/' . basename($file))) {
            out("  waiting  updates/" . basename($file));
        }
    }
    out("Accounts: " . (table_exists('users') ? (int) val('SELECT COUNT(*) FROM users') : 0));
}
