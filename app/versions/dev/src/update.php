<?php
declare(strict_types=1);

// Updates from the admin page. Only installs what is sealed with a key of the project and newer than what is running.
// Nothing from the network is used before its signature or checksum is verified. How the files are signed: tools/ptl-keys.
//
// 1. prepareUpdate() puts the new version next to the running one.
// 2. The browser opens it with the address of a trial, start.php loads it only for that. passTrial() runs in the new version.
// 3. finishUpdate() switches, or deletes the new version if the trial has failed.
// 4. The admin page of the new version calls placeEntries(), which updates the files outside of the folder "versions".

const KEYS_URL = 'https://raw.githubusercontent.com/hollesse/pass-the-list/main/keys/';
const RELEASES_URL = 'https://github.com/hollesse/pass-the-list/releases/';
const FEED_URL = 'https://github.com/hollesse/pass-the-list/releases.atom';
const UPDATE_PROTOCOL = 'https';
const UPDATE_EXTENSIONS = ['curl', 'openssl', 'zip'];
const MAX_TEXT = 262144;
const MAX_FILE = 5242880;
const MAX_ZIP = 20971520;
const TRIAL_SECONDS = 300;

const VERSION_PATTERN = '\d+\.\d+\.\d+(?:-[0-9a-z]+(?:\.[0-9a-z]+)*)?';
const KEY_PATTERN = 'MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAE[A-Za-z0-9+\/]{128}'; // public key on the curve P-384

/** Stops an update. The message is the name of the text that explains it, $detail is inserted there. */
final class UpdateProblem extends Exception
{
    public function __construct(string $text, public readonly string $detail = '')
    {
        parent::__construct($text);
    }
}

function mayUpdate(): bool
{
    return (bool) config('updates', '1');
}

/** The description of a newer version, or null if there is none. */
function findUpdate(): ?array
{
    checkRequirements();
    $keys = keyList();
    $version = null;
    if (str_contains(VERSION, '-')) { // only those who run a preview get previews
        preg_match_all('~href="' . preg_quote(RELEASES_URL, '~') . 'tag/v(' . VERSION_PATTERN . ')"~', (string) download(FEED_URL), $match);
        foreach ($match[1] as $candidate) {
            $version = $version === null || compareVersions($candidate, $version) > 0 ? $candidate : $version;
        }
        if ($version === null || compareVersions($version, VERSION) <= 0) {
            return null;
        }
    }
    $folder = $version === null ? 'latest/download/' : "download/v$version/";
    $text = download(RELEASES_URL . $folder . 'update.txt');
    if ($text === null) {
        return null; // there are only previews, or a tag without a release
    }
    $update = readUpdate($text);
    if (!$update || ($version !== null && $update['version'] !== $version)) {
        throw new UpdateProblem('updateFalse');
    }
    $isGenuine = in_array($update['version'] . ' ' . hash('sha384', $text), $keys['genuine'], true);
    if (!$isGenuine && !isSigned($keys['key'], (string) download(RELEASES_URL . $folder . 'update.sig'), $text)) {
        throw new UpdateProblem('updateFalse');
    }
    if (compareVersions($update['version'], VERSION) <= 0) {
        return null;
    }
    if (version_compare(PHP_VERSION, $update['php'], '<')) {
        throw new UpdateProblem('updatePhp', $update['php']);
    }
    return $update;
}

/** Checks everything again and unpacks the new version. Returns the secret of its trial. */
function prepareUpdate(string $version): string
{
    $lock = lockUpdate();
    ignore_user_abort(true);
    if (function_exists('set_time_limit')) { // some web hostings do not allow it
        set_time_limit(180);
    }
    removeRemains();
    $update = findUpdate();
    if (!$update || $update['version'] !== $version) {
        throw new UpdateProblem('updateChanged');
    }
    $zip = DATA_DIR . '/tmp-' . bin2hex(random_bytes(16)) . '.zip';
    $folder = ROOT . '/versions/tmp-' . bin2hex(random_bytes(8));
    try {
        if (download(RELEASES_URL . "download/v$version/pass-the-list-v$version.zip", $zip) === null) {
            throw new UpdateProblem('updateOffline');
        }
        unpackUpdate($zip, $folder, $update);
        foreach (changedEntries($folder) as $path => $content) {
            $parent = dirname(ROOT . "/$path");
            if (!is_writable(is_dir($parent) ? $parent : ROOT)) {
                throw new UpdateProblem('updateFtp', $version);
            }
        }
        $target = versionFolder($version);
        deleteFolder($target);
        if (!rename($folder, $target)) {
            throw new UpdateProblem('updateWrite');
        }
    } finally {
        @unlink($zip);
        deleteFolder($folder);
        fclose($lock);
    }
    $secret = bin2hex(random_bytes(32));
    $line = hash('sha256', $secret) . ' ' . (time() + TRIAL_SECONDS) . " $version\n";
    if (file_put_contents(dataFile('trial'), GUARD . $line) !== strlen(GUARD . $line)) {
        removeRemains();
        throw new UpdateProblem('updateWrite');
    }
    return $secret;
}

/** Runs in the new version, for the browser of the admin only. Reads everything that is stored. */
function passTrial(): void
{
    allTokens();
    allLists();
    writeEntry(dataFile('trial-passed'), ['version' => VERSION]);
}

/** Makes the new version the active one if its trial was successful. Returns the version. */
function finishUpdate(bool $works): string
{
    $lock = lockUpdate();
    [, $expires, $version] = trial() ?? throw new UpdateProblem('updateBroken');
    $passed = readEntry(dataFile('trial-passed'))['version'] ?? null;
    if (!$works || $passed !== $version || $expires <= time() || compareVersions($version, VERSION) <= 0) {
        removeRemains();
        throw new UpdateProblem('updateBroken');
    }
    $file = ROOT . '/current.php';
    $new = ROOT . '/current-new.php'; // shows nothing either, should it ever stay there
    $content = "<?php exit; ?>\n$version\n";
    if (@file_put_contents($new, $content) !== strlen($content) || !copyRights($file, $new) || !@rename($new, $file)) {
        @unlink($new);
        removeRemains();
        throw new UpdateProblem('updateWrite');
    }
    @unlink(dataFile('trial'));
    @unlink(dataFile('trial-passed'));
    foreach (versionFolders() as $name => $folder) {
        if (!in_array($name, [$version, basename(dirname(__DIR__))], true)) { // the previous version stays, for going back
            deleteFolder($folder);
        }
    }
    fclose($lock);
    return $version;
}

// --- Files outside of the folder "versions" ---

/**
 * Those that are missing or different, with their right content.
 *
 * @return array<string, string>
 */
function changedEntries(string $folder): array
{
    return array_filter(
        require "$folder/src/entries.php",
        // FTP programs may change the line endings.
        fn ($content, $path) => str_replace("\r\n", "\n", (string) @file_get_contents(ROOT . "/$path")) !== $content,
        ARRAY_FILTER_USE_BOTH,
    );
}

/** What is missing for this version. Empty during a trial and in the repository, where the folder is called "dev". */
function missingEntries(): array
{
    $active = trim((string) (@file(ROOT . '/current.php')[1] ?? ''));
    return $active === VERSION && basename(dirname(__DIR__)) === VERSION ? changedEntries(dirname(__DIR__)) : [];
}

/** Puts them in place, all or none. The settings page tells if that is not possible. */
function placeEntries(): void
{
    if (!missingEntries()) {
        return;
    }
    try {
        $lock = lockUpdate();
    } catch (UpdateProblem) {
        return; // the next request tries again
    }
    $before = [];
    foreach (missingEntries() as $path => $content) {
        $old = @file_get_contents(ROOT . "/$path");
        if (!placeEntry($path, $content)) {
            error_log("pass-the-list: update: cannot write $path");
            foreach ($before as $done => $previous) {
                $previous === false ? @unlink(ROOT . "/$done") : placeEntry($done, $previous);
            }
            break;
        }
        $before[$path] = $old;
    }
    fclose($lock);
}

function placeEntry(string $path, string $content): bool
{
    $file = ROOT . "/$path";
    $folder = dirname($file);
    if (!is_dir($folder) && !(@mkdir($folder, 0777, true) && copyRights(ROOT . '/admin', $folder))) {
        return false;
    }
    $new = "$folder/new-" . basename($file);
    $done = @file_put_contents($new, $content) === strlen($content)
        && copyRights(is_file($file) ? $file : ROOT . '/admin/index.php', $new)
        && @rename($new, $file);
    if (!$done) {
        @unlink($new);
    } elseif (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    return $done;
}

// --- What is signed ---

/**
 * The newest list of valid keys. The highest number is remembered, so nobody can bring back a list from before a key was
 * revoked.
 */
function keyList(): array
{
    $builtIn = trim(file_get_contents(__DIR__ . '/reserve.pub'));
    $known = is_file(dataFile('updates')) ? readEntry(dataFile('updates')) : ['number' => 0, 'builtIn' => '', 'reserve' => ''];
    if (!$known) {
        throw new UpdateProblem('updateKnown');
    }
    // A replaced reserve key is remembered too. A version that comes with a different one counts more.
    $reserve = $known['builtIn'] === $builtIn ? $known['reserve'] : $builtIn;
    foreach (explode("\n", (string) download(KEYS_URL . 'handover.txt')) as $line) {
        [$key, $signature] = explode(' ', trim($line)) + [1 => ''];
        if (isSigned($reserve, $signature, "pass-the-list reserve key\n$key\n")) {
            $reserve = $key;
        }
    }
    $text = download(KEYS_URL . 'keys.txt') ?? throw new UpdateProblem('updateOffline');
    $list = readKeyList($text);
    if (!$list || !isSigned($reserve, (string) download(KEYS_URL . 'keys.sig'), $text) || $list['number'] < $known['number']) {
        throw new UpdateProblem('updateFalse');
    }
    if (!writeEntry(dataFile('updates'), ['number' => $list['number'], 'builtIn' => $builtIn, 'reserve' => $reserve])) {
        throw new UpdateProblem('updateWrite');
    }
    return $list;
}

function isSigned(string $key, string $signature, string $text): bool
{
    $signature = base64_decode(trim($signature), true);
    if (preg_match('/^' . KEY_PATTERN . '$/D', $key) !== 1 || !$signature) {
        return false;
    }
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($key, 64, "\n") . "-----END PUBLIC KEY-----\n";
    return openssl_verify($text, $signature, $pem, OPENSSL_ALGO_SHA384) === 1;
}

/** @return ?array{number: int, key: string, genuine: list<string>} */
function readKeyList(string $text): ?array
{
    $pattern = '/^pass-the-list keys 1\nnumber ([1-9]\d{0,5})\ndate [\d-]+\nkey (' . KEY_PATTERN . ')\n'
        . '((?:revoked [0-9a-f]{96}\n|genuine ' . VERSION_PATTERN . ' [0-9a-f]{96}\n)*)$/D';
    if (preg_match($pattern, $text, $match) !== 1) {
        return null;
    }
    preg_match_all('/^genuine (.+)$/m', $match[3], $genuine);
    $isRevoked = str_contains($match[3], 'revoked ' . hash('sha384', base64_decode($match[2])) . "\n");
    return $isRevoked ? null : ['number' => (int) $match[1], 'key' => $match[2], 'genuine' => $genuine[1]];
}

/**
 * The lines with "entry" are only for versions up to 0.1.0-alpha.6, which cannot replace these files.
 *
 * @return ?array{version: string, php: string, files: array<string, string>}
 */
function readUpdate(string $text): ?array
{
    $pattern = '/^pass-the-list update 1\nversion (' . VERSION_PATTERN . ')\ncommit [0-9a-f]{40}\nphp (\d+\.\d+)\n'
        . '((?:(?:file|entry) [0-9a-f]{96} [A-Za-z0-9._\/-]+\n)+)$/D';
    if (preg_match($pattern, $text, $match) !== 1) {
        return null;
    }
    $files = [];
    foreach (explode("\n", trim($match[3])) as $line) {
        [$kind, $hash, $path] = explode(' ', $line);
        if (array_intersect(['', '.', '..'], explode('/', $path))) {
            return null;
        }
        if ($kind === 'file') {
            $files[$path] = $hash;
        }
    }
    return ['version' => $match[1], 'php' => $match[2], 'files' => $files];
}

/** Compares versions as defined by Semantic Versioning, so 1.0.0-alpha.10 is newer than 1.0.0-alpha.9 and older than 1.0.0. */
function compareVersions(string $a, string $b): int
{
    [$mainA, $previewA] = explode('-', $a, 2) + [1 => ''];
    [$mainB, $previewB] = explode('-', $b, 2) + [1 => ''];
    if ($mainA !== $mainB) {
        return array_map('intval', explode('.', $mainA)) <=> array_map('intval', explode('.', $mainB));
    }
    if ($previewA === '' || $previewB === '') {
        return ($previewA === '') <=> ($previewB === '');
    }
    [$partsA, $partsB] = [explode('.', $previewA), explode('.', $previewB)];
    foreach ($partsA as $i => $part) {
        $other = $partsB[$i] ?? null;
        if ($other === null) {
            return 1;
        }
        $order = match (true) {
            ctype_digit($part) && ctype_digit($other) => (int) $part <=> (int) $other,
            ctype_digit($part) !== ctype_digit($other) => ctype_digit($part) ? -1 : 1,
            default => strcmp($part, $other) <=> 0,
        };
        if ($order !== 0) {
            return $order;
        }
    }
    return count($partsA) <=> count($partsB);
}

// --- Files and network ---

/** Explains what is missing on the web hosting, before anything is downloaded. */
function checkRequirements(): void
{
    $missing = array_filter(UPDATE_EXTENSIONS, fn ($name) => !extension_loaded($name));
    if ($missing) {
        throw new UpdateProblem('updateExtensions', implode(', ', $missing));
    }
    foreach (['', '/current.php', '/versions', '/data'] as $path) {
        if (!is_writable(ROOT . $path)) {
            throw new UpdateProblem('updateWrite');
        }
    }
    $free = function_exists('disk_free_space') ? @disk_free_space(ROOT) : false;
    if ($free !== false && $free < 2 * MAX_ZIP) {
        throw new UpdateProblem('updateSpace');
    }
}

/** Returns the content, or '' if it goes into $file. Null if the address does not exist. */
function download(string $url, ?string $file = null): ?string
{
    $target = $file === null ? null : fopen($file, 'x');
    if ($target === false) {
        throw new UpdateProblem('updateWrite');
    }
    $content = '';
    $size = 0;
    $max = $file === null ? MAX_TEXT : MAX_ZIP;
    $curl = curl_init($url);
    $protocol = UPDATE_PROTOCOL === 'https' ? CURLPROTO_HTTPS : CURLPROTO_HTTP;
    curl_setopt_array($curl, [
        CURLOPT_PROTOCOLS => $protocol,
        CURLOPT_REDIR_PROTOCOLS => $protocol,
        CURLOPT_FOLLOWLOCATION => true, // GitHub keeps the files of a release on another server
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $file === null ? 20 : 120,
        CURLOPT_USERAGENT => 'pass-the-list',
        CURLOPT_FAILONERROR => true,
        CURLOPT_WRITEFUNCTION => function ($curl, string $part) use (&$content, &$size, $max, $target): int {
            $size += strlen($part);
            if ($size > $max) {
                return 0; // stops the download
            }
            if ($target) {
                return (int) fwrite($target, $part);
            }
            $content .= $part;
            return strlen($part);
        },
    ]);
    $done = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($target) {
        fclose($target);
    }
    if ($status === 404) {
        return null;
    }
    if ($done === false || $status !== 200) {
        error_log('pass-the-list: update: ' . $url . ': ' . (curl_error($curl) ?: "status $status"));
        throw new UpdateProblem('updateOffline');
    }
    return $content;
}

/** Writes the files that the signed description names, and only if their content is the right one. Everything else in the ZIP is ignored. */
function unpackUpdate(string $file, string $folder, array $update): void
{
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::RDONLY) !== true) {
        throw new UpdateProblem('updateFalse');
    }
    $current = dirname(__DIR__);
    foreach ($update['files'] as $path => $hash) {
        $content = $zip->getFromName("pass-the-list/versions/{$update['version']}/$path", MAX_FILE);
        if ($content === false || hash('sha384', $content) !== $hash) {
            throw new UpdateProblem('updateFalse');
        }
        $target = "$folder/$path";
        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0777, true)) {
            throw new UpdateProblem('updateWrite');
        }
        if (@file_put_contents($target, $content) !== strlen($content) || !copyRights("$current/admin.php", $target)) {
            throw new UpdateProblem('updateWrite');
        }
        for ($part = dirname($target); strlen($part) >= strlen($folder); $part = dirname($part)) {
            copyRights($current, $part);
        }
    }
    $zip->close();
}

/** The same rights as a file that was uploaded, because the application creates private files otherwise. */
function copyRights(string $from, string $to): bool
{
    return @chmod($to, fileperms($from) & 0777);
}

/** @return resource */
function lockUpdate()
{
    $lock = @fopen(dataFile('update-lock'), 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new UpdateProblem($lock ? 'updateBusy' : 'updateWrite');
    }
    return $lock;
}

/** @return ?array{0: string, 1: int, 2: string} hash of the secret, time when the trial ends, version */
function trial(): ?array
{
    $line = substr((string) @file_get_contents(dataFile('trial')), strlen(GUARD));
    return preg_match('/^([a-f0-9]{64}) (\d+) (' . VERSION_PATTERN . ')$/', $line, $match) === 1 ? [$match[1], (int) $match[2], $match[3]] : null;
}

/** Deletes what an interrupted or failed update has left. */
function removeRemains(): void
{
    $version = trial()[2] ?? null;
    if ($version !== null && $version !== basename(dirname(__DIR__))) {
        deleteFolder(versionFolder($version));
    }
    @unlink(dataFile('trial'));
    @unlink(dataFile('trial-passed'));
    array_map(deleteFolder(...), glob(ROOT . '/versions/tmp-*') ?: []);
    array_map('unlink', glob(DATA_DIR . '/tmp-*.zip') ?: []);
}

function versionFolder(string $version): string
{
    return ROOT . "/versions/$version";
}

/** @return array<string, string> folders by version */
function versionFolders(): array
{
    $folders = [];
    foreach (glob(ROOT . '/versions/*', GLOB_ONLYDIR) ?: [] as $folder) {
        if (preg_match('/^' . VERSION_PATTERN . '$/D', basename($folder))) {
            $folders[basename($folder)] = $folder;
        }
    }
    return $folders;
}

function deleteFolder(string $folder): void
{
    if (!is_dir($folder) || is_link($folder)) {
        return;
    }
    foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $name) {
        $path = "$folder/$name";
        is_dir($path) && !is_link($path) ? deleteFolder($path) : @unlink($path);
    }
    @rmdir($folder);
}
