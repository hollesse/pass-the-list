<?php
declare(strict_types=1);

// The admin page: shows all current lists and deletes them.

require __DIR__ . '/../src/app.php';
require __DIR__ . '/../src/page.php';

$status = signIn();
if ($status !== 200) {
    $key = $status === 503 ? 'setup' : 'signIn';
    sendMessage($status, text($key), text("{$key}Text"), '../');
}

$token = formToken(config('user'), config('password'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $given = $_POST['token'] ?? '';
    $done = is_string($given) && hash_equals($token, $given) && deleteList($_POST['id'] ?? null);
    header('Location: ./?deleted=' . ($done ? '1' : '0'), true, 303);
    exit;
}

$t = array_map(h(...), TEXTS[language()]);
$base = baseUrl(config('baseUrl'), $_SERVER, 1);
$trash = TRASH_ICON;
$entries = implode("\n", array_map(function (array $list) use ($t, $base, $trash): string {
    $info = array_map(h(...), describeList($list, $base));
    $summary = h(summary($list));
    return <<<HTML
    <li>
      <div><h3><a href="{$info['url']}">{$info['title']}</a></h3><p class="note">$summary</p></div>
      <div class="actions">
        <a class="button" href="{$info['bringUrl']}">{$t['open']}</a>
        <button class="button danger" type="button" data-delete="{$info['id']}" data-title="{$info['title']}">$trash{$t['delete']}</button>
      </div>
    </li>
    HTML;
}, allLists()));
$content = $entries === ''
    ? "<div class=\"stack\"><h2>{$t['empty']}</h2><p>{$t['emptyText']}</p></div>"
    : "<ul class=\"entries\">\n$entries\n</ul>";
$message = match ($_GET['deleted'] ?? null) {
    '1' => "<p class=\"message\" role=\"status\">{$t['deleted']}</p>",
    '0' => "<p class=\"message\" role=\"alert\">{$t['notDeleted']}</p>",
    default => '',
};
$brand = brand('../');

sendPage(200, text('admin') . ' · Bring Import', '../', <<<HTML
<header class="band sun slim">
  <div class="nav">$brand</div>
  <h1>{$t['lists']}</h1>
</header>
<main class="band slim stack">
$message
$content
</main>
<dialog aria-labelledby="ask">
  <form class="stack" method="post" action="./">
    <h2 id="ask">{$t['ask']}</h2>
    <p><b data-name></b></p>
    <p>{$t['askText']}</p>
    <input type="hidden" name="token" value="$token">
    <input type="hidden" name="id">
    <div class="actions">
      <button class="button" type="button" data-close autofocus>{$t['cancel']}</button>
      <button class="button danger solid">$trash{$t['delete']}</button>
    </div>
  </form>
</dialog>
HTML, "<script src=\"../assets/admin.js\" defer></script>\n");
