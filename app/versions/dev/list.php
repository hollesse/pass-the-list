<?php
declare(strict_types=1);

// The public page of a list: Bring! reads the recipe data, people see the list.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/page.php';

$list = loadList($_GET['id'] ?? null);
if (!$list) {
    sendMessage(404, text('gone'), text('goneText'), '../');
}

language($list['language']); // the same for everybody
$title = h($list['title']);
$summary = h(summary($list));
$base = baseUrl(config('baseUrl'), $_SERVER, 1);
$info = array_map(h(...), describeList($list, $base));
$share = shareButton($list['title'], $info['url']);
$bag = asset('../', 'bag.svg');
$footer = projectFooter();
$brand = brand('../');
$t = texts();
$rows = itemRows($list['items']);
$recipe = recipeJson($list['title'], array_map(ingredientLine(...), $list['items']));

sendPage(200, $list['title'], '../', <<<HTML
<main class="band sun">
  <div class="nav">$brand</div>
  <div class="split top">
    <div class="stack">
      <article class="receipt">
        <h1>$title</h1>
        <p class="note">$summary</p>
        <ul>
    $rows
        </ul>
      </article>
      <div class="actions"><a class="button primary wide" href="{$info['bringUrl']}">{$t['add']}</a>$share</div>
      <p>{$t['hint']}</p>
    </div>
    <img class="art wide-only" src="$bag" width="540" height="500" alt="">
  </div>
</main>
$footer
HTML, sharingHead($list['title'], $list['items'], describeList($list, $base)['url'], null, $recipe));
