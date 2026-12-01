<?php

namespace App\Controllers;

use App\Core\Request;

/**
 * Messages between a job seeker and the employer of ONE application.
 * Nobody else can read or write in that conversation (checked on every request).
 */
class MessageController extends Controller
{
    /** The application with both sides, or 404/403 when the logged-in user is not part of it. */
    private function thread(int $applicationId, array $user): array
    {
        $t = row(
            'SELECT a.application_id, a.application_status, j.job_id, j.title,
                    su.user_id AS student_user_id, su.full_name AS student_name, su.account_status AS student_status,
                    eu.user_id AS employer_user_id, ep.employer_name, eu.account_status AS employer_status
             FROM applications a
             JOIN job_postings j       ON j.job_id = a.job_id
             JOIN student_profiles sp  ON sp.student_id = a.student_id
             JOIN users su             ON su.user_id = sp.user_id
             JOIN employer_profiles ep ON ep.employer_id = j.employer_id
             JOIN users eu             ON eu.user_id = ep.user_id
             WHERE a.application_id = ?',
            [$applicationId]
        );
        if ($t === null) {
            fail(404, 'Conversation not found.');
        }
        $uid = (int) $user['user_id'];
        if ($uid !== (int) $t['student_user_id'] && $uid !== (int) $t['employer_user_id']) {
            fail(403, 'You are not part of this conversation.');
        }
        return $t;
    }

    /** Messages can be sent while the application is still alive. */
    private function canSend(array $t): bool
    {
        return in_array($t['application_status'], ['pending', 'accepted', 'completed'], true)
            && $t['student_status'] === 'active' && $t['employer_status'] === 'active';
    }

    /** GET /conversations: every application the user can message about, newest activity first. */
    public function conversations(Request $request)
    {
        $user = require_user(['student', 'employer']);
        $uid = (int) $user['user_id'];
        $mine = $user['role'] === 'student' ? 'sp.user_id = ?' : 'ep.user_id = ?';
        $items = rows(
            "SELECT a.application_id, a.application_status, j.title,
                    su.full_name AS student_name, ep.employer_name,
                    (SELECT m.body FROM messages m WHERE m.application_id = a.application_id ORDER BY m.message_id DESC LIMIT 1) AS last_body,
                    (SELECT m.created_at FROM messages m WHERE m.application_id = a.application_id ORDER BY m.message_id DESC LIMIT 1) AS last_at,
                    (SELECT COUNT(*) FROM messages m WHERE m.application_id = a.application_id AND m.sender_id <> ? AND m.read_at IS NULL) AS unread
             FROM applications a
             JOIN job_postings j       ON j.job_id = a.job_id
             JOIN student_profiles sp  ON sp.student_id = a.student_id
             JOIN users su             ON su.user_id = sp.user_id
             JOIN employer_profiles ep ON ep.employer_id = j.employer_id
             WHERE $mine AND a.application_status IN ('pending','accepted','completed')
             ORDER BY (last_at IS NULL), last_at DESC, a.applied_at DESC
             LIMIT 100",
            [$uid, $uid]
        );
        $unread = 0;
        $out = [];
        foreach ($items as $c) {
            $unread += (int) $c['unread'];
            $out[] = [
                'application_id' => (int) $c['application_id'],
                'status'         => $c['application_status'],
                'job_title'      => $c['title'],
                'with'           => $user['role'] === 'student' ? $c['employer_name'] : $c['student_name'],
                'last_message'   => $c['last_body'] === null ? null : mb_substr($c['last_body'], 0, 90),
                'last_at'        => iso($c['last_at']),
                'unread'         => (int) $c['unread'],
            ];
        }
        return ['unread' => $unread, 'items' => $out];
    }

    /** GET /applications/{id}/messages: the conversation; reading it marks the other side's messages as read. */
    public function index(Request $request)
    {
        $user = require_user(['student', 'employer']);
        $t = $this->thread((int) $request->param('id'), $user);
        $uid = (int) $user['user_id'];
        q('UPDATE messages SET read_at = NOW() WHERE application_id = ? AND sender_id <> ? AND read_at IS NULL', [$t['application_id'], $uid]);
        $messages = rows('SELECT message_id, sender_id, body, created_at FROM messages WHERE application_id = ? ORDER BY message_id ASC LIMIT 500', [$t['application_id']]);
        return [
            'application_id' => (int) $t['application_id'],
            'job_title'      => $t['title'],
            'with'           => $user['role'] === 'student' ? $t['employer_name'] : $t['student_name'],
            'can_send'       => $this->canSend($t),
            'items'          => array_map(fn($m) => [
                'message_id' => (int) $m['message_id'],
                'mine'       => (int) $m['sender_id'] === $uid,
                'body'       => $m['body'],
                'sent_at'    => iso($m['created_at']),
            ], $messages),
        ];
    }

    /** POST /applications/{id}/messages { body } */
    public function store(Request $request)
    {
        $user = require_user(['student', 'employer']);
        $t = $this->thread((int) $request->param('id'), $user);
        if (!$this->canSend($t)) {
            fail(409, 'This conversation is closed, so new messages cannot be sent.');
        }
        $in = json_body();
        $body = is_string($in['body'] ?? null) ? trim($in['body']) : '';
        if ($body === '' || mb_strlen($body) > 1000) {
            fail(422, 'Please fix the highlighted fields.', ['body' => 'Write a message of up to 1,000 characters.']);
        }
        throttle('message', 60, 600, 'You are sending messages too fast. Please wait a moment.');
        $uid = (int) $user['user_id'];
        q('INSERT INTO messages (application_id, sender_id, body) VALUES (?, ?, ?)', [$t['application_id'], $uid, $body]);
        $id = insert_id();
        $toStudent = $uid === (int) $t['employer_user_id'];
        notify(
            (int) ($toStudent ? $t['student_user_id'] : $t['employer_user_id']),
            'New message about "' . $t['title'] . '"',
            ($toStudent ? $t['employer_name'] : $t['student_name']) . ': ' . mb_substr($body, 0, 120),
            'messages'
        );
        response_status(201);
        return ['message_id' => $id, 'mine' => true, 'body' => $body, 'sent_at' => iso(date('Y-m-d H:i:s'))];
    }
}
