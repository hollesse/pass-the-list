<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** The active version is the folder that current.txt names. */
final class VersionTest extends ServerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(self::$dir . '/current.txt', "dev\n");
        $other = self::$dir . '/versions/1.2.3-beta.1';
        if (!is_dir($other)) {
            mkdir($other);
            foreach (['admin', 'api', 'list'] as $page) {
                file_put_contents("$other/$page.php", "<?php echo '$page of the other version';");
            }
        }
    }

    #[DataProvider('entryPoints')]
    public function testLoadsTheVersionInCurrentTxt(string $path, string $page): void
    {
        self::assertStringNotContainsString('other version', $this->call('GET', $path)['body']);

        file_put_contents(self::$dir . '/current.txt', '1.2.3-beta.1');

        self::assertSame("$page of the other version", $this->call('GET', $path)['body']);
    }

    #[DataProvider('wrongVersions')]
    public function testExplainsAWrongVersion(?string $version): void
    {
        unlink(self::$dir . '/current.txt');
        $version === null || file_put_contents(self::$dir . '/current.txt', $version);

        $answer = $this->call('GET', '/admin/');

        self::assertSame(500, $answer['status']);
        self::assertStringStartsWith('The file current.txt', $answer['body']);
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

    public function testStylesScriptsAndPicturesExist(): void
    {
        $body = $this->call('GET', '/admin/')['body'];

        self::assertGreaterThan(2, preg_match_all('#(?:src|href)="\.\.(/[^"]+\.(?:css|js|svg))"#', $body, $matches));
        foreach ($matches[1] as $path) {
            self::assertStringStartsWith('/versions/dev/assets/', $path);
            self::assertSame(200, $this->call('GET', $path)['status'], $path);
        }
    }

    public static function entryPoints(): array
    {
        return [['/admin/', 'admin'], ['/api/lists.php', 'api'], ['/lists/', 'list']];
    }

    public static function wrongVersions(): array
    {
        return ['no file' => [null], 'empty' => [''], 'unknown' => ['9.9.9'], 'folder above' => ['..'], 'other folder' => ['../data'], 'path' => ['dev/src']];
    }

    public static function innerFiles(): array
    {
        return [['admin.php'], ['api.php'], ['list.php'], ['src/app.php']];
    }
}
