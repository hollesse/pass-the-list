<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Validation and ingredient lines, without a web server. */
final class ListsTest extends TestCase
{
    /** @param list<array<string, mixed>> $items */
    #[DataProvider('ingredientLines')]
    public function testBuildsIngredientLines(array $items, array $expected): void
    {
        $body = json_decode(json_encode(['title' => 'Groceries', 'items' => $items]));
        [$input, $errors] = validate($body);

        self::assertSame([], $errors);
        self::assertSame($expected, array_map(ingredientLine(...), mergeItems($input['items'])));
    }

    public static function ingredientLines(): array
    {
        return [
            'name only' => [[['name' => 'Milk']], ['Milk']],
            'amount without unit' => [[['name' => 'Eggs', 'amount' => 6]], ['6 Eggs']],
            'amount, unit and note' => [[['name' => 'Carrots', 'amount' => 500, 'unit' => 'g', 'note' => 'fresh']], ['500 g Carrots (fresh)']],
            'equal units are added up' => [[['name' => 'Rice', 'amount' => 100, 'unit' => 'g'], ['name' => 'Rice', 'amount' => 50.5, 'unit' => 'g']], ['150.5 g Rice']],
            'other units become a note' => [[['name' => 'Flour', 'amount' => 1, 'unit' => 'kg'], ['name' => 'Flour', 'amount' => 500, 'unit' => 'g']], ['1 kg Flour (+ 500 g)']],
            'names ignore case' => [[['name' => 'Onion', 'amount' => 1], ['name' => 'onion', 'amount' => 2]], ['3 Onion']],
            'equal notes appear once' => [[['name' => 'Salt', 'note' => 'fine'], ['name' => 'Salt', 'note' => 'fine']], ['Salt (fine)']],
            'rounded to three decimals' => [[['name' => 'Oil', 'amount' => 1 / 3, 'unit' => 'l']], ['0.333 l Oil']],
            'large amounts keep their zeros' => [[['name' => 'Water', 'amount' => 1000, 'unit' => 'ml']], ['1000 ml Water']],
            'white space is cleaned up' => [[['name' => "  Olive \n oil "]], ['Olive oil']],
        ];
    }

    #[DataProvider('invalidInput')]
    public function testReportsInvalidFields(mixed $body, string $pointer): void
    {
        [, $errors] = validate(json_decode(json_encode($body)));

        self::assertSame([$pointer], array_column($errors, 'pointer'));
    }

    public static function invalidInput(): array
    {
        $list = fn (array $item): array => ['title' => 'x', 'items' => [$item]];
        return [
            'not an object' => [[1], ''],
            'title missing' => [['items' => [['name' => 'Milk']]], '/title'],
            'title too long' => [['title' => str_repeat('ü', 121), 'items' => [['name' => 'Milk']]], '/title'],
            'no items' => [['title' => 'x', 'items' => []], '/items'],
            'too many items' => [['title' => 'x', 'items' => array_fill(0, 201, ['name' => 'Milk'])], '/items'],
            'item is not an object' => [['title' => 'x', 'items' => ['Milk']], '/items/0'],
            'blank name' => [$list(['name' => ' ']), '/items/0/name'],
            'amount as text' => [$list(['name' => 'a', 'amount' => '5']), '/items/0/amount'],
            'amount is null' => [$list(['name' => 'a', 'amount' => null]), '/items/0/amount'],
            'amount is zero' => [$list(['name' => 'a', 'amount' => 0]), '/items/0/amount'],
            'unit without amount' => [$list(['name' => 'a', 'unit' => 'g']), '/items/0/unit'],
            'unknown field' => [$list(['name' => 'a', 'quantity' => 5]), '/items/0/quantity'],
            'amount is too large' => [$list(['name' => 'a', 'amount' => 1000001]), '/items/0/amount'],
            'unknown field of the list' => [$list(['name' => 'a']) + ['x' => 1], '/x'],
            'expires at once' => [['title' => 'x', 'items' => [['name' => 'a']], 'expiresInHours' => 0], '/expiresInHours'],
            'expires too late' => [['title' => 'x', 'items' => [['name' => 'a']], 'expiresInHours' => 721], '/expiresInHours'],
        ];
    }

    public function testAcceptsTheLimits(): void
    {
        $body = ['title' => str_repeat('ü', 120), 'items' => array_fill(0, 200, ['name' => 'Milk', 'amount' => 0.001]), 'expiresInHours' => 720];
        [$input, $errors] = validate(json_decode(json_encode($body)));

        self::assertSame([], $errors);
        self::assertSame(720, $input['hours']);
    }

    #[DataProvider('typedLines')]
    public function testReadsTypedLines(string $line, string $amount, string $name, string $note = ''): void
    {
        self::assertSame(['name' => $name, 'amount' => $amount, 'note' => $note], parseLine($line));
    }

    public static function typedLines(): array
    {
        return [
            ['500 g Carrots', '500 g', 'Carrots'],
            ['500g Flour (type 405)', '500g', 'Flour', 'type 405'],
            ['6 eggs', '6', 'eggs'],
            ['1,5 l Milk', '1,5 l', 'Milk'],
            ['1/2 TL Salz', '1/2 TL', 'Salz'],
            ['1 ½ cups rice', '1 ½ cups', 'rice'],
            ['1-2 onions', '1-2', 'onions'],
            ['2 Dosen Tomaten', '2 Dosen', 'Tomaten'],
            ['2 Lauch', '2', 'Lauch'],
            ['- Parsley (fresh)', '', 'Parsley', 'fresh'],
            ['7up', '', '7up'],
            ['3,5 % milk', '', '3,5 % milk'],
            ['(fresh)', '', '(fresh)'],
            ['Charcoal', '', 'Charcoal'],
        ];
    }

    public function testThePreviewShowsTheFirstItems(): void
    {
        $items = array_map(fn ($name) => ['name' => $name], range('a', 'g'));

        self::assertSame('a, b, c, d, e, f …', preview($items));
        self::assertSame('a, b, c, d, e, f', preview(array_slice($items, 0, 6)));
    }
}
