<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class ApplicationController extends Controller
{
    public function myApplications(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student']);
        $found = rows(
            'SELECT a.application_id, a.application_status, a.status_reason, a.applied_at, a.decided_at, a.checked_in_at, a.completed_at,
                    v.job_id, v.title, v.pay_amount, v.pay_basis, v.schedule_text, v.location_text, v.work_type, v.job_status,
                    v.employer_id, v.employer_name, v.verification_status, v.avg_score, v.rating_count,
                    eu.contact_number AS employer_contact,
                    (SELECT r.score FROM ratings r WHERE r.application_id = a.application_id AND r.reviewer_id = ?) AS my_score
             FROM applications a
             JOIN v_job_overview v        ON v.job_id = a.job_id
             JOIN employer_profiles ep    ON ep.employer_id = v.employer_id
             JOIN users eu                ON eu.user_id = ep.user_id
             WHERE a.student_id = ?
             ORDER BY a.applied_at DESC, a.application_id DESC',
            [$user['user_id'], $user['student_id']]
        );
    
        $items = [];
        foreach ($found as $r) {
            $holdsSlot = in_array($r['application_status'], ['accepted', 'completed'], true);
            $item = [
                'application_id' => (int) $r['application_id'],
                'status'         => $r['application_status'],
                'status_reason'  => $r['status_reason'],
                'applied_at'     => iso($r['applied_at']),
                'decided_at'     => iso($r['decided_at']),
                'checked_in_at'  => iso($r['checked_in_at']),
                'completed_at'   => iso($r['completed_at']),
                'job' => [
                    'job_id'        => (int) $r['job_id'],
                    'title'         => $r['title'],
                    'job_status'    => $r['job_status'],
                    'pay_amount'    => (float) $r['pay_amount'],
                    'pay_basis'     => $r['pay_basis'],
                    'employer'      => [
                        'employer_id'   => (int) $r['employer_id'],
                        'employer_name' => $r['employer_name'],
                        'verified'      => $r['verification_status'] === 'verified',
                        'avg_score'     => float_or_null($r['avg_score']),
                        'rating_count'  => (int) $r['rating_count'],
                    ],
                ],
                'terms'            => null,
                'employer_contact' => null,
                'my_rating'        => $r['my_score'] === null ? null : (int) $r['my_score'],
                'can_rate'         => $r['application_status'] === 'completed' && $r['my_score'] === null,
            ];
            if ($holdsSlot) {
                $item['terms'] = [
                    'pay_amount'    => (float) $r['pay_amount'],
                    'pay_basis'     => $r['pay_basis'],
                    'schedule_text' => $r['schedule_text'],
                    'location_text' => $r['location_text'],
                    'work_type'     => $r['work_type'],
                ];
                $item['employer_contact'] = $r['employer_contact'];
            }
            $items[] = $item;
        }
        return ['items' => $items, 'pending_count' => count(array_filter($items, fn($i) => $i['status'] === 'pending')), 'max_pending' => MAX_PENDING];
    }

    public function applicationWithdraw(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student']);
        $id = (int) $p['id'];
        $app = row('SELECT application_status FROM applications WHERE application_id = ? AND student_id = ?', [$id, $user['student_id']]);
        if ($app === null) {
            fail(404, 'Application not found.');
        }
        // The WHERE ... = 'pending' makes this safe even if the employer answers at the same moment.
        $changed = q("UPDATE applications SET application_status = 'withdrawn' WHERE application_id = ? AND application_status = 'pending'", [$id])->rowCount();
        if ($changed === 0) {
            fail(409, 'Only a pending application can be withdrawn.');
        }
        return ['application_id' => $id, 'status' => 'withdrawn'];
    }

    public function applicationAccept(Request $request)
    {
        $p = $request->params();
        return decide_application((int) $p['id'], 'accepted');
    }

    public function applicationReject(Request $request)
    {
        $p = $request->params();
        return decide_application((int) $p['id'], 'rejected');
    }

    public function applicationComplete(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $id = (int) $p['id'];
        $app = row(
            'SELECT a.application_status FROM applications a JOIN job_postings j ON j.job_id = a.job_id
             WHERE a.application_id = ? AND j.employer_id = ?',
            [$id, $user['employer_id']]
        );
        if ($app === null) {
            fail(404, 'Application not found.');
        }
        $changed = q("UPDATE applications SET application_status = 'completed', completed_at = NOW()
                      WHERE application_id = ? AND application_status = 'accepted'", [$id])->rowCount();
        if ($changed === 0) {
            fail(409, 'Only an accepted student can be marked as completed.');
        }
        $info = row('SELECT sp.user_id, j.title FROM applications a JOIN student_profiles sp ON sp.student_id = a.student_id
                     JOIN job_postings j ON j.job_id = a.job_id WHERE a.application_id = ?', [$id]);
        notify((int) $info['user_id'], 'Job completed', 'Your work on "' . $info['title'] . '" was marked as completed. You can now rate the employer.', 'student-applications');
        return ['application_id' => $id, 'status' => 'completed'];
    }

    /** Student checks in for an accepted shift. */
    public function applicationCheckin(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student']);
        $id = (int) $p['id'];
        $app = row('SELECT application_status, checked_in_at FROM applications WHERE application_id = ? AND student_id = ?', [$id, $user['student_id']]);
        if ($app === null) fail(404, 'Application not found.');
        if ($app['application_status'] !== 'accepted') fail(409, 'You can only check in for an accepted shift.');
        if ($app['checked_in_at'] !== null) fail(409, 'You have already checked in.');
        q('UPDATE applications SET checked_in_at = NOW() WHERE application_id = ?', [$id]);
        // notify the employer
        $info = row('SELECT ep.user_id, j.title FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN employer_profiles ep ON ep.employer_id = j.employer_id WHERE a.application_id = ?', [$id]);
        if ($info) notify((int) $info['user_id'], 'Student checked in', $user['full_name'] . ' has checked in for "' . $info['title'] . '".', 'employer-applicants');
        return ['application_id' => $id, 'checked_in' => true];
    }

    /** Student checks out from a shift (requests completion). The employer must still mark it completed. */
    public function applicationCheckout(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student']);
        $id = (int) $p['id'];
        $app = row('SELECT application_status, checked_in_at, completed_at FROM applications WHERE application_id = ? AND student_id = ?', [$id, $user['student_id']]);
        if ($app === null) fail(404, 'Application not found.');
        if ($app['application_status'] !== 'accepted') fail(409, 'You can only check out from an accepted shift.');
        if ($app['checked_in_at'] === null) fail(409, 'You need to check in first.');
        if ($app['completed_at'] !== null) fail(409, 'This shift is already completed.');
        // Mark completed immediately (student-triggered checkout)
        q("UPDATE applications SET application_status = 'completed', completed_at = NOW() WHERE application_id = ? AND application_status = 'accepted'", [$id]);
        $info = row('SELECT ep.user_id, j.title FROM applications a JOIN job_postings j ON j.job_id = a.job_id JOIN employer_profiles ep ON ep.employer_id = j.employer_id WHERE a.application_id = ?', [$id]);
        if ($info) notify((int) $info['user_id'], 'Student checked out', $user['full_name'] . ' has checked out from "' . $info['title'] . '". You can now rate each other.', 'employer-applicants');
        return ['application_id' => $id, 'status' => 'completed'];
    }

    /** Active and recent shifts for the student's shift monitoring view. */
    public function myShifts(Request $request)
    {
        $user = require_user(['student']);
        $found = rows(
            "SELECT a.application_id, a.application_status, a.applied_at, a.decided_at, a.checked_in_at, a.completed_at,
                    v.job_id, v.title, v.pay_amount, v.pay_basis, v.schedule_text, v.location_text, v.work_type,
                    v.employer_id, v.employer_name, v.verification_status, v.avg_score, v.rating_count,
                    eu.contact_number AS employer_contact,
                    (SELECT r.score FROM ratings r WHERE r.application_id = a.application_id AND r.reviewer_id = ?) AS my_score
             FROM applications a
             JOIN v_job_overview v     ON v.job_id = a.job_id
             JOIN employer_profiles ep ON ep.employer_id = v.employer_id
             JOIN users eu             ON eu.user_id = ep.user_id
             WHERE a.student_id = ? AND a.application_status IN ('accepted', 'completed')
             ORDER BY FIELD(a.application_status, 'accepted', 'completed'), a.decided_at DESC",
            [$user['user_id'], $user['student_id']]
        );

        $items = [];
        foreach ($found as $r) {
            $items[] = [
                'application_id' => (int) $r['application_id'],
                'status'         => $r['application_status'],
                'applied_at'     => iso($r['applied_at']),
                'decided_at'     => iso($r['decided_at']),
                'checked_in_at'  => iso($r['checked_in_at']),
                'completed_at'   => iso($r['completed_at']),
                'my_rating'      => $r['my_score'] === null ? null : (int) $r['my_score'],
                'can_rate'       => $r['application_status'] === 'completed' && $r['my_score'] === null,
                'job' => [
                    'job_id'        => (int) $r['job_id'],
                    'title'         => $r['title'],
                    'pay_amount'    => (float) $r['pay_amount'],
                    'pay_basis'     => $r['pay_basis'],
                    'schedule_text' => $r['schedule_text'],
                    'location_text' => $r['location_text'],
                    'work_type'     => $r['work_type'],
                ],
                'employer' => [
                    'employer_id'   => (int) $r['employer_id'],
                    'employer_name' => $r['employer_name'],
                    'verified'      => $r['verification_status'] === 'verified',
                    'avg_score'     => float_or_null($r['avg_score']),
                    'rating_count'  => (int) $r['rating_count'],
                    'contact'       => $r['employer_contact'],
                ],
            ];
        }
        return ['items' => $items];
    }

    public function applicationRate(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student', 'employer']);
        $id = (int) $p['id'];
        $app = row(
            'SELECT a.application_status, sp.user_id AS student_user_id, ep.user_id AS employer_user_id
             FROM applications a
             JOIN job_postings j       ON j.job_id = a.job_id
             JOIN employer_profiles ep ON ep.employer_id = j.employer_id
             JOIN student_profiles sp  ON sp.student_id = a.student_id
             WHERE a.application_id = ?',
            [$id]
        );
        $me = (int) $user['user_id'];
        if ($app === null || ($me !== (int) $app['student_user_id'] && $me !== (int) $app['employer_user_id'])) {
            fail(404, 'Application not found.');
        }
        if ($app['application_status'] !== 'completed') {
            fail(409, 'You can rate only after the work has been marked as completed.');
        }
        $reviewee = $me === (int) $app['student_user_id'] ? (int) $app['employer_user_id'] : (int) $app['student_user_id'];
    
        $v = new InputValidator(json_body());
        $score = $v->int('score', 1, 5);
        $comment = $v->text('comment', 1, 500, false, true);
        $v->done();
    
        try {
            q('INSERT INTO ratings (application_id, reviewer_id, reviewee_id, score, comment) VALUES (?, ?, ?, ?, ?)',
                [$id, $me, $reviewee, $score, $comment]);
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                fail(409, 'You already rated this job.');
            }
            throw $e;
        }
        $ratingId = insert_id();
        check_rating_flag((int) $reviewee);
        response_status(201);
        return ['rating_id' => $ratingId, 'application_id' => $id, 'score' => $score, 'comment' => $comment];
    }
}
