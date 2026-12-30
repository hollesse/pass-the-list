<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Runs a copy of the application with the built-in PHP server and talks to it over HTTP. */
abstract class ServerTestCase extends TestCase
{
    protected string $token = '';

    protected static string $dir;
    protected static string $base;
    /** @var resource */
    private static $server;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/pass-the-list-' . bin2hex(random_bytes(4));
        $app = dirname(__DIR__, 2) . '/app';
        mkdir(self::$dir, 0700);
        mkdir(self::$dir . '/data', 0700);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($files as $file) {
            $target = self::$dir . '/' . $files->getSubPathname();
            if (!str_starts_with($files->getSubPathname(), 'data')) {
                $file->isDir() ? mkdir($target, 0700) : copy($file->getPathname(), $target);
            }
        }
        [self::$server, self::$base] = self::startServer(self::$dir);
    }

    /** @return array{0: resource, 1: string} process and address */
    protected static function startServer(string $folder): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $server = proc_open(
            [PHP_BINARY, '-d', 'opcache.enable=0', '-S', $address, '-t', $folder],
            [1 => ['file', self::$dir . '/server.log', 'a'], 2 => ['file', self::$dir . '/server.log', 'a']],
            $pipes,
        );
        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address")) {
                fclose($connection);
                return [$server, "http://$address"];
            }
            usleep(50000);
        }
        self::fail('The PHP server did not start: ' . file_get_contents(self::$dir . '/server.log'));
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::$dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir(self::$dir);
    }

    protected function setUp(): void
    {
        clearstatcache();
        @unlink(self::$dir . '/config.php');
        array_map('unlink', glob(self::$dir . '/data/*'));
    }

    protected function storeToken(?int $expires): string
    {
        $token = 'ptl_' . bin2hex(random_bytes(24));
        file_put_contents(
            self::$dir . '/data/token-' . hash('sha256', $token) . '.php',
            "<?php exit; ?>\n" . json_encode(['name' => 'Test', 'created' => 1, 'expires' => $expires]),
        );
        return $token;
    }

    /**
     * Sends a request, without following redirects.
     *
     * @param ?string $authorization value of the header, by default the token of the test
     * @return array{status: int, headers: list<string>, body: string, json: mixed}
     */
    protected function call(string $method, string $path, mixed $body = null, ?string $authorization = '', string $type = 'application/json', string $language = 'en', array $headers = []): array
    {
        array_push($headers, "Content-Type: $type", "Accept-Language: $language");
        if ($authorization !== null && ($authorization !== '' || $this->token !== '')) {
            $headers[] = 'Authorization: ' . ($authorization ?: "Bearer $this->token");
        }
        $stream = fopen(self::$base . $path, 'r', false, stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => is_string($body) || $body === null ? (string) $body : json_encode($body),
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]));
        $text = stream_get_contents($stream);
        $answer = stream_get_meta_data($stream)['wrapper_data'];
        fclose($stream);
        return ['status' => (int) explode(' ', $answer[0])[1], 'headers' => $answer, 'body' => $text, 'json' => json_decode($text, true)];
    }
}
