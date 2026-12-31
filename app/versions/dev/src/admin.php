<?php
declare(strict_types=1);

// Builds the pages of the admin area. Everything they do is in ../admin.php.

const PAGES = ['lists', 'recipes', 'tokens', 'api', 'settings'];
// Pages that are not in the menu, with the one they belong to.
const SUBPAGES = ['edit' => 'lists', 'recipe' => 'recipes', 'edit-recipe' => 'recipes', 'shopping' => 'recipes'];
const LIST_DAYS = [1, 3, 7, 14, 30];

/** The page that is asked for: "lists" unless the address names another one. */
function page(): string
{
    return in_array($_GET['page'] ?? null, [...PAGES, ...array_keys(SUBPAGES)], true) ? $_GET['page'] : PAGES[0];
}

function pageUrl(string $page, string $message = '', string $id = ''): string
{
    $query = http_build_query(array_filter(['page' => $page === PAGES[0] ? '' : $page, 'id' => $id, 'message' => $message]), '', '&');
    return './' . ($query === '' ? '' : "?$query");
}

/** The address of the page that is open. */
function currentUrl(string $message = ''): string
{
    $id = $_GET['id'] ?? null;
    return pageUrl(page(), $message, isset(SUBPAGES[page()]) && isListId($id) ? $id : '');
}

/** Changes the language of the admin page. */
function languageMenu(): string
{
    $current = language();
    $label = h(text('language'));
    $links = implode('', array_map(function (string $code) use ($current): string {
        $url = h(currentUrl() . (str_contains(currentUrl(), '?') ? '&' : '?') . "language=$code");
        $name = LANGUAGE_NAMES[$code];
        $mark = $code === $current ? ' aria-current="true"' : '';
        return "<a href=\"$url\" lang=\"$code\" hreflang=\"$code\" aria-label=\"$name\"$mark>" . flag($code) . "$code</a>";
    }, LANGUAGES));
    return "<details class=\"lang\"><summary aria-label=\"$label: $current\">" . flag($current) . "$current</summary><div>$links</div></details>";
}

function flag(string $language): string
{
    return '<img src="' . asset('../', "flag-$language.svg") . "\" alt=\"\" width=\"21\" height=\"14\">";
}

/** The page for setup and sign-in: title, error, fields and a button. */
function sendForm(string $key, ?string $error, string $fields): never
{
    $t = texts();
    $brand = brand('../');
    $languages = languageMenu();
    $bag = asset('../', 'bag.svg');
    $message = $error === null ? '' : "<p class=\"message\" role=\"alert\">{$t[$error]}</p>";
    if ($error === 'tooMany') {
        header('Retry-After: ' . ATTEMPTS_WINDOW);
    }
    sendPage(match ($error) { null => 200, 'tooMany' => 429, default => 403 }, text($key) . ' · Pass the List', '../', <<<HTML
    <main class="band sun fill">
      <div class="nav">$brand$languages</div>
      <div class="split top">
        <form class="stack" method="post" action="./">
          <h1>{$t[$key]}</h1>
          $message
          $fields
          <div class="actions"><button class="button primary wide">{$t["{$key}Button"]}</button></div>
        </form>
        <img class="art wide-only" src="$bag" width="540" height="500" alt="">
      </div>
    </main>
    HTML);
}

/**
 * @param ?string $newToken shown once on the page "tokens"
 * @param ?array $draft content of the form on the pages "edit" and "edit-recipe", or the recipe on the page "recipe"
 * @param array $update result of a step on the page "settings"
 */
function showPage(string $session, string $page, ?string $newToken = null, ?array $draft = null, ?string $error = null, array $update = []): never
{
    $t = texts();
    $hidden = '<input type="hidden" name="form" value="' . formToken($session) . '">';
    $message = $error ?? $_GET['message'] ?? null;
    $message = $error !== null || in_array($message, ['listSaved', 'listDeleted', 'recipeSaved', 'recipeDeleted', 'recipeShared', 'recipePrivate', 'tokenDeleted', 'updated', 'failed'], true)
        ? '<p class="message" role="' . ($error !== null || $message === 'failed' ? 'alert' : 'status') . "\">{$t[$message]}</p>"
        : '';
    $content = match ($page) {
        'lists' => listsPage(),
        'tokens' => tokensPage($hidden, $newToken),
        'api' => apiPage(),
        'settings' => settingsPage($hidden, $update),
        'edit' => editPage($hidden, $draft),
        'recipes' => recipesPage(),
        'recipe' => recipePage($hidden, $draft, $message),
        'edit-recipe' => editRecipePage($hidden, $draft),
        'shopping' => shoppingPage($hidden),
    };
    $dialogs = ['lists' => 'delete-list', 'tokens' => 'delete-token', 'settings' => 'switch-off', 'recipe' => 'delete-recipe'];
    $dialog = isset($dialogs[$page]) ? confirmation($dialogs[$page], $hidden, pageUrl(SUBPAGES[$page] ?? $page)) : '';

    $links = implode('', array_map(
        fn ($name) => '<a href="' . pageUrl($name) . '"' . ($name === (SUBPAGES[$page] ?? $page) ? ' aria-current="page"' : '') . ">{$t[$name]}</a>",
        PAGES,
    ));
    $message = $page === 'recipe' ? '' : $message; // stands next to the buttons there
    $brand = brand('../');
    $icon = MENU_ICON;
    $languages = languageMenu();

    $isNew = ($draft['id'] ?? null) === '';
    $heading = match (true) {
        $page === 'recipe' => '', // stands on the receipt
        $isNew => '<h1>' . $t[$page === 'edit' ? 'newList' : 'newRecipe'] . '</h1>',
        default => "<h1>$t[$page]</h1>",
    };
    $band = $page === 'recipe' ? 'band sun slim' : 'band slim';

    sendPage($error === null ? 200 : 422, text($page) . ' · Pass the List', '../', <<<HTML
    <header class="band sun tight">
      <nav class="nav bar" aria-label="{$t['admin']}">$brand
        <button class="menu-button" type="button" aria-expanded="false" aria-controls="menu" aria-label="{$t['menu']}">$icon</button>
        <div class="menu" id="menu">$links
          <form method="post" action="./">$hidden<button class="button" name="action" value="sign-out">{$t['signOut']}</button></form>
        </div>
        $languages
      </nav>
    </header>
    <main class="$band stack">
      $heading
      $message
      $content
    </main>
    $dialog
    HTML, implode('', array_map(
        fn ($script) => '<script src="' . asset('../', "$script.js") . "\" defer></script>\n",
        ['share', 'admin', ...($page === 'api' ? ['api'] : [])],
    )), sendsRequests: $page === 'api' || isset($update['trial']));
}

function listsPage(): string
{
    $t = texts();
    $base = baseUrl(config('baseUrl'), $_SERVER, 1);
    $new = pageUrl('edit');
    $lists = entries(array_map(function (array $list) use ($base, $t): string {
        $info = array_map(h(...), describeList($list, $base));
        return entry(
            "<a href=\"{$info['url']}\">{$info['title']}</a>",
            h(summary($list)),
            shareButton($list['title'], $info['url'])
                . "<a class=\"button\" href=\"./?page=edit&amp;id={$info['id']}\">{$t['change']}</a>"
                . deleteButton('delete-list', $info['id'], $info['title']),
        );
    }, allLists()), $t['noLists']);
    return "<div class=\"actions\"><a class=\"button primary\" href=\"$new\">{$t['newList']}</a></div>\n$lists";
}

/** The page for a new list or for changing one. */
function editPage(string $hidden, array $draft): string
{
    $t = texts();
    $id = h($draft['id']);
    $title = h($draft['title']);
    $action = h(pageUrl('edit', id: $draft['id']));
    $options = $draft['expires'] === null ? '' : '<option value="keep">'
        . h(sprintf(text('keep'), remainingTime($draft['expires'] - time(), language()))) . '</option>';
    foreach (LIST_DAYS as $days) {
        $selected = $draft['days'] === (string) $days ? ' selected' : '';
        $options .= "<option value=\"$days\"$selected>" . h(dayCount($days, language())) . '</option>';
    }
    $languages = languageField($draft['language']);
    $items = itemLines($draft['items'], ['items', 'item', 'newItem', 'itemsText', 'tooLong']);
    $pattern = h(linePattern());
    return <<<HTML
    <form class="stack" method="post" action="$action" data-editor="edit" data-pattern="$pattern">
      <p class="message" role="status" data-restored hidden>{$t['restored']}</p>
      $hidden<input type="hidden" name="id" value="$id">
      <label class="field">{$t['title']}<input name="title" value="$title" required maxlength="120" autocomplete="off" placeholder="{$t['titleExample']}"></label>
      $items
      <div class="row">
        <label class="field">{$t['availableFor']}<select name="days">$options</select></label>
        $languages
      </div>
      <div class="actions"><button class="button primary" name="action" value="save-list">{$t['save']}</button><a class="button" href="./">{$t['cancel']}</a></div>
    </form>
    HTML;
}

/**
 * The items of a list or recipe, with a field for new ones. The script splits what is typed or pasted there.
 *
 * @param array $keys texts: heading, name of an item, label and hint of the field for new ones, error for too many
 */
function itemLines(array $items, array $keys): string
{
    $t = texts();
    [$heading, $name, $new, $hint, $tooMany] = $keys;
    $rows = implode("\n", array_map(fn ($item) => editRow($item, $name), $items));
    $template = editRow(['amount' => '', 'name' => '', 'note' => ''], $name);
    $max = MAX_ITEMS;
    return <<<HTML
    <div class="lines" data-lines="items" data-max="$max" data-too-many="{$t[$tooMany]}">
        <h2 class="label" id="items">{$t[$heading]}</h2>
        <div class="heads" aria-hidden="true"><span>{$t['amount']}</span><span>{$t[$name]}</span><span>{$t['note']}</span></div>
        <ul class="rows" aria-labelledby="items">
    $rows
        </ul>
        <div class="add">
          <input name="items[]" maxlength="200" autocomplete="off" enterkeyhint="done" placeholder="{$t['itemExample']}" aria-label="{$t[$new]}" aria-describedby="hint" data-new>
          <button class="button" type="button" data-add>{$t['addItem']}</button>
        </div>
        <p class="note" id="hint">{$t[$hint]}</p>
        <template>$template</template>
      </div>
    HTML;
}

/** What was read from a line, in fields that can be corrected. */
function editRow(array $item, string $name): string
{
    $fields = '';
    foreach (['amount' => 'amount', 'name' => $name, 'note' => 'note'] as $key => $label) {
        $value = h($item[$key]);
        $label = h(text($label));
        $required = $key === 'name' ? ' required' : '';
        $fields .= "<input name=\"{$key}s[]\" value=\"$value\"$required maxlength=\"200\" autocomplete=\"off\" enterkeyhint=\"done\" placeholder=\"$label\" aria-label=\"$label\">";
    }
    $remove = h(text('remove'));
    return "<li>$fields<button class=\"button danger\" type=\"button\" data-remove aria-label=\"$remove\">" . TRASH_ICON . '</button></li>';
}

function stepLines(array $steps): string
{
    $t = texts();
    $rows = implode("\n", array_map(editStep(...), $steps));
    $template = editStep('');
    [$max, $length] = [MAX_STEPS, MAX_STEP];
    return <<<HTML
    <div class="lines" data-lines="steps" data-max="$max" data-too-many="{$t['stepsTooLong']}">
        <h2 class="label" id="steps">{$t['steps']}</h2>
        <ol class="rows texts" role="list" aria-labelledby="steps">
    $rows
        </ol>
        <div class="add">
          <textarea name="steps[]" rows="2" maxlength="$length" enterkeyhint="done" placeholder="{$t['stepExample']}" aria-label="{$t['newStep']}" aria-describedby="steps-hint" data-new></textarea>
          <button class="button" type="button" data-add>{$t['addItem']}</button>
        </div>
        <p class="note" id="steps-hint">{$t['stepsText']}</p>
        <template>$template</template>
      </div>
    HTML;
}

function editStep(string $step): string
{
    $t = texts();
    return "<li><div class=\"card\"><button class=\"grip\" type=\"button\" data-grip title=\"{$t['move']}\" aria-label=\"{$t['move']}\">" . GRIP_ICON . '</button>'
        . "<textarea name=\"steps[]\" rows=\"2\" maxlength=\"" . MAX_STEP . "\" enterkeyhint=\"done\" aria-label=\"{$t['step']}\">" . h($step) . '</textarea>'
        . "<button class=\"button danger\" type=\"button\" data-remove aria-label=\"{$t['remove']}\">" . TRASH_ICON . '</button></div></li>';
}

function tokensPage(string $hidden, ?string $newToken): string
{
    $t = texts();
    $tokens = entries(array_map(function (array $token): string {
        $name = h($token['name']);
        return entry($name, h(tokenSummary($token)), deleteButton('delete-token', $token['id'], $name));
    }, allTokens()), $t['noTokens']);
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
    $action = pageUrl('tokens');
    return <<<HTML
    <p>{$t['tokensText']}</p>
    $new
    <form class="row" method="post" action="$action">
      $hidden
      <label class="field">{$t['name']}<input name="name" required maxlength="60" autocomplete="off" placeholder="{$t['nameExample']}"></label>
      <label class="field">{$t['valid']}<select name="days">$options</select></label>
      <button class="button primary" name="action" value="create-token">{$t['create']}</button>
    </form>
    $tokens
    HTML;
}

function settingsPage(string $hidden, array $update): string
{
    $t = texts();
    $version = sprintf($t['version'], VERSION);
    $updates = mayUpdate() ? updateSection($hidden, $update) : '';
    $missing = missingEntries() ? "<p class=\"message\" role=\"alert\">{$t['updateEntries']}</p>" : '';
    return <<<HTML
    $missing
    $updates
    <h2>{$t['switchOff']}</h2>
    <p>{$t['switchOffText']}</p>
    <div class="actions"><button class="button danger" type="button" data-dialog="switch-off">{$t['switchOffButton']}</button></div>
    <p class="note">$version</p>
    HTML;
}

/** Offers the next step of an update: search, install, or wait for the trial, which the script starts. */
function updateSection(string $hidden, array $update): string
{
    $t = texts();
    $action = pageUrl('settings');
    $version = h($update['version'] ?? '');
    $found = sprintf($t['updateFound'], $version);
    $news = h(RELEASES_URL . 'tag/v' . ($update['version'] ?? ''));
    $step = match (true) {
        isset($update['trial']) => <<<HTML
            <form class="message stack" role="status" method="post" action="$action" data-trial="{$update['trial']}">
              <p>{$t['updateTrial']}</p>
              $hidden<input type="hidden" name="action" value="finish-update"><input type="hidden" name="works">
            </form>
            HTML,
        isset($update['version']) => <<<HTML
            <form class="message stack" method="post" action="$action" data-install="{$t['updateRuns']}">
              <p role="status">$found <a href="$news">{$t['updateNews']}</a></p>
              $hidden<input type="hidden" name="version" value="$version">
              <label class="field">{$t['password']}<input name="password" type="password" required autocomplete="current-password" aria-describedby="update-hint"></label>
              <p class="note" id="update-hint">{$t['updateHint']}</p>
              <div class="actions"><button class="button primary" name="action" value="install-update">{$t['updateInstall']}</button></div>
            </form>
            HTML,
        default => (isset($update['message']) ? '<p class="message" role="' . (isset($update['isProblem']) ? 'alert' : 'status') . '">' . h($update['message']) . '</p>' : '') . <<<HTML
            <form class="actions" method="post" action="$action">$hidden<button class="button" name="action" value="search-update">{$t['updateSearch']}</button></form>
            HTML,
    };
    return "<h2>{$t['updates']}</h2>\n<p>{$t['updatesText']}</p>\n$step";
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
function confirmation(string $action, string $hidden, string $url): string
{
    $t = texts();
    [$key, $label] = [
        'delete-list' => ['askList', TRASH_ICON . $t['delete']],
        'delete-recipe' => ['askRecipe', TRASH_ICON . $t['delete']],
        'delete-token' => ['askToken', TRASH_ICON . $t['delete']],
        'switch-off' => ['askOff', $t['switchOffButton']],
    ][$action];
    return <<<HTML
    <dialog id="$action" aria-labelledby="$action-title">
      <form class="stack" method="post" action="$url">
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
