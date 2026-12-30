<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** Compares tests/files.txt with the repository, the release and what the application shows to whom. */
final class FilesTest extends ServerTestCase
{
    private const ACCESS = ['public', 'login', 'token', 'none'];

    public function testEveryFileSaysWhetherItIsReleased(): void
    {
        exec('git -C ' . escapeshellarg(self::root()) . ' ls-files --cached --others --exclude-standard', $files, $status);
        self::assertSame(0, $status, 'This test needs Git.');
        $files = array_filter($files, fn ($file) => is_file(self::root() . "/$file"));

        self::assertNothing(array_diff($files, array_keys(self::entries())), 'Not mentioned in tests/files.txt');
        self::assertNothing(array_diff(array_keys(self::entries()), $files), 'Mentioned in tests/files.txt, but do not exist');
    }

    public function testTheReleaseConsistsOfTheseFiles(): void
    {
        $folder = self::$dir . '/release';
        exec(escapeshellarg(self::root() . '/tools/package.sh') . ' ' . escapeshellarg($folder), $output, $status);
        self::assertSame(0, $status);
        $version = trim(file("$folder/current.php")[1]);
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = 'app/' . str_replace("versions/$version/", 'versions/dev/', substr($file->getPathname(), strlen($folder) + 1));
        }

        self::assertNothing(array_diff($files, array_keys(self::released())), 'In the release, but tests/files.txt does not say so');
        self::assertNothing(array_diff(array_keys(self::released()), $files), 'Missing in the release');
    }

    public function testEveryReleasedFileSaysWhoCanOpenIt(): void
    {
        $unknown = array_filter(self::released(), fn ($access) => !in_array($access, self::ACCESS, true));

        self::assertNothing(array_keys($unknown), 'Need one of the words ' . implode(', ', self::ACCESS) . ' in tests/files.txt');
    }

    #[DataProvider('requests')]
    public function testOnlyTheRightPeopleCanOpenIt(string $file, string $access): void
    {
        $token = $this->storeToken(null);
        $path = substr($file, 3);
        self::assertFileExists(self::$dir . $path);
        if (str_contains($file, '/assets/')) {
            $path = ($access === 'login' ? '/admin/' : '/assets/') . '?file=' . ($file === 'app/assets/index.php' ? 'ds.css' : basename($file));
        }
        if ($file === 'app/lists/index.php') {
            $list = $this->call('POST', '/api/lists.php', ['title' => 'x', 'items' => [['name' => 'x']]], "Bearer $token");
            $path .= "?id={$list['json']['id']}";
        }
        if ($file === 'app/recipes/index.php') {
            $recipe = $this->call('POST', '/api/recipes.php', ['title' => 'x', 'items' => [['name' => 'x']]], "Bearer $token");
            $path .= "?id={$recipe['json']['id']}";
        }
        $cookie = $this->signUp();

        $anybody = $this->call('GET', $path);
        $signedIn = $this->call('GET', $path, headers: ["Cookie: $cookie"]);
        $app = $this->call('GET', $path, null, "Bearer $token");

        match ($access) {
            'public' => self::assertTrue($anybody['status'] < 400 && !str_contains($anybody['body'], 'name="password"')),
            'none' => self::assertSame(['', '', ''], [$anybody['body'], $signedIn['body'], $app['body']]),
            'token' => self::assertSame([401, 401, 200], [$anybody['status'], $signedIn['status'], $app['status']]),
            'login' => self::assertSame([true, false, true, 200], [
                ...array_map(fn ($answer) => str_contains($answer['body'], 'name="password"'), [$anybody, $signedIn, $app]),
                $signedIn['status'],
            ]),
        };
    }

    /**
     * The server of PHP does not follow .htaccess files, which protect everything that is not PHP, and "data" is empty here.
     * tests/servers.sh requests these files.
     */
    public static function requests(): array
    {
        $requests = [];
        foreach (self::released() as $file => $access) {
            if (in_array($access, self::ACCESS, true) && !in_array(basename($file), ['.htaccess', 'reserve.pub'], true) && !str_starts_with($file, 'app/data/')) {
                $requests[$file] = [$file, $access];
            }
        }
        return $requests;
    }

    /** @return array<string, string> file and first word of its line */
    private static function entries(): array
    {
        $entries = [];
        foreach (file(self::root() . '/tests/files.txt', FILE_IGNORE_NEW_LINES) as $line) {
            if ($line !== '' && $line[0] !== '#') {
                [$access, $file] = preg_split('/ +/', $line, 2) + [1 => ''];
                self::assertArrayNotHasKey($file, $entries, "$file is mentioned twice in tests/files.txt");
                $entries[$file] = $access;
            }
        }
        return $entries;
    }

    private static function released(): array
    {
        return array_filter(self::entries(), fn ($access) => $access !== 'repo');
    }

    private static function assertNothing(array $files, string $message): void
    {
        self::assertSame([], array_values($files), "$message:\n  " . implode("\n  ", $files) . "\n");
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** Creates an account and returns the cookie of the session. */
    private function signUp(): string
    {
        $this->call('GET', '/admin/');
        preg_match('/Setup code: (\S+)/', file_get_contents(self::$dir . '/data/setup-code.php'), $code);
        $fields = http_build_query(['code' => $code[1], 'user' => 'admin', 'password' => 'a-long-password']);
        $answer = $this->call('POST', '/admin/', $fields, type: 'application/x-www-form-urlencoded');
        self::assertSame(1, preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $answer['headers']), $cookie));
        return $cookie[1];
    }
}
