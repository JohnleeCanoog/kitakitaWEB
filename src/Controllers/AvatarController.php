<?php

namespace App\Controllers;

use App\Core\FileResponse;
use App\Core\Request;

/**
 * Profile pictures.
 *  - Only real JPG or PNG images are accepted (checked from the file's content, not its name), up to 5 MB.
 *  - The picture is re-drawn as a 400 x 400 JPG when PHP's GD extension is on. That also removes hidden data
 *    such as the GPS location a phone camera adds.
 *  - Files get a random name in storage/uploads/avatars, which the web server never serves by itself:
 *    a picture is only sent through GET /avatars/{userId} to someone who is logged in.
 */
class AvatarController extends Controller
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const SIZE = 400;

    private function dir(): string
    {
        return upload_dir() . '/avatars';
    }

    /** POST /me/avatar   multipart: file */
    public function store(Request $request)
    {
        $user = require_user();
        throttle('upload', 30, 3600, 'Too many uploads. Please try again later.');
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || is_array($f['error'] ?? null) || (int) $f['error'] === UPLOAD_ERR_NO_FILE) {
            fail(422, 'Please choose a picture.', ['file' => 'Missing file.']);
        }
        $tooBig = 'The picture is too large. The limit is 5 MB.';
        if (in_array((int) $f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            fail(413, $tooBig, ['file' => $tooBig]);
        }
        if ((int) $f['error'] !== UPLOAD_ERR_OK) {
            fail(500, 'The upload did not finish. Please try again.');
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            fail(400, 'Invalid upload.');
        }
        $size = (int) filesize($f['tmp_name']);
        if ($size <= 0 || $size > self::MAX_BYTES) {
            fail(413, $tooBig, ['file' => $tooBig]);
        }
        $mime = document_sniff($f['tmp_name']);
        $info = in_array($mime, ['image/jpeg', 'image/png'], true) ? @getimagesize($f['tmp_name']) : false;
        if ($info === false) {
            fail(415, 'Please use a JPG or PNG picture.', ['file' => 'Use a JPG or PNG picture.']);
        }
        if ($info[0] < 100 || $info[1] < 100 || $info[0] > 8000 || $info[1] > 8000) {
            fail(422, 'The picture must be between 100 and 8000 pixels on each side.', ['file' => 'Picture size not accepted.']);
        }

        if (!is_dir($this->dir()) && !@mkdir($this->dir(), 0750, true)) {
            fail(500, 'The server cannot save uploads. Check that storage/uploads is writable.');
        }
        $square = $this->squareJpeg($f['tmp_name'], $mime, $info[0], $info[1]);
        $name = bin2hex(random_bytes(16)) . ($square !== null || $mime === 'image/jpeg' ? '.jpg' : '.png');
        $saved = $square !== null
            ? @file_put_contents($this->dir() . '/' . $name, $square) !== false
            : @move_uploaded_file($f['tmp_name'], $this->dir() . '/' . $name);
        if (!$saved) {
            fail(500, 'The server could not save the picture. Please try again.');
        }
        $this->replace((int) $user['user_id'], $name);
        response_status(201);
        return ['user' => fmt_user(load_user((int) $user['user_id']))];
    }

    /** DELETE /me/avatar */
    public function destroy(Request $request)
    {
        $user = require_user();
        $this->replace((int) $user['user_id'], null);
        return ['user' => fmt_user(load_user((int) $user['user_id']))];
    }

    /** GET /avatars/{id}: the picture of user {id}, for anyone who is logged in. */
    public function show(Request $request)
    {
        require_user([], true);
        $name = val('SELECT avatar_name FROM users WHERE user_id = ?', [(int) $request->param('id')]);
        if (!is_string($name) || !preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $name) || !is_file($this->dir() . '/' . $name)) {
            fail(404, 'No profile picture.');
        }
        return new FileResponse($this->dir() . '/' . $name, [
            'Content-Type'           => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg',
            'Content-Disposition'    => 'inline; filename="profile-picture.' . substr($name, -3) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=86400',   // the address changes when the picture changes
        ]);
    }

    /** Points the user at the new file (or none) and deletes the old file. */
    private function replace(int $userId, ?string $name): void
    {
        $old = val('SELECT avatar_name FROM users WHERE user_id = ?', [$userId]);
        q('UPDATE users SET avatar_name = ? WHERE user_id = ?', [$name, $userId]);
        if (is_string($old) && preg_match('/^[a-f0-9]{32}\.(jpg|png)$/', $old)) {
            @unlink($this->dir() . '/' . $old);
        }
    }

    /** The middle square of the picture as a 400 x 400 JPG, or null when GD is not available. */
    private function squareJpeg(string $path, string $mime, int $w, int $h): ?string
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists($mime === 'image/png' ? 'imagecreatefrompng' : 'imagecreatefromjpeg')) {
            return null;
        }
        $src = $mime === 'image/png' ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if ($src === false) {
            fail(415, 'That picture could not be read. Please choose another one.', ['file' => 'Unreadable image.']);
        }
        // Phone photos are often stored sideways with a note saying how to turn them.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($path)['Orientation'] ?? 1)] ?? 0;
            if ($turn !== 0 && ($turned = imagerotate($src, $turn, 0)) !== false) {
                $src = $turned;
                [$w, $h] = [imagesx($src), imagesy($src)];
            }
        }
        $side = min($w, $h);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));      // transparent PNG parts become white
        imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($out, null, 86);
        return (string) ob_get_clean();
    }
}
