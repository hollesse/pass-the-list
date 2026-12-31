<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Keeps copies in sync: the documented Nginx rules and the files shared with the website. */
final class DocumentationTest extends TestCase
{
    #[DataProvider('documents')]
    public function testShowsTheTestedNginxRule(string $file): void
    {
        $root = dirname(__DIR__, 2);
        $rule = trim(file_get_contents("$root/examples/nginx.conf"));

        self::assertStringContainsString($rule, html_entity_decode(file_get_contents("$root/$file")));
    }

    #[DataProvider('sharedFiles')]
    public function testSharesTheDesignWithTheWebsite(string $file): void
    {
        $root = dirname(__DIR__, 2);

        self::assertFileEquals("$root/website/$file", "$root/app/versions/dev/assets/$file");
    }

    public function testEveryLanguageHasAllTexts(): void
    {
        $page = file_get_contents(dirname(__DIR__, 2) . '/app/versions/dev/src/page.php');
        self::assertSame(1, preg_match('/const TEXTS = (\[.*?\n\]);/s', $page, $match));
        $texts = eval("return $match[1];");

        self::assertSame(LANGUAGES, array_keys($texts));
        self::assertSame(array_keys($texts['en']), array_keys($texts['de']));
        foreach ($texts['en'] as $key => $text) {
            self::assertSame(substr_count($text, '%s'), substr_count($texts['de'][$key], '%s'), $key);
        }
    }

    public function testEveryLanguageHasANameAndAFlag(): void
    {
        $root = dirname(__DIR__, 2);
        $page = file_get_contents("$root/app/versions/dev/src/page.php");
        self::assertSame(1, preg_match('/const LANGUAGE_NAMES = (\[.*?\]);/', $page, $match));

        self::assertSame(LANGUAGES, array_keys(eval("return $match[1];")));
        foreach (LANGUAGES as $language) {
            self::assertFileExists("$root/app/versions/dev/assets/flag-$language.svg");
        }
    }

    public function testTheVersionIsTheSameEverywhere(): void
    {
        $root = dirname(__DIR__, 2);
        self::assertSame(1, preg_match("/const VERSION = '([^']+)'/", file_get_contents("$root/app/versions/dev/src/app.php"), $match));

        self::assertStringContainsString("\n  version: $match[1]\n", file_get_contents("$root/openapi.yaml"));
    }

    public function testTheAdminPageShowsTheCurrentDescriptionOfTheApi(): void
    {
        $root = dirname(__DIR__, 2);
        $file = tempnam(sys_get_temp_dir(), 'openapi');
        exec(escapeshellarg(PHP_BINARY) . " $root/tools/openapi.php " . escapeshellarg($file));

        self::assertFileEquals($file, "$root/app/versions/dev/src/openapi.php", 'Run "composer openapi".');
        unlink($file);
    }

    public function testAnUpdateContainsTheFilesOutsideOfItsFolder(): void
    {
        $root = dirname(__DIR__, 2);
        $file = tempnam(sys_get_temp_dir(), 'entries');
        exec(escapeshellarg(PHP_BINARY) . " $root/tools/entries.php " . escapeshellarg($file));

        self::assertFileEquals($file, "$root/app/versions/dev/src/entries.php", 'Run "composer entries".');
        self::assertSame(
            ['start.php', 'admin/index.php', 'api/lists.php', 'api/recipes.php', 'assets/index.php', 'config.sample.php', 'index.php', 'lists/index.php', 'recipes/index.php'],
            array_keys(require $file),
        );
        unlink($file);
    }

    public static function sharedFiles(): array
    {
        return [['ds.css'], ['logo.svg'], ['bag.svg'], ['flag-en.svg'], ['flag-de.svg']];
    }

    public static function documents(): array
    {
        return [['README.md'], ['README.de.md'], ['website/index.html'], ['website/de/index.html']];
    }
}
