<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    #[DataProvider('addresses')]
    public function testBuildsThePublicAddress(string $configured, array $server, int $depth, string $expected): void
    {
        self::assertSame($expected, baseUrl($configured, $server, $depth));
    }

    public static function addresses(): array
    {
        $server = ['HTTP_HOST' => 'example.org', 'SCRIPT_NAME' => '/shop/api/lists.php'];
        return [
            'in a folder' => ['', $server, 1, 'http://example.org/shop'],
            'in the web root' => ['', ['HTTP_HOST' => 'example.org', 'SCRIPT_NAME' => '/lists/index.php'], 1, 'http://example.org'],
            'https' => ['', $server + ['HTTPS' => 'on'], 1, 'https://example.org/shop'],
            'https switched off' => ['', $server + ['HTTPS' => 'off'], 1, 'http://example.org/shop'],
            'https at the proxy' => ['', $server + ['HTTP_X_FORWARDED_PROTO' => 'https'], 1, 'https://example.org/shop'],
            'space in the folder' => ['', ['SCRIPT_NAME' => '/my shop/api/lists.php'] + $server, 1, 'http://example.org/my%20shop'],
            'with port' => ['', ['HTTP_HOST' => 'localhost:8080'] + $server, 1, 'http://localhost:8080/shop'],
            'configured' => ['https://example.com/import/', $server, 1, 'https://example.com/import'],
        ];
    }

    #[DataProvider('ids')]
    public function testRecognisesListIds(mixed $id, bool $expected): void
    {
        self::assertSame($expected, isListId($id));
    }

    public static function ids(): array
    {
        return [
            'valid' => [str_repeat('a1', 16), true],
            'too short' => ['a1', false],
            'upper case' => [str_repeat('A1', 16), false],
            'line break at the end' => [str_repeat('a1', 16) . "\n", false],
            'path' => ['../config', false],
            'array' => [['a'], false],
            'missing' => [null, false],
        ];
    }

    public function testDescribesAList(): void
    {
        $id = str_repeat('a1', 16);

        self::assertSame([
            'id' => $id,
            'title' => 'Groceries',
            'language' => 'de',
            'url' => "https://example.org/lists/?id=$id",
            'bringUrl' => bringUrl("https://example.org/lists/?id=$id"),
            'createdAt' => '1970-01-01T00:00:00Z',
            'expiresAt' => '1970-01-02T00:00:00Z',
        ], describeList(['id' => $id, 'title' => 'Groceries', 'language' => 'de', 'items' => [], 'created' => 0, 'expires' => 86400], 'https://example.org'));
    }

    public function testBuildsTheBringLink(): void
    {
        self::assertSame(
            'https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Flists%2F%3Fid%3Dabc&source=web&baseQuantity=1&requestedQuantity=1',
            bringUrl('https://example.org/lists/?id=abc'),
        );
    }
}
