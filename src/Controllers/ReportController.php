<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class ReportController extends Controller
{
    public function reportCreate(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student', 'employer']);
        $v = new InputValidator(json_body());
        $reason = $v->enum('reason', REPORT_REASONS);
        $details = $v->text('details', 1, 500, false, true);
        $jobId = $v->int('job_id', 1, 4294967295, false);
        $reportedId = $v->int('reported_user_id', 1, 4294967295, false);
        if ($jobId === null && $reportedId === null) {
            $v->errors['job_id'] = 'Send job_id (to report a job) or reported_user_id (to report a person).';
        }
        $v->done();
    
        if ($jobId !== null) {
            $job = row(
                "SELECT ep.user_id AS employer_user_id FROM job_postings j
                 JOIN employer_profiles ep ON ep.employer_id = j.employer_id
                 WHERE j.job_id = ? AND j.job_status <> 'deleted'",
                [$jobId]
            );
            if ($job === null) {
                fail(404, 'Job not found.');
            }
            $reportedUser = (int) $job['employer_user_id'];
            if ($reportedId !== null && $reportedId !== $reportedUser) {
                fail(422, 'Please fix the highlighted fields.', ['reported_user_id' => "Does not match this job's employer."]);
            }
        } else {
            $target = row('SELECT role FROM users WHERE user_id = ?', [$reportedId]);
            if ($target === null || $target['role'] === 'admin') {
                fail(404, 'User not found.');
            }
            // You can only report someone you dealt with: an applicant of your job, or the employer of a job you applied to.
            $linked = $user['role'] === 'employer'
                ? val('SELECT 1 FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN student_profiles sp ON sp.student_id = a.student_id
                       WHERE j.employer_id = ? AND sp.user_id = ? LIMIT 1', [$user['employer_id'], $reportedId])
                : val('SELECT 1 FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN employer_profiles ep ON ep.employer_id = j.employer_id
                       WHERE a.student_id = ? AND ep.user_id = ? LIMIT 1', [$user['student_id'], $reportedId]);
            if (!$linked) {
                fail(403, 'You can only report someone you applied to or who applied to your job.');
            }
            $reportedUser = $reportedId;
        }
    
        if ($reportedUser === (int) $user['user_id']) {
            fail(422, 'You cannot report yourself.');
        }
        $already = val("SELECT 1 FROM reports WHERE reporter_id = ? AND reported_user_id = ? AND job_id <=> ? AND report_status = 'open'",
            [$user['user_id'], $reportedUser, $jobId]);
        if ($already) {
            fail(409, 'You already have an open report about this. An admin will review it.');
        }
    
        q('INSERT INTO reports (reporter_id, reported_user_id, job_id, reason, details) VALUES (?, ?, ?, ?, ?)',
            [$user['user_id'], $reportedUser, $jobId, $reason, $details]);
        response_status(201);
        return ['report_id' => insert_id(), 'status' => 'open', 'message' => 'Thank you. An admin will review your report.'];
    }
}
