<?php
declare(strict_types=1);

// The API, described in openapi.yaml: GET shows all lists, POST creates one, DELETE ?id=... removes one.

require __DIR__ . '/../../src/app.php';

const MAX_BODY = 262144;

$status = signIn();
if ($status === 503) {
    problem(503, 'Not configured yet', 'config.php needs a user and a password with at least 12 characters.');
} elseif ($status === 401) {
    problem(401, 'Authentication required');
}

$base = baseUrl(config('baseUrl'), $_SERVER, 2);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        sendJson(200, ['lists' => array_map(fn ($list) => describeList($list, $base), allLists())]);

    case 'POST':
        $list = createList();
        header('Location: ' . describeList($list, $base)['url']);
        sendJson(201, describeList($list, $base));

    case 'DELETE':
        if (!deleteList($_GET['id'] ?? null)) {
            problem(404, 'List not found');
        }
        http_response_code(204);
        exit;

    default:
        header('Allow: GET, POST, DELETE');
        problem(405, 'Method not allowed');
}

function createList(): array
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

    allLists(); // deletes expired lists
    $list = [
        'id' => bin2hex(random_bytes(16)),
        'title' => $input['title'],
        'items' => mergeItems($input['items']),
        'created' => time(),
        'expires' => time() + $input['hours'] * 3600,
    ];
    if (!saveList($list)) {
        problem(500, 'List could not be saved', 'PHP needs write access to the data folder.');
    }
    return $list;
}
