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
 * Builds the ingredient lines the way Bring! reads them: "500 g Carrots (fresh)".
 * Equal names become one line: equal units are added up, other units are appended as a note.
 */
function ingredients(array $items): array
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
    $lines = [];
    foreach ($merged as $m) {
        $amounts = [];
        foreach ($m['amounts'] as $unit => $amount) {
            $number = rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');
            $amounts[] = trim("$number $unit");
        }
        $first = array_shift($amounts);
        $extra = array_merge(array_map(fn ($a) => "+ $a", $amounts), $m['notes']);
        $lines[] = trim("$first {$m['name']}") . ($extra ? ' (' . implode(', ', $extra) . ')' : '');
    }
    return $lines;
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

/** Path in front of the routes: the application folder, plus /index.php without URL rewriting. */
function prefix(string $uri, string $script): string
{
    if ($uri === $script || str_starts_with($uri, $script . '/')) {
        return $script;
    }
    return rtrim(str_replace('\\', '/', dirname($script)), '/');
}

/** Public address of the application, taken from the configuration or else from the request. */
function baseUrl(string $configured, array $server, string $prefix): string
{
    $configured = rtrim($configured, '/');
    if ($configured !== '') {
        return $configured . (str_ends_with($prefix, '/index.php') ? '/index.php' : '');
    }
    $https = !in_array(strtolower($server['HTTPS'] ?? ''), ['', 'off'], true);
    return ($https ? 'https' : 'http') . '://' . $server['HTTP_HOST'] . $prefix;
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
