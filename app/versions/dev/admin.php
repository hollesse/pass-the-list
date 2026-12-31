<?php
declare(strict_types=1);

// The admin page: setup and sign-in, then the pages for lists, recipes, API tokens and settings.
// This file decides what happens, src/admin.php and src/admin-recipes.php build the pages.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/page.php';
require __DIR__ . '/src/recipe.php';
require __DIR__ . '/src/admin.php';
require __DIR__ . '/src/admin-recipes.php';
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
} elseif (mayUpdate()) {
    placeEntries();
}
if (isset($_GET['file'])) {
    $_GET['file'] === 'openapi.yaml' ? sendOpenApi() : sendAsset($_GET['file'], ADMIN_ASSETS);
}
if (page() === 'edit') {
    showEditor($session);
}
if (page() === 'recipe') {
    showRecipe($session);
}
if (page() === 'edit-recipe') {
    showRecipeEditor($session);
}
showPage($session, page());

function field(string $name): string
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

/** Back to the same page, so that reloading does not send a form again. */
function redirect(string $message = '', ?string $page = null): never
{
    header('Location: ' . ($page === null ? currentUrl($message) : pageUrl($page, $message)), true, 303);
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
    if ($isPost && in_array(field('action'), ['save-list', 'save-recipe'], true)) {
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

        case 'save-recipe':
            saveRecipeEditor($session);

        case 'collect-recipes':
            collectRecipes($session);

        case 'share-recipe':
        case 'unshare-recipe':
            $recipe = loadRecipe(field('id'));
            $shared = field('action') === 'share-recipe';
            $done = $recipe && saveRecipe(['shared' => $shared] + $recipe);
            redirect($done ? ($shared ? 'recipeShared' : 'recipePrivate') : 'failed');

        case 'delete-recipe':
            redirect(deleteRecipe(field('id')) ? 'recipeDeleted' : 'failed', 'recipes');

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

/** The page of a recipe, its picture, or the way to Bring!. */
function showRecipe(string $session): never
{
    $recipe = loadRecipe($_GET['id'] ?? null);
    if (!$recipe) {
        redirect('failed', 'recipes');
    }
    if (isset($_GET['image'])) {
        sendImage($recipe['image']);
    }
    if (isset($_GET['bring'])) { // only for private recipes, with an address that works for a few minutes
        $pass = createPass($recipe) ?? redirect('failed');
        $servings = chosenServings($recipe);
        header('Location: ' . bringUrl(recipeUrl($recipe, baseUrl(config('baseUrl'), $_SERVER, 1), $servings, $pass), $servings), true, 303);
        exit;
    }
    showPage($session, 'recipe', draft: $recipe);
}

/** The page for a new recipe, or for the one in the address. */
function showRecipeEditor(string $session): never
{
    $recipe = loadRecipe($_GET['id'] ?? null);
    if (!$recipe && isset($_GET['id'])) {
        redirect('failed', 'recipes');
    }
    showPage($session, 'edit-recipe', draft: [
        'id' => $recipe['id'] ?? '',
        'title' => $recipe['title'] ?? '',
        'items' => $recipe['items'] ?? [],
        'steps' => $recipe['steps'] ?? [],
        'servings' => (string) ($recipe['servings'] ?? DEFAULT_SERVINGS),
        'minutes' => (string) ($recipe['minutes'] ?? ''),
        'language' => $recipe['language'] ?? language(),
        'image' => isset($recipe['image']) ? 'keep' : '',
        'stored' => $recipe['image'] ?? null,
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

/** Too many items, or texts that are too long. Merged notes from the API may be longer, so what is stored may stay. */
function areTooLong(array $items, array $stored): bool
{
    return count($items) > MAX_ITEMS || array_filter(['name', 'amount', 'note'], fn ($key) => array_filter(
        array_diff(array_column($items, $key), ['', ...array_column($stored, $key)]),
        fn ($text) => shortText($text, 200) === null,
    ));
}

/** Stores the list from the form, or shows the form again with an explanation and everything that was entered. */
function saveEditor(string $session): never
{
    $list = loadList(field('id'));
    $items = enteredItems();
    $tooLong = areTooLong($items, $list['items'] ?? []);
    $title = shortText(field('title'), 120);
    $days = field('days');
    $language = field('language');
    $error = match (true) {
        !$list && field('id') !== '' => 'listGone',
        $title === null || !$items || in_array('', array_column($items, 'name'), true) => 'incomplete',
        $tooLong => 'tooLong',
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

/** Stores the recipe from the form, or shows the form again with an explanation and everything that was entered. */
function saveRecipeEditor(string $session): never
{
    $recipe = loadRecipe(field('id'));
    $items = enteredItems();
    $steps = array_values(array_filter(array_map(cleanText(...), array_values((array) ($_POST['steps'] ?? []))), fn ($step) => $step !== ''));
    $title = shortText(field('title'), 120);
    $number = fn (string $name, int $max) => filter_var(field($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
    [$servings, $minutes] = [$number('servings', MAX_SERVINGS), $number('minutes', MAX_MINUTES)];
    $language = field('language');
    // The field contains "keep", nothing, or a new picture in Base64.
    $keeps = field('image') === 'keep';
    $jpeg = $keeps || field('image') === '' ? null : cleanJpeg((string) base64_decode(field('image'), true));
    $error = match (true) {
        !$recipe && field('id') !== '' => 'recipeGone',
        $title === null || !$items || $servings === false || in_array('', array_column($items, 'name'), true) => 'incompleteRecipe',
        areTooLong($items, $recipe['items'] ?? []) => 'recipeTooLong',
        $minutes === false && trim(field('minutes')) !== '' => 'wrongMinutes',
        count($steps) > MAX_STEPS || array_filter($steps, fn ($step) => shortText($step, MAX_STEP) === null) => 'stepsTooLong',
        !$keeps && field('image') !== '' && $jpeg === null => 'pictureFailed',
        !in_array($language, LANGUAGES, true) => 'failed',
        default => null,
    };
    if ($error !== null) {
        showPage($session, 'edit-recipe', draft: [
            'id' => $recipe['id'] ?? '',
            'title' => field('title'),
            'items' => $items,
            'steps' => $steps,
            'servings' => field('servings'),
            'minutes' => field('minutes'),
            'language' => $language,
            'image' => $keeps && isset($recipe['image']) ? 'keep' : ($jpeg === null ? '' : base64_encode($jpeg)),
            'stored' => $recipe['image'] ?? null,
        ], error: $error);
    }

    $old = $recipe['image'] ?? null;
    $image = $keeps ? $old : ($jpeg === null ? null : createImage($jpeg));
    $changes = ['title' => $title, 'items' => $items, 'steps' => $steps, 'servings' => $servings, 'minutes' => $minutes ?: null, 'language' => $language, 'image' => $image];
    $done = $jpeg !== null && $image === null ? false : match (true) {
        $recipe !== null => saveRecipe($changes + $recipe),
        default => ($recipe = createRecipe($changes + ['shared' => false])) !== null,
    };
    if ($image !== $old) {
        deleteImage($done ? $old : $image);
    }
    $done || redirect('failed');
    header('Location: ' . pageUrl('recipe', 'recipeSaved', $recipe['id']), true, 303);
    exit;
}

/** Opens the editor with a new list that contains the items of the chosen recipes. */
function collectRecipes(string $session): never
{
    $recipes = array_values(array_filter(array_map(loadRecipe(...), array_unique(array_filter((array) ($_POST['recipes'] ?? []), is_string(...))))));
    $items = [];
    foreach ($recipes as $recipe) {
        $servings = filter_var($_POST['servings'][$recipe['id']] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_SERVINGS]]);
        if ($servings === false) {
            showPage($session, 'shopping', error: 'noChoice');
        }
        array_push($items, ...scaleItems($recipe, $servings));
    }
    if (!$recipes) {
        showPage($session, 'shopping', error: 'noChoice');
    }
    preg_match('/^.{1,120}/us', implode(', ', array_column($recipes, 'title')), $title);
    $language = $recipes[0]['language'];
    $_GET['page'] = 'edit';
    showPage($session, 'edit', draft: [
        'id' => '',
        'title' => $title[0],
        'items' => shoppingItems($items, $language),
        'days' => '7',
        'expires' => null,
        'language' => $language,
    ]);
}
