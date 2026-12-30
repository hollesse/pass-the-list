<?php
declare(strict_types=1);

// Who may do what: the admin account with its sessions, and the tokens of the API.

const SESSION_IDLE = 3600;
const SESSION_MAX = 28800;
const MAX_ATTEMPTS = 5;
const ATTEMPTS_WINDOW = 900;
const TOKEN_DAYS = [30, 90, 365, 0]; // 0 means no expiry

// --- Account ---

/** The admin account, or null before the setup. A damaged file must never open the setup again. */
function account(): ?array
{
    if (!is_file(dataFile('account'))) {
        return null;
    }
    return readEntry(dataFile('account')) ?? throw new RuntimeException('data/account.php is damaged');
}

/** Creates the account and returns it. Null if there is one already or the folder is not writable. */
function createAccount(string $user, string $password): ?array
{
    $account = ['user' => $user, 'password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])];
    if (!createEntry(dataFile('account'), $account)) {
        return null;
    }
    @unlink(dataFile('setup-code'));
    return $account;
}

function isAccount(array $account, string $user, string $password): bool
{
    // Always checks both, so the duration does not tell whether the user exists.
    $samePassword = password_verify($password, $account['password']);
    return hash_equals(hash('sha256', $account['user']), hash('sha256', $user)) && $samePassword && isPasswordAllowed($password);
}

/** The code that only someone with access to the files can read. Created when the setup is opened. */
function setupCode(): ?string
{
    $file = dataFile('setup-code');
    if ($handle = @fopen($file, 'x')) {
        fwrite($handle, GUARD . 'Setup code: ' . implode('-', str_split(bin2hex(random_bytes(8)), 4)) . "\n");
        fclose($handle);
        // Where PHP runs as another user than the one who uploads files, that user must be able to read the code.
        if (fileowner($file) !== fileowner(DATA_DIR)) {
            chmod($file, 0644);
        }
    }
    return preg_match('/^Setup code: ([a-f0-9-]{19})$/m', (string) @file_get_contents($file), $m) ? $m[1] : null;
}

// --- Sessions ---

/** Id of the current session, or null when nobody is signed in. */
function session(array $account): ?string
{
    $id = $_COOKIE[sessionCookie()] ?? null;
    if (!is_string($id) || preg_match('/^[a-f0-9]{64}$/D', $id) !== 1) {
        return null;
    }
    $file = sessionFile($id);
    $session = readEntry($file);
    if (!$session
        || $session['created'] + SESSION_MAX <= time()
        || filemtime($file) + SESSION_IDLE <= time()
        || !hash_equals($session['account'], hash('sha256', $account['password']))) {
        return null;
    }
    touch($file); // the time of the last activity
    return $id;
}

function startSession(array $account): bool
{
    cleanUp();
    $id = bin2hex(random_bytes(32));
    $session = ['created' => time(), 'account' => hash('sha256', $account['password'])];
    return writeEntry(sessionFile($id), $session) && sendSessionCookie($id, 0);
}

function endSession(string $id): void
{
    @unlink(sessionFile($id));
    sendSessionCookie('', 1);
}

function endAllSessions(): void
{
    array_map('unlink', glob(dataFile('session-*')) ?: []);
}

/** Only the hash is stored, so nobody can take over a session by reading the files. */
function sessionFile(string $id): string
{
    return dataFile('session-' . hash('sha256', $id));
}

function sessionCookie(): string
{
    return (usesHttps() ? '__Secure-' : '') . 'pass-the-list';
}

function sendSessionCookie(string $value, int $expires): bool
{
    return sendCookie(sessionCookie(), $value, $expires);
}

/** Cookies are only sent to the admin page. */
function sendCookie(string $name, string $value, int $expires): bool
{
    return setcookie($name, $value, [
        'expires' => $expires,
        'path' => parse_url(baseUrl(config('baseUrl'), $_SERVER, 1), PHP_URL_PATH) . '/admin/',
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

// --- Limit for sign-in attempts ---

/** Counts an attempt before the password is checked, so parallel requests cannot get around the limit. */
function mayTry(): bool
{
    if (!is_file(attemptsFile())) {
        cleanUp();
    }
    $handle = @fopen(attemptsFile(), 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) {
        return false;
    }
    $attempts = json_decode(substr((string) stream_get_contents($handle), strlen(GUARD)), true);
    if (!is_array($attempts) || $attempts['until'] <= time()) {
        $attempts = ['count' => 0, 'until' => time() + ATTEMPTS_WINDOW];
    }
    $allowed = $attempts['count'] < MAX_ATTEMPTS;
    if ($allowed) {
        $attempts['count']++;
        ftruncate($handle, 0);
        rewind($handle);
        $content = GUARD . json_encode($attempts);
        $allowed = fwrite($handle, $content) === strlen($content); // without a counter nobody may try
    }
    fclose($handle);
    return $allowed;
}

function forgetAttempts(): void
{
    @unlink(attemptsFile());
}

function attemptsFile(): string
{
    return dataFile('attempts-' . hash('sha256', network(clientAddress($_SERVER, config('ipHeader')))));
}

/** Deletes sessions, counters and remains of interrupted requests. */
function cleanUp(): void
{
    foreach (['session-*' => SESSION_IDLE, 'attempts-*' => ATTEMPTS_WINDOW, 'tmp-*' => 60, 'pass-*' => PASS_SECONDS] as $files => $seconds) {
        foreach (glob(dataFile($files)) ?: [] as $file) {
            if (@filemtime($file) + $seconds <= time()) {
                @unlink($file);
            }
        }
    }
}

// --- Tokens ---

/** Creates a token and returns it. This is the only time it is known, the file only holds its hash. */
function createToken(string $name, int $days): ?string
{
    $token = 'ptl_' . bin2hex(random_bytes(24));
    $file = tokenFile(hash('sha256', $token));
    $entry = ['name' => $name, 'created' => time(), 'expires' => $days === 0 ? null : time() + $days * 86400];
    if (!writeEntry($file, $entry)) {
        return null;
    }
    touch($file, $entry['created'] - 1); // the time of the last use, so far before the creation
    return $token;
}

/** All tokens, newest first, including expired ones. The file time is the last use, so restoring a backup can change it. */
function allTokens(): array
{
    $tokens = [];
    foreach (glob(tokenFile('*')) ?: [] as $file) {
        if ($token = readEntry($file)) {
            $used = filemtime($file);
            $tokens[] = $token + [
                'id' => substr(basename($file, '.php'), strlen('token-')),
                'used' => $used >= $token['created'] ? $used : null,
            ];
        }
    }
    usort($tokens, fn ($a, $b) => $b['created'] <=> $a['created']);
    return $tokens;
}

function deleteToken(string $id): bool
{
    return preg_match('/^[a-f0-9]{64}$/D', $id) === 1 && @unlink(tokenFile($id));
}

/** Checks the token of an API request and remembers when it was last used. */
function hasValidToken(): bool
{
    $token = bearerToken($_SERVER);
    $file = $token === null ? null : tokenFile(hash('sha256', $token));
    $entry = $file === null ? null : readEntry($file);
    // A token without the field "expires" is damaged and not valid.
    if (!$entry || !array_key_exists('expires', $entry) || ($entry['expires'] !== null && $entry['expires'] <= time())) {
        return false;
    }
    @touch($file);
    return true;
}

function tokenFile(string $id): string
{
    return dataFile("token-$id");
}

// --- Switching off the admin page ---

function isAdminOff(): bool
{
    return file_exists(dataFile('admin-off'));
}

/** There is no way back over the web: only deleting the file switches the admin page on again. */
function switchAdminOff(): bool
{
    $done = writeEntry(dataFile('admin-off'), []);
    endAllSessions();
    return $done;
}
