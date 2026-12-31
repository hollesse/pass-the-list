<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** Installs updates from a folder that takes the place of GitHub, with keys that are thrown away. */
final class UpdateTest extends ServerTestCase
{
    private const PASSWORD = 'a-long-password';
    private const PAGES = ['/admin/?page=settings&', '/admin/?', '/lists/?', '/api/lists.php?', '/recipes/?', '/api/recipes.php?', '/assets/?file=ds.css&'];

    private static OpenSSLAsymmetricKey $reserve;
    private static OpenSSLAsymmetricKey $seal;
    private static string $source;
    private static string $hub;
    private static string $hubBase;
    /** @var resource */
    private static $hubServer;

    private string $cookie = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$hub = self::$dir . '/data-hub';
        mkdir(self::$hub);
        [self::$hubServer, self::$hubBase] = self::startServer(self::$hub);
        [self::$reserve, self::$seal] = [self::newKey(), self::newKey()];
        self::$source = self::$dir . '/data-source';
        rename(self::$dir . '/versions/dev', self::$source);
        file_put_contents(self::$source . '/src/reserve.pub', self::publicKey(self::$reserve) . "\n");
        self::change(self::$source . '/src/update.php', [
            'https://raw.githubusercontent.com/hollesse/pass-the-list/main/keys/' => self::$hubBase . '/keys/',
            'https://github.com/hollesse/pass-the-list/releases' => self::$hubBase . '/releases',
            "UPDATE_PROTOCOL = 'https'" => "UPDATE_PROTOCOL = 'http'",
        ]);
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$hubServer);
        proc_close(self::$hubServer);
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['versions', 'api'] as $folder) {
            chmod(self::$dir . "/$folder", 0700);
        }
        foreach (self::entries() as $path => $content) {
            @mkdir(dirname(self::$dir . "/$path"));
            file_put_contents(self::$dir . "/$path", $content);
        }
        foreach ([self::$dir . '/versions', self::$hub] as $folder) {
            foreach (glob("$folder/*") as $old) {
                is_dir($old) ? self::delete($old) : unlink($old);
            }
        }
        $this->runVersion('1.0.0');
        $this->publishList(1);
        $this->signUp();
    }

    public function testInstallsANewVersion(): void
    {
        $this->publish('1.1.0');
        $token = $this->storeToken(null);
        $list = $this->call('POST', '/api/lists.php', ['title' => 'Groceries', 'items' => [['name' => 'Milk']]], "Bearer $token")['json'];
        self::copy(self::$source, self::$dir . '/versions/0.9.0');
        mkdir(self::$dir . '/versions/my-own');

        $found = $this->step('search-update');
        self::assertStringContainsString('Version 1.1.0 is available.', $found['body']);
        self::assertStringContainsString('/releases/tag/v1.1.0"', $found['body']);
        self::assertSame(['0.9.0', '1.0.0', 'my-own'], $this->versions());

        $secret = $this->install('1.1.0');
        self::assertSame('1.0.0', $this->active());
        self::assertStringContainsString('Version 1.0.0', $this->open('/admin/?page=settings&'));
        self::assertStringContainsString('Version 1.1.0', $this->open("/admin/?page=settings&trial=$secret"));
        $answer = $this->finish($secret);

        self::assertStringContainsString('message=updated', implode("\n", $answer['headers']));
        self::assertSame('1.1.0', $this->active());
        self::assertSame(['1.0.0', '1.1.0', 'my-own'], $this->versions());
        self::assertStringContainsString('Version 1.1.0', $this->open('/admin/?page=settings&'));
        self::assertStringContainsString('Milk', $this->call('GET', "/lists/?id=$list[id]")['body']);
        self::assertSame([], $this->remains());
        self::assertSame(fileperms(self::$dir . '/versions/1.0.0/admin.php'), fileperms(self::$dir . '/versions/1.1.0/admin.php'));
        self::assertSame(fileperms(self::$dir . '/versions/1.0.0'), fileperms(self::$dir . '/versions/1.1.0/src'));
        self::assertStringContainsString('You have the newest version.', $this->step('search-update')['body']);
    }

    public function testKeepsTheRightsOfTheFiles(): void
    {
        $this->publish('1.1.0');
        chmod(self::$dir . '/versions/1.0.0', 0755);
        chmod(self::$dir . '/versions/1.0.0/admin.php', 0644);
        chmod(self::$dir . '/current.php', 0644);

        $this->finish($this->install('1.1.0'));

        clearstatcache();
        foreach (['versions/1.1.0' => 0755, 'versions/1.1.0/src' => 0755, 'versions/1.1.0/src/app.php' => 0644, 'current.php' => 0644] as $path => $rights) {
            self::assertSame($rights, fileperms(self::$dir . "/$path") & 0777, $path);
        }
    }

    public function testOnlyOffersPreviewsToThoseWhoRunOne(): void
    {
        $this->publish('1.1.0-alpha.9', isLatest: false);
        $this->publish('1.1.0-alpha.10', isLatest: false);
        self::assertStringContainsString('You have the newest version.', $this->step('search-update')['body']);

        $this->runVersion('1.1.0-alpha.2');
        self::assertStringContainsString('Version 1.1.0-alpha.10 is available.', $this->step('search-update')['body']);
        $this->finish($this->install('1.1.0-alpha.10'));
        self::assertSame('1.1.0-alpha.10', $this->active());

        $this->publish('1.1.0');
        self::assertStringContainsString('Version 1.1.0 is available.', $this->step('search-update')['body']);
    }

    #[DataProvider('olderVersions')]
    public function testNeverInstallsAnOlderVersion(string $running, string $offered): void
    {
        $this->runVersion($running);
        $this->publish($offered);

        self::assertStringContainsString('You have the newest version.', $this->step('search-update')['body']);
        self::assertStringContainsString('There is a different version by now.', $this->step('install-update', ['version' => $offered])['body']);
        $this->assertNothingChanged($running);
    }

    public static function olderVersions(): array
    {
        return [['1.0.0', '0.9.9'], ['1.0.0', '1.0.0'], ['1.0.0', '1.0.0-rc.1'], ['1.0.0-alpha.10', '1.0.0-alpha.9']];
    }

    /** @param callable(self): void $change */
    #[DataProvider('forgeries')]
    public function testRefusesForgeries(callable $change): void
    {
        $this->publish('1.1.0');
        $change($this);

        $answer = $this->step('install-update', ['version' => '1.1.0']);

        self::assertStringContainsString('not genuine or damaged', $answer['body']);
        self::assertStringNotContainsString('data-trial', $answer['body']);
        $this->assertNothingChanged();
    }

    public static function forgeries(): array
    {
        $file = fn (string $name) => self::$hub . "/releases/download/v1.1.0/$name";
        $sealed = fn (OpenSSLAsymmetricKey $key) => file_put_contents($file('update.sig'), self::sign($key, file_get_contents($file('update.txt'))));
        return [
            'changed description' => [fn () => self::change($file('update.txt'), ['commit 0' => 'commit 1'])],
            'seal of somebody else' => [fn () => $sealed(self::newKey())],
            'seal with the reserve key' => [fn () => $sealed(self::$reserve)],
            'no seal' => [fn () => unlink($file('update.sig'))],
            'empty seal' => [fn () => file_put_contents($file('update.sig'), '')],
            'changed key list' => [fn () => self::change(self::$hub . '/keys/keys.txt', ['number 1' => 'number 2'])],
            'key list of somebody else' => [fn ($test) => $test->publishList(2, signedBy: self::newKey())],
            'key list signed with the seal key' => [fn ($test) => $test->publishList(2, signedBy: self::$seal)],
            'key list without signature' => [fn () => unlink(self::$hub . '/keys/keys.sig')],
            'revoked key' => [fn ($test) => $test->publishList(2, self::newKey(), 'revoked ' . self::fingerprint(self::$seal) . "\n")],
            'list revokes its own key' => [fn ($test) => $test->publishList(2, lines: 'revoked ' . self::fingerprint(self::$seal) . "\n")],
            'changed file in the ZIP' => [fn () => self::changeZip($file('pass-the-list-v1.1.0.zip'), 'src/app.php', '<?php // changed')],
            'missing file in the ZIP' => [fn () => self::changeZip($file('pass-the-list-v1.1.0.zip'), 'src/app.php', null)],
            'huge file in the ZIP' => [fn () => self::changeZip($file('pass-the-list-v1.1.0.zip'), 'src/app.php', str_repeat(' ', 30000000))],
            'no ZIP' => [fn () => file_put_contents($file('pass-the-list-v1.1.0.zip'), 'something else')],
            'half of the ZIP' => [fn () => file_put_contents($file('pass-the-list-v1.1.0.zip'), substr(file_get_contents($file('pass-the-list-v1.1.0.zip')), 0, 9000))],
        ];
    }

    public function testRefusesAnotherVersionUnderThisName(): void
    {
        $this->runVersion('1.0.0-alpha.1');
        $this->publish('1.2.0', address: '1.1.0');

        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);
    }

    public function testNeverAcceptsAnOlderKeyList(): void
    {
        $this->publish('1.1.0');
        $new = self::newKey();
        $this->publishList(2, $new, 'revoked ' . self::fingerprint(self::$seal) . "\n");
        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);

        $this->publishList(1);
        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);

        file_put_contents(self::$dir . '/data/updates.php', '');
        self::assertStringContainsString('data/updates.php is damaged', $this->step('search-update')['body']);
    }

    public function testAcceptsAGenuineVersionAfterTheKeyWasRevoked(): void
    {
        $this->publish('1.1.0');
        $hash = hash_file('sha384', self::$hub . '/releases/download/v1.1.0/update.txt');
        $this->publishList(2, self::newKey(), 'revoked ' . self::fingerprint(self::$seal) . "\ngenuine 1.1.0 $hash\n");

        $this->finish($this->install('1.1.0'));

        self::assertSame('1.1.0', $this->active());
    }

    public function testFollowsAReplacedReserveKey(): void
    {
        $this->publish('1.1.0');
        [$second, $third] = [self::newKey(), self::newKey()];
        $handover = function (OpenSSLAsymmetricKey $from, OpenSSLAsymmetricKey $to): string {
            $key = self::publicKey($to);
            return "$key " . trim(self::sign($from, "pass-the-list reserve key\n$key\n")) . "\n";
        };
        $this->publishList(2, signedBy: $third);
        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);
        file_put_contents(self::$hub . '/keys/handover.txt', $handover($third, $third) . $handover(self::newKey(), $third));
        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);

        file_put_contents(self::$hub . '/keys/handover.txt', $handover(self::$reserve, $second) . $handover($second, $third));
        self::assertStringContainsString('is available', $this->step('search-update')['body']);
        self::assertStringContainsString('is available', $this->step('search-update')['body'], 'The new key is remembered');

        $this->publishList(3); // the old key is not valid any more
        unlink(self::$hub . '/keys/handover.txt');
        self::assertStringContainsString('not genuine', $this->step('search-update')['body']);
    }

    public function testIgnoresOtherFilesInTheZip(): void
    {
        $this->publish('1.1.0');
        $zip = self::$hub . '/releases/download/v1.1.0/pass-the-list-v1.1.0.zip';
        foreach (['../../../evil.php', '../../evil.php', 'evil.php', '/evil.php', 'src/evil.php'] as $path) {
            self::changeZip($zip, $path, '<?php echo "evil";');
        }

        $this->finish($this->install('1.1.0'));

        self::assertSame('1.1.0', $this->active());
        self::assertSame(self::files(self::$source), self::files(self::$dir . '/versions/1.1.0'));
        self::assertSame('', (string) shell_exec('find ' . escapeshellarg(self::$dir) . ' -name "evil*"'));
    }

    public function testRefusesSealedPathsOutsideOfTheFolder(): void
    {
        $this->publish('1.1.0', change: ['src/app.php' => 'src/../../../evil.php']);

        self::assertStringContainsString('not genuine', $this->step('install-update', ['version' => '1.1.0'])['body']);
        $this->assertNothingChanged();
    }

    #[DataProvider('brokenVersions')]
    public function testABrokenVersionNeverBecomesActive(string $file, string $code): void
    {
        $this->publish('1.1.0', files: [$file => $code]);
        $secret = $this->install('1.1.0');

        $answer = $this->finish($secret);

        self::assertStringContainsString('The new version does not work on your web hosting.', $answer['body']);
        $this->assertNothingChanged();
        self::assertStringContainsString('Version 1.0.0', $this->open('/admin/?page=settings&'));
    }

    public static function brokenVersions(): array
    {
        return [
            'syntax error' => ['admin.php', '<?php this is not PHP'],
            'error in the API' => ['api.php', '<?php nothing();'],
            'does not read the data' => ['admin.php', '<?php echo "fine";'],
        ];
    }

    public function testTheServerDoesNotTrustTheBrowserAlone(): void
    {
        $this->publish('1.1.0');
        $this->install('1.1.0');
        self::assertStringContainsString('does not work', $this->step('finish-update', ['works' => 'yes'])['body']);
        $this->assertNothingChanged();

        self::assertStringContainsString('does not work', $this->step('finish-update', ['works' => 'yes'])['body'], 'without an update');
        $this->assertNothingChanged();
    }

    public function testDoesNotReplaceANewerVersionUploadedDuringTheTrial(): void
    {
        $this->publish('1.1.0');
        $secret = $this->install('1.1.0');
        foreach (self::PAGES as $page) {
            $this->call('GET', "{$page}trial=$secret", headers: ["Cookie: $this->cookie"]);
        }
        $this->runVersion('1.2.0');

        $this->step('finish-update', ['works' => 'yes']);

        self::assertSame('1.2.0', $this->active());
        self::assertSame([], $this->remains());
    }

    public function testIgnoresATagWithoutARelease(): void
    {
        $this->runVersion('1.0.0-alpha.1');
        $this->publish('1.0.0-alpha.2');
        unlink(self::$hub . '/releases/download/v1.0.0-alpha.2/update.txt');

        self::assertStringContainsString('You have the newest version.', $this->step('search-update')['body']);
    }

    public function testTheTrialNeedsItsSecretAndEnds(): void
    {
        $this->publish('1.1.0');
        $secret = $this->install('1.1.0');
        $file = self::$dir . '/data/trial.php';
        self::assertStringNotContainsString($secret, file_get_contents($file));
        self::assertSame('', $this->call('GET', '/data/trial.php')['body']);
        foreach (['', 'x', hash('sha256', $secret), strtoupper($secret)] as $wrong) {
            self::assertStringContainsString('Version 1.0.0', $this->open("/admin/?page=settings&trial=$wrong"));
        }
        self::assertStringContainsString('Version 1.0.0', $this->open("/admin/?page=settings&trial[]=$secret"));
        self::assertStringNotContainsString('Version', $this->call('GET', "/admin/?trial=$secret")['body'], 'It does not replace signing in');

        $this->open("/admin/?trial=$secret");
        file_put_contents($file, preg_replace('/ \d+ /', ' ' . time() . ' ', file_get_contents($file)));
        self::assertStringContainsString('Version 1.0.0', $this->open("/admin/?page=settings&trial=$secret"));
        self::assertStringContainsString('does not work', $this->step('finish-update', ['works' => 'yes'])['body']);
        $this->assertNothingChanged();
    }

    /** Ends PHP in the middle, as if the web hosting had stopped it. */
    #[DataProvider('interruptions')]
    public function testAnInterruptionNeverBreaksTheApplication(string $before, string $active = '1.0.0'): void
    {
        $this->publish('1.1.0');
        $file = self::$dir . '/versions/1.0.0/src/update.php';
        $code = file_get_contents($file);
        self::assertSame(1, substr_count($code, $before), $before);
        file_put_contents($file, str_replace($before, "exit('interrupted'); $before", $code));

        $answer = $this->step('install-update', ['version' => '1.1.0']);
        if (preg_match('/data-trial="(\w+)"/', $answer['body'], $match)) {
            $answer = $this->finish($match[1]);
        }
        self::assertStringContainsString('interrupted', $answer['body']);
        self::assertSame($active, $this->active());
        self::assertSame(401, $this->call('GET', '/api/lists.php')['status']);
        self::assertStringContainsString("Version $active", $this->open('/admin/?page=settings&'));

        file_put_contents($file, $code);
        $next = $active === '1.0.0' ? '1.1.0' : '1.2.0';
        $this->publish($next);
        $this->finish($this->install($next));
        self::assertSame($next, $this->active());
        self::assertSame([$active, $next], $this->versions());
        self::assertSame([], $this->remains());
    }

    public static function interruptions(): array
    {
        return [
            'after the download' => ['unpackUpdate($zip, $folder, $update);'],
            'between two files' => ['for ($part = dirname($target);'],
            'before the folder gets its name' => ['if (!rename($folder, $target)) {'],
            'before the trial' => ['$secret = bin2hex(random_bytes(32));'],
            'after the trial has been prepared' => ['return $secret;'],
            'before switching' => ['if (@file_put_contents($new, $content) !== strlen($content) ||'],
            'after switching' => ["@unlink(dataFile('trial'));\n    @unlink(dataFile('trial-passed'));\n    foreach", '1.1.0'],
        ];
    }

    public function testDoesNotRunTwice(): void
    {
        $this->publish('1.1.0');
        $lock = fopen(self::$dir . '/data/update-lock.php', 'c');
        flock($lock, LOCK_EX);

        self::assertStringContainsString('An update is already running.', $this->step('install-update', ['version' => '1.1.0'])['body']);

        fclose($lock);
        $this->install('1.1.0');
    }

    public function testExplainsAFolderThatIsNotWritable(): void
    {
        $this->publish('1.1.0');
        chmod(self::$dir . '/versions', 0500);
        if (is_writable(self::$dir . '/versions')) {
            self::markTestSkipped('root may write everywhere.');
        }

        self::assertStringContainsString('PHP may not write', $this->step('search-update')['body']);
        self::assertStringContainsString('PHP may not write', $this->step('install-update', ['version' => '1.1.0'])['body']);
        $this->assertNothingChanged();
    }

    public function testExplainsWhatIsMissing(): void
    {
        $this->publish('1.1.0', change: ['php 8.1' => 'php 99.0']);
        self::assertStringContainsString('needs PHP 99.0', $this->step('search-update')['body']);

        self::change(self::$dir . '/versions/1.0.0/src/update.php', ["['curl', 'openssl', 'zip']" => "['curl', 'missing', 'zip']"]);
        self::assertStringContainsString('lacks PHP extensions for updates: missing.', $this->step('search-update')['body']);
    }

    public function testAnUpdateBringsTheFilesOutsideOfItsFolder(): void
    {
        $this->publish('1.1.0');
        self::change(self::$dir . '/versions/1.0.0/admin.php', ['placeEntries();' => '']); // older versions do not have it
        $this->changeEntries();
        $htaccess = file_get_contents(self::$dir . '/.htaccess');
        file_put_contents(self::$dir . '/.htaccess', "$htaccess# of the web hosting\n");
        chmod(self::$dir . '/admin', 0755);
        chmod(self::$dir . '/admin/index.php', 0644);

        $secret = $this->install('1.1.0');
        $this->open("/admin/?page=settings&trial=$secret");
        self::assertFileDoesNotExist(self::$dir . '/api/recipes.php', 'not during the trial');
        $this->oldPages($secret);
        self::assertSame('1.1.0', $this->active());
        $page = $this->open('/admin/?page=settings&message=updated&');

        self::assertStringContainsString('Version 1.1.0', $page);
        self::assertStringNotContainsString('role="alert"', $page);
        self::assertSame([], $this->differentEntries());
        self::assertSame(401, $this->call('GET', '/api/recipes.php')['status']);
        self::assertSame(404, $this->call('GET', '/recipes/')['status']);
        clearstatcache();
        self::assertSame([0755, 0644], [fileperms(self::$dir . '/recipes') & 0777, fileperms(self::$dir . '/recipes/index.php') & 0777]);
        self::assertStringContainsString('# of the web hosting', file_get_contents(self::$dir . '/.htaccess'));
        file_put_contents(self::$dir . '/.htaccess', $htaccess);
    }

    public function testLineEndingsOfFtpProgramsDoNotCount(): void
    {
        $file = self::$dir . '/start.php';
        $content = str_replace("\n", "\r\n", file_get_contents($file));
        file_put_contents($file, $content);

        $this->open('/admin/?page=settings&');

        self::assertStringEqualsFile($file, $content);
    }

    public function testNeedsFtpIfAFolderIsNotWritable(): void
    {
        $this->publish('1.1.0');
        unlink(self::$dir . '/api/recipes.php');
        $this->lockFolder('api');
        $answer = $this->step('install-update', ['version' => '1.1.0'])['body'];

        self::assertStringContainsString('Please install it by FTP', $answer);
        $this->assertNothingChanged();
    }

    public function testReplacesAllFilesOrNone(): void
    {
        $this->changeEntries();
        $this->lockFolder('api');
        $start = file_get_contents(self::$dir . '/start.php');

        $page = $this->open('/admin/?page=settings&');

        self::assertStringContainsString('Please upload the whole version by FTP', $page);
        self::assertStringEqualsFile(self::$dir . '/start.php', $start);
        self::assertContains('recipes/index.php', $this->differentEntries());
        self::assertSame([], glob(self::$dir . '/{,*/}new-*', GLOB_BRACE));

        chmod(self::$dir . '/api', 0700);
        self::assertStringNotContainsString('by FTP', $this->open('/admin/?page=settings&'), 'tries again');
        self::assertSame([], $this->differentEntries());
    }

    public function testLeavesTheFilesAloneIfUpdatesAreSwitchedOff(): void
    {
        $this->changeEntries();
        $different = $this->differentEntries();
        file_put_contents(self::$dir . '/config.php', "<?php return ['updates' => false];");

        self::assertStringContainsString('Please upload the whole version by FTP', $this->open('/admin/?page=settings&'));
        self::assertSame($different, $this->differentEntries());
    }

    public function testOnlyReplacesFilesAfterSigningIn(): void
    {
        $this->changeEntries();
        $different = $this->differentEntries();

        $this->call('GET', '/admin/?page=settings');

        self::assertSame($different, $this->differentEntries());
    }

    public function testExplainsThatGitHubDoesNotAnswer(): void
    {
        unlink(self::$hub . '/keys/keys.txt');
        self::assertStringContainsString('GitHub cannot be reached', $this->step('search-update')['body']);

        $this->publishList(1);
        $this->publish('1.1.0');
        file_put_contents(self::$hub . '/releases/latest/download/update.txt', str_repeat('x', 300000));
        self::assertStringContainsString('GitHub cannot be reached', $this->step('search-update')['body'], 'too large');

        $file = self::$dir . '/versions/1.0.0/src/update.php';
        self::change($file, [self::$hubBase => 'http://127.0.0.1:1']);
        self::assertStringContainsString('GitHub cannot be reached', $this->step('search-update')['body']);
    }

    public function testOnlyUsesTheChosenProtocol(): void
    {
        self::change(self::$dir . '/versions/1.0.0/src/update.php', ["UPDATE_PROTOCOL = 'http'" => "UPDATE_PROTOCOL = 'https'"]);
        self::assertStringContainsString('GitHub cannot be reached', $this->step('search-update')['body']);
    }

    public function testNeedsThePassword(): void
    {
        $this->publish('1.1.0');
        for ($i = 0; $i < 5; $i++) {
            $answer = $this->step('install-update', ['version' => '1.1.0', 'password' => 'a-wrong-password']);
            self::assertStringContainsString('The password is not correct.', $answer['body']);
            self::assertStringContainsString('Version 1.1.0 is available.', $answer['body']);
        }
        self::assertStringContainsString('Too many attempts', $this->step('install-update', ['version' => '1.1.0'])['body']);
        $this->assertNothingChanged();
    }

    public function testNeedsASessionAndTheFieldOfTheForm(): void
    {
        $this->publish('1.1.0');
        foreach (['search-update', 'install-update', 'finish-update'] as $step) {
            $fields = ['action' => $step, 'version' => '1.1.0', 'password' => self::PASSWORD, 'works' => 'yes'];
            self::assertStringContainsString('message=failed', implode("\n", $this->submit($fields)['headers']), 'without the field');
            $fields['form'] = $this->form();
            $cookie = $this->cookie;
            $this->cookie = '';
            self::assertStringContainsString('name="password"', $this->submit($fields)['body']);
            self::assertFileDoesNotExist(self::$dir . '/data/updates.php');
            $this->cookie = $cookie;
        }
        $this->assertNothingChanged();
    }

    public function testCanBeSwitchedOff(): void
    {
        $this->publish('1.1.0');
        self::assertStringContainsString('Look for updates', $this->open('/admin/?page=settings&'));
        file_put_contents(self::$dir . '/config.php', "<?php return ['updates' => false];");

        self::assertStringNotContainsString('Look for updates', $this->open('/admin/?page=settings&'));
        foreach (['search-update', 'install-update', 'finish-update'] as $step) {
            self::assertStringContainsString('message=failed', implode("\n", $this->step($step, ['version' => '1.1.0'])['headers']));
        }
        $this->assertNothingChanged();
    }

    #[DataProvider('wrongNames')]
    public function testRefusesWrongNamesOfVersions(string $version): void
    {
        self::assertStringContainsString('message=failed', implode("\n", $this->step('install-update', ['version' => $version])['headers']));
        $this->assertNothingChanged();
    }

    public static function wrongNames(): array
    {
        return [[''], ['../1.1.0'], ['1.1.0/..'], ["1.1.0\n"], ['dev']];
    }

    // --- The admin page ---

    private function signUp(): void
    {
        $this->cookie = '';
        $this->open('/admin/?');
        preg_match('/Setup code: (\S+)/', file_get_contents(self::$dir . '/data/setup-code.php'), $code);
        $answer = $this->submit(['code' => $code[1], 'user' => 'admin', 'password' => self::PASSWORD]);
        preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $answer['headers']), $match);
        $this->cookie = $match[1];
    }

    private function open(string $path): string
    {
        return $this->call('GET', $path, headers: ["Cookie: $this->cookie"])['body'];
    }

    private function form(): string
    {
        self::assertSame(1, preg_match('/name="form" value="([^"]+)"/', $this->open('/admin/?page=settings&'), $match));
        return $match[1];
    }

    private function submit(array $fields): array
    {
        return $this->call('POST', '/admin/?page=settings', http_build_query($fields), type: 'application/x-www-form-urlencoded', headers: ["Cookie: $this->cookie"]);
    }

    private function step(string $action, array $fields = []): array
    {
        return $this->submit(['action' => $action, 'form' => $this->form()] + $fields + ['password' => self::PASSWORD]);
    }

    /** Returns the secret of the trial. */
    private function install(string $version): string
    {
        $answer = $this->step('install-update', ['version' => $version]);
        self::assertSame(1, preg_match('/data-trial="(\w{64})"/', $answer['body'], $match), strip_tags($answer['body']));
        self::assertStringContainsString("connect-src 'self'", implode("\n", $answer['headers']));
        return $match[1];
    }

    /** Opens the pages like the script in admin.js. */
    private function finish(string $secret): array
    {
        $works = true;
        foreach (self::PAGES as $page) {
            $works = $this->call('GET', "{$page}trial=$secret", headers: str_starts_with($page, '/admin/') ? ["Cookie: $this->cookie"] : [])['status'] < 500 && $works;
        }
        return $this->step('finish-update', ['works' => $works ? 'yes' : 'no']);
    }

    /** Like a version from before the recipes, which does not know their pages. */
    private function oldPages(string $secret): void
    {
        foreach (preg_grep('/recipes/', self::PAGES, PREG_GREP_INVERT) as $page) {
            self::assertLessThan(500, $this->call('GET', "{$page}trial=$secret", headers: ["Cookie: $this->cookie"])['status']);
        }
        $this->step('finish-update', ['works' => 'yes']);
    }

    // --- Files outside of the versions ---

    /** @return array<string, string> */
    private static function entries(): array
    {
        return require dirname(__DIR__, 2) . '/app/versions/dev/src/entries.php';
    }

    /** As if an older version had been installed. */
    private function changeEntries(): void
    {
        unlink(self::$dir . '/api/recipes.php');
        self::delete(self::$dir . '/recipes');
        file_put_contents(self::$dir . '/start.php', "\n// older\n", FILE_APPEND);
    }

    /** @return list<string> */
    private function differentEntries(): array
    {
        return array_keys(array_filter(self::entries(), fn ($content, $path) => @file_get_contents(self::$dir . "/$path") !== $content, ARRAY_FILTER_USE_BOTH));
    }

    private function lockFolder(string $name): void
    {
        chmod(self::$dir . "/$name", 0500);
        if (is_writable(self::$dir . "/$name")) {
            self::markTestSkipped('root may write everywhere.');
        }
    }

    // --- Files of the application ---

    private function runVersion(string $version): void
    {
        self::copy(self::$source, self::$dir . "/versions/$version");
        self::setVersion(self::$dir . "/versions/$version/src/app.php", $version);
        file_put_contents(self::$dir . '/current.php', "<?php exit; ?>\n$version\n");
    }

    private function active(): string
    {
        return trim(file(self::$dir . '/current.php')[1]);
    }

    private function versions(): array
    {
        return array_map(basename(...), glob(self::$dir . '/versions/*'));
    }

    private function remains(): array
    {
        return preg_grep('#/(tmp-|trial)#', glob(self::$dir . '/data/*'));
    }

    private function assertNothingChanged(string $version = '1.0.0'): void
    {
        self::assertSame($version, $this->active());
        self::assertContains($version, $this->versions());
        self::assertSame([], preg_grep('/^(tmp-|1\.1\.0$)/', $this->versions()));
        self::assertSame([], $this->remains());
        self::assertFileDoesNotExist(self::$dir . '/current-new.php');
    }

    // --- What GitHub delivers ---

    /**
     * @param array<string, string> $files changed files, they are part of the seal
     * @param array<string, string> $change changed texts in the description, they are part of the seal
     */
    private function publish(string $version, array $files = [], array $change = [], bool $isLatest = true, ?string $address = null): void
    {
        $address ??= $version;
        $folder = self::$hub . "/releases/download/v$address";
        @mkdir($folder, recursive: true);
        $text = "pass-the-list update 1\nversion $version\ncommit " . str_repeat('0', 40) . "\nphp 8.1\n";
        $zip = new ZipArchive();
        $zip->open("$folder/pass-the-list-v$address.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (self::files(self::$source) as $path) {
            $content = $files[$path] ?? file_get_contents(self::$source . "/$path");
            $content = $path === 'src/app.php' ? preg_replace("/VERSION = '.*?'/", "VERSION = '$version'", $content) : $content;
            $zip->addFromString("pass-the-list/versions/$version/$path", $content);
            $text .= 'file ' . hash('sha384', $content) . " $path\n";
        }
        $zip->close();
        foreach (['start.php', 'admin/index.php', 'api/lists.php', 'assets/index.php', 'lists/index.php'] as $path) {
            $text .= 'entry ' . hash_file('sha384', dirname(__DIR__, 2) . "/app/$path") . " $path\n";
        }
        $text = strtr($text, $change);
        file_put_contents("$folder/update.txt", $text);
        file_put_contents("$folder/update.sig", self::sign(self::$seal, $text));
        if ($isLatest) {
            @mkdir(self::$hub . '/releases/latest');
            @unlink(self::$hub . '/releases/latest/download');
            symlink($folder, self::$hub . '/releases/latest/download');
        }
        $entries = array_map(fn ($path) => '<entry><link rel="alternate" type="text/html" href="' . self::$hubBase . '/releases/tag/' . basename($path) . '"/></entry>', glob(self::$hub . '/releases/download/*'));
        file_put_contents(self::$hub . '/releases.atom', '<feed>' . implode("\n", $entries) . '<entry>/releases/tag/v99.0.0</entry></feed>');
    }

    private function publishList(int $number, ?OpenSSLAsymmetricKey $key = null, string $lines = '', ?OpenSSLAsymmetricKey $signedBy = null): void
    {
        $text = "pass-the-list keys 1\nnumber $number\ndate 2027-01-31\nkey " . self::publicKey($key ?? self::$seal) . "\n$lines";
        @mkdir(self::$hub . '/keys');
        file_put_contents(self::$hub . '/keys/keys.txt', $text);
        file_put_contents(self::$hub . '/keys/keys.sig', self::sign($signedBy ?? self::$reserve, $text));
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
    }

    private static function publicKey(OpenSSLAsymmetricKey $key): string
    {
        return preg_replace('/-----.*?-----|\s/', '', openssl_pkey_get_details($key)['key']);
    }

    private static function fingerprint(OpenSSLAsymmetricKey $key): string
    {
        return hash('sha384', base64_decode(self::publicKey($key)));
    }

    private static function sign(OpenSSLAsymmetricKey $key, string $text): string
    {
        openssl_sign($text, $signature, $key, OPENSSL_ALGO_SHA384);
        return base64_encode($signature) . "\n";
    }

    private static function changeZip(string $file, string $path, ?string $content): void
    {
        $zip = new ZipArchive();
        $zip->open($file);
        $name = "pass-the-list/versions/1.1.0/$path";
        $content === null ? $zip->deleteName($name) : $zip->addFromString($name, $content);
        $zip->close();
    }

    // --- Small helpers ---

    private static function change(string $file, array $texts): void
    {
        $content = file_get_contents($file);
        foreach ($texts as $old => $new) {
            self::assertStringContainsString($old, $content);
            $content = str_replace($old, $new, $content);
        }
        file_put_contents($file, $content);
    }

    private static function setVersion(string $file, string $version): void
    {
        file_put_contents($file, preg_replace("/VERSION = '.*?'/", "VERSION = '$version'", file_get_contents($file)));
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = substr($file->getPathname(), strlen($folder) + 1);
        }
        sort($files);
        return $files;
    }

    private static function copy(string $from, string $to): void
    {
        foreach (self::files($from) as $path) {
            @mkdir(dirname("$to/$path"), 0700, true);
            copy("$from/$path", "$to/$path");
        }
    }

    private static function delete(string $folder): void
    {
        foreach (array_diff(scandir($folder), ['.', '..']) as $name) {
            is_dir("$folder/$name") && !is_link("$folder/$name") ? self::delete("$folder/$name") : unlink("$folder/$name");
        }
        rmdir($folder);
    }
}
