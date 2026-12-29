<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    #[DataProvider('languages')]
    public function testPicksTheLanguageOfTheBrowser(string $accept, string $expected): void
    {
        self::assertSame($expected, preferredLanguage($accept));
    }

    public static function languages(): array
    {
        return [
            'nothing' => ['', 'en'],
            'German' => ['de', 'de'],
            'Swiss German' => ['de-CH,de;q=0.9,en;q=0.8', 'de'],
            'English first' => ['en-GB,en;q=0.9,de;q=0.8', 'en'],
            'order does not matter' => ['en;q=0.5, de;q=0.9', 'de'],
            'unknown language, then German' => ['fr-FR,fr;q=0.9,de;q=0.4,en;q=0.2', 'de'],
            'unknown language' => ['fr', 'en'],
            'German ruled out' => ['de;q=0', 'en'],
        ];
    }

    #[DataProvider('times')]
    public function testShowsTheRemainingTime(int $seconds, string $language, string $expected): void
    {
        self::assertSame($expected, remainingTime($seconds, $language));
    }

    public static function times(): array
    {
        return [
            'days' => [3 * 86400, 'en', '3 days'],
            'below two days' => [172799, 'de', '47 Stunden'],
            'one hour' => [3600, 'en', '1 hour'],
            'minutes' => [3599, 'de', '59 Minuten'],
            'last seconds' => [5, 'en', '1 minute'],
        ];
    }

    #[DataProvider('dates')]
    public function testShowsTheExpiryDate(string $language, string $timezone, string $expected): void
    {
        self::assertSame($expected, expiryDate(1798668240, $language, $timezone));
    }

    public static function dates(): array
    {
        return [
            'English' => ['en', 'UTC', '30 Dec 2026, 22:04 (UTC)'],
            'German, with time zone' => ['de', 'Europe/Berlin', '30.12.2026, 23:04 Uhr (CET)'],
        ];
    }

    public function testFallsBackToTheTimeZoneOfTheServer(): void
    {
        $expected = expiryDate(1798668240, 'en', date_default_timezone_get());

        self::assertSame($expected, expiryDate(1798668240, 'en', ''));
        self::assertSame($expected, expiryDate(1798668240, 'en', 'No/Where'));
    }

    public function testTheFormTokenDependsOnUserAndPassword(): void
    {
        $token = formToken('shop', 'a-long-password');

        self::assertSame($token, formToken('shop', 'a-long-password'));
        self::assertNotSame($token, formToken('other', 'a-long-password'));
        self::assertNotSame($token, formToken('shop', 'another-password'));
        self::assertStringNotContainsString('a-long-password', $token);
    }
}
