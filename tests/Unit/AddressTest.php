<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    #[DataProvider('prefixes')]
    public function testFindsThePathInFrontOfTheRoutes(string $uri, string $script, string $expected): void
    {
        self::assertSame($expected, prefix($uri, $script));
    }

    public static function prefixes(): array
    {
        return [
            'in the web root' => ['/api/lists', '/index.php', ''],
            'in a folder' => ['/shop/api/lists', '/shop/index.php', '/shop'],
            'without URL rewriting' => ['/shop/index.php/api/lists', '/shop/index.php', '/shop/index.php'],
            'index.php only' => ['/index.php', '/index.php', '/index.php'],
            'similar name' => ['/index.phpx', '/index.php', ''],
        ];
    }

    #[DataProvider('addresses')]
    public function testBuildsThePublicAddress(string $configured, array $server, string $prefix, string $expected): void
    {
        self::assertSame($expected, baseUrl($configured, $server, $prefix));
    }

    public static function addresses(): array
    {
        return [
            'http' => ['', ['HTTP_HOST' => 'example.org'], '/shop', 'http://example.org/shop'],
            'https' => ['', ['HTTP_HOST' => 'example.org', 'HTTPS' => 'on'], '', 'https://example.org'],
            'https switched off' => ['', ['HTTP_HOST' => 'example.org', 'HTTPS' => 'off'], '', 'http://example.org'],
            'with port' => ['', ['HTTP_HOST' => 'localhost:8080'], '', 'http://localhost:8080'],
            'configured' => ['https://example.org/shop/', ['HTTP_HOST' => 'internal'], '/app', 'https://example.org/shop'],
            'configured, without URL rewriting' => ['https://example.org/shop', ['HTTP_HOST' => 'internal'], '/app/index.php', 'https://example.org/shop/index.php'],
        ];
    }

    public function testBuildsTheBringLink(): void
    {
        self::assertSame(
            'https://api.getbring.com/rest/bringrecipes/deeplink?url=https%3A%2F%2Fexample.org%2Flists%2Fabc&source=web&baseQuantity=1&requestedQuantity=1',
            bringUrl('https://example.org/lists/abc'),
        );
    }
}
