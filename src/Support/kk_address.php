<?php
/**
 * Philippine addresses (Country -> Region -> Province -> City/Municipality -> Barangay -> Purok/Street).
 *
 * The lists come from the official PSGC data in assets/ph-address/ (the same files the
 * browser uses for the dropdowns), so the server can check that the chosen barangay
 * really belongs to the chosen city, province and region.
 */

/** locations.json, decoded once per request. */
function address_regions(): array
{
    static $regions = null;
    if ($regions === null) {
        $file = address_dir() . '/locations.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $regions = is_array($data['regions'] ?? null) ? $data['regions'] : [];
    }
    return $regions;
}

/** Barangay names of one city/municipality (by its PSGC code). */
function address_barangays(string $cityCode): array
{
    if (!preg_match('/^\d{4,10}$/', $cityCode)) {
        return [];
    }
    $file = address_dir() . "/barangays/$cityCode.json";
    $list = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($list) ? $list : [];
}

/**
 * Validates the address fields of $in and returns them cleaned, or null when they are left empty
 * and $required is false. Field names: region, province, city, city_code, barangay, street,
 * latitude, longitude. Problems are added to the Validator under the key "address".
 */
function address_validate(InputValidator $v, array $in, bool $required): ?array
{
    $get = fn($k) => is_string($in[$k] ?? null) ? trim($in[$k]) : (is_int($in[$k] ?? null) ? (string) $in[$k] : '');
    $a = [
        'region' => $get('region'), 'province' => $get('province'), 'city' => $get('city'),
        'city_code' => $get('city_code'), 'barangay' => $get('barangay'), 'street' => $get('street'),
    ];
    $empty = implode('', $a) === '';
    if ($empty && !$required) {
        return null;
    }
    $fail = function (string $message) use ($v) {
        $v->errors['address'] ??= $message;
        return null;
    };
    if ($empty) {
        return $fail('Please choose the region, province, city/municipality and barangay, then type the purok or street.');
    }

    $region = null;
    foreach (address_regions() as $r) {
        if ($r['n'] === $a['region']) { $region = $r; break; }
    }
    if ($region === null) return $fail('Please choose a region.');
    $province = null;
    foreach ($region['p'] as $p) {
        if ($p['n'] === $a['province']) { $province = $p; break; }
    }
    if ($province === null) return $fail('Please choose a province that belongs to the region.');
    $city = null;
    foreach ($province['c'] as $c) {
        if ($c['k'] === $a['city_code'] && $c['n'] === $a['city']) { $city = $c; break; }
    }
    if ($city === null) return $fail('Please choose a city or municipality that belongs to the province.');
    if (!in_array($a['barangay'], address_barangays($city['k']), true)) {
        return $fail('Please choose a barangay that belongs to the city or municipality.');
    }
    $street = trim(preg_replace('/\s+/', ' ', $a['street']) ?? '');
    if ($street === '' || mb_strlen($street) < 2) return $fail('Please type the purok, street or building.');
    if (mb_strlen($street) > 150 || preg_match('/[\x00-\x1F\x7F]/', $street)) return $fail('The purok/street must be one line of at most 150 characters.');
    $a['street'] = $street;

    // Optional map pin; must be inside the Philippines (roughly).
    $lat = $in['latitude'] ?? null;
    $lng = $in['longitude'] ?? null;
    $a['latitude'] = $a['longitude'] = null;
    if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
        if (!is_numeric($lat) || !is_numeric($lng) || $lat < 4.2 || $lat > 21.5 || $lng < 116 || $lng > 127.5) {
            return $fail('The map pin must be inside the Philippines.');
        }
        $a['latitude'] = round((float) $lat, 6);
        $a['longitude'] = round((float) $lng, 6);
    }
    $a['text'] = address_text($a);
    return $a;
}

/** "Purok 3, Talamban, City of Cebu, Cebu" */
function address_text(array $a): string
{
    return implode(', ', array_filter([$a['street'] ?? '', $a['barangay'] ?? '', $a['city'] ?? '', $a['province'] ?? ''], fn($s) => $s !== ''));
}
