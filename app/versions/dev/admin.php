<?php
declare(strict_types=1);

// The admin page: setup and sign-in, then the pages for lists, API tokens and settings.
// This file decides what happens, src/admin.php builds the pages.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/page.php';
require __DIR__ . '/src/admin.php';
require __DIR__ . '/src/docs.php';
require __DIR__ . '/src/update.php';

if (isAdminOff()) {
    sendMessage(404, text('off'), text('offText'), '../');
}
if (!isSafeConnection()) {
    sendMessage(403, text('unsafe'), text('unsafeText'), '../');
}
if (in_array($_GET['language'] ?? null, LANGUAGES, true)) {
    sendCookie('pass-the-list-language', $_GET['language'], time() + 31536000);
    header('Location: ' . currentUrl(), true, 303);
    exit;
}
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
    sendMessage(403, text('failed'), text('failedText'), '../'); // sent by another website
}

$account = account();
if (!$account) {
    setup($isPost);
}
$session = session($account);
if (!$session) {
    login($account, $isPost);
}
if ($isPost) {
    if (!hash_equals(formToken($session), field('form'))) {
        redirect('failed');
    }
    act($session);
}
if (isset($_GET['trial'])) {
    passTrial();
}
if (isset($_GET['file'])) {
    $_GET['file'] === 'openapi.yaml' ? sendOpenApi() : sendAsset($_GET['file'], ADMIN_ASSETS);
}
if (page() === 'edit') {
    showEditor($session);
}
showPage($session, page());

function field(string $name): string
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

/** Back to the same page, so that reloading does not send a form again. */
function redirect(string $message = '', ?string $page = null): never
{
    header('Location: ' . pageUrl($page ?? page(), $message), true, 303);
    exit;
}

function setup(bool $isPost): never
{
    $code = setupCode();
    if ($code === null) {
        sendMessage(500, text('readOnly'), text('readOnlyText'), '../');
    }
    $user = shortText(field('user'), 60);
    $password = field('password');
    $error = null;
    if ($isPost && isset($_POST['code'])) {
        // The whole line of the file is fine too.
        $given = preg_replace('/^.*:|[^a-f0-9]/s', '', strtolower(field('code')));
        $error = match (true) {
            !mayTry() => 'tooMany',
            !hash_equals(str_replace('-', '', $code), $given) => 'wrongCode',
            $user === null || !isPasswordAllowed($password) => 'badAccount',
            default => null,
        };
        if ($error === null) {
            forgetAttempts();
            $account = createAccount($user, $password);
            $account && startSession($account);
            redirect($account ? '' : 'failed');
        }
    }
    $t = texts();
    $name = h((string) $user);
    $min = MIN_PASSWORD;
    sendForm('setup', $error, <<<HTML
    <label class="field">{$t['code']}<input name="code" required autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxx-xxxx-xxxx-xxxx" aria-describedby="code"></label>
    <p class="note" id="code">{$t['codeText']}</p>
    <label class="field">{$t['user']}<input name="user" value="$name" required maxlength="60" autocomplete="username" autocapitalize="none" spellcheck="false"></label>
    <label class="field">{$t['password']}<input name="password" type="password" required minlength="$min" autocomplete="new-password" aria-describedby="password"></label>
    <p class="note" id="password">{$t['passwordText']}</p>
    HTML);
}

function login(array $account, bool $isPost): never
{
    $error = null;
    if ($isPost && isset($_POST['user'])) { // otherwise a form of an expired session
        if (!mayTry()) {
            $error = 'tooMany';
        } elseif (!isAccount($account, field('user'), field('password'))) {
            $error = 'wrongLogin';
            error_log('pass-the-list: failed sign-in from ' . clientAddress($_SERVER, config('ipHeader')));
        } else {
            forgetAttempts();
            startSession($account);
            redirect();
        }
    }
    if ($isPost && field('action') === 'save-list') {
        $error = 'signInAgain'; // the script has kept the entries
    }
    $t = texts();
    $name = h(field('user'));
    sendForm('signIn', $error, <<<HTML
    <label class="field">{$t['user']}<input name="user" value="$name" required autocomplete="username" autocapitalize="none" spellcheck="false"></label>
    <label class="field">{$t['password']}<input name="password" type="password" required autocomplete="current-password"></label>
    HTML);
}

/** Carries out what a form asks for. */
function act(string $session): never
{
    switch (field('action')) {
        case 'sign-out':
            endSession($session);
            redirect();

        case 'save-list':
            saveEditor($session);

        case 'delete-list':
            redirect(deleteList(field('id')) ? 'listDeleted' : 'failed');

        case 'delete-token':
            redirect(deleteToken(field('id')) ? 'tokenDeleted' : 'failed');

        case 'create-token':
            $name = shortText(field('name'), 60);
            $days = field('days');
            $valid = $name !== null && in_array($days, array_map('strval', TOKEN_DAYS), true);
            $token = $valid ? createToken($name, (int) $days) : null;
            if ($token === null) {
                redirect('failed');
            }
            showPage($session, 'tokens', $token); // without a redirect, because the token is not stored anywhere

        case 'search-update':
        case 'install-update':
        case 'finish-update':
            mayUpdate() ? update($session, field('action')) : redirect('failed');

        case 'switch-off':
            redirect(switchAdminOff() ? '' : 'failed');

        default:
            redirect('failed');
    }
}

/** The steps of an update, see src/update.php. Every step shows the settings page with the next one. */
function update(string $session, string $step): never
{
    $version = preg_match('/^' . VERSION_PATTERN . '$/D', field('version')) ? field('version') : null;
    try {
        if ($step === 'finish-update') {
            finishUpdate(field('works') === 'yes');
            redirect('updated', 'settings');
        }
        if ($step === 'search-update') {
            $version = findUpdate()['version'] ?? null;
            showPage($session, 'settings', update: $version === null ? ['message' => text('updateNone')] : ['version' => $version]);
        }
        if ($version === null) {
            redirect('failed');
        }
        // Asks for the password again, a session that somebody has taken over is not enough.
        $account = account();
        if (!mayTry()) {
            showPage($session, 'settings', error: 'tooMany', update: ['version' => $version]);
        }
        if (!isAccount($account, $account['user'], field('password'))) {
            showPage($session, 'settings', error: 'wrongPassword', update: ['version' => $version]);
        }
        forgetAttempts();
        showPage($session, 'settings', update: ['version' => $version, 'trial' => prepareUpdate($version)]);
    } catch (UpdateProblem $problem) {
        error_log("pass-the-list: update stopped: {$problem->getMessage()} $problem->detail");
        showPage($session, 'settings', update: ['message' => sprintf(text($problem->getMessage()), $problem->detail), 'isProblem' => true]);
    }
}

/** The page for a new list, or for the one in the address. */
function showEditor(string $session): never
{
    $list = loadList($_GET['id'] ?? null);
    if (!$list && isset($_GET['id'])) {
        redirect('failed', 'lists');
    }
    showPage($session, 'edit', draft: [
        'id' => $list['id'] ?? '',
        'title' => $list['title'] ?? '',
        'items' => $list['items'] ?? [],
        'days' => $list ? 'keep' : '7',
        'expires' => $list['expires'] ?? null,
        'language' => $list['language'] ?? language(),
    ]);
}

/** The items from the form. Lines in the field for new items are split here if that has not happened in the browser. */
function enteredItems(): array
{
    $texts = fn (string $name) => array_map(cleanText(...), array_values((array) ($_POST[$name] ?? [])));
    [$amounts, $notes] = [$texts('amounts'), $texts('notes')];
    $items = [];
    foreach ($texts('names') as $i => $name) {
        $items[] = ['name' => $name, 'amount' => $amounts[$i] ?? '', 'note' => $notes[$i] ?? ''];
    }
    array_push($items, ...array_map(parseLine(...), $texts('items')));
    return array_values(array_filter($items, fn ($item) => implode('', $item) !== ''));
}

/** Stores the list from the form, or shows the form again with an explanation and everything that was entered. */
function saveEditor(string $session): never
{
    $list = loadList(field('id'));
    $items = enteredItems();
    $tooLong = array_filter(['name', 'amount', 'note'], fn ($key) => array_filter(
        array_diff(array_column($items, $key), ['', ...array_column($list['items'] ?? [], $key)]), // merged notes from the API may be longer
        fn ($text) => shortText($text, 200) === null,
    ));
    $title = shortText(field('title'), 120);
    $days = field('days');
    $language = field('language');
    $error = match (true) {
        !$list && field('id') !== '' => 'listGone',
        $title === null || !$items || in_array('', array_column($items, 'name'), true) => 'incomplete',
        count($items) > MAX_ITEMS || $tooLong => 'tooLong',
        !in_array($days, array_map('strval', LIST_DAYS), true) && !($list && $days === 'keep') => 'failed',
        !in_array($language, LANGUAGES, true) => 'failed',
        default => null,
    };
    if ($error !== null) {
        showPage($session, 'edit', draft: [
            'id' => $list['id'] ?? '',
            'title' => field('title'),
            'items' => $items,
            'days' => $days === 'keep' && !$list ? '7' : $days,
            'expires' => $list['expires'] ?? null,
            'language' => $language,
        ], error: $error);
    }

    if ($list) {
        $expires = $days === 'keep' ? $list['expires'] : time() + (int) $days * 86400;
        $done = saveList(['title' => $title, 'items' => $items, 'expires' => $expires, 'language' => $language] + $list);
    } else {
        $done = createList($title, $items, (int) $days * 24, $language) !== null;
    }
    redirect($done ? 'listSaved' : 'failed', 'lists');
}
