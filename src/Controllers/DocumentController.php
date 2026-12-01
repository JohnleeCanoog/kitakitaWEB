<?php

namespace App\Controllers;

use App\Core\FileResponse;
use App\Core\Request;

class DocumentController extends Controller
{
    /**
     * GET /documents/{id}: sends the file itself (not JSON).
     * Files live in storage/uploads, which the web server never serves directly.
     */
    public function show(Request $request, int $id)
    {
        $viewer = require_user();
        $doc = row('SELECT * FROM user_documents WHERE document_id = ?', [$id]);
        if ($doc === null || !can_view_documents($viewer, (int) $doc['user_id'])) {
            fail(404, 'Document not found.');
        }
        $path = realpath(upload_dir() . '/' . $doc['stored_name']);
        $root = realpath(upload_dir());
        if ($path === false || $root === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            fail(404, 'The file is missing on the server.');
        }
        $ext = DOC_MIME[$doc['mime_type']] ?? 'bin';
        $name = preg_replace('/[^\w.\-]+/', '_', pathinfo($doc['original_name'], PATHINFO_FILENAME)) . '.' . $ext;

        return new FileResponse($path, [
            'Content-Type'           => $doc['mime_type'],
            'Content-Disposition'    => 'inline; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
