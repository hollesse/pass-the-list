<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs a copy of the application with the built-in PHP server and talks to it over HTTP. */
final class ApiTest extends TestCase
{
    private const AUTH = 'test:a-long-password';
    private const LIST = ['title' => 'Groceries', 'items' => [['name' => 'Milk']]];

    private static string $dir;
    private static string $base;
    /** @var resource */
    private static $server;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/bring-import-' . bin2hex(random_bytes(4));
        mkdir(self::$dir . '/data', 0700, true);
        foreach (glob(__DIR__ . '/../../app/*.php') as $file) {
            copy($file, self::$dir . '/' . basename($file));
        }
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$base = "http://$address";
        self::$server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', self::$dir, self::$dir . '/index.php'],
            [1 => ['file', self::$dir . '/server.log', 'a'], 2 => ['file', self::$dir . '/server.log', 'a']],
            $pipes,
        );
        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address")) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }
        self::fail('The PHP server did not start: ' . file_get_contents(self::$dir . '/server.log'));
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
        array_map('unlink', array_merge(glob(self::$dir . '/data/*'), glob(self::$dir . '/*.*')));
        rmdir(self::$dir . '/data');
        rmdir(self::$dir);
    }

    protected function setUp(): void
    {
        file_put_contents(self::$dir . '/config.php', "<?php return ['user' => 'test', 'password' => 'a-long-password'];");
        array_map('unlink', glob(self::$dir . '/data/*'));
    }

    public function testIsLockedWithoutConfiguration(): void
    {
        unlink(self::$dir . '/config.php');

        self::assertSame(503, $this->call('POST', '/api/lists', self::LIST)['status']);
    }

    public function testIsLockedWithAShortPassword(): void
    {
        file_put_contents(self::$dir . '/config.php', "<?php return ['user' => 'test', 'password' => 'short'];");

        self::assertSame(503, $this->call('POST', '/api/lists', self::LIST, 'test:short')['status']);
    }

    #[DataProvider('wrongCredentials')]
    public function testNeedsCredentials(?string $auth): void
    {
        self::assertSame(401, $this->call('POST', '/api/lists', self::LIST, $auth)['status']);
        self::assertSame(401, $this->call('DELETE', '/api/lists/' . str_repeat('a', 32), null, $auth)['status']);
    }

    public static function wrongCredentials(): array
    {
        return ['none' => [null], 'wrong password' => ['test:wrong'], 'wrong user' => ['other:a-long-password']];
    }

    #[DataProvider('badRequests')]
    public function testRejectsBadRequests(int $status, string $method, string $path, string $body, string $type = 'application/json'): void
    {
        self::assertSame($status, $this->call($method, $path, $body, self::AUTH, $type)['status']);
    }

    public static function badRequests(): array
    {
        return [
            'broken JSON' => [400, 'POST', '/api/lists', '{'],
            'wrong content type' => [415, 'POST', '/api/lists', '{}', 'text/plain'],
            'too large' => [413, 'POST', '/api/lists', str_repeat(' ', 262145)],
            'GET on the API' => [405, 'GET', '/api/lists', ''],
            'POST on a list page' => [405, 'POST', '/lists/' . str_repeat('a', 32), ''],
            'unknown path' => [404, 'GET', '/nothing', ''],
            'unknown list' => [404, 'GET', '/lists/' . str_repeat('a', 32), ''],
        ];
    }

    public function testExplainsInvalidInput(): void
    {
        $response = $this->call('POST', '/api/lists', ['title' => 'x', 'items' => [['name' => 'a', 'amount' => '5']]]);

        self::assertSame(422, $response['status']);
        self::assertSame('/items/0/amount', $response['json']['errors'][0]['pointer']);
    }

    public function testCreatesAPublicPageThatBringCanRead(): void
    {
        $created = $this->call('POST', '/api/lists', ['title' => 'Dinner </script><b>&', 'items' => [
            ['name' => 'Carrots', 'amount' => 500, 'unit' => 'g'],
            ['name' => 'Parsley', 'note' => 'fresh'],
        ]]);

        self::assertSame(201, $created['status']);
        self::assertEqualsWithDelta(time() + 86400, strtotime($created['json']['expiresAt']), 5);
        self::assertStringStartsWith('https://api.getbring.com/rest/bringrecipes/deeplink?', $created['json']['bringUrl']);
        parse_str(parse_url($created['json']['bringUrl'], PHP_URL_QUERY), $query);
        self::assertSame(['url' => $created['json']['url'], 'source' => 'web', 'baseQuantity' => '1', 'requestedQuantity' => '1'], $query);

        $page = $this->call('GET', $this->path($created), null, null);
        self::assertSame(200, $page['status']);
        self::assertStringNotContainsString('<b>', $page['body']);
        self::assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page['body'], $match));
        $recipe = json_decode($match[1], true);
        self::assertSame('Dinner </script><b>&', $recipe['name']);
        self::assertSame(['500 g Carrots', 'Parsley (fresh)'], $recipe['recipeIngredient']);
    }

    public function testStoredFilesRevealNothing(): void
    {
        $id = $this->call('POST', '/api/lists', self::LIST)['json']['id'];
        [$file] = glob(self::$dir . '/data/*.php');

        self::assertStringNotContainsString($id, $file . file_get_contents($file, length: 20));
        self::assertNull(shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file)));
    }

    public function testExpiredListsAreGone(): void
    {
        $path = $this->path($this->call('POST', '/api/lists', self::LIST));
        $file = $this->expire();

        self::assertSame(404, $this->call('GET', $path, null, null)['status']);
        self::assertFileDoesNotExist($file);
    }

    public function testCreatingAListDeletesExpiredOnes(): void
    {
        $this->call('POST', '/api/lists', self::LIST);
        $file = $this->expire();
        $this->call('POST', '/api/lists', self::LIST);

        self::assertFileDoesNotExist($file);
        self::assertCount(1, glob(self::$dir . '/data/*.php'));
    }

    public function testDeletesAList(): void
    {
        $created = $this->call('POST', '/api/lists', self::LIST);
        $path = '/api/lists/' . $created['json']['id'];

        self::assertSame(204, $this->call('DELETE', $path)['status']);
        self::assertSame(404, $this->call('DELETE', $path)['status']);
        self::assertSame(404, $this->call('GET', $this->path($created), null, null)['status']);
    }

    public function testWorksWithoutUrlRewriting(): void
    {
        $created = $this->call('POST', '/index.php/api/lists', self::LIST);

        self::assertSame(201, $created['status']);
        self::assertStringContainsString('/index.php/lists/', $created['json']['url']);
        self::assertSame(200, $this->call('GET', $this->path($created), null, null)['status']);
    }

    public function testUsesTheConfiguredAddress(): void
    {
        file_put_contents(self::$dir . '/config.php', "<?php return ['user' => 'test', 'password' => 'a-long-password', 'baseUrl' => 'https://example.org/shop/'];");

        self::assertStringStartsWith('https://example.org/shop/lists/', $this->call('POST', '/api/lists', self::LIST)['json']['url']);
    }

    /** Sets the expiry of the only stored list to the past and returns its file. */
    private function expire(): string
    {
        [$file] = glob(self::$dir . '/data/*.php');
        file_put_contents($file, preg_replace('/"expires":\d+/', '"expires":1', file_get_contents($file)));
        return $file;
    }

    private function path(array $created): string
    {
        return parse_url($created['json']['url'], PHP_URL_PATH);
    }

    /** @return array{status: int, body: string, json: mixed} */
    private function call(string $method, string $path, mixed $body = null, ?string $auth = self::AUTH, string $type = 'application/json'): array
    {
        $headers = ["Content-Type: $type"];
        if ($auth !== null) {
            $headers[] = 'Authorization: Basic ' . base64_encode($auth);
        }
        $stream = fopen(self::$base . $path, 'r', false, stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => is_string($body) ? $body : json_encode($body),
            'ignore_errors' => true,
        ]]));
        $text = stream_get_contents($stream);
        $status = (int) explode(' ', stream_get_meta_data($stream)['wrapper_data'][0])[1];
        fclose($stream);
        return ['status' => $status, 'body' => $text, 'json' => json_decode($text, true)];
    }
}
