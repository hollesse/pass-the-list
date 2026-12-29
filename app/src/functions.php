<?php
declare(strict_types=1);

// Functions without side effects: no files, no headers, no output. Tested in tests/Unit.

const MAX_ITEMS = 200;
const DEFAULT_HOURS = 24;
const MAX_HOURS = 168;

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
    $https = !in_array(strtolower($server['HTTPS'] ?? ''), ['', 'off'], true);
    return ($https ? 'https' : 'http') . '://' . $server['HTTP_HOST'] . rootPath($server['SCRIPT_NAME'], $depth);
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

/** Remaining time in words, for example "23 hours". Relative times need no time zone. */
function remainingTime(int $seconds, string $language): string
{
    [$count, $unit] = match (true) {
        $seconds >= 172800 => [intdiv($seconds, 86400), 0],
        $seconds >= 3600 => [intdiv($seconds, 3600), 1],
        default => [max(1, intdiv($seconds, 60)), 2],
    };
    $words = [
        'en' => [['day', 'days'], ['hour', 'hours'], ['minute', 'minutes']],
        'de' => [['Tag', 'Tage'], ['Stunde', 'Stunden'], ['Minute', 'Minuten']],
    ];
    return $count . ' ' . $words[$language][$unit][$count === 1 ? 0 : 1];
}

/** Date and time in words people know, with the time zone: "30.12.2026, 23:04 Uhr (CET)". */
function expiryDate(int $time, string $language, string $timezone): string
{
    $zone = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : date_default_timezone_get();
    return (new DateTimeImmutable("@$time"))
        ->setTimezone(new DateTimeZone($zone))
        ->format($language === 'de' ? 'j.n.Y, H:i \\U\\h\\r (T)' : 'j M Y, H:i (T)');
}

/** Protects the forms of the admin page: other websites cannot know this value. */
function formToken(string $user, string $password): string
{
    return hash_hmac('sha256', "form:$user", $password);
}

/** Checks Basic Auth. Depending on the server, PHP receives the credentials in different variables. */
function isAuthorized(string $user, string $password, array $server): bool
{
    $header = $server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header !== '') {
        $given = preg_match('/^Basic\s+(\S+)$/i', $header, $m) ? (string) base64_decode($m[1], true) : '';
    } else {
        $given = ($server['PHP_AUTH_USER'] ?? '') . ':' . ($server['PHP_AUTH_PW'] ?? '');
    }
    return hash_equals(hash('sha256', "$user:$password"), hash('sha256', $given));
}
