<?php
declare(strict_types=1);

// Shared by all entry points: configuration, sign-in, stored lists and JSON answers.

require __DIR__ . '/functions.php';

const DATA_DIR = __DIR__ . '/../data';
// Every list is stored in a .php file starting with this line, so requesting the file directly shows nothing.
const GUARD = "<?php exit; ?>\n";

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
set_exception_handler(function (Throwable $e): void {
    error_log('bring-import: ' . $e);
    problem(500, 'Internal error');
});

function config(string $key): string
{
    static $config = null;
    $config ??= is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : [];
    return (string) ($config[$key] ?? '');
}

/** Returns 200, or the status to answer with: 503 without configuration, 401 without valid credentials. */
function signIn(): int
{
    if (config('user') === '' || strlen(config('password')) < 12) {
        return 503;
    }
    if (!isAuthorized(config('user'), config('password'), $_SERVER)) {
        header('WWW-Authenticate: Basic realm="Bring Import", charset="UTF-8"');
        return 401;
    }
    return 200;
}

function saveList(array $list): bool
{
    $json = json_encode($list, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    return @file_put_contents(listFile($list['id']), GUARD . $json, LOCK_EX) !== false;
}

function loadList(mixed $id): ?array
{
    return isListId($id) ? readList(listFile($id)) : null;
}

function deleteList(mixed $id): bool
{
    return loadList($id) !== null && @unlink(listFile($id));
}

/** All lists that have not expired, newest first. */
function allLists(): array
{
    $lists = array_filter(array_map(readList(...), glob(DATA_DIR . '/*.php') ?: []));
    usort($lists, fn ($a, $b) => $b['created'] <=> $a['created']);
    return $lists;
}

/** The file name is a hash, so a directory listing would not reveal the address of a list. */
function listFile(string $id): string
{
    return DATA_DIR . '/' . hash('sha256', $id) . '.php';
}

/** Reads a stored list. An expired one is deleted on this occasion, so no cron job is needed. */
function readList(string $file): ?array
{
    $raw = @file_get_contents($file);
    $list = $raw === false ? null : json_decode(substr($raw, strlen(GUARD)), true);
    if ($list && $list['expires'] <= time()) {
        @unlink($file);
        return null;
    }
    return $list;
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
