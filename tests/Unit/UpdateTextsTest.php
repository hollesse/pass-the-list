<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Reads the signed texts of an update and compares versions. tests/Integration/UpdateTest.php installs updates. */
final class UpdateTextsTest extends TestCase
{
    public function testComparesVersions(): void
    {
        $sorted = ['0.1.0-alpha', '0.1.0-alpha.1', '0.1.0-alpha.2', '0.1.0-alpha.10', '0.1.0-alpha.beta', '0.1.0-beta', '0.1.0-rc.1', '0.1.0', '0.1.1-alpha.1', '0.2.0', '0.10.0', '1.0.0'];
        foreach ($sorted as $i => $a) {
            foreach ($sorted as $j => $b) {
                self::assertSame($i <=> $j, compareVersions($a, $b), "$a and $b");
            }
        }
    }

    public function testReadsTheDescriptionOfAnUpdate(): void
    {
        $update = readUpdate(self::update('file ' . str_repeat('a', 96) . " src/app.php\nentry " . str_repeat('b', 96) . " start.php\n"));

        self::assertSame(['1.2.0', '8.1'], [$update['version'], $update['php']]);
        self::assertSame(['src/app.php' => str_repeat('a', 96)], $update['files']);
        self::assertSame(['start.php' => str_repeat('b', 96)], $update['entries']);
    }

    #[DataProvider('wrongPaths')]
    public function testRefusesPathsOutsideOfTheFolder(string $path): void
    {
        self::assertNull(readUpdate(self::update('file ' . str_repeat('a', 96) . " $path\n")));
        self::assertNull(readUpdate(self::update('entry ' . str_repeat('a', 96) . " $path\n")));
    }

    public static function wrongPaths(): array
    {
        return array_map(fn ($path) => [$path], ['', '../x.php', 'src/../../x.php', '/x.php', 'src//x.php', './x.php', 'src/', '..', 'a b', 'a\\b', "x.php\0", "x.php\r", 'C:x', 'php://x']);
    }

    #[DataProvider('wrongTexts')]
    public function testRefusesOtherTexts(string $text): void
    {
        self::assertNull(readUpdate($text));
        self::assertNull(readKeyList($text));
    }

    public static function wrongTexts(): array
    {
        $right = self::update('file ' . str_repeat('a', 96) . " src/app.php\n");
        return [[''], [self::update('')], [trim($right)], ["$right\n"], [" $right"], [str_replace('update 1', 'update 2', $right)], [str_replace('1.2.0', '../1', $right)], [$right . "version 9.0.0\n"]];
    }

    public function testRefusesAListThatRevokesItsOwnKey(): void
    {
        $key = trim(file_get_contents(dirname(__DIR__, 2) . '/keys/reserve.pub'));
        $list = "pass-the-list keys 1\nnumber 7\ndate 2027-01-31\nkey $key\ngenuine 1.0.0 " . str_repeat('c', 96) . "\n";

        self::assertSame(['number' => 7, 'key' => $key, 'genuine' => ['1.0.0 ' . str_repeat('c', 96)]], readKeyList($list));
        self::assertNotNull(readKeyList($list . 'revoked ' . str_repeat('d', 96) . "\n"));
        self::assertNull(readKeyList($list . 'revoked ' . hash('sha384', base64_decode($key)) . "\n"));
    }

    public function testTheApplicationContainsThePublishedKeys(): void
    {
        $root = dirname(__DIR__, 2);
        $reserve = "$root/app/versions/dev/src/reserve.pub";
        self::assertFileEquals("$root/keys/reserve.pub", $reserve);

        $list = file_get_contents("$root/keys/keys.txt");
        self::assertNotNull(readKeyList($list));
        self::assertTrue(isSigned(trim(file_get_contents($reserve)), file_get_contents("$root/keys/keys.sig"), $list));
        self::assertFalse(isSigned(trim(file_get_contents($reserve)), file_get_contents("$root/keys/keys.sig"), "$list "));
        self::assertFalse(isSigned(trim(file_get_contents($reserve)), '', $list));
    }

    private static function update(string $files): string
    {
        return "pass-the-list update 1\nversion 1.2.0\ncommit " . str_repeat('0', 40) . "\nphp 8.1\n$files";
    }
}
