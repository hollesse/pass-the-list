<?php
declare(strict_types=1);

// How a recipe looks, for everybody and on the admin page.

/** The servings from the address, or those of the recipe. */
function chosenServings(array $recipe): int
{
    return filter_var($_GET['servings'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_SERVINGS]]) ?: $recipe['servings'];
}

/** "6 ingredients, 1 hour 30 minutes" */
function recipeSummary(array $recipe): string
{
    $count = count($recipe['items']);
    return $count . ' ' . text($count === 1 ? 'recipeItem' : 'recipeItems')
        . ($recipe['minutes'] === null ? '' : ', ' . cookingTime($recipe['minutes'], language()));
}

/** "4 servings" */
function servingCount(int $servings): string
{
    return $servings . ' ' . text($servings === 1 ? 'serving' : 'servings');
}

/**
 * Picture, ingredients and steps. On a phone they are below each other in this order.
 *
 * @param string $address address of this page without the servings, as HTML
 * @param ?string $image address of the picture, as HTML
 * @param string $actions what comes below the ingredients, as HTML
 * @param string $top what comes above the picture, as HTML
 */
function recipeView(array $recipe, int $servings, string $address, ?string $image, string $actions, string $top = ''): string
{
    $t = texts();
    $title = h($recipe['title']);
    $summary = h(recipeSummary($recipe));
    $rows = itemRows(scaleItems($recipe, $servings));
    $count = h(servingCount($servings));
    $button = fn (int $to, string $label, string $icon) => $to < 1 || $to > MAX_SERVINGS
        ? "<span class=\"button\" aria-hidden=\"true\">$icon</span>"
        : "<a class=\"button\" href=\"$address&amp;servings=$to#ingredients\" rel=\"nofollow\" aria-label=\"$label\" data-replace>$icon</a>";
    [$less, $more] = [$button($servings - 1, $t['fewer'], MINUS_ICON), $button($servings + 1, $t['moreServings'], PLUS_ICON)];
    $photo = $image === null ? '' : "<img class=\"photo\" src=\"$image\" alt=\"\">";
    $steps = implode("\n", array_map(fn ($step) => '<li>' . h($step) . '</li>', $recipe['steps']));
    $preparation = $steps === '' ? '' : "<section class=\"stack\"><h2>{$t['preparation']}</h2><ol class=\"steps big\" role=\"list\">\n$steps\n</ol></section>";
    if ($photo . $preparation === '') {
        $preparation = '<img class="art wide-only" src="' . asset('../', 'bag.svg') . '" width="540" height="500" alt="">';
    }
    return <<<HTML
    <div class="recipe">
      $top
      $photo
      <div class="stack ingredients" id="ingredients">
        <article class="receipt">
          <h1>$title</h1>
          <p class="note">$summary</p>
          <div class="servings">$less<b>$count</b>$more</div>
          <ul>
    $rows
          </ul>
        </article>
        $actions
      </div>
      $preparation
    </div>
    HTML;
}
