<?php
declare(strict_types=1);

// The public page of a recipe that is shared, and its picture. Bring! can also read a private one for a few minutes.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/page.php';
require __DIR__ . '/src/recipe.php';

$recipe = loadRecipe($_GET['id'] ?? null);
$pass = $recipe && isPassFor($_GET['pass'] ?? null, $recipe) ? $_GET['pass'] : null;
if (!$recipe || (!$recipe['shared'] && $pass === null)) {
    sendMessage(404, text('noRecipe'), text('noRecipeText'), '../');
}
if (isset($_GET['image'])) {
    sendImage($recipe['image']);
}

language($recipe['language']); // the same for everybody
$servings = chosenServings($recipe);
$base = baseUrl(config('baseUrl'), $_SERVER, 1);
$url = recipeUrl($recipe, $base, $servings, $pass);
$plain = recipeUrl($recipe, $base, null, $pass);
$image = $recipe['image'] === null ? null : "$plain&image=" . substr($recipe['image'], 0, 8);
$items = scaleItems($recipe, $servings);

$t = texts();
$brand = brand('../');
$share = $recipe['shared'] ? shareButton($recipe['title'], h($url)) : '';
$bring = h(bringUrl($url, $servings));
$view = recipeView($recipe, $servings, h($plain), $image === null ? null : h($image), <<<HTML
<div class="actions"><a class="button primary wide" href="$bring">{$t['add']}</a>$share</div>
<p>{$t['hint']}</p>
HTML);
$footer = projectFooter();
$json = recipeJson($recipe['title'], array_map(ingredientLine(...), $items), $servings, array_filter([
    'image' => $image,
    'prepTime' => $recipe['minutes'] === null ? null : "PT{$recipe['minutes']}M",
    'totalTime' => $recipe['minutes'] === null ? null : "PT{$recipe['minutes']}M",
    'recipeInstructions' => array_map(fn ($step) => ['@type' => 'HowToStep', 'text' => $step], $recipe['steps']),
]));

sendPage(200, $recipe['title'], '../', <<<HTML
<main class="band sun">
  <div class="nav">$brand</div>
  $view
</main>
$footer
HTML, sharingHead($recipe['title'], $items, $url, $image, $json));
