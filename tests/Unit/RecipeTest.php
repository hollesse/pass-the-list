<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class RecipeTest extends TestCase
{
    public function testDescribesASchemaOrgRecipe(): void
    {
        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'Recipe',
            'name' => 'Groceries',
            'recipeYield' => '1',
            'recipeIngredient' => ['500 g Carrots', '6 Eggs'],
        ], json_decode(recipeJson('Groceries', ['500 g Carrots', '6 Eggs']), true));
    }

    public function testCannotBreakOutOfTheScriptElement(): void
    {
        $text = '</script><script>alert("ü" & 1)</script>';
        $json = recipeJson($text, [$text]);

        self::assertDoesNotMatchRegularExpression('/[<>&]/', $json);
        self::assertSame($text, json_decode($json, true)['name']);
    }
}
