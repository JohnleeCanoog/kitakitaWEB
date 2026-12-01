<?php
/**
 * Travel distance and time to a job, from the OSRM routing API (Open Source Routing Machine, based on OpenStreetMap).
 *
 * The browser never talks to OSRM itself: our server asks, so the page's security rules stay strict, the
 * answer is checked and cached, and a slow or offline OSRM never breaks the page (we fall back to a
 * straight-line estimate and say so).
 */

/** Straight-line distance in km between two points (haversine). */
function straight_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
    return 6371 * 2 * asin(min(1, sqrt($a)));
}

/**
 * Asks OSRM for the driving route. Returns ['km' => float, 'minutes' => int, 'path' => [[lat,lng],...]] or null
 * when OSRM cannot be reached or gives an answer we do not trust.
 */
function osrm_route(float $fromLat, float $fromLng, float $toLat, float $toLng): ?array
{
    $cfg = kk_config('routing');
    if (!function_exists('curl_init')) {
        error_log('KitaKita routing: the PHP cURL extension is off. Enable extension=curl in php.ini.');
        return null;
    }
    $url = rtrim((string) $cfg['base_url'], '/') . '/route/v1/driving/'
         . sprintf('%.6F,%.6F;%.6F,%.6F', $fromLng, $fromLat, $toLng, $toLat)
         . '?overview=simplified&geometries=geojson&alternatives=false&steps=false';
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => (int) $cfg['timeout'],
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXFILESIZE    => 1024 * 1024,
        CURLOPT_USERAGENT      => 'KitaKita-school-project/1.0',
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ];
    if (!empty($cfg['ca_bundle'])) {
        $opts[CURLOPT_CAINFO] = (string) $cfg['ca_bundle'];
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($body === false) {
        error_log('KitaKita routing: could not reach OSRM (' . curl_error($ch) . ')');
        return null;
    }
    $json = json_decode((string) $body, true);
    $r = is_array($json) ? ($json['routes'][0] ?? null) : null;
    // Trust nothing: the answer must be a normal route with a sensible size.
    if ($status !== 200 || ($json['code'] ?? '') !== 'Ok' || !is_array($r)
        || !is_numeric($r['distance'] ?? null) || !is_numeric($r['duration'] ?? null)
        || $r['distance'] < 0 || $r['distance'] > 3_000_000) {
        error_log("KitaKita routing: OSRM gave no usable route (HTTP $status)");
        return null;
    }
    $path = [];
    foreach (array_slice($r['geometry']['coordinates'] ?? [], 0, 2000) as $c) {
        if (is_array($c) && count($c) >= 2 && is_numeric($c[0]) && is_numeric($c[1])) {
            $path[] = [round((float) $c[1], 5), round((float) $c[0], 5)];      // OSRM sends [lng, lat]; the map wants [lat, lng]
        }
    }
    return ['km' => round($r['distance'] / 1000, 1), 'minutes' => max(1, (int) round($r['duration'] / 60)), 'path' => $path];
}
