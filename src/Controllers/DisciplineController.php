<?php

namespace App\Controllers;

use App\Core\Request;

/**
 * Warnings, strikes, appeals and low-rating flags.
 *  - A warning is only a recorded notice. A strike counts: the third ACTIVE strike suspends the account.
 *  - A warning, a strike or a suspension can be appealed once, within 7 days. Approving an appeal
 *    removes the strike or reactivates the account.
 *  - A low average rating never punishes anyone by itself: it opens a flag that an admin reviews.
 *  - Every decision records who decided, when and why (and goes to the activity log).
 */
class DisciplineController extends Controller
{
    private function text(string $field = 'reason', int $min = 5, int $max = 500): string
    {
        $v = json_body()[$field] ?? null;
        $v = is_string($v) ? trim($v) : '';
        if (mb_strlen($v) < $min || mb_strlen($v) > $max) {
            fail(422, 'Please fix the highlighted fields.', [$field => "Please write $min to $max characters."]);
        }
        return $v;
    }

    private function kind(): string
    {
        $kind = json_body()['kind'] ?? null;
        if (!in_array($kind, ['warning', 'strike'], true)) {
            fail(422, 'Please fix the highlighted fields.', ['kind' => 'Choose a warning or a strike.']);
        }
        return $kind;
    }

    private function fmt(array $s): array
    {
        return [
            'strike_id'     => (int) $s['strike_id'],
            'kind'          => $s['kind'],
            'reason'        => $s['reason'],
            'status'        => $s['status'],
            'issued_at'     => iso($s['issued_at']),
            'revoked_at'    => iso($s['revoked_at']),
            'revoke_reason' => $s['revoke_reason'],
        ];
    }

    /* ------------------------------ admin: warnings and strikes ------------------------------ */

    /** POST /admin/users/{id}/strikes { kind: warning|strike, reason } */
    public function issue(Request $request)
    {
        $admin = require_user(['admin']);
        $kind = $this->kind();
        $reason = $this->text();
        $result = transaction(fn() => issue_discipline((int) $request->param('id'), $kind, $reason, (int) $admin['user_id']));
        response_status(201);
        return $result;
    }

    /** GET /admin/strikes   Query: status (active|revoked) */
    public function adminIndex(Request $request)
    {
        require_user(['admin']);
        $status = query_text('status');
        $where = in_array($status, ['active', 'revoked'], true) ? 'WHERE s.status = ?' : '';
        $items = rows(
            "SELECT s.*, u.full_name, u.role, u.account_status, a.full_name AS admin_name
             FROM strikes s JOIN users u ON u.user_id = s.user_id LEFT JOIN users a ON a.user_id = s.issued_by_admin_id
             $where ORDER BY s.issued_at DESC, s.strike_id DESC LIMIT 200",
            $where ? [$status] : []
        );
        return ['limit' => STRIKE_LIMIT, 'items' => array_map(fn($s) => $this->fmt($s) + [
            'user'      => ['user_id' => (int) $s['user_id'], 'full_name' => $s['full_name'], 'role' => $s['role'], 'account_status' => $s['account_status']],
            'issued_by' => $s['admin_name'],
        ], $items)];
    }

    /** POST /admin/strikes/{id}/revoke { reason } */
    public function revoke(Request $request)
    {
        $admin = require_user(['admin']);
        $reason = $this->text();
        $strike = row('SELECT * FROM strikes WHERE strike_id = ?', [(int) $request->param('id')]);
        if ($strike === null) {
            fail(404, 'Record not found.');
        }
        if ($strike['status'] !== 'active') {
            fail(409, 'This record was already revoked.');
        }
        self::revokeStrike($strike, (int) $admin['user_id'], $reason);
        return ['strike_id' => (int) $strike['strike_id'], 'status' => 'revoked', 'active_strikes' => active_strike_count((int) $strike['user_id'])];
    }

    private static function revokeStrike(array $strike, int $adminId, string $reason): void
    {
        q("UPDATE strikes SET status = 'revoked', revoked_at = NOW(), revoked_by_admin_id = ?, revoke_reason = ? WHERE strike_id = ?",
            [$adminId, $reason, $strike['strike_id']]);
        notify((int) $strike['user_id'], 'Your ' . $strike['kind'] . ' was removed', mb_substr($reason, 0, 200), 'standing');
        log_activity($strike['kind'] . '.revoked', 'user', (int) $strike['user_id'], $reason, $adminId);
    }

    /* ------------------------------ the person: standing and appeals ------------------------------ */

    /**
     * GET /me/strikes: my warnings and strikes, my suspension (if any), and what can still be appealed.
     * Also works while the account is suspended (that is the point of it).
     */
    public function mine(Request $request)
    {
        $user = require_user(['student', 'employer'], true);
        $uid = (int) $user['user_id'];
        $items = rows(
            "SELECT s.*, ap.status AS appeal_status, ap.decision_reason, ap.appeal_id,
                    (s.issued_at >= NOW() - INTERVAL " . APPEAL_DAYS . " DAY) AS in_window
             FROM strikes s LEFT JOIN appeals ap ON ap.strike_id = s.strike_id AND ap.target = 'strike'
             WHERE s.user_id = ? ORDER BY s.issued_at DESC, s.strike_id DESC",
            [$uid]
        );
        $suspension = null;
        $u = row("SELECT account_status, suspended_at, suspension_reason,
                         (suspended_at >= NOW() - INTERVAL " . APPEAL_DAYS . " DAY) AS in_window FROM users WHERE user_id = ?", [$uid]);
        if ($u['account_status'] === 'suspended') {
            $appeal = row("SELECT status, decision_reason FROM appeals WHERE user_id = ? AND target = 'suspension' AND suspension_at <=> ? ORDER BY appeal_id DESC LIMIT 1",
                [$uid, $u['suspended_at']]);
            $suspension = [
                'suspended_at' => iso($u['suspended_at']),
                'reason'       => $u['suspension_reason'],
                'can_appeal'   => $appeal === null && (int) $u['in_window'] === 1,
                'appeal'       => $appeal,
            ];
        }
        return [
            'account_status' => $u['account_status'],
            'suspension'     => $suspension,
            'active_strikes' => active_strike_count($uid),
            'limit'          => STRIKE_LIMIT,
            'appeal_days'    => APPEAL_DAYS,
            'items'          => array_map(fn($s) => $this->fmt($s) + [
                'can_appeal' => $s['status'] === 'active' && $s['appeal_id'] === null && (int) $s['in_window'] === 1,
                'appeal'     => $s['appeal_id'] === null ? null : ['status' => $s['appeal_status'], 'decision_reason' => $s['decision_reason']],
            ], $items),
        ];
    }

    /** POST /me/appeals { target: strike|suspension, strike_id?, message } */
    public function appeal(Request $request)
    {
        $user = require_user(['student', 'employer'], true);
        $uid = (int) $user['user_id'];
        $in = json_body();
        $target = ($in['target'] ?? 'strike') === 'suspension' ? 'suspension' : 'strike';
        $message = $this->text('message', 10, 1500);

        if ($target === 'suspension') {
            $u = row('SELECT account_status, suspended_at, (suspended_at >= NOW() - INTERVAL ' . APPEAL_DAYS . ' DAY) AS in_window FROM users WHERE user_id = ?', [$uid]);
            if ($u['account_status'] !== 'suspended') {
                fail(409, 'Your account is not suspended.');
            }
            if ((int) $u['in_window'] !== 1) {
                fail(409, 'The ' . APPEAL_DAYS . '-day period to appeal this suspension has ended.');
            }
            if (val("SELECT 1 FROM appeals WHERE user_id = ? AND target = 'suspension' AND suspension_at <=> ?", [$uid, $u['suspended_at']])) {
                fail(409, 'You already appealed this suspension.');
            }
            q("INSERT INTO appeals (user_id, target, suspension_at, message) VALUES (?, 'suspension', ?, ?)", [$uid, $u['suspended_at'], $message]);
            $label = 'their suspension';
        } else {
            if ($user['account_status'] === 'suspended') {
                fail(409, 'Your account is suspended. Please appeal the suspension instead.');
            }
            $strikeId = filter_var($in['strike_id'] ?? null, FILTER_VALIDATE_INT);
            $strike = row('SELECT s.*, (s.issued_at >= NOW() - INTERVAL ' . APPEAL_DAYS . ' DAY) AS in_window FROM strikes s WHERE s.strike_id = ? AND s.user_id = ?',
                [$strikeId ?: 0, $uid]);
            if ($strike === null) {
                fail(404, 'Record not found.');
            }
            if ($strike['status'] !== 'active') {
                fail(409, 'This record was already removed, so there is nothing to appeal.');
            }
            if ((int) $strike['in_window'] !== 1) {
                fail(409, 'The ' . APPEAL_DAYS . '-day period to appeal this has ended.');
            }
            if (val("SELECT 1 FROM appeals WHERE strike_id = ?", [$strike['strike_id']])) {
                fail(409, 'You already appealed this. Each record can be appealed once.');
            }
            q("INSERT INTO appeals (user_id, target, strike_id, message) VALUES (?, 'strike', ?, ?)", [$uid, $strike['strike_id'], $message]);
            $label = 'a ' . $strike['kind'];
        }
        $id = insert_id();
        notify_admins('New appeal to review', $user['full_name'] . " appealed $label.", 'admin-discipline');
        log_activity('appeal.submitted', 'appeal', $id, "About $label");
        response_status(201);
        return ['appeal_id' => $id, 'status' => 'pending'];
    }

    /* ------------------------------ admin: appeals ------------------------------ */

    /** GET /admin/appeals   Query: status (pending|approved|rejected) */
    public function appeals(Request $request)
    {
        require_user(['admin']);
        $status = query_text('status');
        $where = in_array($status, ['pending', 'approved', 'rejected'], true) ? 'WHERE ap.status = ?' : '';
        $items = rows(
            "SELECT ap.*, u.full_name, u.role, u.account_status, u.suspension_reason,
                    s.kind, s.reason AS strike_reason, s.issued_at, s.status AS strike_status
             FROM appeals ap JOIN users u ON u.user_id = ap.user_id LEFT JOIN strikes s ON s.strike_id = ap.strike_id
             $where ORDER BY (ap.status = 'pending') DESC, ap.submitted_at DESC LIMIT 200",
            $where ? [$status] : []
        );
        return ['items' => array_map(fn($a) => [
            'appeal_id'       => (int) $a['appeal_id'],
            'target'          => $a['target'],
            'status'          => $a['status'],
            'message'         => $a['message'],
            'submitted_at'    => iso($a['submitted_at']),
            'decided_at'      => iso($a['decided_at']),
            'decision_reason' => $a['decision_reason'],
            'user'            => ['user_id' => (int) $a['user_id'], 'full_name' => $a['full_name'], 'role' => $a['role'], 'account_status' => $a['account_status']],
            'strike'          => $a['target'] === 'strike' && $a['strike_id'] !== null
                ? ['strike_id' => (int) $a['strike_id'], 'kind' => $a['kind'], 'reason' => $a['strike_reason'], 'issued_at' => iso($a['issued_at']), 'status' => $a['strike_status']]
                : null,
            'suspension'      => $a['target'] === 'suspension' ? ['suspended_at' => iso($a['suspension_at']), 'reason' => $a['suspension_reason']] : null,
        ], $items)];
    }

    /** POST /admin/appeals/{id}/approve { reason }  and  /reject { reason } */
    public function approve(Request $request)
    {
        return $this->decide((int) $request->param('id'), 'approved');
    }

    public function reject(Request $request)
    {
        return $this->decide((int) $request->param('id'), 'rejected');
    }

    private function decide(int $appealId, string $decision): array
    {
        $admin = require_user(['admin']);
        $reason = $this->text();
        $appeal = row('SELECT ap.*, s.kind FROM appeals ap LEFT JOIN strikes s ON s.strike_id = ap.strike_id WHERE ap.appeal_id = ?', [$appealId]);
        if ($appeal === null) {
            fail(404, 'Appeal not found.');
        }
        if ($appeal['status'] !== 'pending') {
            fail(409, 'This appeal was already decided.');
        }
        $adminId = (int) $admin['user_id'];
        return transaction(function () use ($adminId, $appeal, $decision, $reason) {
            q('UPDATE appeals SET status = ?, decided_by_admin_id = ?, decided_at = NOW(), decision_reason = ? WHERE appeal_id = ?',
                [$decision, $adminId, $reason, $appeal['appeal_id']]);
            if ($decision === 'approved' && $appeal['target'] === 'suspension') {
                if (val('SELECT account_status FROM users WHERE user_id = ?', [$appeal['user_id']]) === 'suspended') {
                    reactivate_account((int) $appeal['user_id'], $adminId, 'Appeal approved: ' . $reason);
                }
            } elseif ($decision === 'approved') {
                $strike = row('SELECT * FROM strikes WHERE strike_id = ?', [$appeal['strike_id']]);
                if ($strike !== null && $strike['status'] === 'active') {
                    self::revokeStrike($strike, $adminId, 'Appeal approved: ' . $reason);
                }
            } else {
                notify((int) $appeal['user_id'], 'Your appeal was not approved', mb_substr($reason, 0, 200), 'standing');
            }
            log_activity('appeal.' . $decision, 'appeal', (int) $appeal['appeal_id'], $reason, $adminId);
            return ['appeal_id' => (int) $appeal['appeal_id'], 'status' => $decision];
        });
    }

    /* ------------------------------ admin: low-rating flags ------------------------------ */

    /** GET /admin/flags   Query: status = open (default) | dismissed | actioned | all */
    public function flags(Request $request)
    {
        require_user(['admin']);
        $status = query_text('status') ?: 'open';
        $where = in_array($status, ['open', 'dismissed', 'actioned'], true) ? 'WHERE f.status = ?' : '';
        $items = rows(
            "SELECT f.*, u.full_name, u.role, u.account_status, ep.employer_name
             FROM account_flags f JOIN users u ON u.user_id = f.user_id LEFT JOIN employer_profiles ep ON ep.user_id = u.user_id
             $where ORDER BY f.created_at DESC, f.flag_id DESC LIMIT 200",
            $where ? [$status] : []
        );
        return ['items' => array_map(function ($f) {
            $recent = rows('SELECT r.score, r.comment, r.created_at FROM ratings r WHERE r.reviewee_id = ? ORDER BY r.rating_id DESC LIMIT 5', [$f['user_id']]);
            return [
                'flag_id'      => (int) $f['flag_id'],
                'status'       => $f['status'],
                'reason'       => $f['reason'],
                'avg_score'    => (float) $f['avg_score'],
                'rating_count' => (int) $f['rating_count'],
                'action_taken' => $f['action_taken'],
                'review_note'  => $f['review_note'],
                'created_at'   => iso($f['created_at']),
                'user'         => ['user_id' => (int) $f['user_id'], 'full_name' => $f['employer_name'] ?: $f['full_name'], 'role' => $f['role'], 'account_status' => $f['account_status']],
                'recent'       => array_map(fn($r) => ['score' => (int) $r['score'], 'comment' => $r['comment'], 'at' => iso($r['created_at'])], $recent),
            ];
        }, $items)];
    }

    private function openFlag(int $flagId): array
    {
        $flag = row('SELECT * FROM account_flags WHERE flag_id = ?', [$flagId]);
        if ($flag === null) {
            fail(404, 'Flag not found.');
        }
        if ($flag['status'] !== 'open') {
            fail(409, 'This flag was already reviewed.');
        }
        return $flag;
    }

    /** POST /admin/flags/{id}/dismiss { reason } */
    public function flagDismiss(Request $request)
    {
        $admin = require_user(['admin']);
        $note = $this->text();
        $flag = $this->openFlag((int) $request->param('id'));
        q("UPDATE account_flags SET status = 'dismissed', reviewed_by_admin_id = ?, reviewed_at = NOW(), review_note = ? WHERE flag_id = ?",
            [$admin['user_id'], $note, $flag['flag_id']]);
        log_activity('flag.dismissed', 'user', (int) $flag['user_id'], $note);
        return ['flag_id' => (int) $flag['flag_id'], 'status' => 'dismissed'];
    }

    /** POST /admin/flags/{id}/action { kind: warning|strike, reason } */
    public function flagAction(Request $request)
    {
        $admin = require_user(['admin']);
        $kind = $this->kind();
        $reason = $this->text();
        $flag = $this->openFlag((int) $request->param('id'));
        return transaction(function () use ($admin, $kind, $reason, $flag) {
            $result = issue_discipline((int) $flag['user_id'], $kind, $reason, (int) $admin['user_id']);
            q("UPDATE account_flags SET status = 'actioned', action_taken = ?, reviewed_by_admin_id = ?, reviewed_at = NOW(), review_note = ? WHERE flag_id = ?",
                [$kind, $admin['user_id'], $reason, $flag['flag_id']]);
            return ['flag_id' => (int) $flag['flag_id'], 'status' => 'actioned'] + $result;
        });
    }
}
