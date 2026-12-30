<?php
declare(strict_types=1);

// The API for lists, described in openapi.yaml of the project: GET shows all lists, POST creates one, DELETE ?id=... removes one.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/api.php';

const MAX_BODY = 262144;

checkAccess();
$base = baseUrl(config('baseUrl'), $_SERVER, 1);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        sendJson(200, ['lists' => array_map(fn ($list) => describeList($list, $base), allLists())]);

    case 'POST':
        $input = readInput(MAX_BODY);
        $list = createList($input['title'], mergeItems($input['items'], $input['language']), $input['hours'], $input['language'])
            ?? problem(500, 'List could not be saved', 'PHP needs write access to the data folder.');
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
