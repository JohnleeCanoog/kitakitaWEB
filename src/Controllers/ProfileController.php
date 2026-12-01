<?php

namespace App\Controllers;

use ApiError;
use App\Core\Request;
use InputValidator;
use PDOException;
use Throwable;

class ProfileController extends Controller
{
    public function health(Request $request)
    {
        $p = $request->params();
        $dbOk = false;
        try {
            $dbOk = (int) val('SELECT 1') === 1;
        } catch (Throwable $e) {
            error_log('KitaKita health check: ' . $e->getMessage());
        }
        if (!$dbOk) {
            fail(503, 'The API is running but cannot reach the database. Check api/config.php.');
        }
        return [
            'status'    => 'ok',
            'otp_channel' => otp_channel(),     // none | email | sms
            'php'       => PHP_VERSION,
            'mbstring'  => function_exists('mb_strlen'),
            'time'      => date('c'),
        ];
    }

    public function categories(Request $request)
    {
        $p = $request->params();
        return ['items' => array_map(
            fn($r) => ['category_id' => (int) $r['category_id'], 'category_name' => $r['category_name']],
            rows('SELECT category_id, category_name FROM categories ORDER BY category_id')
        )];
    }

    public function skills(Request $request)
    {
        $p = $request->params();
        return ['items' => array_map(
            fn($r) => ['skill_id' => (int) $r['skill_id'], 'skill_name' => $r['skill_name']],
            rows('SELECT skill_id, skill_name FROM skills ORDER BY skill_name')
        )];
    }

    public function profileGet(Request $request)
    {
        $p = $request->params();
        return profile_payload(require_user());
    }

    public function profileUpdate(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student', 'employer']);
        $in = json_body();
        $v = new InputValidator($in);

        // School ID number (job seeker) or valid ID number (employer): one person, one account.
        // Only a keyed hash and the last 4 characters are saved, never the number itself.
        $idHash = null;
        $idLast4 = null;
        // (Empty text arrives as null (see clean_input), so a blank field simply keeps the number already saved.)
        if ($v->has('id_number') && $in['id_number'] !== null && !(is_string($in['id_number']) && trim($in['id_number']) === '')) {
            $raw = is_string($in['id_number']) ? normalize_id_number($in['id_number']) : '';
            if (strlen($raw) < 4 || strlen($raw) > 30) {
                $v->errors['id_number'] = 'Enter the ID number shown on your ' . ($user['role'] === 'student' ? 'school ID' : 'valid ID') . ' (4 to 30 letters or numbers).';
            } else {
                $idHash = id_number_hash($user['role'], $raw);
                if (id_number_owner($idHash, (int) $user['user_id']) !== null) {
                    $v->errors['id_number'] = 'This ID number is already used by another KitaKita account. One person can have only one account.';
                }
                $idLast4 = substr($raw, -4);
            }
        }
    
        if ($user['role'] === 'student') {
            $fullName = $v->has('full_name') ? $v->text('full_name', 3, 100) : $user['full_name'];
            $school = $v->has('school') ? $v->text('school', 1, 150) : $user['school'];
            $course = $v->has('course') ? $v->text('course', 1, 100) : $user['course'];
            $contact = $v->has('contact_number') ? $v->phone('contact_number', false) : $user['contact_number'];
            $bio = $v->has('bio') ? $v->text('bio', 10, 1000, true, true) : $user['student_bio'];
            $experience = $v->has('experience') ? $v->text('experience', 2, 1500, true, true) : $user['experience'];
            $birth = $v->has('birth_date') ? birth_date_value($v, $in) : $user['birth_date'];
            $skills = $v->has('skills') ? $v->stringList('skills', 20, 60) : null;
            if ($skills !== null && !$skills) {
                $v->errors['skills'] ??= 'Add at least one skill.';
            }
            $v->done();
    
            transaction(function () use ($user, $fullName, $school, $course, $contact, $bio, $experience, $birth, $skills) {
                q('UPDATE users SET full_name = ?, contact_number = ? WHERE user_id = ?', [$fullName, $contact, $user['user_id']]);
                q('UPDATE student_profiles SET school = ?, course = ?, bio = ?, experience = ?, birth_date = ? WHERE student_id = ?',
                    [$school, $course, $bio, $experience, $birth, $user['student_id']]);
                if ($skills !== null) {
                    q('DELETE FROM student_skills WHERE student_id = ?', [$user['student_id']]);
                    foreach ($skills as $name) {
                        q('INSERT IGNORE INTO skills (skill_name) VALUES (?)', [$name]);   // existing names (any case) are kept as they are
                        $skillId = val('SELECT skill_id FROM skills WHERE skill_name = ?', [$name]);
                        q('INSERT IGNORE INTO student_skills (student_id, skill_id) VALUES (?, ?)', [$user['student_id'], $skillId]);
                    }
                }
            });
        } else {
            $contact = $v->has('contact_number') ? $v->phone('contact_number', true) : $user['contact_number'];
            $bio = $v->has('bio') ? $v->text('bio', 10, 500, true, true) : $user['employer_bio'];
            $type = $v->has('employer_type') ? $v->enum('employer_type', EMPLOYER_TYPES) : $user['employer_type'];
            $person = $v->has('contact_person') ? $v->text('contact_person', 3, 100) : $user['contact_person'];
            $address = $v->has('region') || $v->has('barangay') ? address_validate($v, $in, true) : false;
            $v->done();
    
            transaction(function () use ($user, $contact, $bio, $type, $person, $address) {
                q('UPDATE users SET contact_number = ? WHERE user_id = ?', [$contact, $user['user_id']]);
                q('UPDATE employer_profiles SET bio = ?, employer_type = ?, contact_person = ? WHERE employer_id = ?',
                    [$bio, $type, $person, $user['employer_id']]);
                if (is_array($address)) {
                    q('UPDATE employer_profiles SET address_region = ?, address_province = ?, address_city = ?, address_city_code = ?,
                              address_barangay = ?, address_street = ?, latitude = ?, longitude = ? WHERE employer_id = ?',
                        [$address['region'], $address['province'], $address['city'], $address['city_code'], $address['barangay'],
                         $address['street'], $address['latitude'], $address['longitude'], $user['employer_id']]);
                }
            });
        }
        $idChanged = false;
        if ($idHash !== null) {
            $old = val('SELECT id_number_hash FROM users WHERE user_id = ?', [$user['user_id']]);
            if ($old !== $idHash) {
                q('UPDATE users SET id_number_hash = ?, id_number_last4 = ? WHERE user_id = ?', [$idHash, $idLast4, $user['user_id']]);
                $idChanged = $old !== null;      // a verified account that changes its ID number is checked again
            }
        }
        profile_after_change((int) $user['user_id'], $idChanged);
        return profile_payload(load_user((int) $user['user_id']));   // re-load: current_user() still holds the old values
    }

    public function documentUpload(Request $request)
    {
        $p = $request->params();
        $user = require_user(['student', 'employer']);
        $type = is_string($_POST['doc_type'] ?? null) ? $_POST['doc_type'] : '';
        if (!isset(DOC_TYPES[$user['role']][$type])) {
            fail(422, 'Choose which document this is.', ['doc_type' => 'Must be one of: ' . implode(', ', array_keys(DOC_TYPES[$user['role']])) . '.']);
        }
        throttle('upload', 30, 3600, 'Too many uploads. Please try again later.');
        document_store((int) $user['user_id'], $type);
        profile_after_change((int) $user['user_id'], true);
        response_status(201);
        return profile_payload(load_user((int) $user['user_id']));
    }

    public function studentProfile(Request $request)
    {
        $p = $request->params();
        $viewer = require_user(['employer', 'admin']);
        return student_profile_data((int) $p['id'], $viewer);
    }
}
