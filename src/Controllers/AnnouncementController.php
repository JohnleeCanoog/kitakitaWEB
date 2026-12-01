<?php

namespace App\Controllers;

use App\Core\Request;

/** Admin announcements (sent to everyone, or only job seekers / employers, as a notification) and the activity log. */
class AnnouncementController extends Controller
{
    /** GET /admin/announcements */
    public function index(Request $request)
    {
        require_user(['admin']);
        $items = rows(
            'SELECT a.*, u.full_name AS admin_name FROM announcements a LEFT JOIN users u ON u.user_id = a.admin_id
             ORDER BY a.created_at DESC, a.announcement_id DESC LIMIT 50'
        );
        return ['items' => array_map(fn($a) => [
            'announcement_id' => (int) $a['announcement_id'],
            'title'           => $a['title'],
            'body'            => $a['body'],
            'audience'        => $a['audience'],
            'recipients'      => (int) $a['recipients'],
            'sent_by'         => $a['admin_name'],
            'sent_at'         => iso($a['created_at']),
        ], $items)];
    }

    /** POST /admin/announcements { title, body, audience: all|students|employers } */
    public function store(Request $request)
    {
        $admin = require_user(['admin']);
        $in = json_body();
        $data = [
            'title'    => is_string($in['title'] ?? null) ? trim($in['title']) : '',
            'body'     => is_string($in['body'] ?? null) ? trim($in['body']) : '',
            'audience' => $in['audience'] ?? 'all',
        ];
        $errors = [];
        if (mb_strlen($data['title']) < 3 || mb_strlen($data['title']) > 150) {
            $errors['title'] = 'Write a title of 3 to 150 characters.';
        }
        if (mb_strlen($data['body']) < 3 || mb_strlen($data['body']) > 1000) {
            $errors['body'] = 'Write a message of 3 to 1,000 characters.';
        }
        if (!in_array($data['audience'], ['all', 'students', 'employers'], true)) {
            $errors['audience'] = 'Choose who should receive this.';
        }
        if ($errors) {
            fail(422, 'Please fix the highlighted fields.', $errors);
        }
        $roles = ['all' => ['student', 'employer'], 'students' => ['student'], 'employers' => ['employer']][$data['audience']];
        $marks = implode(',', array_fill(0, count($roles), '?'));
        $people = rows("SELECT user_id FROM users WHERE account_status = 'active' AND role IN ($marks)", $roles);
        foreach ($people as $person) {
            notify((int) $person['user_id'], 'Announcement: ' . $data['title'], mb_substr($data['body'], 0, 255), 'announcements');
        }
        q('INSERT INTO announcements (admin_id, title, body, audience, recipients) VALUES (?, ?, ?, ?, ?)',
            [$admin['user_id'], $data['title'], $data['body'], $data['audience'], count($people)]);
        $id = insert_id();
        log_activity('announcement.sent', 'announcement', $id, $data['title'] . ' (' . count($people) . ' people)');
        response_status(201);
        return ['announcement_id' => $id, 'recipients' => count($people)];
    }

    /** GET /announcements: what the logged-in job seeker or employer was sent. */
    public function mine(Request $request)
    {
        $user = require_user(['student', 'employer']);
        $audience = $user['role'] === 'student' ? 'students' : 'employers';
        $items = rows("SELECT title, body, created_at FROM announcements WHERE audience IN ('all', ?) ORDER BY created_at DESC, announcement_id DESC LIMIT 30", [$audience]);
        return ['items' => array_map(fn($a) => ['title' => $a['title'], 'body' => $a['body'], 'sent_at' => iso($a['created_at'])], $items)];
    }

    /** GET /admin/activity   Query: q (action or details), limit, offset */
    public function activity(Request $request)
    {
        require_user(['admin']);
        [$limit, $offset] = paging(100, 200);
        $where = '';
        $params = [];
        $search = query_text('q');
        if ($search !== '') {
            $like = '%' . like_escape(mb_substr($search, 0, 60)) . '%';
            $where = 'WHERE l.action LIKE ? OR l.details LIKE ? OR u.full_name LIKE ?';
            $params = [$like, $like, $like];
        }
        $total = (int) val("SELECT COUNT(*) FROM activity_log l LEFT JOIN users u ON u.user_id = l.actor_user_id $where", $params);
        $items = rows(
            "SELECT l.*, u.full_name AS actor_name, u.role AS actor_role
             FROM activity_log l LEFT JOIN users u ON u.user_id = l.actor_user_id
             $where ORDER BY l.log_id DESC LIMIT $limit OFFSET $offset",
            $params
        );
        return ['total' => $total, 'items' => array_map(fn($l) => [
            'log_id'      => (int) $l['log_id'],
            'action'      => $l['action'],
            'actor'       => $l['actor_name'] ?? 'System',
            'actor_role'  => $l['actor_role'],
            'target_type' => $l['target_type'],
            'target_id'   => $l['target_id'] === null ? null : (int) $l['target_id'],
            'details'     => $l['details'],
            'ip_address'  => $l['ip_address'],
            'at'          => iso($l['created_at']),
        ], $items)];
    }
}
