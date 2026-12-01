<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class AdminController extends Controller
{
    public function adminStats(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $r = row(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE role = 'student')                              AS students,
                (SELECT COUNT(*) FROM users WHERE role = 'employer')                             AS employers,
                (SELECT COUNT(*) FROM employer_profiles WHERE verification_status = 'verified')  AS verified_employers,
                (SELECT COUNT(*) FROM job_postings WHERE job_status = 'open')                    AS open_jobs,
                (SELECT COUNT(*) FROM applications WHERE application_status <> 'withdrawn')      AS applications,
                (SELECT COUNT(*) FROM employer_profiles
                  WHERE verification_status = 'pending' AND profile_completed_at IS NOT NULL)     AS pending_employers,
                (SELECT COUNT(*) FROM student_profiles WHERE verification_status = 'pending')    AS pending_students,
                (SELECT COUNT(*) FROM reports WHERE report_status = 'open')                      AS open_reports"
        );
        $out = array_map('intval', $r);
        $out['awaiting_verification'] = $out['pending_employers'] + $out['pending_students'];
        return $out;
    }

    public function adminEmployers(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $status = query_text('status') ?: 'pending';
        if (!in_array($status, ['pending', 'verified', 'rejected', 'all'], true)) {
            fail(400, 'status must be pending, verified, rejected or all.');
        }
        $found = rows(
            'SELECT ep.*, u.email, u.contact_number, u.account_status, u.created_at, u.id_number_last4,
                    (SELECT COUNT(*) FROM users d WHERE d.id_number_hash = u.id_number_hash AND d.user_id <> u.user_id) AS id_duplicates
             FROM employer_profiles ep JOIN users u ON u.user_id = ep.user_id
             WHERE (? = \'all\' OR ep.verification_status = ?)
               AND (? <> \'pending\' OR ep.profile_completed_at IS NOT NULL)
             ORDER BY u.created_at DESC, ep.employer_id DESC
             LIMIT 200',
            [$status, $status, $status]
        );
        return ['items' => array_map('fmt_employer_row', $found)];
    }

    public function adminEmployerApprove(Request $request)
    {
        $p = $request->params();
        return set_employer_verification((int) $p['id'], 'verified');
    }

    public function adminEmployerReject(Request $request)
    {
        $p = $request->params();
        return set_employer_verification((int) $p['id'], 'rejected');
    }

    public function adminStudents(Request $request)
    {
        $p = $request->params();
        $admin = require_user(['admin']);
        $status = query_text('status') ?: 'pending';
        if (!in_array($status, ['pending', 'verified', 'rejected', 'unsubmitted', 'all'], true)) {
            fail(400, 'status must be pending, verified, rejected, unsubmitted or all.');
        }
        $ids = array_column(rows(
            "SELECT student_id FROM student_profiles WHERE (? = 'all' OR verification_status = ?)
             ORDER BY profile_completed_at DESC, student_id DESC LIMIT 200",
            [$status, $status]
        ), 'student_id');
        return ['items' => array_map(fn($id) => student_profile_data((int) $id, $admin), $ids)];
    }

    public function adminStudentApprove(Request $request)
    {
        $p = $request->params();
        return set_student_verification((int) $p['id'], 'verified');
    }

    public function adminStudentReject(Request $request)
    {
        $p = $request->params();
        return set_student_verification((int) $p['id'], 'rejected');
    }

    public function adminApplications(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        [$limit, $offset] = paging(50, 200);
        $status = query_text('status');
        $where = ['1 = 1'];
        $args = [];
        if ($status !== '') {
            if (!in_array($status, ['pending', 'accepted', 'rejected', 'withdrawn', 'completed'], true)) {
                fail(400, 'status must be pending, accepted, rejected, withdrawn or completed.');
            }
            $where[] = 'a.application_status = ?';
            $args[] = $status;
        }
        $from = 'FROM applications a
                 JOIN job_postings j       ON j.job_id = a.job_id
                 JOIN employer_profiles ep ON ep.employer_id = j.employer_id
                 JOIN student_profiles sp  ON sp.student_id = a.student_id
                 JOIN users su             ON su.user_id = sp.user_id
                 WHERE ' . implode(' AND ', $where);
        $total = (int) val("SELECT COUNT(*) $from", $args);
        $found = rows("SELECT a.*, j.title, j.job_status, ep.employer_name, ep.user_id AS employer_user_id, su.full_name, sp.student_id
                       $from ORDER BY a.applied_at DESC, a.application_id DESC LIMIT $limit OFFSET $offset", $args);
        return [
            'items' => array_map(fn($r) => [
                'application_id' => (int) $r['application_id'],
                'status'         => $r['application_status'],
                'status_reason'  => $r['status_reason'],
                'applied_at'     => iso($r['applied_at']),
                'decided_at'     => iso($r['decided_at']),
                'completed_at'   => iso($r['completed_at']),
                'job'            => ['job_id' => (int) $r['job_id'], 'title' => $r['title'], 'job_status' => $r['job_status']],
                'employer'       => ['name' => $r['employer_name'], 'user_id' => (int) $r['employer_user_id']],
                'student'        => ['student_id' => (int) $r['student_id'], 'full_name' => $r['full_name']],
            ], $found),
            'total' => $total, 'limit' => $limit, 'offset' => $offset,
        ];
    }

    public function adminReports(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $status = query_text('status') ?: 'open';
        if (!in_array($status, ['open', 'resolved', 'dismissed', 'all'], true)) {
            fail(400, 'status must be open, resolved, dismissed or all.');
        }
        $found = rows(
            'SELECT r.*, COALESCE(rep.employer_name, ru.full_name) AS reporter_name, ru.role AS reporter_role,
                    COALESCE(tep.employer_name, tu.full_name) AS reported_name, tu.role AS reported_role,
                    tu.account_status AS reported_account_status,
                    j.title AS job_title, j.job_status
             FROM reports r
             JOIN users ru                    ON ru.user_id = r.reporter_id
             LEFT JOIN employer_profiles rep  ON rep.user_id = ru.user_id
             JOIN users tu                    ON tu.user_id = r.reported_user_id
             LEFT JOIN employer_profiles tep  ON tep.user_id = tu.user_id
             LEFT JOIN job_postings j         ON j.job_id = r.job_id
             WHERE (? = \'all\' OR r.report_status = ?)
             ORDER BY r.reported_at DESC, r.report_id DESC
             LIMIT 200',
            [$status, $status]
        );
        return ['items' => array_map(function ($r) {
            $label = $r['job_id'] !== null
                ? 'Job: ' . $r['job_title'] . ($r['job_status'] === 'deleted' ? ' (deleted)' : '')
                : ucfirst($r['reported_role']) . ': ' . $r['reported_name'];
            return [
                'report_id'         => (int) $r['report_id'],
                'status'            => $r['report_status'],
                'moderation_action' => $r['moderation_action'],
                'target_label'      => $label,
                'reason'            => $r['reason'],
                'details'           => $r['details'],
                'reporter'          => ['user_id' => (int) $r['reporter_id'], 'name' => $r['reporter_name'], 'role' => $r['reporter_role']],
                'reported_user'     => [
                    'user_id'        => (int) $r['reported_user_id'],
                    'name'           => $r['reported_name'],
                    'role'           => $r['reported_role'],
                    'account_status' => $r['reported_account_status'],
                ],
                'job'         => $r['job_id'] === null ? null : ['job_id' => (int) $r['job_id'], 'title' => $r['job_title'], 'job_status' => $r['job_status']],
                'reported_at' => iso($r['reported_at']),
                'reviewed_at' => iso($r['reviewed_at']),
            ];
        }, $found)];
    }

    public function adminReportDismiss(Request $request)
    {
        $p = $request->params();
        return close_report((int) $p['id'], 'dismiss');
    }

    public function adminReportRemoveJob(Request $request)
    {
        $p = $request->params();
        return close_report((int) $p['id'], 'remove_job');
    }

    public function adminReportSuspend(Request $request)
    {
        $p = $request->params();
        return close_report((int) $p['id'], 'suspend_user');
    }

    /** POST /admin/reports/{id}/warn  and  /strike   { reason }: closes the report with a warning or strike for the reported person. */
    public function adminReportWarn(Request $request)
    {
        return close_report((int) $request->param('id'), 'warning');
    }

    public function adminReportStrike(Request $request)
    {
        return close_report((int) $request->param('id'), 'strike');
    }

    public function adminUsers(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        [$limit, $offset] = paging(50, 200);
        $where = ["u.role <> 'admin'"];
        $args = [];
    
        $role = query_text('role');
        if ($role !== '') {
            if (!in_array($role, ['student', 'employer'], true)) {
                fail(400, 'role must be student or employer.');
            }
            $where[] = 'u.role = ?';
            $args[] = $role;
        }
        $status = query_text('status');
        if ($status !== '') {
            if (!in_array($status, ['active', 'suspended'], true)) {
                fail(400, 'status must be active or suspended.');
            }
            $where[] = 'u.account_status = ?';
            $args[] = $status;
        }
        $text = query_text('q');
        if ($text !== '') {
            $like = '%' . like_escape($text) . '%';
            $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR ep.employer_name LIKE ?)';
            array_push($args, $like, $like, $like);
        }
    
        $from = 'FROM users u LEFT JOIN employer_profiles ep ON ep.user_id = u.user_id
                 LEFT JOIN student_profiles sp ON sp.user_id = u.user_id WHERE ' . implode(' AND ', $where);
        $total = (int) val("SELECT COUNT(*) $from", $args);
        $found = rows(
            "SELECT u.user_id, u.full_name, u.email, u.role, u.account_status, u.created_at, u.mobile_verified_at, u.avatar_name,
                    (u.locked_until IS NOT NULL AND u.locked_until > NOW()) AS is_locked,
                    ep.employer_id, ep.employer_name, ep.verification_status, sp.student_id, " . STUDENT_STATUS_SQL . " AS student_verification
             $from ORDER BY u.created_at DESC, u.user_id DESC LIMIT $limit OFFSET $offset",
            $args
        );
        return [
            'items' => array_map(fn($r) => [
                'user_id'             => (int) $r['user_id'],
                'role'                => $r['role'],
                'display_name'        => $r['employer_name'] ?? $r['full_name'],
                'avatar_url'          => avatar_url($r['avatar_name'], (int) $r['user_id']),
                'full_name'           => $r['full_name'],
                'email'               => $r['email'],
                'account_status'      => $r['account_status'],
                'created_at'          => iso($r['created_at']),
                'employer_id'         => $r['employer_id'] === null ? null : (int) $r['employer_id'],
                'student_id'          => $r['student_id'] === null ? null : (int) $r['student_id'],
                'verification_status' => $r['role'] === 'employer' ? $r['verification_status'] : $r['student_verification'],
                'mobile_verified'     => $r['mobile_verified_at'] !== null,
                'locked'              => (int) $r['is_locked'] === 1,
            ], $found),
            'total' => $total, 'limit' => $limit, 'offset' => $offset,
        ];
    }

    public function adminUserDetail(Request $request)
    {
        $p = $request->params();
        $admin = require_user(['admin']);
        $u = load_user((int) $p['id']);
        if ($u === null) {
            fail(404, 'User not found.');
        }
        $extra = row('SELECT failed_login_attempts, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked, locked_until FROM users WHERE user_id = ?', [$u['user_id']]);
        $out = [
            'user'     => fmt_user($u),
            'security' => [
                'mobile'          => $u['mobile_number'] ? mobile_display($u['mobile_number']) : null,
                'mobile_verified' => !empty($u['mobile_verified_at']),
                'locked'          => (int) $extra['is_locked'] === 1,
                'locked_until'    => iso($extra['locked_until']),
                'failed_logins'   => (int) $extra['failed_login_attempts'],
            ],
            'student'  => null,
            'employer' => null,
        ];
        if ($u['role'] === 'student') {
            $out['student'] = student_profile_data((int) $u['student_id'], $admin);
            $out['activity'] = row("SELECT COUNT(*) AS applications, COALESCE(SUM(application_status = 'completed'), 0) AS completed
                                    FROM applications WHERE student_id = ?", [$u['student_id']]);
        } elseif ($u['role'] === 'employer') {
            $out['employer'] = fmt_employer_row(row(
                'SELECT ep.*, u.email, u.contact_number, u.account_status, u.created_at, u.id_number_last4,
                    (SELECT COUNT(*) FROM users d WHERE d.id_number_hash = u.id_number_hash AND d.user_id <> u.user_id) AS id_duplicates
                 FROM employer_profiles ep JOIN users u ON u.user_id = ep.user_id WHERE ep.employer_id = ?', [$u['employer_id']]));
            $out['activity'] = row("SELECT COUNT(*) AS jobs, COALESCE(SUM(job_status = 'open'), 0) AS open_jobs
                                    FROM job_postings WHERE employer_id = ? AND job_status <> 'deleted'", [$u['employer_id']]);
        }
        if (isset($out['activity'])) {
            $out['activity'] = array_map('intval', $out['activity']);
        }
        return $out;
    }

    public function adminUserUnlock(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $id = (int) $p['id'];
        if (!val('SELECT 1 FROM users WHERE user_id = ?', [$id])) {
            fail(404, 'User not found.');
        }
        q('UPDATE users SET locked_until = NULL, failed_login_attempts = 0 WHERE user_id = ?', [$id]);
        return ['user_id' => $id, 'locked' => false];
    }

    public function adminUserSuspend(Request $request)
    {
        $p = $request->params();
        return set_account_status((int) $p['id'], 'suspended');
    }

    public function adminUserReactivate(Request $request)
    {
        $p = $request->params();
        return set_account_status((int) $p['id'], 'active');
    }

    public function adminJobs(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        [$limit, $offset] = paging(50, 200);
        $where = ["v.job_status <> 'deleted'"];
        $args = [];
    
        $status = query_text('status');
        if ($status !== '') {
            if (!in_array($status, ['open', 'closed', 'filled', 'removed'], true)) {
                fail(400, 'status must be open, closed, filled or removed.');
            }
            $where[] = 'v.job_status = ?';
            $args[] = $status;
        }
        $text = query_text('q');
        if ($text !== '') {
            $like = '%' . like_escape($text) . '%';
            $where[] = '(v.title LIKE ? OR v.employer_name LIKE ?)';
            array_push($args, $like, $like);
        }
    
        $sqlWhere = implode(' AND ', $where);
        $total = (int) val("SELECT COUNT(*) FROM v_job_overview v WHERE $sqlWhere", $args);
        $found = rows("SELECT v.* FROM v_job_overview v WHERE $sqlWhere ORDER BY v.posted_at DESC, v.job_id DESC LIMIT $limit OFFSET $offset", $args);
        return ['items' => array_map('fmt_job', $found), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function adminJobRemove(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $id = (int) $p['id'];
        $changed = transaction(function () use ($id) {
            $job = row('SELECT job_status FROM job_postings WHERE job_id = ? FOR UPDATE', [$id]);
            if ($job === null || $job['job_status'] === 'deleted') {
                fail(404, 'Job not found.');
            }
            if ($job['job_status'] === 'removed') {
                fail(409, 'This job is already removed.');
            }
            q("UPDATE job_postings SET job_status = 'removed' WHERE job_id = ?", [$id]);
            release_job($id, 'The job was taken down by the KitaKita admin.');
        });
        log_activity('job.removed', 'job', $id);
        $job = job_overview($id);
        $owner = val('SELECT user_id FROM employer_profiles WHERE employer_id = ?', [$job['employer_id']]);
        notify((int) $owner, 'Job removed by admin', '"' . $job['title'] . '" was taken down for breaking the KitaKita rules.', 'employer-jobs');
        return fmt_job($job);
    }

    public function adminJobRestore(Request $request)
    {
        $p = $request->params();
        require_user(['admin']);
        $id = (int) $p['id'];
        transaction(function () use ($id) {
            $job = row('SELECT job_status, slots FROM job_postings WHERE job_id = ? FOR UPDATE', [$id]);
            if ($job === null || $job['job_status'] === 'deleted') {
                fail(404, 'Job not found.');
            }
            if ($job['job_status'] !== 'removed') {
                fail(409, 'Only a removed job can be restored.');
            }
            $status = slots_taken($id) >= (int) $job['slots'] ? 'filled' : 'open';
            q('UPDATE job_postings SET job_status = ? WHERE job_id = ?', [$status, $id]);
        });
        return fmt_job(job_overview($id));
    }
}
