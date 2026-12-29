<?php
declare(strict_types=1);

// Functions without side effects: no files, no headers, no output. Tested in tests/Unit.

const MAX_ITEMS = 200;
const DEFAULT_HOURS = 24;
const MAX_HOURS = 720;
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
        $value = is_string($o->$key) ? trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $o->$key)) : '';
        if ($value === '' || preg_match_all('/./u', $value) > $max) {
            $fail("$at/$key", "Must be text with 1 to $max characters");
        }
        return $value;
    };

    if (!is_object($body)) {
        $fail('', 'Must be a JSON object');
        return [[], $errors];
    }
    $unknown($body, ['title', 'items', 'expiresInHours'], '');
    $title = $text($body, 'title', 120, '', true);
    $hours = property_exists($body, 'expiresInHours') ? $body->expiresInHours : DEFAULT_HOURS;
    if (!is_int($hours) || $hours < 1 || $hours > MAX_HOURS) {
        $fail('/expiresInHours', 'Must be an integer from 1 to ' . MAX_HOURS);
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
    return [['title' => $title, 'items' => $items, 'hours' => $hours], $errors];
}

/**
 * Merges items with equal names: equal units are added up, other units go in front of the notes.
 *
 * @return list<array{name: string, amount: string, note: string}>
 */
function mergeItems(array $items): array
{
    $merged = [];
    foreach ($items as $item) {
        $key = lower($item['name']);
        $merged[$key] ??= ['name' => $item['name'], 'amounts' => [], 'notes' => []];
        if ($item['amount'] !== null) {
            $unit = $item['unit'] ?? '';
            $merged[$key]['amounts'][$unit] = ($merged[$key]['amounts'][$unit] ?? 0) + $item['amount'];
        }
        if ($item['note'] !== null && !in_array($item['note'], $merged[$key]['notes'], true)) {
            $merged[$key]['notes'][] = $item['note'];
        }
    }
    $result = [];
    foreach ($merged as $m) {
        $amounts = [];
        foreach ($m['amounts'] as $unit => $amount) {
            $number = rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');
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

/** Units that are recognised in typed lines, with or without a dot. Others stay part of the name, which Bring! reads the same way. */
const UNITS = [
    // metric, both languages
    'mg', 'g', 'kg', 'ml', 'cl', 'dl', 'l', 'x',
    // German
    'Gramm', 'Kilo', 'Kilogramm', 'Pfund', 'Milliliter', 'Liter', 'EL', 'Esslöffel', 'TL', 'Teelöffel', 'Tasse', 'Tassen',
    'Prise', 'Prisen', 'Msp', 'Messerspitze', 'Messerspitzen', 'Handvoll', 'Stk', 'Stück', 'Stücke', 'Paar', 'Portion', 'Portionen',
    'Pck', 'Pkg', 'Packung', 'Packungen', 'Päckchen', 'Paket', 'Pakete', 'Schachtel', 'Schachteln', 'Karton', 'Kartons',
    'Dose', 'Dosen', 'Glas', 'Gläser', 'Becher', 'Flasche', 'Flaschen', 'Beutel', 'Tüte', 'Tüten', 'Tube', 'Tuben', 'Netz', 'Netze',
    'Sack', 'Säcke', 'Kiste', 'Kisten', 'Kasten', 'Kästen', 'Rolle', 'Rollen', 'Tafel', 'Tafeln', 'Riegel', 'Würfel',
    'Bund', 'Kopf', 'Köpfe', 'Knolle', 'Knollen', 'Zehe', 'Zehen', 'Stange', 'Stangen', 'Zweig', 'Zweige', 'Blatt', 'Blätter',
    'Scheibe', 'Scheiben',
    // English
    'gram', 'grams', 'kilos', 'kilogram', 'kilograms', 'milliliters', 'millilitre', 'millilitres', 'liters', 'litre', 'litres',
    'oz', 'ounce', 'ounces', 'lb', 'lbs', 'pound', 'pounds', 'fl oz', 'fl. oz', 'fluid ounce', 'fluid ounces',
    'tsp', 'teaspoon', 'teaspoons', 'tbsp', 'tbs', 'tablespoon', 'tablespoons', 'cup', 'cups', 'pt', 'pint', 'pints',
    'qt', 'quart', 'quarts', 'gal', 'gallon', 'gallons', 'pinch', 'pinches', 'dash', 'dashes', 'handful', 'handfuls',
    'pc', 'pcs', 'piece', 'pieces', 'pair', 'pairs', 'dozen', 'stick', 'sticks',
    'pack', 'packs', 'packet', 'packets', 'package', 'packages', 'box', 'boxes', 'carton', 'cartons', 'can', 'cans', 'tin', 'tins',
    'jar', 'jars', 'bottle', 'bottles', 'bag', 'bags', 'tub', 'tubs', 'tubes', 'sachet', 'sachets', 'case', 'cases', 'crate', 'crates',
    'roll', 'rolls', 'bar', 'bars', 'loaf', 'loaves', 'bunch', 'bunches', 'head', 'heads', 'clove', 'cloves', 'stalk', 'stalks',
    'sprig', 'sprigs', 'leaf', 'leaves', 'slice', 'slices', 'ear', 'ears',
];

/**
 * Splits a typed line into amount, name and note, the opposite of ingredientLine().
 *
 * @return array{name: string, amount: string, note: string}
 */
function parseLine(string $line): array
{
    $line = preg_replace('/^[-–•*·]\s+/u', '', $line);
    $fraction = '[½⅓⅔¼¾⅕⅙⅛⅜⅝⅞]';
    $one = "(?:\d+\s+\d+[\/⁄]\d+|\d+(?:[.,\/⁄]\d+)?(?:\s?$fraction)?|$fraction)"; // 2, 1.5, 1/2, 1 1/2, 1½
    $number = "$one(?:\s?[-–]\s?$one|\s(?:to|bis)\s$one)?";
    $unit = '(?:' . implode('|', array_map(fn ($unit) => preg_quote($unit, '/'), UNITS)) . ')\.?(?=\s)';
    // A size may follow the unit: 1 can (400 g) tomatoes. "of" is left out: 2 cloves of garlic. The name has to start with a letter, so "3.5 % milk" stays whole.
    $amount = "(?:(?<amount>$number\s?$unit(?:\s\([^()]+\)(?=\s))?)(?:\s+of(?=\s))?|(?<count>$number))\s+(?=\p{L})";
    preg_match("/^(?:$amount)?(?<name>.+?)(?:\s+\((?<note>[^()]+)\))?$/iu", $line, $m);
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
        'url' => $url,
        'bringUrl' => bringUrl($url),
        'createdAt' => gmdate('Y-m-d\TH:i:s\Z', $list['created']),
        'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $list['expires']),
    ];
}

/** The language the browser prefers: "de" or "en". */
function preferredLanguage(string $accept): string
{
    $best = ['en', 0.0];
    foreach (explode(',', strtolower($accept)) as $part) {
        if (preg_match('/^\s*(en|de)(?:-[a-z0-9-]+)?\s*(?:;\s*q=([0-9.]+))?\s*$/', $part, $m)) {
            $quality = (float) ($m[2] ?? 1);
            if ($quality > $best[1]) {
                $best = [$m[1], $quality];
            }
        }
    }
    return $best[0];
}

/** Remaining time in words, rounded, for example "23 hours". Relative times need no time zone. */
function remainingTime(int $seconds, string $language): string
{
    [$count, $unit] = match (true) {
        $seconds >= 172800 => [intdiv($seconds + 43200, 86400), 0],
        $seconds >= 3600 => [intdiv($seconds + 1800, 3600), 1],
        default => [max(1, intdiv($seconds, 60)), 2],
    };
    $words = [
        'en' => [['day', 'days'], ['hour', 'hours'], ['minute', 'minutes']],
        'de' => [['Tag', 'Tage'], ['Stunde', 'Stunden'], ['Minute', 'Minuten']],
    ];
    return $count . ' ' . $words[$language][$unit][$count === 1 ? 0 : 1];
}

/** "1 day", "30 days" */
function dayCount(int $days, string $language): string
{
    return $days . ' ' . ($language === 'de' ? ($days === 1 ? 'Tag' : 'Tage') : ($days === 1 ? 'day' : 'days'));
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

/** Text from a form in one line, or null if it is empty, too long or not valid. */
function shortText(mixed $value, int $max): ?string
{
    $text = is_string($value) ? trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $value)) : '';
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
