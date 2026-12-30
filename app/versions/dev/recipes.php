<?php
declare(strict_types=1);

// The API for recipes, described in openapi.yaml of the project: GET shows all recipes, POST creates one, DELETE ?id=... removes one.

require __DIR__ . '/src/app.php';
require __DIR__ . '/src/api.php';

const MAX_BODY = 3145728; // with a picture in Base64

checkAccess();
$base = baseUrl(config('baseUrl'), $_SERVER, 1);

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        sendJson(200, ['recipes' => array_map(fn ($recipe) => describeRecipe($recipe, $base), allRecipes())]);

    case 'POST':
        $recipe = readInput(MAX_BODY, true);
        $image = $recipe['image'] === null ? null : createImage($recipe['image']);
        $recipe = createRecipe(['items' => recipeItems($recipe['items'], $recipe['language']), 'image' => $image] + $recipe);
        if (!$recipe) {
            deleteImage($image);
            problem(500, 'Recipe could not be saved', 'PHP needs write access to the data folder.');
        }
        $answer = describeRecipe($recipe, $base);
        $answer['url'] !== null && header("Location: $answer[url]");
        sendJson(201, $answer);

    case 'DELETE':
        if (!deleteRecipe($_GET['id'] ?? null)) {
            problem(404, 'Recipe not found');
        }
        http_response_code(204);
        exit;

    default:
        header('Allow: GET, POST, DELETE');
        problem(405, 'Method not allowed');
}
