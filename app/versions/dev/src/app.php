<?php
declare(strict_types=1);

// Shared by all entry points: configuration, stored files and JSON answers.

// Only start.php sets this. Without it, a file in the folder of a version was requested directly, perhaps of an old one.
if (!defined('ROOT')) {
    http_response_code(404);
    exit;
}

// The release workflow checks that the tag has the same version.
const VERSION = '0.1.0-alpha.6';

require __DIR__ . '/functions.php';
require __DIR__ . '/auth.php';

const DATA_DIR = ROOT . '/data';
// Everything is stored in a .php file starting with this line, so requesting the file directly shows nothing.
const GUARD = "<?php exit; ?>\n";

ini_set('display_errors', '0');
umask(0077); // files are private from the start, other customers of the hosting cannot read them
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
set_exception_handler(function (Throwable $e): void {
    logError($e);
    problem(500, 'Internal error', 'The error log of the web hosting contains the cause.');
});

/** Without the stack trace, it could contain passwords. */
function logError(Throwable $e): void
{
    error_log("pass-the-list: {$e->getMessage()} in {$e->getFile()}:{$e->getLine()}");
}

function config(string $key, string $default = ''): string
{
    static $config = null;
    $config ??= is_file(ROOT . '/config.php') ? require ROOT . '/config.php' : [];
    return (string) ($config[$key] ?? $default);
}

/** Whether passwords and tokens are safe on their way: over HTTPS, or on the same computer. */
function isSafeConnection(): bool
{
    return usesHttps() || isLocal($_SERVER['HTTP_HOST'] ?? '');
}

function usesHttps(): bool
{
    return str_starts_with(baseUrl(config('baseUrl'), $_SERVER, 1), 'https://');
}

function dataFile(string $name): string
{
    return DATA_DIR . "/$name.php";
}

/** Replaces a file in one step, so that nobody reads half of it. */
function writeEntry(string $file, array $entry): bool
{
    $new = dataFile('tmp-' . bin2hex(random_bytes(8)));
    return createEntry($new, $entry) && rename($new, $file);
}

/** Only succeeds if the file does not exist yet. */
function createEntry(string $file, array $entry): bool
{
    // Without < and >, so that PHP finds no code in the texts.
    $content = GUARD . json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    $handle = @fopen($file, 'x');
    if (!$handle) {
        return false;
    }
    $done = fwrite($handle, $content) === strlen($content);
    fclose($handle);
    if (!$done) {
        @unlink($file);
    }
    return $done;
}

function readEntry(string $file): ?array
{
    $content = (string) @file_get_contents($file);
    $entry = str_starts_with($content, GUARD) ? json_decode(substr($content, strlen(GUARD)), true) : null;
    return is_array($entry) ? $entry : null;
}

/** Stores a new list and returns it. Null if the folder is not writable. */
function createList(string $title, array $items, int $hours, string $language): ?array
{
    allLists(); // deletes expired lists
    $list = [
        'id' => bin2hex(random_bytes(16)),
        'title' => $title,
        'items' => $items,
        'language' => $language,
        'created' => time(),
        'expires' => time() + $hours * 3600,
    ];
    return saveList($list) ? $list : null;
}

function saveList(array $list): bool
{
    return writeEntry(listFile($list['id']), $list);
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
    $lists = array_filter(array_map(readList(...), glob(dataFile('list-*')) ?: []));
    usort($lists, fn ($a, $b) => $b['created'] <=> $a['created']);
    return $lists;
}

/** The file name is a hash, so a directory listing would not reveal the address of a list. */
function listFile(string $id): string
{
    return dataFile('list-' . hash('sha256', $id));
}

// --- Recipes ---

/** How long the address of a private recipe works after somebody has chosen "Add to Bring!". */
const PASS_SECONDS = 300;

/** Stores a new recipe and returns it. It stays until somebody deletes it. Null if the folder is not writable. */
function createRecipe(array $recipe): ?array
{
    $recipe = ['id' => bin2hex(random_bytes(16)), 'created' => time()] + $recipe;
    return saveRecipe($recipe) ? $recipe : null;
}

function saveRecipe(array $recipe): bool
{
    return writeEntry(recipeFile($recipe['id']), $recipe);
}

function loadRecipe(mixed $id): ?array
{
    return isListId($id) ? readRecipe(recipeFile($id)) : null;
}

function deleteRecipe(mixed $id): bool
{
    $recipe = loadRecipe($id);
    if (!$recipe || !@unlink(recipeFile($id))) {
        return false;
    }
    deleteImage($recipe['image']);
    return true;
}

/** All recipes, newest first. */
function allRecipes(): array
{
    $recipes = array_values(array_filter(array_map(readRecipe(...), glob(dataFile('recipe-*')) ?: [])));
    usort($recipes, fn ($a, $b) => $b['created'] <=> $a['created']);
    return $recipes;
}

function recipeFile(string $id): string
{
    return dataFile('recipe-' . hash('sha256', $id));
}

/** Fields that older versions did not store get their default here. */
function readRecipe(string $file): ?array
{
    $recipe = readEntry($file);
    return isset($recipe['id'], $recipe['servings']) ? $recipe + ['minutes' => null, 'steps' => [], 'image' => null, 'shared' => false] : null;
}

/** Stores a picture that cleanJpeg() has returned. The result belongs into the field "image" of a recipe. */
function createImage(string $jpeg): ?string
{
    $name = bin2hex(random_bytes(16));
    return createEntry(dataFile("image-$name"), ['jpeg' => base64_encode($jpeg)]) ? $name : null;
}

function deleteImage(?string $name): void
{
    $name !== null && @unlink(dataFile("image-$name"));
}

function sendImage(?string $name): never
{
    $jpeg = $name === null ? null : readEntry(dataFile("image-$name"))['jpeg'] ?? null;
    if ($jpeg === null) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=3600');
    echo base64_decode($jpeg);
    exit;
}

/** Opens a private recipe for a short time, so that the Bring! server can read it. */
function createPass(array $recipe): ?string
{
    cleanUp();
    $pass = bin2hex(random_bytes(16));
    return createEntry(passFile($pass), ['recipe' => $recipe['id'], 'expires' => time() + PASS_SECONDS]) ? $pass : null;
}

function isPassFor(mixed $pass, array $recipe): bool
{
    $entry = isListId($pass) ? readEntry(passFile($pass)) : null;
    return $entry !== null && $entry['recipe'] === $recipe['id'] && $entry['expires'] > time();
}

function passFile(string $pass): string
{
    return dataFile('pass-' . hash('sha256', $pass));
}

/**
 * Reads a stored list. An expired one is deleted on this occasion, so no cron job is needed. Fields that older versions
 * did not store get their default here.
 */
function readList(string $file): ?array
{
    $list = readEntry($file);
    if (!isset($list['expires'])) {
        return null;
    }
    if ($list['expires'] <= time()) {
        @unlink($file);
        return null;
    }
    return $list + ['language' => LANGUAGES[0]];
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
