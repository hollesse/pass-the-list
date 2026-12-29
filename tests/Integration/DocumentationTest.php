<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The documentation shows the same Nginx rule that tests/servers.sh runs. */
final class DocumentationTest extends TestCase
{
    #[DataProvider('documents')]
    public function testShowsTheTestedNginxRule(string $file): void
    {
        $root = dirname(__DIR__, 2);
        $rule = trim(file_get_contents("$root/examples/nginx.conf"));

        self::assertStringContainsString($rule, html_entity_decode(file_get_contents("$root/$file")));
    }

    public static function documents(): array
    {
        return [['README.md'], ['README.de.md'], ['website/index.html'], ['website/de/index.html']];
    }
}
