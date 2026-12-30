<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** The API and the public pages. */
final class ApiTest extends ServerTestCase
{
    private const LIST = ['title' => 'Groceries', 'items' => [['name' => 'Milk']]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->storeToken(time() + 60);
    }

    #[DataProvider('wrongTokens')]
    public function testNeedsAToken(?string $authorization): void
    {
        self::assertSame(401, $this->call('GET', '/api/lists.php', null, $authorization)['status']);
        self::assertSame(401, $this->call('POST', '/api/lists.php', self::LIST, $authorization)['status']);
        self::assertSame(401, $this->call('DELETE', '/api/lists.php?id=' . str_repeat('a', 32), null, $authorization)['status']);
    }

    public static function wrongTokens(): array
    {
        return [
            'none' => [null],
            'unknown' => ['Bearer ptl_' . str_repeat('a', 48)],
            'path' => ['Bearer ../account'],
            'Basic Auth' => ['Basic ' . base64_encode('admin:a-long-password')],
        ];
    }

    public function testRejectsExpiredTokens(): void
    {
        self::assertSame(401, $this->call('GET', '/api/lists.php', null, 'Bearer ' . $this->storeToken(time() - 1))['status']);
    }

    public function testAcceptsTokensWithoutExpiryAndRemembersTheirUse(): void
    {
        $token = $this->storeToken(null);
        $file = self::$dir . '/data/token-' . hash('sha256', $token) . '.php';
        touch($file, 1000);

        self::assertSame(200, $this->call('GET', '/api/lists.php', null, "Bearer $token")['status']);
        clearstatcache();
        self::assertGreaterThan(1000, filemtime($file));
    }

    public function testNeedsHttpsUnlessLocal(): void
    {
        self::assertSame(403, $this->call('GET', '/api/lists.php', headers: ['Host: example.org'])['status']);
        self::assertSame(200, $this->call('GET', '/api/lists.php', headers: ['Host: example.org', 'X-Forwarded-Proto: https'])['status']);
    }

    /** Nothing in the data folder may be readable over the web. */
    public function testOtherDataFilesAreNotLists(): void
    {
        file_put_contents(self::$dir . '/data/account.php', "<?php exit; ?>\n{\"user\":\"x\"}");

        self::assertSame(['lists' => []], $this->call('GET', '/api/lists.php')['json']);
        self::assertSame('', $this->call('GET', '/data/account.php')['body']);
    }

    #[DataProvider('badRequests')]
    public function testRejectsBadRequests(int $status, string $method, string $path, string $body, string $type = 'application/json'): void
    {
        self::assertSame($status, $this->call($method, $path, $body, type: $type)['status']);
    }

    public static function badRequests(): array
    {
        return [
            'broken JSON' => [400, 'POST', '/api/lists.php', '{'],
            'wrong content type' => [415, 'POST', '/api/lists.php', '{}', 'text/plain'],
            'too large' => [413, 'POST', '/api/lists.php', str_repeat(' ', 262145)],
            'PUT on the API' => [405, 'PUT', '/api/lists.php', ''],
            'unknown list' => [404, 'GET', '/lists/?id=' . str_repeat('a', 32), ''],
            'no list' => [404, 'GET', '/lists/', ''],
            'path instead of an id' => [404, 'DELETE', '/api/lists.php?id=../config', ''],
        ];
    }

    public function testExplainsInvalidInput(): void
    {
        $response = $this->call('POST', '/api/lists.php', ['title' => 'x', 'items' => [['name' => 'a', 'amount' => '5']]]);

        self::assertSame(422, $response['status']);
        self::assertSame('/items/0/amount', $response['json']['errors'][0]['pointer']);
    }

    public function testCreatesAPublicPageThatBringCanRead(): void
    {
        $created = $this->call('POST', '/api/lists.php', ['title' => 'Dinner </script><b>&', 'items' => [
            ['name' => 'Carrots', 'amount' => 500, 'unit' => 'g'],
            ['name' => 'Parsley', 'note' => 'fresh'],
        ]]);

        self::assertSame(201, $created['status']);
        self::assertEqualsWithDelta(time() + 86400, strtotime($created['json']['expiresAt']), 5);
        self::assertStringStartsWith('https://api.getbring.com/rest/bringrecipes/deeplink?', $created['json']['bringUrl']);
        parse_str(parse_url($created['json']['bringUrl'], PHP_URL_QUERY), $query);
        self::assertSame(['url' => $created['json']['url'], 'source' => 'web', 'baseQuantity' => '1', 'requestedQuantity' => '1'], $query);

        $page = $this->call('GET', $this->path($created), null, null);
        self::assertSame(200, $page['status']);
        self::assertStringNotContainsString('</script><b>', $page['body']);
        self::assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page['body'], $match));
        $recipe = json_decode($match[1], true);
        self::assertSame('Dinner </script><b>&', $recipe['name']);
        self::assertSame(['500 g Carrots', 'Parsley (fresh)'], $recipe['recipeIngredient']);
    }

    public function testEscapesEveryTextOnThePublicPage(): void
    {
        $evil = '"><b>x';
        $created = $this->call('POST', '/api/lists.php', ['title' => $evil, 'items' => [['name' => $evil, 'amount' => 1, 'unit' => $evil, 'note' => $evil]]]);
        $page = $this->call('GET', $this->path($created), null, null);
        $visible = preg_replace('~<script.*?</script>~s', '', $page['body']);

        self::assertStringNotContainsString($evil, $visible);
        self::assertSame(8, substr_count($visible, '&quot;&gt;&lt;b&gt;x')); // title: 3 times and in the preview, name also in the preview
        self::assertStringContainsString("Content-Security-Policy: default-src 'none'; script-src 'self'", implode("\n", $page['headers']));
    }

    #[DataProvider('expiries')]
    public function testListsExpireAsChosen(int $hours): void
    {
        $created = $this->call('POST', '/api/lists.php', ['expiresInHours' => $hours] + self::LIST)['json'];

        self::assertSame($hours * 3600, strtotime($created['expiresAt']) - strtotime($created['createdAt']));
    }

    public static function expiries(): array
    {
        return [[1], [720]];
    }

    public function testReportsAFolderWithoutWriteAccess(): void
    {
        chmod(self::$dir . '/data', 0500);
        if (is_writable(self::$dir . '/data')) {
            self::markTestSkipped('root may write everywhere');
        }
        $answer = $this->call('POST', '/api/lists.php', self::LIST);
        chmod(self::$dir . '/data', 0700);

        self::assertSame('List could not be saved', $answer['json']['title']);
    }

    public function testRejectsDamagedTokens(): void
    {
        file_put_contents(self::$dir . '/data/token-' . hash('sha256', 'ptl_x') . '.php', "<?php exit; ?>\n{\"name\":\"x\",\"created\":1}");

        self::assertSame(401, $this->call('GET', '/api/lists.php', null, 'Bearer ptl_x')['status']);
    }

    public function testMessengersGetAPreviewWithoutLanguage(): void
    {
        $page = $this->call('GET', $this->path($this->call('POST', '/api/lists.php', self::LIST)), null, null)['body'];

        self::assertStringContainsString('<meta property="og:title" content="Groceries">', $page);
        self::assertStringContainsString('<meta property="og:description" content="Milk">', $page);
        self::assertSame(1, preg_match('~og:image" content="([^"]+)"~', $page, $match));
        self::assertSame(200, $this->call('GET', $this->path(['json' => ['url' => html_entity_decode($match[1])]]), null, null)['status']);
    }

    public function testStoredFilesRevealNothing(): void
    {
        $id = $this->call('POST', '/api/lists.php', self::LIST)['json']['id'];
        [$file] = glob(self::$dir . '/data/list-*.php');

        self::assertStringNotContainsString($id, $file . file_get_contents($file, length: 20));
        self::assertNull(shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file)));
    }

    public function testExpiredListsAreGone(): void
    {
        $path = $this->path($this->call('POST', '/api/lists.php', self::LIST));
        $file = $this->expire();

        self::assertSame(404, $this->call('GET', $path, null, null)['status']);
        self::assertFileDoesNotExist($file);
    }

    public function testCreatingAListDeletesExpiredOnes(): void
    {
        $this->call('POST', '/api/lists.php', self::LIST);
        $file = $this->expire();
        $this->call('POST', '/api/lists.php', self::LIST);

        self::assertFileDoesNotExist($file);
        self::assertCount(1, glob(self::$dir . '/data/list-*.php'));
    }

    public function testDeletesAList(): void
    {
        $created = $this->call('POST', '/api/lists.php', self::LIST);
        $path = '/api/lists.php?id=' . $created['json']['id'];

        self::assertSame(204, $this->call('DELETE', $path)['status']);
        self::assertSame(404, $this->call('DELETE', $path)['status']);
        self::assertSame(404, $this->call('GET', $this->path($created), null, null)['status']);
    }

    public function testListsAllLists(): void
    {
        self::assertSame(['lists' => []], $this->call('GET', '/api/lists.php')['json']);
        $created = $this->call('POST', '/api/lists.php', self::LIST)['json'];
        self::assertSame(['lists' => [$created]], $this->call('GET', '/api/lists.php')['json']);
    }

    #[DataProvider('listLanguages')]
    public function testEverybodySeesAListInItsLanguage(array $fields, string $language, string $button): void
    {
        $created = $this->call('POST', '/api/lists.php', $fields + self::LIST, language: 'fr');
        self::assertSame($language, $created['json']['language']);

        foreach (['de', 'en', 'fr'] as $browser) {
            $page = $this->call('GET', $this->path($created), null, null, language: $browser, headers: ['Cookie: pass-the-list-language=x'])['body'];
            self::assertStringContainsString("<html lang=\"$language\">", $page);
            self::assertStringContainsString($button, $page);
        }
    }

    public static function listLanguages(): array
    {
        return [
            'default' => [[], 'en', 'Add to Bring!'],
            'English' => [['language' => 'en'], 'en', 'Add to Bring!'],
            'German' => [['language' => 'de'], 'de', 'Zu Bring! hinzufügen'],
        ];
    }

    /** The oldest format that has to be understood. New fields need a default in readList(). */
    public function testReadsAListWithoutNewerFields(): void
    {
        $id = str_repeat('a', 32);
        $list = ['id' => $id, 'title' => 'Old', 'items' => [['name' => 'Milk', 'amount' => '1 l', 'note' => '']], 'created' => time(), 'expires' => time() + 60];
        $file = self::$dir . '/data/list-' . hash('sha256', $id) . '.php';
        file_put_contents($file, "<?php exit; ?>\n" . json_encode($list));

        self::assertStringContainsString('<html lang="en">', $this->call('GET', "/lists/?id=$id", null, null, language: 'de')['body']);
        self::assertSame('en', $this->call('GET', '/api/lists.php', null, 'Bearer ' . $this->storeToken(null))['json']['lists'][0]['language']);

        unset($list['expires']);
        file_put_contents($file, "<?php exit; ?>\n" . json_encode($list));
        self::assertSame(404, $this->call('GET', "/lists/?id=$id", null, null)['status']);
        self::assertFileExists($file, 'Files that are not understood are not deleted');
    }

    public function testStoredTextContainsNoCode(): void
    {
        $this->call('POST', '/api/lists.php', ['title' => '<?php syntax error ('] + self::LIST);

        self::assertSame(1, substr_count(file_get_contents(glob(self::$dir . '/data/list-*')[0]), '<'));
    }

    public function testAMissingListFollowsTheBrowser(): void
    {
        self::assertStringContainsString('Diese Liste gibt es nicht mehr', $this->call('GET', '/lists/', null, null, language: 'de')['body']);
    }

    public function testUsesTheConfiguredAddress(): void
    {
        file_put_contents(self::$dir . '/config.php', "<?php return ['baseUrl' => 'https://example.org/shop/'];");

        self::assertStringStartsWith('https://example.org/shop/lists/?id=', $this->call('POST', '/api/lists.php', self::LIST)['json']['url']);
    }

    /** Sets the expiry of the only stored list to the past and returns its file. */
    private function expire(): string
    {
        [$file] = glob(self::$dir . '/data/list-*.php');
        file_put_contents($file, preg_replace('/"expires":\d+/', '"expires":1', file_get_contents($file)));
        return $file;
    }

    private function path(array $created): string
    {
        $url = parse_url($created['json']['url']);
        return "{$url['path']}?{$url['query']}";
    }
}
