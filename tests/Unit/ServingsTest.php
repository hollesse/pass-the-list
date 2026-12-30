<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Amounts for other numbers of servings, shopping lists from recipes, and pictures. */
final class ServingsTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testScalesAmounts(string $amount, float $factor, string $language, string $expected): void
    {
        self::assertSame($expected, scaleAmount($amount, $factor, $language));
    }

    public static function amounts(): array
    {
        return [
            'grams' => ['500 g', 1.5, 'en', '750 g'],
            'the same number changes nothing' => ['500g', 1.0, 'en', '500g'],
            'fraction as a sign' => ['1½ cups', 2, 'en', '3 cups'],
            'written fraction' => ['1 1/2 cups', 2, 'en', '3 cups'],
            'only a fraction' => ['1/2 TL', 3, 'de', '1½ TL'],
            'plural' => ['1 can (400 g)', 2, 'en', '2 cans (400 g)'],
            'singular' => ['3 Dosen', 1 / 3, 'de', '1 Dose'],
            'range' => ['2 to 3', 2, 'en', '4 to 6'],
            'range with a dash' => ['2–3 Zehen', 0.5, 'de', '1–1½ Zehen'],
            'counted' => ['1', 0.5, 'en', '½'],
            'thirds' => ['1', 1 / 3, 'en', '⅓'],
            'metric units have decimals' => ['1,5 l', 0.5, 'de', '0,75 l'],
            'large amounts are rounded' => ['250 ml', 1 / 3, 'en', '83 ml'],
            'never nothing' => ['1 g', 0.001, 'en', '0.01 g'],
            'German thousand' => ['1.000 g', 0.5, 'de', '500 g'],
            'English thousand' => ['1,000 g', 0.5, 'en', '500 g'],
            'no number' => ['a little', 2, 'en', 'a little'],
            'nothing' => ['', 2, 'en', ''],
            'division by zero' => ['1/0 cup', 2, 'en', '2 cups'],
        ];
    }

    public function testAddsUpTheItemsOfRecipes(): void
    {
        $item = fn ($amount, $name, $note = '') => ['name' => $name, 'amount' => $amount, 'note' => $note];
        $list = shoppingItems([
            $item('500 g', 'Karotten'), $item('250 g', 'karotten', 'frisch'),
            $item('1 Dose', 'Tomaten'), $item('1 Dose', 'Tomaten'),
            $item('1,5 l', 'Milch'), $item('½ l', 'Milch'), $item('etwas', 'Milch'),
            $item('2-3', 'Eier'), $item('', 'Salz'), $item('', 'Salz'),
        ], 'de');

        self::assertSame([
            $item('750 g', 'Karotten', 'frisch'), $item('2 Dosen', 'Tomaten'), $item('2 l', 'Milch', '+ etwas'), $item('2-3', 'Eier'), $item('', 'Salz'),
        ], array_map(fn ($found) => $item($found['amount'], $found['name'], $found['note']), $list));
    }

    public function testRemovesPrivateDataFromPictures(): void
    {
        $clean = cleanJpeg(self::jpeg());

        self::assertSame([8, 8], array_slice(getimagesizefromstring($clean), 0, 2));
        self::assertStringNotContainsString('Home', $clean);
        self::assertStringNotContainsString('comment', $clean);
        self::assertStringNotContainsString('<script>', $clean);
        self::assertStringContainsString("\x12\xFF\x00\x34", $clean);
        self::assertSame($clean, cleanJpeg($clean));
    }

    #[DataProvider('otherFiles')]
    public function testRejectsOtherFiles(string $bytes): void
    {
        self::assertNull(cleanJpeg($bytes));
    }

    public static function otherFiles(): array
    {
        return [
            'nothing' => [''],
            'text' => ['<script>alert(1)</script>'],
            'only the start' => ["\xFF\xD8\xFF"],
            'cut off' => [substr(self::jpeg(), 0, 45)],
            'no end' => [strstr(self::jpeg(), "\xFF\xD9", true)],
            'too wide' => [self::jpeg(5000)],
            'too large' => [self::jpeg() . str_repeat(' ', MAX_IMAGE)],
            'PNG' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')],
        ];
    }

    /** The structure of a JPEG file, with things around the picture that nobody should see. */
    public static function jpeg(int $width = 8): string
    {
        $part = fn (int $marker, string $content) => "\xFF" . chr($marker) . pack('n', strlen($content) + 2) . $content;
        return "\xFF\xD8" . $part(0xE1, "Exif\0\0Home") . $part(0xFE, 'comment')
            . $part(0xC0, "\x08" . pack('nn', 8, $width) . "\x01\x01\x11\x00") . $part(0xDA, "\x01\x01\x00\x00\x3F\x00")
            . "\x12\xFF\x00\x34\xFF\xD9<script>";
    }
}
