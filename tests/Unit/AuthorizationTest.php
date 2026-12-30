<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthorizationTest extends TestCase
{
    #[DataProvider('headers')]
    public function testReadsTheToken(array $server, ?string $expected): void
    {
        self::assertSame($expected, bearerToken($server));
    }

    public static function headers(): array
    {
        return [
            'header' => [['HTTP_AUTHORIZATION' => 'Bearer ptl_123'], 'ptl_123'],
            'header after a redirect' => [['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ptl_123'], 'ptl_123'],
            'scheme in lower case' => [['HTTP_AUTHORIZATION' => 'bearer ptl_123'], 'ptl_123'],
            'nothing' => [[], null],
            'empty header' => [['HTTP_AUTHORIZATION' => ''], null],
            'no token' => [['HTTP_AUTHORIZATION' => 'Bearer '], null],
            'two tokens' => [['HTTP_AUTHORIZATION' => 'Bearer a b'], null],
            'other scheme' => [['HTTP_AUTHORIZATION' => 'Basic ptl_123'], null],
        ];
    }

    #[DataProvider('addresses')]
    public function testCountsAttemptsPerNetwork(string $address, string $expected): void
    {
        self::assertSame($expected, network($address));
    }

    public static function addresses(): array
    {
        return [
            'IPv4' => ['192.0.2.7', '192.0.2.7'],
            'IPv6' => ['2001:db8:1:2:3:4:5:6', '2001:db8:1:2::/64'],
            'same IPv6 network' => ['2001:db8:1:2::9', '2001:db8:1:2::/64'],
            'IPv4 inside IPv6' => ['::ffff:192.0.2.7', '::ffff:192.0.2.7'],
            'unknown' => ['', ''],
        ];
    }

    #[DataProvider('proxies')]
    public function testFindsTheAddressOfTheVisitor(string $header, array $server, string $expected): void
    {
        self::assertSame($expected, clientAddress($server + ['REMOTE_ADDR' => '10.0.0.1'], $header));
    }

    public static function proxies(): array
    {
        return [
            'header is not trusted by default' => ['', ['HTTP_X_FORWARDED_FOR' => '192.0.2.7'], '10.0.0.1'],
            'trusted header' => ['X-Real-IP', ['HTTP_X_REAL_IP' => '192.0.2.7'], '192.0.2.7'],
            'forged first entry' => ['X-Forwarded-For', ['HTTP_X_FORWARDED_FOR' => '1.1.1.1, 192.0.2.7'], '192.0.2.7'],
            'missing header' => ['X-Real-IP', [], '10.0.0.1'],
            'no address' => ['X-Real-IP', ['HTTP_X_REAL_IP' => 'x'], '10.0.0.1'],
        ];
    }

    #[DataProvider('hosts')]
    public function testKnowsTheOwnComputer(string $host, bool $expected): void
    {
        self::assertSame($expected, isLocal($host));
    }

    public static function hosts(): array
    {
        return [
            ['localhost', true], ['localhost:8080', true], ['127.0.0.1:80', true], ['[::1]:8080', true],
            ['', false], ['example.org', false], ['localhost.example.org', false], ["localhost\n", false],
        ];
    }
}
