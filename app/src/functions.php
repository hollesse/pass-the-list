<?php
declare(strict_types=1);

// Functions without side effects: no files, no headers, no output. Tested in tests/Unit.

const MAX_ITEMS = 200;
const DEFAULT_HOURS = 24;
const MAX_HOURS = 720;
const LANGUAGES = ['en', 'de']; // the first one is the default
const MIN_PASSWORD = 12;
const MAX_PASSWORD = 72; // bytes

/** @return array{0: array, 1: list<array{pointer: string, message: string}>} */
function validate(mixed $body): array
{
    $errors = [];
    $fail = function (string $pointer, string $message) use (&$errors): void {
        $errors[] = ['pointer' => $pointer, 'message' => $message];
    };
    $unknown = function (object $o, array $allowed, string $at) use ($fail): void {
        foreach (array_diff(array_map('strval', array_keys(get_object_vars($o))), $allowed) as $key) {
            $fail($at . '/' . strtr($key, ['~' => '~0', '/' => '~1']), 'Unknown field');
        }
    };
    $text = function (object $o, string $key, int $max, string $at, bool $required = false) use ($fail): ?string {
        if (!property_exists($o, $key)) {
            if ($required) {
                $fail("$at/$key", 'Required field is missing');
            }
            return null;
        }
        $value = cleanText($o->$key);
        if ($value === '' || preg_match_all('/./u', $value) > $max) {
            $fail("$at/$key", "Must be text with 1 to $max characters");
        }
        return $value;
    };

    if (!is_object($body)) {
        $fail('', 'Must be a JSON object');
        return [[], $errors];
    }
    $unknown($body, ['title', 'items', 'expiresInHours', 'language'], '');
    $title = $text($body, 'title', 120, '', true);
    $hours = property_exists($body, 'expiresInHours') ? $body->expiresInHours : DEFAULT_HOURS;
    if (!is_int($hours) || $hours < 1 || $hours > MAX_HOURS) {
        $fail('/expiresInHours', 'Must be an integer from 1 to ' . MAX_HOURS);
    }
    $language = property_exists($body, 'language') ? $body->language : LANGUAGES[0];
    if (!in_array($language, LANGUAGES, true)) {
        $fail('/language', 'Must be one of: ' . implode(', ', LANGUAGES));
    }
    $items = [];
    $rows = $body->items ?? null;
    if (!is_array($rows) || !$rows || count($rows) > MAX_ITEMS) {
        $fail('/items', 'Must be an array with 1 to ' . MAX_ITEMS . ' entries');
        $rows = [];
    }
    foreach ($rows as $i => $row) {
        $at = "/items/$i";
        if (!is_object($row)) {
            $fail($at, 'Must be a JSON object');
            continue;
        }
        $unknown($row, ['name', 'amount', 'unit', 'note'], $at);
        $item = [
            'name' => $text($row, 'name', 100, $at, true),
            'amount' => $row->amount ?? null,
            'unit' => $text($row, 'unit', 20, $at),
            'note' => $text($row, 'note', 200, $at),
        ];
        if (property_exists($row, 'amount')) {
            $a = $row->amount;
            if ((!is_int($a) && !is_float($a)) || $a < 0.001 || $a > 1000000) {
                $fail("$at/amount", 'Must be a number from 0.001 to 1000000');
            }
        } elseif ($item['unit'] !== null) {
            $fail("$at/unit", 'A unit also needs an amount');
        }
        $items[] = $item;
    }
    return [['title' => $title, 'items' => $items, 'hours' => $hours, 'language' => $language], $errors];
}

/**
 * Merges items with equal names: equal units are added up, singular and plural count as equal, other units go in front of the notes.
 *
 * @return list<array{name: string, amount: string, note: string}>
 */
function mergeItems(array $items, string $language): array
{
    $merged = [];
    foreach ($items as $item) {
        $key = lower($item['name']);
        $merged[$key] ??= ['name' => $item['name'], 'amounts' => [], 'notes' => []];
        if ($item['amount'] !== null) {
            $unit = $item['unit'] ?? '';
            $sameUnit = unitKey($unit, $language);
            $merged[$key]['amounts'][$sameUnit]['sum'] = ($merged[$key]['amounts'][$sameUnit]['sum'] ?? 0) + $item['amount'];
            $merged[$key]['amounts'][$sameUnit]['units'][] = $unit;
        }
        if ($item['note'] !== null && !in_array($item['note'], $merged[$key]['notes'], true)) {
            $merged[$key]['notes'][] = $item['note'];
        }
    }
    $result = [];
    foreach ($merged as $m) {
        $amounts = [];
        foreach ($m['amounts'] as ['sum' => $sum, 'units' => $units]) {
            $number = rtrim(rtrim(number_format($sum, 3, '.', ''), '0'), '.');
            $unit = count($units) === 1 ? $units[0] : unitForSum($sum, $units, $language);
            $amounts[] = trim("$number $unit");
        }
        $first = (string) array_shift($amounts);
        $notes = array_merge(array_map(fn ($a) => "+ $a", $amounts), $m['notes']);
        $result[] = ['name' => $m['name'], 'amount' => $first, 'note' => implode(', ', $notes)];
    }
    return $result;
}

/** One ingredient the way Bring! reads it: "500 g Carrots (fresh)". */
function ingredientLine(array $item): string
{
    return trim("{$item['amount']} {$item['name']}") . ($item['note'] === '' ? '' : " ({$item['note']})");
}

/**
 * Units that are known by language: singular, plural if it differs, further spellings. Unknown units are fine too: they
 * are added up if they are spelled the same, and in typed lines they stay part of the name, which Bring! reads the same way.
 */
const UNITS = [
    'metric' => [
        ['mg'], ['g'], ['kg'], ['ml'], ['cl'], ['dl'], ['l'], ['x'],
    ],
    'de' => [
        ['Gramm'], ['Kilogramm'], ['Milliliter'], ['Liter'], ['EL'], ['TL'], ['Esslöffel'], ['Teelöffel'], ['Msp'], ['Stk'],
        ['Paar'], ['Pck'], ['Pkg'], ['Päckchen'], ['Becher'], ['Beutel'], ['Riegel'], ['Würfel'], ['Dutzend'],
        ['Kilo', 'Kilo', 'Kilos'], ['Pfund', 'Pfund', 'Pfunde'], ['Stück', 'Stück', 'Stücke'],
        ['Bund', 'Bund', 'Bunde', 'Bünde'], ['Handvoll', 'Handvoll', 'Hände voll'], ['Tasse', 'Tassen'], ['Prise', 'Prisen'],
        ['Messerspitze', 'Messerspitzen'], ['Portion', 'Portionen'], ['Packung', 'Packungen'], ['Paket', 'Pakete'],
        ['Schachtel', 'Schachteln'], ['Karton', 'Kartons'], ['Dose', 'Dosen'], ['Glas', 'Gläser'], ['Flasche', 'Flaschen'],
        ['Tüte', 'Tüten'], ['Tube', 'Tuben'], ['Netz', 'Netze'], ['Sack', 'Säcke'], ['Kiste', 'Kisten'], ['Kasten', 'Kästen'],
        ['Rolle', 'Rollen'], ['Tafel', 'Tafeln'], ['Kopf', 'Köpfe'], ['Knolle', 'Knollen'], ['Zehe', 'Zehen'],
        ['Stange', 'Stangen'], ['Zweig', 'Zweige'], ['Blatt', 'Blätter'], ['Scheibe', 'Scheiben'],
    ],
    'en' => [
        ['oz', 'oz', 'ozs'], ['tsp', 'tsp', 'tsps'], ['tbsp', 'tbsp', 'tbsps'], ['tbs'], ['pt', 'pt', 'pts'],
        ['qt', 'qt', 'qts'], ['gal', 'gal', 'gals'], ['fl oz'], ['fl. oz'], ['fluid ounce', 'fluid ounces'],
        ['dozen', 'dozen', 'dozens'], ['gram', 'grams'], ['kilo', 'kilos'], ['kilogram', 'kilograms'],
        ['milliliter', 'milliliters'], ['millilitre', 'millilitres'], ['liter', 'liters'], ['litre', 'litres'],
        ['ounce', 'ounces'], ['lb', 'lbs'], ['pound', 'pounds'], ['teaspoon', 'teaspoons'], ['tablespoon', 'tablespoons'],
        ['cup', 'cups'], ['pint', 'pints'], ['quart', 'quarts'], ['gallon', 'gallons'], ['pinch', 'pinches'], ['dash', 'dashes'],
        ['handful', 'handfuls'], ['pc', 'pcs'], ['pkg', 'pkgs'], ['piece', 'pieces'], ['pair', 'pairs'], ['stick', 'sticks'],
        ['pack', 'packs'], ['packet', 'packets'], ['package', 'packages'], ['box', 'boxes'], ['carton', 'cartons'],
        ['can', 'cans'], ['tin', 'tins'], ['jar', 'jars'], ['bottle', 'bottles'], ['bag', 'bags'], ['tub', 'tubs'],
        ['tube', 'tubes'], ['sachet', 'sachets'], ['case', 'cases'], ['crate', 'crates'], ['roll', 'rolls'], ['bar', 'bars'],
        ['loaf', 'loaves'], ['bunch', 'bunches'], ['head', 'heads'], ['clove', 'cloves'], ['stalk', 'stalks'],
        ['sprig', 'sprigs'], ['leaf', 'leaves'], ['slice', 'slices'], ['ear', 'ears'],
    ],
];

/** All spellings of a unit, looked up in the given language first: "Tube" is "Tuben" in German and "tubes" in English. */
function unitForms(string $unit, string $language): ?array
{
    foreach ([UNITS[$language], ...array_values(UNITS)] as $units) {
        foreach ($units as $forms) {
            if (in_array(lower($unit), array_map(lower(...), $forms), true)) {
                return $forms;
            }
        }
    }
    return null;
}

/** The same for all spellings of a unit. Unknown units are only equal if they are spelled the same. */
function unitKey(string $unit, string $language): string
{
    $forms = unitForms($unit, $language);
    return $forms === null ? $unit : lower($forms[0]);
}

/** The unit for a sum: 1 can and 1 can are 2 cans. The spelling of the sender is kept if it fits. */
function unitForSum(float $sum, array $units, string $language): string
{
    $forms = null;
    foreach ($units as $unit) {
        $found = unitForms($unit, $language);
        // A plural says more about the language than a singular.
        if ($found !== null && ($forms === null || lower($unit) !== lower($found[0]))) {
            $forms = $found;
        }
    }
    if ($forms === null) {
        return $units[0];
    }
    $form = $sum > 1 ? $forms[1] ?? $forms[0] : $forms[0];
    foreach ($units as $unit) {
        if (lower($unit) === lower($form)) {
            return $unit;
        }
    }
    return $form;
}

/**
 * Splits a typed line into amount, name and note. The script of the admin page uses the same pattern, so it only
 * contains what PHP and JavaScript both understand.
 */
function linePattern(): string
{
    // Not preg_quote(), because JavaScript rejects some of what it escapes.
    $escape = fn (string $unit) => preg_replace('~[.*+?^$|()\[\]{}/\\\\]~', '\\\\$0', $unit);
    $fraction = '[½⅓⅔¼¾⅕⅙⅛⅜⅝⅞]';
    $one = "(?:\d+\s+\d+[\/⁄]\d+|\d+(?:[.,\/⁄]\d+)?(?:\s?$fraction)?|$fraction)"; // 2, 1.5, 1/2, 1 1/2, 1½
    $number = "$one(?:\s?[-–]\s?$one|\s(?:to|bis)\s$one)?";
    $unit = '(?:' . implode('|', array_map($escape, array_merge(...array_merge(...array_values(UNITS))))) . ')\.?(?=\s)';
    // A size may follow the unit: 1 can (400 g) tomatoes. "of" is left out: 2 cloves of garlic. After a bare number the name has to start with a letter, so "3.5 % milk" stays whole.
    $amount = "(?:(?<amount>$number\s?$unit(?:\s\([^()]+\)(?=\s))?)(?:\s+of(?=\s))?\s+(?=\S)|(?<count>$number)\s+(?=\p{L}))";
    return "^(?:[-–•*·]\s+)?(?:$amount)?(?<name>.+?)(?:\s+\((?<note>[^()]+)\))?$";
}

/** @return array{name: string, amount: string, note: string} the opposite of ingredientLine() */
function parseLine(string $line): array
{
    preg_match('/' . linePattern() . '/iu', $line, $m);
    return ['name' => $m['name'] ?? $line, 'amount' => ($m['amount'] ?? '') ?: ($m['count'] ?? ''), 'note' => trim($m['note'] ?? '')];
}

/** Lower case, even without the mbstring extension. */
function lower(string $s): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** The schema.org recipe that Bring! reads, safe to place inside a script element. */
function recipeJson(string $title, array $ingredients): string
{
    return json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Recipe',
        'name' => $title,
        'recipeYield' => '1',
        'recipeIngredient' => $ingredients,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

function bringUrl(string $url): string
{
    return 'https://api.getbring.com/rest/bringrecipes/deeplink?' . http_build_query([
        'url' => $url, 'source' => 'web', 'baseQuantity' => 1, 'requestedQuantity' => 1,
    ], '', '&');
}

/** Path of the application folder, for a script that lies $depth folders below it. */
function rootPath(string $script, int $depth): string
{
    return rtrim(str_replace('\\', '/', dirname($script, $depth + 1)), '/');
}

/** Public address of the application, taken from the configuration or else from the request. */
function baseUrl(string $configured, array $server, int $depth): string
{
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    $https = !in_array(strtolower($server['HTTPS'] ?? ''), ['', 'off'], true)
        || strtolower($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $path = implode('/', array_map('rawurlencode', explode('/', rootPath($server['SCRIPT_NAME'], $depth))));
    return ($https ? 'https' : 'http') . '://' . ($server['HTTP_HOST'] ?? 'localhost') . $path;
}

function isListId(mixed $id): bool
{
    return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1;
}

/** What the API and the admin page say about a stored list. */
function describeList(array $list, string $base): array
{
    $url = $base . '/lists/?id=' . $list['id'];
    return [
        'id' => $list['id'],
        'title' => $list['title'],
        'language' => $list['language'],
        'url' => $url,
        'bringUrl' => bringUrl($url),
        'createdAt' => gmdate('Y-m-d\TH:i:s\Z', $list['created']),
        'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $list['expires']),
    ];
}

/** The language the browser prefers, out of those that exist. */
function preferredLanguage(string $accept): string
{
    $best = [LANGUAGES[0], 0.0];
    foreach (explode(',', strtolower(substr($accept, 0, 200))) as $part) {
        if (preg_match('/^\s*(' . implode('|', LANGUAGES) . ')(?:-[a-z0-9-]+)?\s*(?:;\s*q=([0-9.]+))?\s*$/', $part, $m)) {
            $quality = (float) ($m[2] ?? 1);
            if ($quality > $best[1]) {
                $best = [$m[1], $quality];
            }
        }
    }
    return $best[0];
}

const DURATIONS = [
    'en' => [['day', 'days'], ['hour', 'hours'], ['minute', 'minutes']],
    'de' => [['Tag', 'Tage'], ['Stunde', 'Stunden'], ['Minute', 'Minuten']],
];

/** Remaining time in words, rounded, for example "23 hours". Relative times need no time zone. */
function remainingTime(int $seconds, string $language): string
{
    [$count, $unit] = match (true) {
        $seconds >= 172800 => [intdiv($seconds + 43200, 86400), 0],
        $seconds >= 3600 => [intdiv($seconds + 1800, 3600), 1],
        default => [max(1, intdiv($seconds, 60)), 2],
    };
    return $count . ' ' . DURATIONS[$language][$unit][$count === 1 ? 0 : 1];
}

/** "1 day", "30 days" */
function dayCount(int $days, string $language): string
{
    return $days . ' ' . DURATIONS[$language][0][$days === 1 ? 0 : 1];
}

/** What a messenger shows about a link: the first entries, which need no translation. */
function preview(array $items): string
{
    $names = array_column($items, 'name');
    return implode(', ', array_slice($names, 0, 6)) . (count($names) > 6 ? ' …' : '');
}

/** The token of an API request. Some servers only pass the header on under another name. */
function bearerToken(array $server): ?string
{
    $header = $server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    return preg_match('/^Bearer +(\S+)$/iD', $header, $m) ? $m[1] : null;
}

/** Protects the forms of a session: other websites cannot know this value. */
function formToken(string $session): string
{
    return hash_hmac('sha256', 'form', $session);
}

/** At least 12 characters. bcrypt ignores everything after 72 bytes or a null byte, so such passwords are not accepted. */
function isPasswordAllowed(string $password): bool
{
    return preg_match_all('/./su', $password) >= MIN_PASSWORD && strlen($password) <= MAX_PASSWORD && !str_contains($password, "\0");
}

/** Text in one line without spaces around it. Empty if it is not valid text. */
function cleanText(mixed $value): string
{
    return is_string($value) ? trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value)) : '';
}

/** Text from a form in one line, or null if it is empty, too long or not valid. */
function shortText(mixed $value, int $max): ?string
{
    $text = cleanText($value);
    return $text === '' || preg_match_all('/./u', $text) > $max ? null : $text;
}

/** The address of the visitor. Behind a proxy it is in a header, where only the last entry comes from the proxy. */
function clientAddress(array $server, string $header): string
{
    $entries = explode(',', $server['HTTP_' . strtoupper(strtr($header, '-', '_'))] ?? '');
    $address = $header === '' ? '' : trim(end($entries));
    return filter_var($address, FILTER_VALIDATE_IP) ? $address : $server['REMOTE_ADDR'] ?? '';
}

/** The network an address belongs to. With IPv6 a single connection has countless addresses. */
function network(string $address): string
{
    $bytes = @inet_pton($address);
    return $bytes !== false && strlen($bytes) === 16 && !str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")
        ? inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64'
        : $address;
}

/** Whether the request goes to the own computer, where HTTPS is not needed. */
function isLocal(string $host): bool
{
    return preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/iD', $host) === 1;
}
