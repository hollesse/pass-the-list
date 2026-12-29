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
$entries = implode("\n", array_map(function (array $list) use ($t, $base, $token): string {
    $info = array_map(h(...), describeList($list, $base));
    $summary = h(summary($list));
    return <<<HTML
    <li>
      <div><h3>{$info['title']}</h3><p class="note">$summary</p></div>
      <div class="actions">
        <a class="button" href="{$info['url']}">{$t['view']}</a>
        <a class="button" href="{$info['bringUrl']}">{$t['open']}</a>
        <details class="confirm"><summary class="button">{$t['delete']}</summary>
          <form method="post" action="./"><input type="hidden" name="token" value="$token"><input type="hidden" name="id" value="{$info['id']}"><button class="button danger">{$t['confirm']}</button></form>
        </details>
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
HTML);
