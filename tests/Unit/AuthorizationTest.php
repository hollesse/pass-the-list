<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AuthorizationTest extends TestCase
{
    #[DataProvider('accepted')]
    public function testAcceptsTheConfiguredUser(array $server): void
    {
        self::assertTrue(isAuthorized('shop', 'pass:wörd', $server));
    }

    public static function accepted(): array
    {
        $basic = 'Basic ' . base64_encode('shop:pass:wörd');
        return [
            'header' => [['HTTP_AUTHORIZATION' => $basic]],
            'header after a redirect' => [['REDIRECT_HTTP_AUTHORIZATION' => $basic]],
            'scheme in lower case' => [['HTTP_AUTHORIZATION' => 'basic ' . base64_encode('shop:pass:wörd')]],
            'variables set by PHP' => [['PHP_AUTH_USER' => 'shop', 'PHP_AUTH_PW' => 'pass:wörd']],
        ];
    }

    #[DataProvider('rejected')]
    public function testRejectsEverythingElse(array $server): void
    {
        self::assertFalse(isAuthorized('shop', 'pass:wörd', $server));
    }

    public static function rejected(): array
    {
        return [
            'nothing' => [[]],
            'empty header' => [['HTTP_AUTHORIZATION' => '']],
            'wrong password' => [['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('shop:pass')]],
            'wrong user' => [['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('other:pass:wörd')]],
            'other case' => [['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('SHOP:pass:wörd')]],
            'not base64' => [['HTTP_AUTHORIZATION' => 'Basic ***']],
            'other scheme' => [['HTTP_AUTHORIZATION' => 'Bearer ' . base64_encode('shop:pass:wörd')]],
        ];
    }
}
