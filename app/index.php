<?php
declare(strict_types=1);

// Bring Import: accepts ingredient lists and serves them as recipe pages that Bring! can import.
// The API is described in openapi.yaml.

const MAX_BODY = 262144;
const MAX_ITEMS = 200;
const DEFAULT_HOURS = 24;
const MAX_HOURS = 168;
const DATA_DIR = __DIR__ . '/data';
// Every list is stored in a .php file starting with this line, so requesting the file directly shows nothing.
const GUARD = "<?php exit; ?>\n";

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

try {
    route();
} catch (Throwable $e) {
    error_log('bring-import: ' . $e);
    problem(500, 'Internal error');
}

function route(): void
{
    $method = $_SERVER['REQUEST_METHOD'];
    $uri = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
    $path = '/' . trim(substr($uri, strlen(prefix($uri))), '/');

    if ($path === '/api/lists') {
        authenticate();
        if ($method !== 'POST') {
            methodNotAllowed('POST');
        }
        createList(prefix($uri));
    } elseif (preg_match('~^/api/lists/([a-f0-9]{32})$~', $path, $m)) {
        authenticate();
        if ($method !== 'DELETE') {
            methodNotAllowed('DELETE');
        }
        if (!load($m[1])) {
            problem(404, 'List not found');
        }
        unlink(fileFor($m[1]));
        http_response_code(204);
    } elseif (preg_match('~^/lists/([a-f0-9]{32})$~', $path, $m)) {
        if ($method !== 'GET' && $method !== 'HEAD') {
            methodNotAllowed('GET, HEAD');
        }
        $list = load($m[1]);
        if (!$list) {
            problem(404, 'List not found or expired');
        }
        showList($list);
    } else {
        problem(404, 'Not found');
    }
}

/** Path in front of the routes: the application folder, plus /index.php without mod_rewrite. */
function prefix(string $uri): string
{
    $script = $_SERVER['SCRIPT_NAME'];
    if ($uri === $script || str_starts_with($uri, $script . '/')) {
        return $script;
    }
    return rtrim(str_replace('\\', '/', dirname($script)), '/');
}

function config(): array
{
    static $config = null;
    return $config ??= is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
}

function authenticate(): void
{
    $user = (string) (config()['user'] ?? '');
    $password = (string) (config()['password'] ?? '');
    if ($user === '' || strlen($password) < 12) {
        problem(503, 'Not configured yet', 'config.php needs a user and a password with at least 12 characters.');
    }
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && isset($_SERVER['PHP_AUTH_USER'])) {
        $header = 'Basic ' . base64_encode($_SERVER['PHP_AUTH_USER'] . ':' . ($_SERVER['PHP_AUTH_PW'] ?? ''));
    }
    $given = preg_match('/^Basic\s+(\S+)$/i', $header, $m) ? (string) base64_decode($m[1], true) : '';
    if (!hash_equals(hash('sha256', "$user:$password"), hash('sha256', $given))) {
        header('WWW-Authenticate: Basic realm="Bring Import", charset="UTF-8"');
        problem(401, 'Authentication required');
    }
}

function createList(string $prefix): never
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        problem(415, 'Content-Type must be application/json');
    }
    $raw = (string) file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
    if (strlen($raw) > MAX_BODY) {
        problem(413, 'Request is too large');
    }
    try {
        $body = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        problem(400, 'Invalid JSON');
    }

    [$input, $errors] = validate($body);
    if ($errors) {
        problem(422, 'Invalid input', null, $errors);
    }

    purge();
    $id = bin2hex(random_bytes(16));
    $expires = time() + $input['hours'] * 3600;
    $url = baseUrl($prefix) . '/lists/' . $id;
    $list = [
        'title' => $input['title'],
        'ingredients' => ingredients($input['items']),
        'expires' => $expires,
        'bringUrl' => 'https://api.getbring.com/rest/bringrecipes/deeplink?' . http_build_query([
            'url' => $url, 'source' => 'web', 'baseQuantity' => 1, 'requestedQuantity' => 1,
        ]),
    ];
    $json = json_encode($list, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (@file_put_contents(fileFor($id), GUARD . $json, LOCK_EX) === false) {
        problem(500, 'List could not be saved', 'PHP needs write access to the data folder.');
    }
    header('Location: ' . $url);
    sendJson(201, [
        'id' => $id,
        'url' => $url,
        'bringUrl' => $list['bringUrl'],
        'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expires),
    ]);
}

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

function baseUrl(string $prefix): string
{
    $configured = rtrim((string) (config()['baseUrl'] ?? ''), '/');
    if ($configured !== '') {
        return $configured . (str_ends_with($prefix, '/index.php') ? '/index.php' : '');
    }
    $https = !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true);
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $prefix;
}

/** The file name is a hash, so it does not reveal the address of the list. */
function fileFor(string $id): string
{
    return DATA_DIR . '/' . hash('sha256', $id) . '.php';
}

function read(string $file): ?array
{
    $raw = @file_get_contents($file);
    return $raw === false ? null : json_decode(substr($raw, strlen(GUARD)), true);
}

function load(string $id): ?array
{
    $list = read(fileFor($id));
    if ($list && $list['expires'] <= time()) {
        @unlink(fileFor($id));
        return null;
    }
    return $list;
}

/** Deletes expired lists. Runs whenever a list is created, so no cron job is needed. */
function purge(): void
{
    foreach (glob(DATA_DIR . '/*.php') ?: [] as $file) {
        $list = read($file);
        if ($list && $list['expires'] <= time()) {
            @unlink($file);
        }
    }
}

function showList(array $list): void
{
    $h = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $recipe = json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Recipe',
        'name' => $list['title'],
        'recipeYield' => '1',
        'recipeIngredient' => $list['ingredients'],
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    $rows = implode('', array_map(fn ($i) => '<li>' . $h($i) . '</li>', $list['ingredients']));
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{$h($list['title'])}</title>
    <script type="application/ld+json">{$recipe}</script>
    <style>
    :root{color-scheme:light dark}
    body{max-width:34rem;margin:0 auto;padding:24px 16px;font:17px/1.5 system-ui,sans-serif;overflow-wrap:anywhere}
    li{padding:4px 0}
    a{display:inline-block;padding:12px 22px;border-radius:12px;background:#175c3c;color:#fff;font-weight:700;text-decoration:none}
    </style>
    </head>
    <body>
    <h1>{$h($list['title'])}</h1>
    <ul>{$rows}</ul>
    <p><a href="{$h($list['bringUrl'])}">Open in Bring!</a></p>
    </body>
    </html>
    HTML;
}

function methodNotAllowed(string $allow): never
{
    header("Allow: $allow");
    problem(405, 'Method not allowed');
}

/** Error response as defined in RFC 9457. */
function problem(int $status, string $title, ?string $detail = null, ?array $errors = null): never
{
    $body = ['title' => $title, 'status' => $status, 'detail' => $detail, 'errors' => $errors];
    sendJson($status, array_filter($body, fn ($v) => $v !== null), 'application/problem+json');
}

function sendJson(int $status, array $body, string $type = 'application/json'): never
{
    http_response_code($status);
    header("Content-Type: $type");
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
