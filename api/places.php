<?php
/**
 * Permanent addresses. A barangay has a fixed 10-digit number (PSGC), so cows can be counted on the map.
 * The lists are in app/places (made by database/places.py from the open PSA and NAMRIA data).
 */
const PLACES = __DIR__ . '/../app/places/';

function placeFile(string $name): array
{
    static $kept = [];
    return $kept[$name] ??= is_file(PLACES . "$name.json") ? (json_decode(file_get_contents(PLACES . "$name.json"), true) ?: []) : [];
}

/** The municipality of a barangay number. In Manila the numbers have one more level (districts). */
function townOf(string $code): ?array
{
    foreach ([substr($code, 0, 7) . '000', substr($code, 0, 5) . '00000'] as $want)
        foreach (placeFile('index') as [$province, $provinceName, $towns]) foreach ($towns as [$town, $name])
            if ($town === $want) return ['town' => $town, 'townName' => $name, 'province' => $province, 'provinceName' => $provinceName];
    return null;
}

/** ['code', 'text' => 'Alupay, Rosario, Batangas', ...] or null when this barangay does not exist */
function placeOf(string $code): ?array
{
    if (!preg_match('/^\d{10}$/', $code) || !($town = townOf($code))) return null;
    foreach (placeFile($town['province'])[$town['town']] ?? [] as [$b, $name, $lon, $lat])
        if ($b === $code) return $town + ['code' => $code, 'barangay' => $name, 'lon' => $lon, 'lat' => $lat, 'text' => "$name, {$town['townName']}, {$town['provinceName']}"];
    return null;
}

/** The municipality with this name. People also write "Lipa", "City of Lipa" or "Sto Tomas". Without a province the name must be the only one. */
function townNamed(string $city, string $province): ?array
{
    $plain = fn (string $t) => trim(preg_replace(['/\b(city|municipality|of)\b/', '/\bsto\b/', '/\bsta\b/', '/\s+/'], ['', 'santo', 'santa', ' '], preg_replace('/[^\p{L} ]/u', ' ', mb_strtolower($t))));
    [$city, $province, $found] = [$plain($city), $plain($province), []];
    if ($city === '') return null;
    foreach (placeFile('index') as [$p, $provinceName, $towns]) {
        if ($province !== '' && $plain($provinceName) !== $province) continue;
        foreach ($towns as [$town, $name]) if ($plain($name) === $city) $found[] = ['town' => $town, 'province' => $p];
    }
    return count($found) === 1 ? $found[0] : null;
}

/** The middle of a municipality: [longitude, latitude] */
function townCenter(array $town): ?array
{
    static $kept = [];
    if (array_key_exists($town['town'], $kept)) return $kept[$town['town']];
    $all = placeFile($town['province'])[$town['town']] ?? [];
    return $kept[$town['town']] = $all ? [array_sum(array_column($all, 2)) / count($all), array_sum(array_column($all, 3)) / count($all)] : null;
}

/**
 * How far a listing is from a person: ['near' => 'town', 'province' or '', 'km' => 12 or null].
 * Only the middles of the two municipalities are compared, so nobody learns where the other one lives.
 */
function howFar(string $code, string $city, string $province): array
{
    $mine = $code !== '' ? townOf($code) : null;
    $theirs = $mine ? townNamed($city, $province) : null;
    if (!$theirs) return ['near' => '', 'km' => null];
    if ($mine['town'] === $theirs['town']) return ['near' => 'town', 'km' => 0];
    $km = null;
    if (($a = townCenter($mine)) && ($b = townCenter($theirs))) {
        [$lon1, $lat1, $lon2, $lat2] = array_map('deg2rad', [...$a, ...$b]);
        $km = (int) round(12742 * asin(sqrt(sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2)));
    }
    return ['near' => $mine['province'] === $theirs['province'] ? 'province' : '', 'km' => $km];
}

/** The whole address as one text, or null when no barangay was chosen */
function addressText(string $code, string $street): ?string
{
    if (!$place = placeOf($code)) return null;
    $street = mb_substr(trim(preg_replace('/\s+/', ' ', $street)), 0, 90);
    return ($street !== '' ? "$street, " : '') . $place['text'];
}

/** The address fields of a website form. js/address.js fills the lists. */
function addressFields(string $code = '', string $street = '', bool $needed = true): void
{
    $h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
    $place = $code !== '' ? placeOf($code) : null; ?>
    <fieldset class="address-fields" data-province="<?= $h($place['province'] ?? '') ?>" data-town="<?= $h($place['town'] ?? '') ?>" data-code="<?= $h($place ? $code : '') ?>">
        <legend>Permanent address</legend>
        <div class="form-group"><label for="address_province">Province</label><select id="address_province" <?= $needed ? 'required' : '' ?>><option value="">Choose</option></select></div>
        <div class="form-group"><label for="address_town">City or municipality</label><select id="address_town" <?= $needed ? 'required' : '' ?> disabled><option value="">Choose</option></select></div>
        <div class="form-group"><label for="place_code">Barangay</label><select id="place_code" name="place_code" <?= $needed ? 'required' : '' ?> disabled><option value="">Choose</option></select></div>
        <div class="form-group"><label for="street">House number, street or purok (optional)</label><input type="text" id="street" name="street" maxlength="90" autocomplete="street-address" value="<?= $h($street) ?>"></div>
        <p class="address-note">Used for the map of cattle. Only you and Market Officials can see it.</p>
    </fieldset>
    <script src="js/address.js?v=<?= filemtime(__DIR__ . '/../js/address.js') ?>"></script><?php
}
