<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class JobController extends Controller
{
    public function jobsList(Request $request)
    {
        $p = $request->params();
        $user = require_user();
        [$limit, $offset] = paging(50, 100);
    
        $where = ["v.job_status = 'open'", "v.verification_status = 'verified'", "v.employer_account_status = 'active'"];
        $args = [];
    
        $text = query_text('q');
        if ($text !== '') {
            $like = '%' . like_escape($text) . '%';
            $where[] = '(v.title LIKE ? OR v.description LIKE ? OR v.employer_name LIKE ?)';
            array_push($args, $like, $like, $like);
        }
        $category = query_text('category_id');
        if ($category !== '') {
            if (!ctype_digit($category)) {
                fail(400, 'category_id must be a number.');
            }
            $where[] = 'v.category_id = ?';
            $args[] = (int) $category;
        }
        $location = query_text('location');
        if ($location !== '') {
            $where[] = 'v.location_text LIKE ?';
            $args[] = '%' . like_escape($location) . '%';
        }
        $province = query_text('province');
        if ($province === 'remote') {
            $where[] = "v.work_type = 'remote'";
        } elseif ($province !== '') {
            $where[] = 'v.address_province = ?';
            $args[] = $province;
        }
        $city = query_text('city');
        if ($city !== '') {
            $where[] = 'v.address_city = ?';
            $args[] = $city;
        }
        $workType = query_text('work_type');
        if ($workType !== '') {
            if (!in_array($workType, WORK_TYPES, true)) {
                fail(400, 'work_type must be one of: ' . implode(', ', WORK_TYPES) . '.');
            }
            $where[] = 'v.work_type = ?';
            $args[] = $workType;
        }
        $sort = query_text('sort') ?: 'newest';
        if (!in_array($sort, ['newest', 'pay', 'nearest'], true)) {
            fail(400, 'sort must be "newest", "pay" or "nearest".');
        }
        // "Nearest": from the coordinates the browser sent (lat, lng), else from the job seeker's saved location.
        $origin = null;
        if ($sort === 'nearest') {
            $lat = query_text('lat');
            $lng = query_text('lng');
            if ($lat !== '' || $lng !== '') {
                if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
                    fail(400, 'lat and lng must be valid coordinates.');
                }
                $origin = [(float) $lat, (float) $lng];
            } elseif ($user['role'] === 'student' && $user['student_lat'] !== null && $user['student_lng'] !== null) {
                $origin = [(float) $user['student_lat'], (float) $user['student_lng']];
            }
            if ($origin === null) {
                fail(422, 'To sort by distance, allow location in your browser or save your location in My profile.');
            }
        }
        $distance = $origin === null ? 'NULL'
            : sprintf('(6371 * 2 * ASIN(SQRT(POWER(SIN(RADIANS(v.latitude - %F) / 2), 2) + COS(RADIANS(%F)) * COS(RADIANS(v.latitude)) * POWER(SIN(RADIANS(v.longitude - %F) / 2), 2))))',
                $origin[0], $origin[0], $origin[1]);
        $order = match ($sort) {
            'pay'     => "CASE v.pay_basis WHEN 'hour' THEN v.pay_amount * 8 ELSE v.pay_amount END DESC, v.posted_at DESC",
            'nearest' => '(distance_km IS NULL), distance_km ASC, v.posted_at DESC',
            default   => 'v.posted_at DESC, v.job_id DESC',
        };
    
        $sqlWhere = implode(' AND ', $where);
        $total = (int) val("SELECT COUNT(*) FROM v_job_overview v WHERE $sqlWhere", $args);
        $found = rows("SELECT v.*, $distance AS distance_km FROM v_job_overview v WHERE $sqlWhere ORDER BY $order LIMIT $limit OFFSET $offset", $args);
    
        $items = array_map(function ($r) {
            $job = fmt_job($r);
            $job['distance_km'] = $r['distance_km'] === null ? null : round((float) $r['distance_km'], 1);
            return $job;
        }, $found);
        attach_my_applications($items, $user);
        return ['items' => $items, 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function jobProvinces(Request $request)
    {
        $p = $request->params();
        require_user();
        $found = rows(
            "SELECT v.address_province AS province, COUNT(*) AS n FROM v_job_overview v
             WHERE v.job_status = 'open' AND v.verification_status = 'verified' AND v.employer_account_status = 'active'
               AND v.address_province IS NOT NULL
             GROUP BY v.address_province ORDER BY v.address_province"
        );
        $remote = (int) val("SELECT COUNT(*) FROM v_job_overview v WHERE v.job_status = 'open' AND v.verification_status = 'verified'
                             AND v.employer_account_status = 'active' AND v.work_type = 'remote'");
        return ['items' => array_map(fn($r) => ['province' => $r['province'], 'count' => (int) $r['n']], $found), 'remote' => $remote];
    }

    public function jobGet(Request $request)
    {
        $p = $request->params();
        $user = require_user();
        $job = job_overview((int) $p['id']);
        if ($job === null || $job['job_status'] === 'deleted') {
            fail(404, 'Job not found.');
        }
        $mine = $user['role'] === 'student'
            ? row('SELECT application_id, application_status FROM applications WHERE job_id = ? AND student_id = ?', [$job['job_id'], $user['student_id']])
            : null;
    
        $canSee = job_is_public($job)
            || $user['role'] === 'admin'
            || ($user['role'] === 'employer' && (int) $user['employer_id'] === (int) $job['employer_id'])
            || $mine !== null;                       // a student can always open a job they applied to
        if (!$canSee) {
            fail(404, 'Job not found.');
        }
    
        $out = fmt_job($job);
        $employer = row('SELECT bio, employer_type, contact_person, address_city, address_province FROM employer_profiles WHERE employer_id = ?', [$job['employer_id']]);
        $out['employer']['bio'] = $employer['bio'] ?? null;
        $out['employer']['employer_type'] = $employer['employer_type'] ?? null;
        $out['employer']['city'] = isset($employer['address_city']) ? $employer['address_city'] . ', ' . $employer['address_province'] : null;
        if ($user['role'] === 'student') {
            $out['my_application'] = ($mine && $mine['application_status'] !== 'withdrawn')
                ? ['application_id' => (int) $mine['application_id'], 'status' => $mine['application_status']]
                : null;
        }
        return $out;
    }

    public function jobCreate(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        require_complete_profile($user);
        require_verified_employer($user);
        $d = validate_job(json_body(), true);
    
        q('INSERT INTO job_postings
             (employer_id, category_id, title, description, requirements, pay_amount, pay_basis, work_type,
              location_text, address_region, address_province, address_city, address_city_code, address_barangay, address_street,
              latitude, longitude, schedule_text, starts_at, ends_at, slots)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$user['employer_id'], $d['category_id'], $d['title'], $d['description'], $d['requirements'], $d['pay_amount'],
             $d['pay_basis'], $d['work_type'], $d['location_text'], $d['address_region'], $d['address_province'], $d['address_city'],
             $d['address_city_code'], $d['address_barangay'], $d['address_street'], $d['latitude'], $d['longitude'], $d['schedule_text'],
             $d['starts_at'], $d['ends_at'], $d['slots']]);
    
        response_status(201);
        return fmt_job(job_overview(insert_id()));
    }

    public function jobUpdate(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $id = (int) $p['id'];
        $in = json_body();
    
        transaction(function () use ($user, $id, $in) {
            $job = row('SELECT * FROM job_postings WHERE job_id = ? AND employer_id = ? FOR UPDATE', [$id, $user['employer_id']]);
            if ($job === null || $job['job_status'] === 'deleted') {
                fail(404, 'Job not found.');
            }
            if ($job['job_status'] === 'removed') {
                fail(409, 'An admin removed this job, so it cannot be edited.');
            }
    
            // Start from the saved values, then overlay whatever the client sent.
            $editable = ['title', 'category_id', 'description', 'requirements', 'pay_amount', 'pay_basis', 'work_type',
                         'schedule_text', 'starts_at', 'ends_at', 'slots'];
            $merged = [];
            foreach ($editable as $field) {
                $merged[$field] = array_key_exists($field, $in) ? $in[$field] : $job[$field];
            }
            $addressKeys = ['region', 'province', 'city', 'city_code', 'barangay', 'street', 'latitude', 'longitude'];
            $sentAddress = (bool) array_intersect($addressKeys, array_keys($in));
            foreach ($addressKeys as $k) {
                $saved = in_array($k, ['latitude', 'longitude'], true) ? $job[$k] : $job['address_' . $k];
                $merged[$k] = $sentAddress ? ($in[$k] ?? null) : $saved;
            }
            $legacy = (!$sentAddress && $job['address_barangay'] === null && $job['location_text'] !== 'Remote') ? $job['location_text'] : null;
            $d = validate_job($merged, false, $legacy);
    
            $taken = slots_taken($id);
            if ($d['slots'] < $taken) {
                fail(422, 'Please fix the highlighted fields.', ['slots' => "Cannot be lower than the $taken student(s) already accepted."]);
            }
            if ($taken > 0) {
                $locked = [];
                if (round((float) $job['pay_amount'], 2) !== $d['pay_amount']) $locked['pay_amount'] = true;
                if ($job['pay_basis'] !== $d['pay_basis']) $locked['pay_basis'] = true;
                if ($job['schedule_text'] !== $d['schedule_text']) $locked['schedule_text'] = true;
                if ($job['starts_at'] !== $d['starts_at']) $locked['starts_at'] = true;
                if ($job['ends_at'] !== $d['ends_at']) $locked['ends_at'] = true;
                if ($locked) {
                    fail(409, 'Pay and schedule are locked because you already accepted a student.',
                        array_map(fn() => 'Locked after a student is accepted.', $locked));
                }
            }
    
            q('UPDATE job_postings SET category_id = ?, title = ?, description = ?, requirements = ?, pay_amount = ?, pay_basis = ?,
                      work_type = ?, location_text = ?, address_region = ?, address_province = ?, address_city = ?, address_city_code = ?,
                      address_barangay = ?, address_street = ?, latitude = ?, longitude = ?, schedule_text = ?, starts_at = ?, ends_at = ?, slots = ?
               WHERE job_id = ?',
                [$d['category_id'], $d['title'], $d['description'], $d['requirements'], $d['pay_amount'], $d['pay_basis'],
                 $d['work_type'], $d['location_text'], $d['address_region'], $d['address_province'], $d['address_city'],
                 $d['address_city_code'], $d['address_barangay'], $d['address_street'], $d['latitude'], $d['longitude'],
                 $d['schedule_text'], $d['starts_at'], $d['ends_at'], $d['slots'], $id]);
            settle_job_fill($id);
        });
        return fmt_job(job_overview($id));
    }

    public function jobDelete(Request $request)
    {
        $p = $request->params();
        $user = require_user(['employer']);
        $id = (int) $p['id'];
        transaction(function () use ($user, $id) {
            $job = row('SELECT job_status FROM job_postings WHERE job_id = ? AND employer_id = ? FOR UPDATE', [$id, $user['employer_id']]);
            if ($job === null || $job['job_status'] === 'deleted') {
                fail(404, 'Job not found.');
            }
            if ($job['job_status'] === 'removed') {
                fail(409, 'An admin removed this job. It cannot be deleted.');
            }
            if (slots_taken($id) > 0) {
                fail(409, 'You have accepted students for this job. Close it instead of deleting it.');
            }
            q("UPDATE job_postings SET job_status = 'deleted' WHERE job_id = ?", [$id]);
            // Nobody can reopen a deleted job, so waiting applicants get a "not selected" answer
            // instead of staying pending forever (pending ones count against the student's limit of 2).
            close_pending_applications([$id], 'rejected', 'The employer deleted this job.');
        });
        return ['deleted' => true];
    }

    public function jobClose(Request $request)
    {
        $p = $request->params();
        return change_job_status($p, 'open', 'closed', 'Only an open job can be closed.');
    }

    public function jobReopen(Request $request)
    {
        $p = $request->params();
        return change_job_status($p, 'closed', 'open', 'Only a closed job can be reopened.');
    }

    public function jobApply(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student']);
        require_verified_student($user);
        $jobId = (int) $p['id'];
    
        $applicationId = transaction(function () use ($user, $jobId) {
            // Lock this student's row so two quick clicks cannot both slip past the "2 pending" limit.
            q('SELECT student_id FROM student_profiles WHERE student_id = ? FOR UPDATE', [$user['student_id']]);
            // Lock the job so it cannot be filled/closed between our check and our insert.
            $job = row('SELECT employer_id, job_status, slots FROM job_postings WHERE job_id = ? FOR UPDATE', [$jobId]);
    
            $employerOk = $job !== null && val(
                "SELECT 1 FROM employer_profiles ep JOIN users u ON u.user_id = ep.user_id
                 WHERE ep.employer_id = ? AND ep.verification_status = 'verified' AND u.account_status = 'active'",
                [$job['employer_id']]
            );
            if ($job === null || $job['job_status'] !== 'open' || !$employerOk) {
                fail(409, 'This job is no longer open.');
            }
            if (slots_taken($jobId) >= (int) $job['slots']) {
                fail(409, 'All slots for this job are already filled.');
            }
    
            $existing = row('SELECT application_id, application_status FROM applications WHERE job_id = ? AND student_id = ? FOR UPDATE',
                [$jobId, $user['student_id']]);
            if ($existing !== null && $existing['application_status'] !== 'withdrawn') {
                fail(409, $existing['application_status'] === 'rejected'
                    ? 'The employer did not select you for this job.'
                    : 'You already applied to this job.');
            }
    
            $pending = (int) val("SELECT COUNT(*) FROM applications WHERE student_id = ? AND application_status = 'pending'", [$user['student_id']]);
            if ($pending >= MAX_PENDING) {
                fail(409, 'You already have ' . MAX_PENDING . ' pending applications. Wait for an answer or withdraw one first.');
            }
    
            if ($existing !== null) {   // re-apply after withdrawing: bring the old row back to 'pending'
                q("UPDATE applications SET application_status = 'pending', applied_at = NOW(), decided_at = NULL, completed_at = NULL WHERE application_id = ?",
                    [$existing['application_id']]);
                return (int) $existing['application_id'];
            }
            q('INSERT INTO applications (job_id, student_id) VALUES (?, ?)', [$jobId, $user['student_id']]);
            return insert_id();
        });
    
        $job = row('SELECT j.title, ep.user_id FROM job_postings j JOIN employer_profiles ep ON ep.employer_id = j.employer_id WHERE j.job_id = ?', [$jobId]);
        notify((int) $job['user_id'], 'New applicant', $user['full_name'] . ' applied for "' . $job['title'] . '".', 'employer-applicants');
    
        response_status(201);
        return ['application_id' => $applicationId, 'job_id' => $jobId, 'status' => 'pending'];
    }
}
