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

        self::assertFileEquals("$root/website/$file", "$root/app/assets/$file");
    }

    public static function sharedFiles(): array
    {
        return [['ds.css'], ['logo.svg'], ['bag.svg']];
    }

    public static function documents(): array
    {
        return [['README.md'], ['README.de.md'], ['website/index.html'], ['website/de/index.html']];
    }
}
