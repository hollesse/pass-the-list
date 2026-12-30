<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** The admin page: setup, sign-in, tokens and switching it off, including attempts to get around them. */
final class AdminTest extends ServerTestCase
{
    private const LOGIN = ['user' => 'admin', 'password' => 'a-long-password'];

    private string $cookie = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->cookie = '';
    }

    public function testTheSetupNeedsTheCodeFromTheFiles(): void
    {
        $page = $this->open();
        self::assertStringContainsString('Create your admin account', $page['body']);
        self::assertStringNotContainsString($this->code(), $page['body']);
        self::assertSame(0600, fileperms($this->data('setup-code')) & 0777);
        self::assertStringNotContainsString($this->code(), $this->call('GET', '/data/setup-code.php')['body']);

        self::assertSame(403, $this->submit(['code' => 'aaaa-aaaa-aaaa-aaaa'] + self::LOGIN)['status']);
        self::assertSame(403, $this->submit(['code' => ''] + self::LOGIN)['status']);
        self::assertFileDoesNotExist($this->data('account'));

        self::assertSame(303, $this->submit(['code' => "<?php exit; ?>\nSetup code: " . strtoupper($this->code())] + self::LOGIN)['status']);
        self::assertStringContainsString('Sign out', $this->open()['body']);
        self::assertFileDoesNotExist($this->data('setup-code'));
    }

    #[DataProvider('badAccounts')]
    public function testTheSetupRejectsWeakAccounts(string $user, string $password): void
    {
        $this->open();

        self::assertSame(403, $this->submit(['code' => $this->code(), 'user' => $user, 'password' => $password])['status']);
        self::assertFileDoesNotExist($this->data('account'));
    }

    public static function badAccounts(): array
    {
        return [
            'short password' => ['admin', 'elevenchars'],
            'password longer than bcrypt reads' => ['admin', str_repeat('a', 73)],
            'null byte' => ['admin', "a-long\0password"],
            'eleven umlauts' => ['admin', str_repeat('ä', 11)],
            'no user' => [' ', 'a-long-password'],
        ];
    }

    public function testTheSetupWorksOnlyOnce(): void
    {
        $this->signUp();
        $before = file_get_contents($this->data('account'));
        $this->cookie = '';

        self::assertSame(403, $this->submit(['code' => 'aaaa-aaaa-aaaa-aaaa', 'user' => 'other', 'password' => 'another-password'])['status']);
        self::assertSame($before, file_get_contents($this->data('account')));
        self::assertFileDoesNotExist($this->data('setup-code'));
    }

    public function testADamagedAccountDoesNotOpenTheSetup(): void
    {
        file_put_contents($this->data('account'), '');

        self::assertSame(500, $this->open()['status']);
        self::assertFileDoesNotExist($this->data('setup-code'));
    }

    public function testStoresNoSecrets(): void
    {
        $this->signUp();
        $token = $this->createToken();
        $files = implode("\n", array_map(fn ($file) => $file . file_get_contents($file), glob($this->data('*'))));

        self::assertStringNotContainsString('a-long-password', $files);
        self::assertStringNotContainsString($token, $files);
        self::assertStringNotContainsString(explode('=', $this->cookie)[1], $files);
        foreach (glob($this->data('*')) as $file) {
            self::assertSame(0600, fileperms($file) & 0777, $file);
            self::assertSame('', $this->call('GET', '/data/' . basename($file))['body']);
        }
    }

    #[DataProvider('wrongLogins')]
    public function testRejectsWrongLogins(array $login): void
    {
        $this->signUp();
        $this->cookie = '';
        $answer = $this->submit($login);

        self::assertSame(403, $answer['status']);
        self::assertStringContainsString('User or password is not correct.', $answer['body']);
        self::assertSame('', $this->cookie);
    }

    public static function wrongLogins(): array
    {
        return [
            'password' => [['password' => 'a-wrong-password'] + self::LOGIN],
            'user' => [['user' => 'other'] + self::LOGIN],
            'user in other case' => [['user' => 'ADMIN'] + self::LOGIN],
            'arrays' => [['user' => ['admin'], 'password' => ['a-long-password']]],
            'null byte' => [['password' => "a-long-password\0"] + self::LOGIN],
        ];
    }

    public function testSignsInAndOut(): void
    {
        $this->signUp();
        $first = $this->cookie;
        $this->submit(['action' => 'sign-out'] + $this->form());
        self::assertStringNotContainsString('Sign out', $this->open()['body']);
        $this->cookie = $first;
        self::assertStringNotContainsString('Sign out', $this->open()['body'], 'The session must end on the server');

        self::assertSame(303, $this->submit(self::LOGIN)['status']);
        self::assertNotSame($first, $this->cookie);
        self::assertStringContainsString('Sign out', $this->open()['body']);
    }

    public function testProtectsTheSessionCookie(): void
    {
        $this->open();
        $local = $this->submit(['code' => $this->code()] + self::LOGIN);
        self::assertMatchesRegularExpression('~^Set-Cookie: pass-the-list=[a-f0-9]{64}; path=/admin/; HttpOnly; SameSite=Strict$~mi', implode("\n", $local['headers']));

        $this->cookie = '';
        $public = $this->submit(self::LOGIN, ['Host: example.org', 'X-Forwarded-Proto: https']);
        self::assertMatchesRegularExpression('~^Set-Cookie: __Secure-pass-the-list=[a-f0-9]{64}; path=/admin/; secure; HttpOnly; SameSite=Strict$~mi', implode("\n", $public['headers']));
    }

    #[DataProvider('endedSessions')]
    public function testSessionsEnd(callable $change): void
    {
        $this->signUp();
        $change($this->data('account'), glob($this->data('session-*'))[0]);

        self::assertStringNotContainsString('Sign out', $this->open()['body']);
    }

    public static function endedSessions(): array
    {
        return [
            'without activity' => [fn ($account, $session) => touch($session, time() - 3601)],
            'after eight hours' => [function ($account, $session): void {
                file_put_contents($session, preg_replace('/"created":\d+/', '"created":' . (time() - 28801), file_get_contents($session)));
            }],
            'with a new account' => [function ($account, $session): void {
                file_put_contents($account, "<?php exit; ?>\n" . json_encode(['user' => 'admin', 'password' => password_hash('x', PASSWORD_BCRYPT)]));
            }],
        ];
    }

    public function testRejectsInventedSessions(): void
    {
        $this->signUp();
        foreach ([str_repeat('a', 64), '../account', ''] as $id) {
            $this->cookie = "pass-the-list=$id";
            self::assertStringNotContainsString('Sign out', $this->open()['body']);
        }
    }

    public function testLimitsAttempts(): void
    {
        $this->signUp();
        $this->cookie = '';
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(403, $this->submit(['password' => 'a-wrong-password'] + self::LOGIN)['status']);
        }
        self::assertSame(429, $this->submit(self::LOGIN)['status'], 'Even the right password has to wait');
        self::assertSame(429, $this->submit(self::LOGIN, ['X-Forwarded-For: 192.0.2.1'])['status']);

        [$file] = glob($this->data('attempts-*'));
        file_put_contents($file, preg_replace('/"until":\d+/', '"until":1', file_get_contents($file)));
        self::assertSame(303, $this->submit(self::LOGIN)['status']);
        self::assertSame([], glob($this->data('attempts-*')));
    }

    public function testBehindAProxyOnlyTheAttackerIsBlocked(): void
    {
        $this->signUp();
        file_put_contents(self::$dir . '/config.php', "<?php return ['ipHeader' => 'X-Forwarded-For'];");
        for ($i = 0; $i < 6; $i++) {
            $this->cookie = '';
            $last = $this->submit(['password' => 'a-wrong-password'] + self::LOGIN, ["X-Forwarded-For: 192.0.2.$i, 198.51.100.1"]);
        }
        self::assertSame(429, $last['status']);
        self::assertSame(303, $this->submit(self::LOGIN, ['X-Forwarded-For: 198.51.100.2'])['status']);
    }

    public function testLimitsAttemptsInTheSetup(): void
    {
        $this->open();
        for ($i = 0; $i < 5; $i++) {
            $this->submit(['code' => 'aaaa-aaaa-aaaa-aaaa'] + self::LOGIN);
        }

        self::assertSame(429, $this->submit(['code' => $this->code()] + self::LOGIN)['status']);
        self::assertFileDoesNotExist($this->data('account'));
    }

    public function testNeedsHttpsUnlessLocal(): void
    {
        $page = $this->call('GET', '/admin/', headers: ['Host: example.org']);

        self::assertSame(403, $page['status']);
        self::assertStringNotContainsString('<form', $page['body']);
    }

    public function testATokenWorksUntilItIsDeleted(): void
    {
        $this->signUp();
        $token = $this->createToken();
        self::assertStringNotContainsString($token, $this->open('tokens')['body'], 'A token is shown only once');
        self::assertStringContainsString('never used', $this->open('tokens')['body']);
        self::assertSame(200, $this->call('GET', '/api/lists.php', null, "Bearer $token")['status']);
        self::assertStringNotContainsString('never used', $this->open('tokens')['body']);

        $answer = $this->submit(['action' => 'delete-token', 'id' => hash('sha256', $token)] + $this->form(), page: '?page=tokens');
        self::assertContains('Location: ./?page=tokens&message=tokenDeleted', $answer['headers']);
        self::assertSame(401, $this->call('GET', '/api/lists.php', null, "Bearer $token")['status']);
    }

    public function testShowsWhenATokenHasExpired(): void
    {
        $this->signUp();
        $this->storeToken(1);

        self::assertStringContainsString('expired, last used', $this->open('tokens')['body']);
    }

    public function testEveryTopicHasItsOwnPage(): void
    {
        $this->signUp();
        foreach (['lists' => 'delete-list', 'tokens' => 'create-token', 'settings' => 'switch-off', '"><b>' => 'delete-list'] as $page => $action) {
            $body = $this->open(urlencode($page))['body'];
            self::assertStringContainsString("value=\"$action\"", $body);
            self::assertSame(1, substr_count($body, 'aria-current="page"'));
            self::assertStringNotContainsString('"><b>"', $body);
        }
    }

    public function testOnlyShowsTheApiDescriptionAfterSigningIn(): void
    {
        $secret = 'schema.org recipe';
        $yaml = file_get_contents(dirname(__DIR__, 2) . '/openapi.yaml');
        $pages = ['/admin/?page=api', '/admin/?file=openapi.yaml', '/versions/dev/src/openapi.php', '/versions/dev/src/docs.php'];
        foreach ($pages as $page) {
            self::assertStringNotContainsString($secret, $this->call('GET', $page)['body']);
        }
        $this->signUp();

        $page = $this->open('api');
        self::assertStringContainsString($secret, $page['body']);
        foreach (['getLists', 'createList', 'deleteList', 'showList'] as $operation) {
            self::assertStringContainsString("id=\"$operation\"", $page['body']);
        }
        self::assertStringContainsString('<code>items[].name</code></dt><dd><p class="note">string, min 1, max 100, <b>required</b>', $page['body']);
        self::assertStringContainsString("connect-src 'self'", implode("\n", $page['headers']));
        self::assertStringNotContainsString('connect-src', implode("\n", $this->open('lists')['headers']));

        $file = $this->open('&file=openapi.yaml');
        self::assertSame($yaml, $file['body']);
        self::assertContains('Content-Type: application/yaml; charset=utf-8', $file['headers']);
        self::assertSame(404, $this->open('&file=share.js')['status']);
        self::assertSame(404, $this->open('&file[]=admin.js')['status']);
    }

    #[DataProvider('badTokens')]
    public function testRejectsBadTokenForms(array $fields): void
    {
        $this->signUp();
        $this->submit($fields + ['action' => 'create-token', 'name' => 'App', 'days' => '30'] + $this->form());

        self::assertSame([], glob($this->data('token-*')));
    }

    public static function badTokens(): array
    {
        return ['no name' => [['name' => ' ']], 'long name' => [['name' => str_repeat('a', 61)]], 'days' => [['days' => '31']], 'text' => [['days' => '30x']]];
    }

    public function testEscapesEveryText(): void
    {
        $evil = '"><b>x';
        self::assertStringNotContainsString($evil, $this->submit(['code' => 'x', 'user' => $evil, 'password' => 'a-long-password'])['body']);
        $this->signUp();
        $page = $this->submit(['action' => 'create-token', 'name' => $evil, 'days' => '30'] + $this->form(), page: '?page=tokens')['body'];
        self::assertStringContainsString('&gt;&lt;b&gt;x', $page);
        self::assertStringNotContainsString($evil, $page);

        $this->cookie = '';
        $page = $this->submit(['user' => $evil, 'password' => 'a-wrong-password'])['body'];
        self::assertStringContainsString('&gt;&lt;b&gt;x', $page);
        self::assertStringNotContainsString($evil, $page);
    }

    #[DataProvider('validities')]
    public function testTokensAreValidAsLongAsChosen(string $days, ?int $seconds): void
    {
        $this->signUp();
        $this->submit(['action' => 'create-token', 'name' => 'App', 'days' => $days] + $this->form());
        $token = $this->stored(glob($this->data('token-*'))[0]);

        self::assertSame($seconds, $token['expires'] === null ? null : $token['expires'] - $token['created']);
    }

    public static function validities(): array
    {
        return [['30', 2592000], ['90', 7776000], ['365', 31536000], ['0', null]];
    }

    public function testActivityExtendsTheSession(): void
    {
        $this->signUp();
        [$session] = glob($this->data('session-*'));
        touch($session, time() - 3500);
        $this->open();
        clearstatcache();

        self::assertGreaterThan(time() - 60, filemtime($session));
    }

    public function testCleansUpOldFiles(): void
    {
        $this->signUp();
        foreach (['session-old' => 3601, 'attempts-old' => 901, 'session-new' => 60, 'attempts-new' => 60] as $name => $age) {
            touch($this->data($name), time() - $age);
        }
        $this->cookie = '';
        $this->submit(self::LOGIN);

        self::assertFileDoesNotExist($this->data('session-old'));
        self::assertFileDoesNotExist($this->data('attempts-old'));
        self::assertFileExists($this->data('session-new'));
        self::assertFileExists($this->data('attempts-new'));
    }

    public function testExplainsAFolderWithoutWriteAccess(): void
    {
        chmod(self::$dir . '/data', 0500);
        if (is_writable(self::$dir . '/data')) {
            self::markTestSkipped('root may write everywhere');
        }
        $page = $this->open();
        chmod(self::$dir . '/data', 0700);

        self::assertSame(500, $page['status']);
        self::assertStringContainsString('The data folder is not writable', $page['body']);
    }

    public function testExplainsATypingErrorInTheConfiguration(): void
    {
        file_put_contents(self::$dir . '/config.php', "<?php return ['baseUrl' => 'x;");
        $page = $this->open();

        self::assertSame(500, $page['status']);
        self::assertStringContainsString('<h1>Something went wrong</h1>', $page['body']);
        self::assertStringNotContainsString('config.php:', $page['body']);
    }

    public function testShowsAndDeletesLists(): void
    {
        $this->signUp();
        $list = $this->call('POST', '/api/lists.php', ['title' => '<b>Dinner', 'items' => [['name' => 'Milk']]], 'Bearer ' . $this->storeToken(null))['json'];
        $page = $this->open()['body'];
        self::assertStringContainsString('&lt;b&gt;Dinner', $page);
        self::assertStringNotContainsString('<b>Dinner', $page);
        self::assertStringContainsString($list['url'], $page);

        $answer = $this->submit(['action' => 'delete-list', 'id' => $list['id']] + $this->form());
        self::assertContains('Location: ./?message=listDeleted', $answer['headers']);
        self::assertSame([], glob($this->data('list-*')));
    }

    public function testCreatesAListFromTypedLines(): void
    {
        $this->signUp();
        $answer = $this->saveList(['title' => ' Barbecue ', 'items' => ['500 g carrots (fresh)', ' ', 'Charcoal', ['x']], 'days' => '14']);
        self::assertContains('Location: ./?message=listSaved', $answer['headers']);

        $list = $this->stored(glob($this->data('list-*'))[0]);
        self::assertSame('Barbecue', $list['title']);
        self::assertSame([['name' => 'carrots', 'amount' => '500 g', 'note' => 'fresh'], ['name' => 'Charcoal', 'amount' => '', 'note' => '']], $list['items']);
        self::assertSame(14 * 86400, $list['expires'] - $list['created']);
        self::assertStringContainsString("lists/?id={$list['id']}", $this->open()['body']);
    }

    public function testEditingKeepsTheLinkAndWhatWasNotChanged(): void
    {
        $this->signUp();
        $items = [['name' => 'Rocket', 'amount' => 2, 'unit' => 'handfuls', 'note' => 'wild'], ['name' => 'Milk']];
        $id = $this->call('POST', '/api/lists.php', ['title' => 'Dinner', 'items' => $items], 'Bearer ' . $this->storeToken(null))['json']['id'];
        $before = $this->stored(glob($this->data('list-*'))[0]);
        $page = $this->open("edit&id=$id")['body'];
        self::assertStringContainsString('name="amounts[]" value="2 handfuls"', $page);
        self::assertStringContainsString('name="names[]" value="Rocket"', $page);
        self::assertStringContainsString('name="notes[]" value="wild"', $page);

        $this->saveList(['id' => $id, 'title' => 'Supper', 'items' => ['2 handfuls Rocket (wild)', '3 eggs'], 'days' => 'keep']);
        $after = $this->stored(glob($this->data('list-*'))[0]);
        self::assertSame(['id' => $id, 'title' => 'Supper', 'expires' => $before['expires'], 'created' => $before['created']], ['id' => $after['id'], 'title' => $after['title'], 'expires' => $after['expires'], 'created' => $after['created']]);
        self::assertSame([$before['items'][0], ['name' => 'eggs', 'amount' => '3', 'note' => '']], $after['items']);

        $this->saveList(['id' => $id, 'title' => 'Supper', 'items' => ['Milk'], 'days' => '30']);
        self::assertEqualsWithDelta(time() + 30 * 86400, $this->stored(glob($this->data('list-*'))[0])['expires'], 5);
        self::assertCount(1, glob($this->data('list-*')));
        self::assertSame([], glob($this->data('tmp-*')));
    }

    public function testStoresWhatWasCorrectedInTheFields(): void
    {
        $this->signUp();
        $this->saveList([
            'title' => 'Dinner',
            'names' => [' Milk ', '', '2 Minute Noodles', ['x']],
            'amounts' => ['a  little', '', '', '1'],
            'notes' => ['oat', ' '],
            'items' => ['2 cans beans'],
            'days' => '1',
        ]);
        self::assertSame([], glob($this->data('list-*')), 'An amount without an item is not dropped silently');

        $this->saveList(['title' => 'Dinner', 'names' => [' Milk ', '', '2 Minute Noodles'], 'amounts' => ['a  little', '', ''], 'notes' => ['oat', ' '], 'items' => ['2 cans beans'], 'days' => '1']);
        self::assertSame([
            ['name' => 'Milk', 'amount' => 'a little', 'note' => 'oat'],
            ['name' => '2 Minute Noodles', 'amount' => '', 'note' => ''],
            ['name' => 'beans', 'amount' => '2 cans', 'note' => ''],
        ], $this->stored(glob($this->data('list-*'))[0])['items']);
    }

    public function testLongNotesFromTheApiDoNotPreventSaving(): void
    {
        $this->signUp();
        $items = array_map(fn ($letter) => ['name' => 'Milk', 'note' => str_repeat($letter, 150)], ['a', 'b']);
        $id = $this->call('POST', '/api/lists.php', ['title' => 'Dinner', 'items' => $items], 'Bearer ' . $this->storeToken(null))['json']['id'];
        $note = $this->stored(glob($this->data('list-*'))[0])['items'][0]['note'];

        $answer = $this->saveList(['id' => $id, 'title' => 'Supper', 'names' => ['Milk'], 'amounts' => ['2 l'], 'notes' => [$note], 'days' => 'keep']);
        self::assertSame(303, $answer['status']);
        self::assertSame(['name' => 'Milk', 'amount' => '2 l', 'note' => $note], $this->stored(glob($this->data('list-*'))[0])['items'][0]);
    }

    public function testAcceptsTheLargestList(): void
    {
        $this->signUp();
        $names = array_fill(0, 200, str_repeat('ü', 200));
        $this->saveList(['title' => 'Long', 'names' => $names, 'amounts' => $names, 'notes' => $names, 'days' => '1']);

        self::assertSame($names, array_column($this->stored(glob($this->data('list-*'))[0])['items'], 'name'));
    }

    public function testARejectedChangeStillBelongsToItsList(): void
    {
        $this->signUp();
        $this->saveList(['title' => 'Dinner', 'items' => ['Milk'], 'days' => '1']);
        $id = $this->stored(glob($this->data('list-*'))[0])['id'];
        $page = $this->saveList(['id' => $id, 'title' => '', 'items' => ['Eggs'], 'days' => '14', 'language' => 'de'])['body'];

        self::assertStringContainsString("name=\"id\" value=\"$id\"", $page);
        self::assertStringContainsString('<option value="14" selected>', $page);
        self::assertStringContainsString('<option value="de" selected>', $page);
        self::assertStringContainsString('name="names[]" value="Eggs"', $page);
    }

    public function testAsksToSignInAgainWhenTheSessionHasExpired(): void
    {
        $this->signUp();
        $this->cookie = '';
        self::assertStringContainsString('What you entered will still be there.', $this->submit(['action' => 'save-list', 'form' => 'x'], page: '?page=edit')['body']);
    }

    #[DataProvider('badLists')]
    public function testShowsABadListAgainWithEverythingEntered(array $fields, string $message): void
    {
        $this->signUp();
        $answer = $this->saveList($fields + ['title' => 'Party "1"', 'items' => ['Crisps <b>'], 'days' => '3']);

        self::assertSame(422, $answer['status']);
        self::assertStringContainsString($message, $answer['body']);
        self::assertStringContainsString($fields['title'] ?? 'value="Party &quot;1&quot;"', $answer['body']);
        self::assertSame([], glob($this->data('list-*')));
    }

    public static function badLists(): array
    {
        return [
            'no title' => [['title' => ''], 'value="Crisps &lt;b&gt;"'],
            'no items' => [['items' => [' ']], 'Please enter a name for the list and at least one item.'],
            'items are not a list' => [['items' => 'x', 'title' => ''], 'Please enter a name for the list and at least one item.'],
            'amount without an item' => [['names' => [''], 'amounts' => ['2 kg']], 'name="amounts[]" value="2 kg"'],
            'long note' => [['names' => ['Milk'], 'notes' => [str_repeat('a', 201)]], 'At most 200 items'],
            'long item' => [['items' => [str_repeat('a', 201)]], 'At most 200 items'],
            'too many items' => [['items' => array_fill(0, 201, 'a')], 'At most 200 items'],
            'other duration' => [['days' => '31'], 'That did not work'],
            'other language' => [['language' => 'fr'], 'That did not work'],
            'keep without a list' => [['days' => 'keep'], 'That did not work'],
            'expired list' => [['id' => str_repeat('a', 32)], 'This list has expired in the meantime.'],
        ];
    }

    public function testTheAdminPageRemembersItsLanguage(): void
    {
        $this->signUp();
        $answer = $this->call('GET', '/admin/?page=tokens&language=de', headers: ["Cookie: $this->cookie"]);
        self::assertContains('Location: ./?page=tokens', $answer['headers']);
        self::assertSame(1, preg_match('~^Set-Cookie: (pass-the-list-language=de); .*path=/admin/; HttpOnly; SameSite=Strict~mi', implode("\n", $answer['headers']), $match));

        $this->cookie .= "; $match[1]";
        self::assertStringContainsString('<html lang="de">', $this->open()['body']);
        self::assertStringContainsString('<option value="de" selected>', $this->open('edit')['body']);

        $this->cookie = str_replace('=de', '=fr', $this->cookie);
        self::assertStringContainsString('<html lang="en">', $this->open()['body']);
        self::assertSame(200, $this->open('lists&language=fr')['status']);
    }

    public function testAListKeepsItsLanguageWhenItIsEdited(): void
    {
        $this->signUp();
        $this->saveList(['title' => 'Grillen', 'items' => ['Kohle'], 'days' => '1', 'language' => 'de']);
        $id = $this->stored(glob($this->data('list-*'))[0])['id'];

        self::assertStringContainsString('<option value="de" selected>', $this->open("edit&id=$id")['body']);
        self::assertContains("Location: ./?page=edit&id=$id", $this->open("edit&id=$id&language=de")['headers']);
        $this->saveList(['id' => $id, 'title' => 'Barbecue', 'items' => ['Charcoal'], 'days' => 'keep', 'language' => 'en']);
        self::assertSame('en', $this->stored(glob($this->data('list-*'))[0])['language']);
    }

    public function testUnknownListsCannotBeEdited(): void
    {
        $this->signUp();

        self::assertSame(303, $this->open('edit&id=' . str_repeat('a', 32))['status']);
        self::assertSame(303, $this->open('edit&id[]=x')['status']);
    }

    #[DataProvider('forgedForms')]
    public function testRejectsForgedForms(array $form, array $headers = []): void
    {
        $this->signUp();
        $this->submit($form + ['action' => 'switch-off'], $headers);
        $this->submit($form + ['action' => 'create-token', 'name' => 'x', 'days' => '0'], $headers);
        $this->submit($form + ['action' => 'save-list', 'title' => 'x', 'items' => ['x'], 'days' => '1'], $headers);

        self::assertFileDoesNotExist($this->data('admin-off'));
        self::assertSame([], [...glob($this->data('token-*')), ...glob($this->data('list-*'))]);
    }

    public static function forgedForms(): array
    {
        return ['missing' => [[]], 'wrong' => [['form' => 'x']], 'array' => [['form' => ['x']]]];
    }

    public function testRejectsFormsFromOtherWebsites(): void
    {
        $this->signUp();
        $answer = $this->submit(['action' => 'switch-off'] + $this->form(), ['Sec-Fetch-Site: cross-site']);

        self::assertSame(403, $answer['status']);
        self::assertFileDoesNotExist($this->data('admin-off'));
    }

    public function testOnlyTheFilesBringTheAdminPageBack(): void
    {
        $this->signUp();
        $token = $this->createToken();
        $form = $this->form();
        $this->submit(['action' => 'switch-off'] + $form);

        self::assertSame(404, $this->open()['status']);
        self::assertSame(404, $this->submit(self::LOGIN)['status']);
        self::assertSame([], glob($this->data('session-*')));
        self::assertSame(200, $this->call('GET', '/api/lists.php', null, "Bearer $token")['status']);

        unlink($this->data('admin-off'));
        self::assertSame(303, $this->submit(self::LOGIN)['status']);
    }

    public function testNoSetupWhileSwitchedOff(): void
    {
        touch($this->data('admin-off'));

        self::assertSame(404, $this->open()['status']);
        self::assertFileDoesNotExist($this->data('setup-code'));
    }

    private function signUp(): void
    {
        $this->open();
        self::assertSame(303, $this->submit(['code' => $this->code()] + self::LOGIN)['status']);
    }

    private function createToken(): string
    {
        $page = $this->submit(['action' => 'create-token', 'name' => 'App', 'days' => '30'] + $this->form());
        self::assertSame(1, preg_match('/ptl_[a-f0-9]{48}/', $page['body'], $match));
        return $match[0];
    }

    private function code(): string
    {
        self::assertSame(1, preg_match('/Setup code: (\S+)/', file_get_contents($this->data('setup-code')), $match));
        return $match[1];
    }

    /** The hidden field that every form of a signed-in page has. */
    private function form(): array
    {
        self::assertSame(1, preg_match('/name="form" value="([^"]+)"/', $this->open()['body'], $match));
        return ['form' => $match[1]];
    }

    private function saveList(array $fields): array
    {
        return $this->submit($fields + ['action' => 'save-list', 'language' => 'en'] + $this->form(), page: '?page=edit');
    }

    private function stored(string $file): array
    {
        return json_decode(explode("\n", file_get_contents($file), 2)[1], true);
    }

    private function data(string $name): string
    {
        return self::$dir . "/data/$name.php";
    }

    private function open(string $page = 'lists'): array
    {
        return $this->call('GET', "/admin/?page=$page", headers: ["Cookie: $this->cookie"]);
    }

    /** Sends a form of the admin page and keeps the cookie, like a browser. */
    private function submit(array $fields, array $headers = [], string $page = ''): array
    {
        $headers[] = "Cookie: $this->cookie";
        $answer = $this->call('POST', "/admin/$page", http_build_query($fields), type: 'application/x-www-form-urlencoded', headers: $headers);
        if (preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $answer['headers']), $match)) {
            $this->cookie = $match[1];
        }
        return $answer;
    }
}
