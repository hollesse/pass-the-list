<?php
declare(strict_types=1);

// Bring Import: accepts ingredient lists and serves them as recipe pages that Bring! can import.
// The API is described in openapi.yaml.

require __DIR__ . '/functions.php';

const MAX_BODY = 262144;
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
    $prefix = prefix($uri, $_SERVER['SCRIPT_NAME']);
    $path = '/' . trim(substr($uri, strlen($prefix)), '/');

    if ($path === '/api/lists') {
        authenticate();
        if ($method !== 'POST') {
            methodNotAllowed('POST');
        }
        createList($prefix);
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
    if (!isAuthorized($user, $password, $_SERVER)) {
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
    $url = baseUrl((string) (config()['baseUrl'] ?? ''), $_SERVER, $prefix) . '/lists/' . $id;
    $list = [
        'title' => $input['title'],
        'ingredients' => ingredients($input['items']),
        'expires' => $expires,
        'bringUrl' => bringUrl($url),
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
    $recipe = recipeJson($list['title'], $list['ingredients']);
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
