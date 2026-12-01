<?php

namespace App\Controllers;

use App\Core\Request;

/**
 * GET /api/jobs/{id}/route?from_lat=..&from_lng=..
 * Travel distance, travel time and the road to follow from the job seeker to a job, using the OSRM API.
 * The starting point is the browser's location, or else the location saved in My profile.
 */
class RouteController extends Controller
{
    public function show(Request $request)
    {
        $user = require_user(['student']);
        throttle('route', 60, 3600, 'Too many route requests. Please try again later.');

        $job = job_overview((int) $request->param('id'));
        if ($job === null || $job['job_status'] === 'deleted') {
            fail(404, 'Job not found.');
        }
        $mine = row('SELECT 1 AS x FROM applications WHERE job_id = ? AND student_id = ?', [$job['job_id'], $user['student_id']]);
        if (!job_is_public($job) && $mine === null) {
            fail(404, 'Job not found.');
        }
        if ($job['latitude'] === null || $job['longitude'] === null) {
            fail(422, 'This job has no map location, so there is no route to show.', ['job' => 'No location.']);
        }

        // Where the trip starts: the browser's location, or the one saved in My profile.
        $fromLat = query_text('from_lat');
        $fromLng = query_text('from_lng');
        if ($fromLat !== '' || $fromLng !== '') {
            if (!is_numeric($fromLat) || !is_numeric($fromLng) || abs((float) $fromLat) > 90 || abs((float) $fromLng) > 180) {
                fail(422, 'Your location is not valid.', ['from_lat' => 'Invalid location.']);
            }
            [$fromLat, $fromLng] = [(float) $fromLat, (float) $fromLng];
        } elseif ($user['student_lat'] !== null && $user['student_lng'] !== null) {
            [$fromLat, $fromLng] = [(float) $user['student_lat'], (float) $user['student_lng']];
        } else {
            fail(422, 'Allow location in your browser or save your location in My profile to see the route.', ['from_lat' => 'No starting point.']);
        }
        [$toLat, $toLng] = [(float) $job['latitude'], (float) $job['longitude']];

        // The same trip is asked again and again (people reopen a job), so the answer is kept for an hour.
        // The start is rounded to about 100 m and is not tied to any person.
        $key = sprintf('route:%d:%.3F:%.3F', $job['job_id'], $fromLat, $fromLng);
        $found = cache_get($key);
        $cached = is_array($found);
        if (!$cached) {
            $found = osrm_route($fromLat, $fromLng, $toLat, $toLng);
            if ($found !== null) {
                $found['source'] = 'osrm';
                cache_put($key, $found, (int) kk_config('routing')['cache_min'] * 60);
            }
        }
        if ($found === null) {
            // OSRM is down or slow: give a clearly labelled estimate instead of an error.
            $line = straight_km($fromLat, $fromLng, $toLat, $toLng);
            $found = ['km' => round($line * 1.3, 1), 'minutes' => max(1, (int) round($line * 1.3 / 25 * 60)),
                      'path' => [[$fromLat, $fromLng], [$toLat, $toLng]], 'source' => 'estimate'];
        }
        return [
            'job_id'       => (int) $job['job_id'],
            'distance_km'  => $found['km'],
            'duration_min' => $found['minutes'],
            'source'       => $found['source'],          // "osrm" = real roads, "estimate" = straight line x 1.3
            'cached'       => $cached,
            'from'         => ['latitude' => $fromLat, 'longitude' => $fromLng],
            'to'           => ['latitude' => $toLat, 'longitude' => $toLng],
            'path'         => $found['path'],
        ];
    }
}
