<?php
declare(strict_types=1);

// The public page of a list: Bring! reads the recipe data, people see the list.

require __DIR__ . '/../src/app.php';
require __DIR__ . '/../src/page.php';

$list = loadList($_GET['id'] ?? null);
if (!$list) {
    sendMessage(404, text('gone'), text('goneText'), '../');
}

$title = h($list['title']);
$count = h(ingredientCount($list));
$left = h(sprintf(text('left'), remainingTime($list['expires'] - time(), language())));
$until = h(sprintf(text('until'), expiryDate($list['expires'], language(), config('timezone'))));
$bringUrl = h(describeList($list, baseUrl(config('baseUrl'), $_SERVER, 1))['bringUrl']);
$projectUrl = PROJECT_URL . (language() === 'de' ? 'de/' : '');
$brand = brand('../');
$t = array_map(h(...), TEXTS[language()]);
$rows = implode("\n", array_map(function (array $item): string {
    $note = $item['note'] === '' ? '' : ' <span class="note">' . h($item['note']) . '</span>';
    return '<li><span>' . h($item['name']) . $note . '</span><b>' . h($item['amount']) . '</b></li>';
}, $list['items']));
$recipe = recipeJson($list['title'], array_map(ingredientLine(...), $list['items']));

sendPage(200, $list['title'], '../', <<<HTML
<main class="band sun">
  <div class="nav">$brand</div>
  <div class="split top">
    <div class="stack">
      <article class="receipt">
        <p class="expiry"><b>$left</b> <span>$until</span></p>
        <h1>$title</h1>
        <p class="note">$count</p>
        <ul>
    $rows
        </ul>
      </article>
      <div class="actions"><a class="button primary wide" href="$bringUrl">{$t['add']}</a></div>
      <p>{$t['hint']}</p>
    </div>
    <img class="art wide-only" src="../assets/bag.svg" width="540" height="500" alt="">
  </div>
</main>
<footer class="band leaf">
  <div class="split">
    <div class="stack"><h2>{$t['made']}</h2><p>{$t['madeText']}</p></div>
    <div class="actions"><a class="button" href="$projectUrl">{$t['more']}</a></div>
  </div>
</footer>
HTML, "<script type=\"application/ld+json\">$recipe</script>\n");
