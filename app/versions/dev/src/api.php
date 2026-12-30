<?php
declare(strict_types=1);

// Shared by the APIs for lists and recipes, both described in openapi.yaml of the project.

/** Ends requests that are not safe or have no valid token. */
function checkAccess(): void
{
    if (!isSafeConnection()) {
        problem(403, 'HTTPS required', 'If a proxy handles HTTPS, set baseUrl in config.php.');
    }
    if (!hasValidToken()) {
        header('WWW-Authenticate: Bearer realm="Pass the List"');
        problem(401, 'Valid token required', 'Create a token on the admin page and send it as "Authorization: Bearer TOKEN".');
    }
}

/** The list or the recipe that the request describes. */
function readInput(int $max, bool $isRecipe = false): array
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        problem(415, 'Content-Type must be application/json');
    }
    $raw = (string) file_get_contents('php://input', false, null, 0, $max + 1);
    if (strlen($raw) > $max) {
        problem(413, 'Request is too large');
    }
    try {
        $body = json_decode($raw, false, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        problem(400, 'Invalid JSON');
    }
    [$input, $errors] = validate($body, $isRecipe);
    if ($errors) {
        problem(422, 'Invalid input', null, $errors);
    }
    return $input;
}
