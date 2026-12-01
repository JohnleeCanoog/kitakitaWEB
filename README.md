# KitaKita (native PHP)

Student gig platform for job seekers, employers and admins. The backend is plain PHP 8 with MySQL/MariaDB and no framework and no Composer packages. It runs on XAMPP as it is and on ordinary PHP hosting.

The pages, the API addresses and the JSON answers are the same as in the Laravel version, so `public/script.js` did not change.

## Requirements

- PHP 8.1 or newer (XAMPP 8.2 is fine). Check with `php -v`.
- MySQL 8 or MariaDB 10.4+ (XAMPP comes with MariaDB).
- PHP extensions `pdo_mysql`, `mbstring`, `openssl` and `curl`. Also `gd` and `fileinfo` for profile pictures and uploads. On XAMPP, open `C:\xampp\php\php.ini` and remove the `;` in front of `extension=gd`, `extension=curl` and the others if needed, then restart Apache.

## Run it on XAMPP

1. Copy the `kitakita` folder to `C:\xampp\htdocs\kitakita`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Check `.env`. If there's no `.env`, copy `.env.example` to `.env` and run `C:\xampp\php\php.exe bin\key.php` to make an `APP_KEY`.
4. Create the tables. In a terminal inside the folder:

   ```powershell
   cd C:\xampp\htdocs\kitakita
   C:\xampp\php\php.exe database\install.php --demo
   ```

   Leave out `--demo` if you don't want the demo accounts. To wipe the database and start over: `database\install.php --fresh --demo`.
5. Open http://localhost/kitakita/

Without Apache you can also run `php -S localhost:8000 -t public public/index.php` and open http://localhost:8000.

Demo accounts: admin `admin@gmail.com` / `admin`, job seeker `maria@kitakita.ph` / `student123`, employer `hub@kitakita.ph` / `employer123`. New passwords need 8+ characters with a letter and a number.

### Keeping the database from the Laravel version

`.env` still points at `kitakita_laravel`, so your accounts, jobs and uploads carry over. Run `php database/install.php` once without `--fresh`. It sees Laravel's `migrations` table, adds whatever update the database is still missing, and leaves the data alone. Old Laravel log-ins don't carry over, so everyone logs in again once. Keep the same `APP_KEY`, because the stored ID-number checks depend on it.

## Folders

| What | Where |
|---|---|
| The only folder the browser can open (page, CSS, JS, images, address data) | `public/` |
| Front controller: every request that isn't a real file goes here | `public/index.php` |
| API routes and the middleware on each one | `routes/api.php` (list them with `php bin/routes.php`) |
| Controllers | `src/Controllers/*Controller.php` |
| Router, sessions, CSRF, security headers, error handling | `src/Core/` |
| Business rules shared by controllers (validation, OTP, mail, SMS, documents...) | `src/Support/kk_*.php` |
| The page | `views/app.php` |
| Settings | `.env` (secrets), `config/config.php` |
| Database: tables, demo data, installer, future changes | `database/schema.sql`, `database/demo_data.sql`, `database/install.php`, `database/updates/` |
| Uploaded IDs, COR and profile pictures (never reachable by URL) | `storage/uploads/` |
| Logs | `storage/logs/app.log` (server errors), `php-error.log`, `mail-outbox.log` |
| Command-line tools | `bin/key.php`, `bin/routes.php`, `bin/mail-test.php`, `bin/admin-sql.php` |

## What happens to a request

`public/index.php` loads `src/bootstrap.php` (reads `.env`, sets the time zone, turns PHP warnings into logged errors, loads classes and helpers), then `routes/api.php`, then calls `kk_handle_request()` in `src/Core/app.php`. That function:

1. sends the security headers,
2. shows the page for `/`, or finds the API route (404 or 405 if there is none),
3. starts the session (stored in the `sessions` table),
4. checks the CSRF token on POST, PUT and DELETE (419 when it's missing or wrong),
5. ties the session to the browser,
6. runs the route's middleware: `api.guard` (no other websites, JSON only), `auth`, `role:...`,
7. calls the controller method and sends its array back as `{ "ok": true, "data": ... }`. An error from `fail(404, '...')` becomes `{ "ok": false, "error": { "message", "fields" } }`. Any other exception is written to `storage/logs/app.log`, and the visitor gets a plain message unless `APP_DEBUG=true`.

### Adding a feature

1. Add the route in `routes/api.php`, for example `Route::get('/jobs/{id}/photos', [JobController::class, 'photos'])->middleware(['auth', 'role:student']);`
2. Add the method to the controller. Read input with `json_body()` or `query_text('name')`, the URL value with `$request->param('id')`, and query with `q()`, `row()`, `rows()`, `val()` (always with `?` placeholders).
3. If the database changes, add a new file to `database/updates/` and run `php database/install.php`. See `database/updates/README.md`.

## Security checklist

| Requirement | How it's done | Where |
|---|---|---|
| Secure login and logout | `password_verify`, new session ID at login, session emptied and given a new ID at logout | `AuthController`, `src/Support/kk_core.php` |
| Session management | Sessions in the database, encrypted with AES-256-GCM, HttpOnly + SameSite=Lax cookie, Secure on HTTPS, 2-hour idle timeout, ends when the browser closes, strict mode (unknown session IDs refused) | `src/Core/session.php`, `.env` `SESSION_*` |
| Authentication | `auth` and `role` middleware on every protected route | `routes/api.php`, `kk_run_middleware()` in `src/Core/app.php` |
| Role-based authorization | `role:admin`, `role:employer`, `role:student`; suspended accounts only reach Account standing | `require_user()` in `src/Support/kk_auth.php` |
| Password hashing | bcrypt (`password_hash`, cost 12), old hashes upgraded at login, strong-password rule | `password_make()` in `kk_core.php`, `InputValidator::password` |
| Input validation | `InputValidator`, e-mail/MX, address and file-content checks, all on the server; JSON text is trimmed and empty text becomes null | `src/Support/kk_validate.php`, `clean_input()` |
| CSRF | Token in `<meta name="csrf-token">`, sent back as `X-CSRF-Token`, compared with `hash_equals`, replaced at login and logout | `src/Core/session.php`, `views/app.php`, `public/script.js` |
| SQL injection | Real prepared statements only (PDO, emulation off) | `q()`, `row()`, `rows()`, `val()` in `kk_core.php` |
| XSS | Values escaped before they are shown (`esc()`), Content-Security-Policy blocks inline and foreign scripts | `public/script.js`, `kk_security_headers()` |
| Session hijacking | Session tied to the browser, encrypted session data, no framing, HTTPS-only cookie option | `kk_bind_session_to_browser()`, `kk_security_headers()` |
| Brute force | 5 wrong passwords lock the account for 15 minutes; per-IP limits on log in, sign-up, messages and uploads | `AuthController@login`, `throttle()` in `kk_otp.php` |
| Password reset and change | Only after a 6-digit code e-mailed to the owner (5 minutes, single use, 5 tries, stored as a hash); other browsers are logged out; owner notified; activity log | `PasswordController`, `kk_otp.php`, `kk_mail.php` |
| Other websites calling the API | Origin check + JSON-only requests | `kk_guard_api_request()` |
| Private files | `.env`, `src/`, `database/` and `storage/` are never served; uploads only go out through a logged-in API call | `.htaccess` files, `DocumentController`, `AvatarController` |
| Error leaks | `APP_DEBUG=false`: no SQL or file paths in answers; details go to `storage/logs/app.log` | `kk_handle_request()` |

## Tests to run and screenshot

| # | Do this | Expected |
|---|---|---|
| 1 | `php bin/routes.php` | 93 routes with `auth` and `role:...` |
| 2 | Log in, then log out | Dashboard, then back to the features page |
| 3 | Logged out: open `http://localhost/kitakita/api/me/profile` | 401 "Please log in to continue." |
| 4 | Logged in as job seeker: open `/api/admin/stats` | 403 "You do not have access to this." |
| 5 | Logged in as admin: open `/api/admin/stats` | Numbers |
| 6 | Open `http://localhost/kitakita/.env` or `/kitakita/storage/uploads/` | 404 or 403 |
| 7 | Wrong password 5 times | "This account is locked for 15 minutes." |

## Putting it online

Before uploading, change `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain
SESSION_SECURE_COOKIE=true
DB_HOST=...  DB_DATABASE=...  DB_USERNAME=...  DB_PASSWORD=...   (from the hosting panel)
KK_ADMIN_EMAIL=your admin e-mail
KK_ADMIN_PASSWORD=a strong password
```

Keep the same `APP_KEY` if you're moving an existing database. Never load the demo data on a live site.

**Hosting where you choose the document root** (VPS, most cPanel addon domains, Plesk): upload the whole folder outside `public_html`, then point the domain's document root at the `public/` folder. That's the safest setup.

**Shared hosting where only `public_html` works** (InfinityFree, Hostinger basic and similar): upload the whole folder into `public_html` and keep the `.htaccess` in the project root. It sends every request into `public/` and blocks the other folders.

Then:

1. Create the database in the hosting panel.
2. Create the tables. With SSH, run `php database/install.php`. Without SSH, open phpMyAdmin, choose the database and import `database/schema.sql`. Then make the admin: on your own computer run `php bin/admin-sql.php you@example.com "a-strong-password"`, copy the line it prints, and run it in phpMyAdmin's SQL tab.
3. Make `storage/uploads` and `storage/logs` writable (755, or 775 if PHP runs as another user).
4. Turn on HTTPS (free SSL in most panels).
5. Set the Gmail settings and `KK_OTP_CHANNEL` if you want codes by e-mail, then run `php bin/mail-test.php`.

`schema.sql` works on both MariaDB and MySQL 8. The files in `database/legacy/` use MariaDB-only syntax and are only for upgrading an old database.

For Nginx, use `root /path/to/kitakita/public;` and `location / { try_files $uri /index.php?$query_string; }`, and pass `.php` to PHP-FPM.

## What changed from the Laravel version

| Laravel | Now |
|---|---|
| `vendor/` (40 MB), Composer, `artisan` | Nothing to install |
| `routes/web.php`, `Route::prefix()->group()` | `routes/api.php`, `Route::group()` (same routes) |
| Kernel, middleware classes, exception handler | `src/Core/app.php` |
| `Auth::loginUsingId`, `Auth::id()` | `$_SESSION['uid']` through `start_login()` and `current_user()` |
| Laravel database sessions and CSRF | `src/Core/session.php` (same `sessions` table) |
| `Hash::make` / `Hash::check` | `password_make()` / `password_matches()` (same bcrypt hashes) |
| `Validator::make` | Plain checks in the controllers |
| `Cache::get` / `put` | `cache_get()` / `cache_put()` on the `cache` table |
| `php artisan migrate --seed` | `php database/install.php --demo` |
| `php artisan kitakita:mail-test` | `php bin/mail-test.php` |
| `resources/views/app.blade.php` | `views/app.php` |
| `storage/app/private/uploads` | `storage/uploads` |
