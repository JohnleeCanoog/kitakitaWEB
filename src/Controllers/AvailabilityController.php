<?php

namespace App\Controllers;

use App\Core\Request;

/** A job seeker's weekly availability (which days and hours they can work). */
class AvailabilityController extends Controller
{
    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function of(int $studentId): array
    {
        $rows = rows(
            "SELECT day_of_week, TIME_FORMAT(start_time, '%H:%i') AS start_time, TIME_FORMAT(end_time, '%H:%i') AS end_time
             FROM availability WHERE student_id = ?
             ORDER BY FIELD(day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), start_time",
            [$studentId]
        );
        return array_map(fn($r) => ['day' => $r['day_of_week'], 'start' => $r['start_time'], 'end' => $r['end_time']], $rows);
    }

    /** GET /me/availability */
    public function show(Request $request)
    {
        $user = require_user(['student']);
        return ['days' => self::DAYS, 'items' => self::of((int) $user['student_id'])];
    }

    /** PUT /me/availability { items: [{ day, start, end }] }  (replaces the whole week) */
    public function update(Request $request)
    {
        $user = require_user(['student']);
        $items = json_body()['items'] ?? null;
        if (!is_array($items) || count($items) > 21) {
            fail(422, 'Please send your availability as a list of at most 21 time slots.');
        }
        $clean = [];
        foreach ($items as $i => $it) {
            $day = is_array($it) ? ($it['day'] ?? null) : null;
            $start = is_array($it) ? ($it['start'] ?? null) : null;
            $end = is_array($it) ? ($it['end'] ?? null) : null;
            $time = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';
            if (!in_array($day, self::DAYS, true) || !is_string($start) || !is_string($end)
                || !preg_match($time, $start) || !preg_match($time, $end)) {
                fail(422, 'Please fix the highlighted fields.', ['items' => 'Slot ' . ($i + 1) . ' needs a day, a start time and an end time.']);
            }
            if ($end <= $start) {
                fail(422, 'Please fix the highlighted fields.', ['items' => "On $day the end time must be after the start time."]);
            }
            $clean[] = [$day, $start, $end];
        }
        $studentId = (int) $user['student_id'];
        transaction(function () use ($clean, $studentId) {
            q('DELETE FROM availability WHERE student_id = ?', [$studentId]);
            foreach ($clean as [$day, $start, $end]) {
                q('INSERT INTO availability (student_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)', [$studentId, $day, $start, $end]);
            }
        });
        return ['days' => self::DAYS, 'items' => self::of($studentId)];
    }
}
