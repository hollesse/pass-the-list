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

    public function testALongLanguageHeaderTakesNoTime(): void
    {
        $start = hrtime(true);
        preferredLanguage('de' . str_repeat(' ', 200000) . 'x');
        self::assertLessThan(50e6, hrtime(true) - $start);
    }

    public function testEveryLanguageHasDurations(): void
    {
        self::assertSame(LANGUAGES, array_keys(DURATIONS));
        self::assertSame(['1 Tag', '3 Tage', '1 day', '3 days'], [dayCount(1, 'de'), dayCount(3, 'de'), dayCount(1, 'en'), dayCount(3, 'en')]);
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
            'rounded days' => [7 * 86400 - 60, 'de', '7 Tage'],
            'below two days' => [172799, 'de', '48 Stunden'],
            'rounded hours' => [86400 - 60, 'en', '24 hours'],
            'one hour' => [3600, 'en', '1 hour'],
            'minutes' => [3599, 'de', '59 Minuten'],
            'last seconds' => [5, 'en', '1 minute'],
        ];
    }

    public function testTheFormTokenBelongsToTheSession(): void
    {
        self::assertSame(formToken('one'), formToken('one'));
        self::assertNotSame(formToken('one'), formToken('two'));
        self::assertStringNotContainsString('session-id', formToken('session-id'));
    }

    #[DataProvider('texts')]
    public function testCleansTextFromForms(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, shortText($value, 5));
    }

    public static function texts(): array
    {
        return [
            'spaces and lines' => [" a\n\tb ", 'a b'],
            'umlauts count once' => ['äöüäö', 'äöüäö'],
            'too long' => ['abcdef', null],
            'empty' => ['  ', null],
            'invalid UTF-8' => ["\xff", null],
            'array' => [['a'], null],
        ];
    }
}
