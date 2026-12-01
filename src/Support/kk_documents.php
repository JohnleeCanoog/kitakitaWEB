<?php
/**
 * Uploaded credentials: COR + school ID (job seekers), valid ID + business permit (employers).
 *
 * Files are saved in api/storage/uploads/ (blocked from the browser by .htaccess) under a
 * random name, and are only sent through GET /documents/{id} to people allowed to see them:
 * the owner, admins, and employers the job seeker applied to.
 */

const DOC_TYPES = [
    'student'  => ['cor' => 'Certificate of Registration (COR)', 'school_id' => 'School ID'],
    'employer' => ['valid_id' => 'Government-issued ID', 'business_permit' => 'Business permit / DTI / SEC'],
];
const DOC_REQUIRED = ['student' => ['cor', 'school_id'], 'employer' => ['valid_id']];
const DOC_MAX_BYTES = 5 * 1024 * 1024;
const DOC_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

function doc_label(string $type): string
{
    return DOC_TYPES['student'][$type] ?? DOC_TYPES['employer'][$type] ?? $type;
}

/**
 * The real type of a file from its first bytes (works without PHP's fileinfo extension).
 * The file name and the browser's claimed type are never trusted.
 */
function document_sniff(string $path): string
{
    $head = (string) file_get_contents($path, false, null, 0, 8);
    if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) return 'image/png';
    if (str_starts_with($head, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($head, '%PDF-')) return 'application/pdf';
    return '';
}

/** The user's documents as sent to the client (no file paths). */
function documents_of(int $userId): array
{
    return array_map(fn($d) => [
        'document_id'   => (int) $d['document_id'],
        'doc_type'      => $d['doc_type'],
        'label'         => doc_label($d['doc_type']),
        'original_name' => $d['original_name'],
        'mime_type'     => $d['mime_type'],
        'is_image'      => str_starts_with($d['mime_type'], 'image/'),
        'size_bytes'    => (int) $d['size_bytes'],
        'uploaded_at'   => iso($d['uploaded_at']),
        'url'           => 'documents/' . (int) $d['document_id'],
    ], rows("SELECT * FROM user_documents WHERE user_id = ? ORDER BY FIELD(doc_type, 'cor', 'school_id', 'valid_id', 'business_permit')", [$userId]));
}

/**
 * Saves $_FILES['file'] as the user's document of $type (replacing an older one).
 * Checks the real file content, not just the name: JPG, PNG or PDF, at most 5 MB.
 */
function document_store(int $userId, string $type): array
{
    $f = $_FILES['file'] ?? null;
    if (!is_array($f) || is_array($f['error'] ?? null)) {
        fail(422, 'Please choose a file to upload.', ['file' => 'Missing file.']);
    }
    $tooBig = 'The file is too large. The limit is 5 MB.';
    switch ((int) $f['error']) {
        case UPLOAD_ERR_OK: break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: fail(413, $tooBig, ['file' => $tooBig]);
        case UPLOAD_ERR_NO_FILE: fail(422, 'Please choose a file to upload.', ['file' => 'Missing file.']);
        default: fail(500, 'The upload did not finish. Please try again.');
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        fail(400, 'Invalid upload.');
    }
    $size = (int) filesize($f['tmp_name']);
    if ($size <= 0 || $size > DOC_MAX_BYTES) {
        fail(413, $tooBig, ['file' => $tooBig]);
    }
    $mime = document_sniff($f['tmp_name']);
    if (!isset(DOC_MIME[$mime])) {
        fail(415, 'Only JPG, PNG or PDF files are accepted.', ['file' => 'Use a JPG, PNG or PDF file.']);
    }
    if ($mime !== 'application/pdf' && @getimagesize($f['tmp_name']) === false) {
        fail(415, 'That image file could not be read. Please take a new photo or scan.', ['file' => 'Unreadable image.']);
    }

    $dir = upload_dir() . '/u' . $userId;
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        fail(500, 'The server cannot save uploads. Check that api/storage/uploads is writable.');
    }
    $stored = 'u' . $userId . '/' . bin2hex(random_bytes(16)) . '.' . DOC_MIME[$mime];
    if (!@move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $stored)) {
        fail(500, 'The server could not save the file. Please try again.');
    }

    $name = preg_replace('/[^\w.\- ()]+/u', '_', basename((string) ($f['name'] ?? 'document'))) ?: 'document';
    $name = mb_substr($name, 0, 150);
    $old = val('SELECT stored_name FROM user_documents WHERE user_id = ? AND doc_type = ?', [$userId, $type]);
    q('INSERT INTO user_documents (user_id, doc_type, original_name, stored_name, mime_type, size_bytes) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE original_name = VALUES(original_name), stored_name = VALUES(stored_name),
                               mime_type = VALUES(mime_type), size_bytes = VALUES(size_bytes), uploaded_at = NOW()',
        [$userId, $type, $name, $stored, $mime, $size]);
    if ($old !== null && !str_starts_with((string) $old, 'sample/')) {
        @unlink(upload_dir() . '/' . $old);           // the replaced file is no longer needed
    }
    return documents_of($userId);
}

/** May $viewer open documents that belong to $ownerId? */
function can_view_documents(array $viewer, int $ownerId): bool
{
    if ((int) $viewer['user_id'] === $ownerId || $viewer['role'] === 'admin') {
        return true;
    }
    if ($viewer['role'] === 'employer') {
        // An employer may see the credentials of job seekers who applied to one of their jobs.
        return (bool) val(
            "SELECT 1 FROM applications a
             JOIN job_postings j ON j.job_id = a.job_id
             JOIN student_profiles sp ON sp.student_id = a.student_id
             WHERE sp.user_id = ? AND j.employer_id = ? AND a.application_status <> 'withdrawn' LIMIT 1",
            [$ownerId, $viewer['employer_id']]
        );
    }
    return false;
}

/** GET /documents/{id}: sends the file itself (not JSON). */
