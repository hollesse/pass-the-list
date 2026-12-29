<?php
declare(strict_types=1);

// The admin page: setup and sign-in, then lists, API tokens and the switch to turn it off.

require __DIR__ . '/../src/app.php';
require __DIR__ . '/../src/page.php';

if (isAdminOff()) {
    sendMessage(404, text('off'), text('offText'), '../');
}
if (!isSafeConnection()) {
    sendMessage(403, text('unsafe'), text('unsafeText'), '../');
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
showOverview($session);

function field(string $name): string
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

function redirect(string $message = ''): never
{
    header('Location: ./' . ($message === '' ? '' : "?message=$message"), true, 303);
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
        $given = preg_replace('/[^a-f0-9]/', '', strtolower(field('code')));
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
    $max = MAX_PASSWORD;
    sendForm('setup', $error, <<<HTML
    <label class="field">{$t['code']}<input name="code" required autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="xxxx-xxxx-xxxx-xxxx" aria-describedby="code"></label>
    <p class="note" id="code">{$t['codeText']}</p>
    <label class="field">{$t['user']}<input name="user" value="$name" required maxlength="60" autocomplete="username" autocapitalize="none" spellcheck="false"></label>
    <label class="field">{$t['password']}<input name="password" type="password" required minlength="$min" maxlength="$max" autocomplete="new-password" aria-describedby="password"></label>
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
            error_log('bring-import: failed sign-in from ' . clientAddress($_SERVER, config('ipHeader')));
        } else {
            forgetAttempts();
            startSession($account);
            redirect();
        }
    }
    $t = texts();
    $name = h(field('user'));
    sendForm('signIn', $error, <<<HTML
    <label class="field">{$t['user']}<input name="user" value="$name" required autocomplete="username" autocapitalize="none" spellcheck="false"></label>
    <label class="field">{$t['password']}<input name="password" type="password" required autocomplete="current-password"></label>
    HTML);
}

/** The page for setup and sign-in: title, error, fields and a button. */
function sendForm(string $key, ?string $error, string $fields): never
{
    $t = texts();
    $brand = brand('../');
    $message = $error === null ? '' : "<p class=\"message\" role=\"alert\">{$t[$error]}</p>";
    if ($error === 'tooMany') {
        header('Retry-After: ' . ATTEMPTS_WINDOW);
    }
    sendPage(match ($error) { null => 200, 'tooMany' => 429, default => 403 }, text($key) . ' · Bring Import', '../', <<<HTML
    <main class="band sun fill">
      <div class="nav">$brand</div>
      <div class="split top">
        <form class="stack" method="post" action="./">
          <h1>{$t[$key]}</h1>
          $message
          $fields
          <div class="actions"><button class="button primary wide">{$t["{$key}Button"]}</button></div>
        </form>
        <img class="art wide-only" src="../assets/bag.svg" width="540" height="500" alt="">
      </div>
    </main>
    HTML);
}

/** Carries out what a form of the overview asks for. */
function act(string $session): never
{
    switch (field('action')) {
        case 'sign-out':
            endSession($session);
            redirect();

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
            showOverview($session, $token);

        case 'switch-off':
            redirect(switchAdminOff() ? '' : 'failed');

        default:
            redirect('failed');
    }
}

function showOverview(string $session, ?string $newToken = null): never
{
    $t = texts();
    $brand = brand('../');
    $trash = TRASH_ICON;
    $base = baseUrl(config('baseUrl'), $_SERVER, 1);
    $hidden = '<input type="hidden" name="form" value="' . formToken($session) . '">';

    $lists = entries(array_map(function (array $list) use ($t, $base): string {
        $info = array_map(h(...), describeList($list, $base));
        return entry(
            "<a href=\"{$info['url']}\">{$info['title']}</a>",
            h(summary($list)),
            "<a class=\"button\" href=\"{$info['bringUrl']}\">{$t['open']}</a>" . deleteButton('delete-list', $info['id'], $info['title']),
        );
    }, allLists()), $t['noLists']);
    $tokens = entries(array_map(function (array $token): string {
        $name = h($token['name']);
        return entry($name, h(tokenSummary($token)), deleteButton('delete-token', $token['id'], $name));
    }, allTokens()), $t['noTokens']);

    $message = $_GET['message'] ?? null;
    $message = in_array($message, ['listDeleted', 'tokenDeleted', 'failed'], true)
        ? '<p class="message" role="' . ($message === 'failed' ? 'alert' : 'status') . "\">{$t[$message]}</p>"
        : '';
    $new = $newToken === null ? '' : <<<HTML
    <div class="message stack" role="status">
      <p>{$t['newToken']}</p>
      <div class="copy"><code id="token">$newToken</code><button class="button" type="button" data-copy="token" data-done="{$t['copied']}">{$t['copy']}</button></div>
    </div>
    HTML;
    $options = implode('', array_map(
        fn ($days) => "<option value=\"$days\"" . ($days === 365 ? ' selected' : '') . '>' . $t["days$days"] . '</option>',
        TOKEN_DAYS,
    ));
    $dialogs = implode("\n", array_map(fn ($action) => confirmation($action, $hidden), ['delete-list', 'delete-token', 'switch-off']));

    sendPage(200, text('admin') . ' · Bring Import', '../', <<<HTML
    <header class="band sun slim">
      <div class="nav">$brand
        <form method="post" action="./">$hidden<button class="button" name="action" value="sign-out">{$t['signOut']}</button></form>
      </div>
      <h1>{$t['admin']}</h1>
    </header>
    <main class="band slim sections">
    $message
    <section class="stack">
      <h2>{$t['lists']}</h2>
      $lists
    </section>
    <section class="stack">
      <h2>{$t['tokens']}</h2>
      <p>{$t['tokensText']}</p>
      $new
      $tokens
      <form class="row" method="post" action="./">
        $hidden
        <label class="field">{$t['name']}<input name="name" required maxlength="60" autocomplete="off" placeholder="{$t['nameExample']}"></label>
        <label class="field">{$t['valid']}<select name="days">$options</select></label>
        <button class="button primary" name="action" value="create-token">{$t['create']}</button>
      </form>
    </section>
    <section class="stack">
      <h2>{$t['switchOff']}</h2>
      <p>{$t['switchOffText']}</p>
      <div class="actions"><button class="button danger" type="button" data-dialog="switch-off">{$t['switchOffButton']}</button></div>
    </section>
    </main>
    $dialogs
    HTML, "<script src=\"../assets/admin.js\" defer></script>\n");
}

function entries(array $entries, string $empty): string
{
    return $entries ? "<ul class=\"entries\">\n" . implode("\n", $entries) . "\n</ul>" : "<p class=\"note\">$empty</p>";
}

/** All parameters are HTML. */
function entry(string $title, string $note, string $actions): string
{
    return "<li><div><h3>$title</h3><p class=\"note\">$note</p></div><div class=\"actions\">$actions</div></li>";
}

function deleteButton(string $dialog, string $id, string $title): string
{
    $label = TRASH_ICON . h(text('delete'));
    return "<button class=\"button danger\" type=\"button\" data-dialog=\"$dialog\" data-id=\"$id\" data-title=\"$title\">$label</button>";
}

/** Asks before something is deleted or switched off. */
function confirmation(string $action, string $hidden): string
{
    $t = texts();
    [$key, $label] = [
        'delete-list' => ['askList', TRASH_ICON . $t['delete']],
        'delete-token' => ['askToken', TRASH_ICON . $t['delete']],
        'switch-off' => ['askOff', $t['switchOffButton']],
    ][$action];
    return <<<HTML
    <dialog id="$action" aria-labelledby="$action-title">
      <form class="stack" method="post" action="./">
        <h2 id="$action-title">{$t[$key]}</h2>
        <p><b data-name></b></p>
        <p>{$t["{$key}Text"]}</p>
        $hidden<input type="hidden" name="id">
        <div class="actions">
          <button class="button" type="button" data-close autofocus>{$t['cancel']}</button>
          <button class="button danger solid" name="action" value="$action">$label</button>
        </div>
      </form>
    </dialog>
    HTML;
}
