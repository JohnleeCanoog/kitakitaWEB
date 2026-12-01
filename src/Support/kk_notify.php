<?php
/**
 * In-app notifications (the bell). notify() never stops the main action if it fails.
 */

function notify(int $userId, string $title, ?string $body = null, ?string $view = null): void
{
    try {
        q('INSERT INTO notifications (user_id, title, body, link_view) VALUES (?, ?, ?, ?)',
            [$userId, mb_substr($title, 0, 150), $body === null ? null : mb_substr($body, 0, 255), $view]);
    } catch (Throwable $e) {
        error_log('KitaKita notify failed: ' . $e->getMessage());
    }
}

/** Sends the same notification to every admin. */
function notify_admins(string $title, ?string $body = null, ?string $view = null): void
{
    foreach (rows("SELECT user_id FROM users WHERE role = 'admin' AND account_status = 'active'") as $a) {
        notify((int) $a['user_id'], $title, $body, $view);
    }
}

/** GET /me/notifications: the latest 30 and how many are unread. */

/** POST /me/notifications/read: marks all as read. */

/**
 * Activity log: one line per important action (who did what to what). Shown to admins.
 * Like notify(), it never stops the main action if it fails.
 */
function log_activity(string $action, ?string $targetType = null, ?int $targetId = null, ?string $details = null, ?int $actorId = null): void
{
    try {
        if ($actorId === null) {
            $user = current_user();
            $actorId = $user === null ? null : (int) $user['user_id'];
        }
        q('INSERT INTO activity_log (actor_user_id, action, target_type, target_id, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)',
            [$actorId, mb_substr($action, 0, 60), $targetType, $targetId, $details === null ? null : mb_substr($details, 0, 500), client_ip()]);
    } catch (Throwable $e) {
        error_log('KitaKita activity log failed: ' . $e->getMessage());
    }
}
