<?php
// Starts the application in a temporary folder and tests it over HTTP: php tests/run.php
declare(strict_types=1);
$dir = sys_get_temp_dir() . '/bring-import-' . bin2hex(random_bytes(4));
mkdir("$dir/data", 0700, true);
copy(__DIR__ . '/../app/index.php', "$dir/index.php");
$port = random_int(20000, 40000);
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir, "$dir/index.php"], [2 => ['file', "$dir/log", 'w']], $pipes);
register_shutdown_function(function () use ($proc, $dir) {
    proc_terminate($proc);
    array_map('unlink', array_merge(glob("$dir/data/*"), array_filter(glob("$dir/*"), 'is_file')));
    rmdir("$dir/data");
    rmdir($dir);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

$failed = 0;
function check(string $what, bool $ok): void
{
    global $failed;
    echo $ok ? 'ok   ' : 'FAILED ', $what, "\n";
    $failed += $ok ? 0 : 1;
}
function call(string $method, string $path, mixed $body = null, string $auth = 'test:a-long-password', string $type = 'application/json'): array
{
    global $port;
    $headers = ["Content-Type: $type"];
    if ($auth) $headers[] = 'Authorization: Basic ' . base64_encode($auth);
    $text = file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => [
        'method' => $method, 'header' => $headers, 'ignore_errors' => true,
        'content' => is_string($body) ? $body : json_encode($body),
    ]]));
    return [(int) explode(" ", (function_exists("http_get_last_response_headers") ? http_get_last_response_headers() : $http_response_header)[0])[1], $text, json_decode($text, true)];
}
$ok = ['title' => 'Groceries', 'items' => [['name' => 'Milk']]];

check('locked without config.php', call('POST', '/api/lists', $ok)[0] === 503);
file_put_contents("$dir/config.php", "<?php return ['user' => 'test', 'password' => 'a-long-password'];");
check('no credentials 401', call('POST', '/api/lists', $ok, '')[0] === 401);
check('wrong password 401', call('POST', '/api/lists', $ok, 'test:wrong')[0] === 401);
check('broken JSON 400', call('POST', '/api/lists', '{')[0] === 400);
check('wrong type 415', call('POST', '/api/lists', $ok, type: 'text/plain')[0] === 415);
check('too large 413', call('POST', '/api/lists', str_repeat(' ', 262145))[0] === 413);
check('GET on the API 405', call('GET', '/api/lists')[0] === 405);

foreach ([
    '/title' => ['items' => [['name' => 'Milk']]],
    '/items' => ['title' => 'x', 'items' => []],
    '/items/0/name' => ['title' => 'x', 'items' => [['name' => ' ']]],
    '/items/0/amount' => ['title' => 'x', 'items' => [['name' => 'a', 'amount' => '5']]],
    '/items/0/unit' => ['title' => 'x', 'items' => [['name' => 'a', 'unit' => 'g']]],
    '/items/0/quantity' => ['title' => 'x', 'items' => [['name' => 'a', 'quantity' => 5]]],
    '/expiresInHours' => $ok + ['expiresInHours' => 169],
    '' => [1],
] as $pointer => $body) {
    $r = call('POST', '/api/lists', $body);
    check("422 at \"$pointer\"", $r[0] === 422 && $r[2]['errors'][0]['pointer'] === (string) $pointer);
}

$r = call('POST', '/api/lists', ['title' => 'Groceries </script><b>&', 'items' => [
    ['name' => 'Carrots', 'amount' => 500, 'unit' => 'g'], ['name' => 'carrots', 'amount' => 250.5, 'unit' => 'g', 'note' => 'organic'],
    ['name' => 'Carrots', 'amount' => 2, 'unit' => 'pcs'], ['name' => 'Eggs', 'amount' => 6], ['name' => 'Parsley', 'note' => 'fresh'],
]]);
check('create 201', $r[0] === 201);
check('expires after 24 hours', abs(strtotime($r[2]['expiresAt']) - time() - 86400) < 5);
parse_str(parse_url($r[2]['bringUrl'], PHP_URL_QUERY), $q);
check('Bring link points to the page', $q['url'] === $r[2]['url'] && $q['source'] === 'web');
$path = parse_url($r[2]['url'], PHP_URL_PATH);
$page = call('GET', $path, auth: '');
check('page is readable without credentials', $page[0] === 200);
check('title is escaped', !str_contains($page[1], '<b>') && substr_count($page[1], '</script>') === 1);
preg_match('~ld\+json">(.*?)</script>~s', $page[1], $m);
check('ingredients are merged', json_decode($m[1], true)['recipeIngredient'] === ['750.5 g Carrots (+ 2 pcs, organic)', '6 Eggs', 'Parsley (fresh)']);
$file = glob("$dir/data/*.php")[0];
check('file does not reveal the address', !str_contains($file, $r[2]['id']) && shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file)) === null);
file_put_contents($file, preg_replace('/"expires":\d+/', '"expires":1', file_get_contents($file)));
check('expired 404', call('GET', $path, auth: '')[0] === 404 && !is_file($file));

$r = call('POST', '/index.php/api/lists', $ok);
check('without mod_rewrite', $r[0] === 201 && str_contains($r[2]['url'], '/index.php/lists/') && call('GET', parse_url($r[2]['url'], PHP_URL_PATH))[0] === 200);
check('delete needs credentials', call('DELETE', '/api/lists/' . $r[2]['id'], auth: '')[0] === 401);
check('delete 204, then 404', call('DELETE', '/api/lists/' . $r[2]['id'])[0] === 204 && call('DELETE', '/api/lists/' . $r[2]['id'])[0] === 404);
echo $failed ? "\n$failed failed\n" : "\nAll good\n";
exit($failed ? 1 : 0);
