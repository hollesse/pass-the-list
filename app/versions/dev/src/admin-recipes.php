<?php
declare(strict_types=1);

// Builds the pages for recipes in the admin area. Everything they do is in ../admin.php.

/** The address of a picture, as HTML. Only the admin sees it, so it works for private recipes too. */
function pictureUrl(array $recipe): string
{
    return h(pageUrl('recipe', id: $recipe['id']) . '&image=' . substr($recipe['image'], 0, 8));
}

function recipesPage(): string
{
    $t = texts();
    $recipes = allRecipes();
    [$new, $shopping] = [pageUrl('edit-recipe'), pageUrl('shopping')];
    $bag = asset('../', 'bag.svg');
    $tiles = implode("\n", array_map(function (array $recipe) use ($bag): string {
        $url = h(pageUrl('recipe', id: $recipe['id']));
        $title = h($recipe['title']);
        $note = h(servingCount($recipe['servings'])
            . ($recipe['minutes'] === null ? '' : ', ' . cookingTime($recipe['minutes'], language()))
            . ($recipe['shared'] ? ', ' . text('sharedNote') : ''));
        $words = h(implode(' ', [$recipe['title'], ...array_column($recipe['items'], 'name')]));
        $picture = $recipe['image'] === null
            ? "<img class=\"photo empty\" src=\"$bag\" alt=\"\">"
            : '<img class="photo" src="' . pictureUrl($recipe) . '" alt="" loading="lazy">';
        return "<li data-words=\"$words\"><a href=\"$url\">$picture<h3>$title</h3></a><p class=\"note\">$note</p></li>";
    }, $recipes));
    $content = $recipes ? <<<HTML
    <label class="field" data-search hidden>{$t['search']}<input type="search" autocomplete="off" placeholder="{$t['searchExample']}"></label>
    <p class="note" role="status" data-no-match hidden>{$t['noMatch']}</p>
    <ul class="tiles">
    $tiles
    </ul>
    HTML : "<p class=\"note\">{$t['noRecipes']}</p>";
    $collect = $recipes ? "<a class=\"button\" href=\"$shopping\">{$t['createShopping']}</a>" : '';
    return "<div class=\"actions\"><a class=\"button primary\" href=\"$new\">{$t['newRecipe']}</a>$collect</div>\n$content";
}

/** @param string $message what has just happened, as HTML */
function recipePage(string $hidden, array $recipe, string $message): string
{
    $t = texts();
    $servings = chosenServings($recipe);
    $address = pageUrl('recipe', id: $recipe['id']);
    $title = h($recipe['title']);
    $url = recipeUrl($recipe, baseUrl(config('baseUrl'), $_SERVER, 1), $servings);
    $bring = h($recipe['shared'] ? bringUrl($url, $servings) : "$address&servings=$servings&bring=1");
    $share = $recipe['shared'] ? shareButton($recipe['title'], h($url), 'shareLink') : '';
    $edit = h(pageUrl('edit-recipe', id: $recipe['id']));
    $delete = deleteButton('delete-recipe', $recipe['id'], $title);
    $address = h($address);
    $top = "<div class=\"state\">$message" . visibilityMenu($hidden, $recipe) . "</div>\n<div class=\"actions top\"><a class=\"button\" href=\"$edit\">" . PEN_ICON . "{$t['change']}</a>$delete</div>";
    return recipeView($recipe, $servings, $address, $recipe['image'] === null ? null : pictureUrl($recipe), <<<HTML
    <div class="actions"><a class="button primary wide" href="$bring">{$t['add']}</a>$share</div>
    HTML, $top);
}

/** Shows who can see a recipe, and changes it. */
function visibilityMenu(string $hidden, array $recipe): string
{
    $t = texts();
    $action = h(pageUrl('recipe', id: $recipe['id']));
    $option = fn (bool $isShared, string $icon, string $key) => '<button name="action" value="' . ($isShared ? 'share-recipe' : 'unshare-recipe') . '"'
        . ($recipe['shared'] === $isShared ? ' aria-current="true"' : '') . ">$icon<b>$t[$key]</b><small>{$t["{$key}Text"]}</small>" . CHECK_ICON . '</button>';
    [$private, $withLink] = [$option(false, LOCK_ICON, 'private'), $option(true, LINK_ICON, 'withLink')];
    $current = $recipe['shared'] ? LINK_ICON . $t['withLink'] : LOCK_ICON . $t['private'];
    return <<<HTML
    <details class="choice"><summary class="button" title="{$t['visibility']}">$current</summary>
      <form method="post" action="$action">$hidden<input type="hidden" name="id" value="{$recipe['id']}">$private$withLink</form>
    </details>
    HTML;
}

/** The page for a new recipe or for changing one. The script makes the picture smaller and puts it into the field "image". */
function editRecipePage(string $hidden, array $draft): string
{
    $t = texts();
    $id = h($draft['id']);
    [$title, $servings, $minutes, $image] = array_map(h(...), [$draft['title'], $draft['servings'], $draft['minutes'], $draft['image']]);
    $action = h(pageUrl('edit-recipe', id: $draft['id']));
    $back = h($draft['id'] === '' ? pageUrl('recipes') : pageUrl('recipe', id: $draft['id']));
    $stored = $draft['stored'] === null ? '' : pictureUrl(['id' => $draft['id'], 'image' => $draft['stored']]);
    $languages = languageField($draft['language']);
    $items = itemLines($draft['items'], ['ingredientList', 'ingredientName', 'newIngredient', 'ingredientsText', 'recipeTooLong']);
    $steps = stepLines($draft['steps']);
    $pattern = h(linePattern());
    [$maxServings, $maxMinutes] = [MAX_SERVINGS, MAX_MINUTES];
    return <<<HTML
    <form class="stack" method="post" action="$action" data-editor="edit-recipe" data-pattern="$pattern">
      <p class="message" role="status" data-restored hidden>{$t['restored']}</p>
      $hidden<input type="hidden" name="id" value="$id">
      <label class="field">{$t['title']}<input name="title" value="$title" required maxlength="120" autocomplete="off" placeholder="{$t['recipeExample']}"></label>
      <div class="picture" data-picture data-stored="$stored" hidden>
        <h2 class="label">{$t['picture']}</h2>
        <canvas class="photo" hidden></canvas>
        <input type="hidden" name="image" value="$image"><input type="file" accept="image/*" aria-label="{$t['picture']}" hidden>
        <p class="message" role="alert" hidden>{$t['pictureFailed']}</p>
        <div class="actions"><button class="button" type="button" data-choose>{$t['choosePicture']}</button><button class="button danger" type="button" data-clear hidden>{$t['removePicture']}</button></div>
      </div>
      <div class="row even">
        <label class="field">{$t['servingsField']}<input name="servings" type="number" value="$servings" required min="1" max="$maxServings" inputmode="numeric"></label>
        <label class="field">{$t['minutesField']}<input name="minutes" type="number" value="$minutes" min="1" max="$maxMinutes" inputmode="numeric"></label>
        $languages
      </div>
      $items
      $steps
      <div class="actions"><button class="button primary" name="action" value="save-recipe">{$t['save']}</button><a class="button" href="$back">{$t['cancel']}</a></div>
    </form>
    HTML;
}

/** Chooses recipes for a shopping list, which then opens in the editor for lists. */
function shoppingPage(string $hidden): string
{
    $t = texts();
    $recipes = allRecipes();
    if (!$recipes) {
        return "<p class=\"note\">{$t['noRecipes']}</p>";
    }
    $chosen = (array) ($_POST['recipes'] ?? []);
    $max = MAX_SERVINGS;
    $rows = implode("\n", array_map(function (array $recipe) use ($chosen, $max): string {
        [$id, $title] = [$recipe['id'], h($recipe['title'])];
        $servings = $_POST['servings'][$id] ?? null;
        $servings = is_string($servings) ? h($servings) : $recipe['servings'];
        $checked = in_array($id, $chosen, true) ? ' checked' : '';
        $label = h(sprintf(text('servingsOf'), $recipe['title']));
        return "<li><label class=\"check\"><input type=\"checkbox\" name=\"recipes[]\" value=\"$id\"$checked>$title</label>"
            . "<input type=\"number\" name=\"servings[$id]\" value=\"$servings\" min=\"1\" max=\"$max\" required inputmode=\"numeric\" aria-label=\"$label\"></li>";
    }, $recipes));
    [$action, $back] = [pageUrl('shopping'), pageUrl('recipes')];
    return <<<HTML
    <p>{$t['shoppingText']}</p>
    <form class="stack" method="post" action="$action">
      $hidden
      <div class="checks">
        <p class="note" aria-hidden="true">{$t['servingsField']}</p>
        <ul>
    $rows
        </ul>
      </div>
      <div class="actions"><button class="button primary" name="action" value="collect-recipes">{$t['createShopping']}</button><a class="button" href="$back">{$t['cancel']}</a></div>
    </form>
    HTML;
}
