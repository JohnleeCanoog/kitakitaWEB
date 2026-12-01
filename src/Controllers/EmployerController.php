<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class EmployerController extends Controller
{
    public function employerDashboard(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $eid = (int) $user['employer_id'];
    
        $stats = row(
            "SELECT
                (SELECT COUNT(*) FROM job_postings WHERE employer_id = ? AND job_status = 'open') AS active_postings,
                COUNT(a.application_id)                                                          AS total_applicants,
                COALESCE(SUM(a.application_status = 'pending'), 0)                               AS waiting,
                COALESCE(SUM(a.application_status IN ('accepted','completed')), 0)               AS hired
             FROM job_postings j
             JOIN applications a ON a.job_id = j.job_id AND a.application_status <> 'withdrawn'
             WHERE j.employer_id = ? AND j.job_status <> 'deleted'",
            [$eid, $eid]
        );
        return [
            'verification_status' => $user['verification_status'],
            'stats' => [
                'active_postings'  => (int) $stats['active_postings'],
                'total_applicants' => (int) $stats['total_applicants'],
                'waiting'          => (int) $stats['waiting'],
                'hired'            => (int) $stats['hired'],
            ],
            'waiting_applicants' => applicant_rows($eid, (int) $user['user_id'], null, 'pending', 5),
        ];
    }

    public function employerJobs(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $found = rows(
            "SELECT v.*,
                    (SELECT COUNT(*) FROM applications a WHERE a.job_id = v.job_id AND a.application_status <> 'withdrawn') AS applicant_count
             FROM v_job_overview v
             WHERE v.employer_id = ? AND v.job_status <> 'deleted'
             ORDER BY v.posted_at DESC, v.job_id DESC",
            [$user['employer_id']]
        );
        return ['items' => array_map(function ($r) {
            $job = fmt_job($r);
            $job['applicant_count'] = (int) $r['applicant_count'];
            return $job;
        }, $found)];
    }

    public function employerApplicants(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $jobId = null;
        if (query_text('job_id') !== '') {
            if (!ctype_digit(query_text('job_id'))) {
                fail(400, 'job_id must be a number.');
            }
            $jobId = (int) query_text('job_id');
        }
        $status = query_text('status') ?: null;
        if ($status !== null && !in_array($status, ['pending', 'accepted', 'rejected', 'completed'], true)) {
            fail(400, 'status must be pending, accepted, rejected or completed.');
        }
        return ['items' => applicant_rows((int) $user['employer_id'], (int) $user['user_id'], $jobId, $status)];
    }
}
