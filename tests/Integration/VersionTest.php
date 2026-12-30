<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** The active version is the folder that current.php names. */
final class VersionTest extends ServerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->activate('dev');
        $other = self::$dir . '/versions/1.2.3-beta.1';
        if (!is_dir($other)) {
            mkdir($other);
            foreach (['admin', 'api', 'list', 'recipes', 'recipe', 'asset'] as $page) {
                file_put_contents("$other/$page.php", "<?php echo '$page of the other version';");
            }
        }
    }

    #[DataProvider('entryPoints')]
    public function testLoadsTheVersionInCurrentPhp(string $path, string $page): void
    {
        self::assertStringNotContainsString('other version', $this->call('GET', $path)['body']);

        $this->activate('1.2.3-beta.1');

        self::assertSame("$page of the other version", $this->call('GET', $path)['body']);
    }

    #[DataProvider('wrongVersions')]
    public function testExplainsAWrongVersion(?string $version): void
    {
        $version === null ? unlink(self::$dir . '/current.php') : $this->activate($version);

        $answer = $this->call('GET', '/admin/');

        self::assertSame(500, $answer['status']);
        self::assertStringStartsWith('The second line of current.php', $answer['body']);
    }

    #[DataProvider('innerFiles')]
    public function testPagesOfAVersionCannotBeOpenedDirectly(string $file): void
    {
        $answer = $this->call('GET', "/versions/dev/$file");

        self::assertSame(404, $answer['status']);
        self::assertSame('', $answer['body']);
    }

    public function testTheStartFileShowsNothing(): void
    {
        self::assertSame('', $this->call('GET', '/start.php')['body']);
    }

    public function testDeliversStylesScriptsAndPictures(): void
    {
        $body = $this->call('GET', '/admin/')['body'];

        self::assertGreaterThan(2, preg_match_all('#(?:src|href)="\.\.(/assets/[^"]+)"#', $body, $matches));
        foreach ($matches[1] as $path) {
            $answer = $this->call('GET', html_entity_decode($path));
            preg_match('/file=([a-z-]+\.([a-z]+))/', $path, $file);
            self::assertStringEqualsFile(self::$dir . "/versions/dev/assets/$file[1]", $answer['body']);
            $type = ['css' => 'text/css', 'svg' => 'image/svg+xml', 'js' => 'text/javascript'][$file[2]];
            self::assertStringContainsStringIgnoringCase("Content-Type: $type", implode("\n", $answer['headers']));
            self::assertStringContainsString('immutable', implode("\n", $answer['headers']));
        }
    }

    #[DataProvider('otherFiles')]
    public function testDeliversNoOtherFiles(string $query): void
    {
        $answer = $this->call('GET', "/assets/$query");

        self::assertSame([404, ''], [$answer['status'], $answer['body']]);
    }

    public function testVisitorsDoNotSeeTheVersion(): void
    {
        $token = $this->storeToken(null);
        $list = $this->call('POST', '/api/lists.php', ['title' => 'x', 'items' => [['name' => 'x']]], "Bearer $token");
        preg_match("/const VERSION = '(.+)'/", file_get_contents(self::$dir . '/versions/dev/src/app.php'), $match);

        foreach (['/', '/admin/', '/api/lists.php', '/api/recipes.php', '/recipes/', '/lists/', "/lists/?id={$list['json']['id']}", '/assets/?file=ds.css', '/current.php', '/start.php'] as $path) {
            $answer = $this->call('GET', $path);
            $text = implode("\n", $answer['headers']) . $answer['body'];
            self::assertStringNotContainsString($match[1], $text, $path);
            self::assertStringNotContainsString('versions/', $text, $path);
        }
    }

    private function activate(string $version): void
    {
        file_put_contents(self::$dir . '/current.php', "<?php exit; ?>\n$version\n");
    }

    public static function otherFiles(): array
    {
        return [[''], ['?file=nothing.css'], ['?file=admin.js'], ['?file=api.js'], ['?file=../src/app.php'], ['?file=../assets/ds.css'], ['?file[]=ds.css'], ['?file=ds.css%0A'], ['?file=ds.css%00']];
    }

    public static function entryPoints(): array
    {
        return [['/admin/', 'admin'], ['/api/lists.php', 'api'], ['/api/recipes.php', 'recipes'], ['/recipes/', 'recipe'], ['/lists/', 'list'], ['/assets/?file=ds.css', 'asset']];
    }

    public static function wrongVersions(): array
    {
        return ['no file' => [null], 'empty' => [''], 'unknown' => ['9.9.9'], 'folder above' => ['..'], 'other folder' => ['../data'], 'path' => ['dev/src']];
    }

    public static function innerFiles(): array
    {
        return [['admin.php'], ['api.php'], ['list.php'], ['recipe.php'], ['recipes.php'], ['asset.php'], ['src/app.php']];
    }
}
