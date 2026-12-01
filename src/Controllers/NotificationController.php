<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class NotificationController extends Controller
{
    public function notifications(Request $request)
    {
        $p = $request->params();
        $user = require_user([], true);
        $items = rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 30', [$user['user_id']]);
        return [
            'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['user_id']]),
            'items'  => array_map(fn($n) => [
                'notification_id' => (int) $n['notification_id'],
                'title'           => $n['title'],
                'body'            => $n['body'],
                'link_view'       => $n['link_view'],
                'read'            => $n['read_at'] !== null,
                'created_at'      => iso($n['created_at']),
            ], $items),
        ];
    }

    public function notificationsRead(Request $request)
    {
        $p = $request->params();
        $user = require_user([], true);
        q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$user['user_id']]);
        return ['unread' => 0];
    }
}
