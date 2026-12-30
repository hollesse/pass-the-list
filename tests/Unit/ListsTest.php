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
        self::assertSame($expected, array_map(ingredientLine(...), mergeItems($input['items'], $input['language'])));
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
            'unknown language' => [$list(['name' => 'a']) + ['language' => 'fr'], '/language'],
            'language is null' => [$list(['name' => 'a']) + ['language' => null], '/language'],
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

    #[DataProvider('sums')]
    public function testAddsUpSingularAndPlural(string $language, array $amounts, string $expected): void
    {
        $items = array_map(fn ($a) => ['name' => 'Test', 'amount' => $a[0], 'unit' => $a[1], 'note' => $a[2] ?? null], $amounts);

        self::assertSame($expected, ingredientLine(mergeItems($items, $language)[0]));
    }

    public static function sums(): array
    {
        return [
            ['de', [[1, 'Dose'], [1, 'Dose']], '2 Dosen Test'],
            ['de', [[1, 'Dose'], [2, 'Dosen']], '3 Dosen Test'],
            ['de', [[1, 'Glas'], [1, 'glas']], '2 Gläser Test'],
            ['de', [[1, 'Bund'], [1, 'Bund']], '2 Bund Test'],
            ['de', [[1, 'Liter'], [1, 'Liter']], '2 Liter Test'],
            ['de', [[1, 'Tube'], [1, 'Tube']], '2 Tuben Test'],
            ['en', [[1, 'tube'], [1, 'tube']], '2 tubes Test'],
            ['en', [[1, 'Tube'], [2, 'Tuben']], '3 Tuben Test'],
            ['en', [[2, 'Tuben'], [1, 'Tube']], '3 Tuben Test'],
            ['en', [[1, 'can'], [2, 'cans']], '3 cans Test'],
            ['en', [[2, 'Cans'], [1, 'can']], '3 Cans Test'],
            ['en', [[1, 'loaf'], [1, 'loaf']], '2 loaves Test'],
            ['en', [[0.5, 'cups'], [0.5, 'cups']], '1 cup Test'],
            ['en', [[1, 'tsp'], [2, 'tsp']], '3 tsp Test'],
            ['en', [[1, 'Dose'], [1, 'Dose']], '2 Dosen Test'],
            ['en', [[1, 'cup'], [0.5, 'cup']], '1.5 cups Test'],
            'a single amount stays as it is' => ['en', [[2, 'can']], '2 can Test'],
            'unknown units stay as they are' => ['en', [[1, 'keg'], [1, 'keg'], [1, 'Keg']], '2 keg Test (+ 1 Keg)'],
            'different units' => ['en', [[1, 'can'], [1, 'jar'], [1, 'can']], '2 cans Test (+ 1 jar)'],
            'other amounts come before notes' => ['en', [[1, 'can', 'ripe'], [2, 'jars']], '1 can Test (+ 2 jars, ripe)'],
            'without a unit' => ['en', [[1, null], [1, null]], '2 Test'],
        ];
    }

    #[DataProvider('plurals')]
    public function testUsesTheRightPlural(string $language, string $singular, string $plural): void
    {
        $item = ['name' => 'Test', 'amount' => 1, 'unit' => $singular, 'note' => null];

        self::assertSame("2 $plural", mergeItems([$item, $item], $language)[0]['amount']);
        self::assertSame("3 $plural", mergeItems([$item, ['amount' => 2, 'unit' => $plural] + $item], $language)[0]['amount']);
    }

    /** Written out on purpose instead of taken from the code. */
    public static function plurals(): array
    {
        $plurals = [
            'de' => 'Tasse/Tassen Prise/Prisen Messerspitze/Messerspitzen Portion/Portionen Packung/Packungen Paket/Pakete '
                . 'Schachtel/Schachteln Karton/Kartons Dose/Dosen Glas/Gläser Flasche/Flaschen Tüte/Tüten Tube/Tuben Netz/Netze Sack/Säcke '
                . 'Kiste/Kisten Kasten/Kästen Rolle/Rollen Tafel/Tafeln Kopf/Köpfe Knolle/Knollen Zehe/Zehen Stange/Stangen Zweig/Zweige '
                . 'Blatt/Blätter Scheibe/Scheiben Becher/Becher Bund/Bund Stück/Stück Pfund/Pfund Kilo/Kilo EL/EL g/g',
            'en' => 'gram/grams kilo/kilos ounce/ounces lb/lbs pound/pounds teaspoon/teaspoons tablespoon/tablespoons cup/cups pint/pints '
                . 'quart/quarts gallon/gallons pinch/pinches dash/dashes handful/handfuls pc/pcs piece/pieces pair/pairs stick/sticks pack/packs '
                . 'packet/packets package/packages box/boxes carton/cartons can/cans tin/tins jar/jars bottle/bottles bag/bags tub/tubs tube/tubes '
                . 'sachet/sachets case/cases crate/crates roll/rolls bar/bars loaf/loaves bunch/bunches head/heads clove/cloves stalk/stalks '
                . 'sprig/sprigs leaf/leaves slice/slices ear/ears oz/oz tsp/tsp tbsp/tbsp dozen/dozen g/g',
        ];
        $cases = [];
        foreach ($plurals as $language => $pairs) {
            foreach (explode(' ', $pairs) as $pair) {
                $cases["$language $pair"] = [$language, ...explode('/', $pair)];
            }
        }
        return $cases;
    }

    public function testEveryLanguageHasUnits(): void
    {
        self::assertEqualsCanonicalizing(['metric', ...LANGUAGES], array_keys(UNITS));
    }

    #[DataProvider('typedLines')]
    public function testReadsTypedLines(string $line, string $amount, string $name, string $note = ''): void
    {
        self::assertSame(['name' => $name, 'amount' => $amount, 'note' => $note], parseLine($line));
    }

    public static function typedLines(): array
    {
        return [
            ['1 1/2 cups flour', '1 1/2 cups', 'flour'],
            ['1½ cups flour', '1½ cups', 'flour'],
            ['2 to 3 onions', '2 to 3', 'onions'],
            ['2 bis 3 Zwiebeln', '2 bis 3', 'Zwiebeln'],
            ['2 cloves of garlic', '2 cloves', 'garlic'],
            ['8 fl. oz. cream', '8 fl. oz.', 'cream'],
            ['1.5 lbs. ground beef (lean)', '1.5 lbs.', 'ground beef', 'lean'],
            ['2 large eggs', '2', 'large eggs'],
            ['2 canned pineapples', '2', 'canned pineapples'],
            ['2 garlic bulbs', '2', 'garlic bulbs'],
            ['3 cans', '3', 'cans'],
            ['12 oz', '12', 'oz'],
            ['3.5 % milk', '', '3.5 % milk'],
            ['1 can (400 g) tomatoes', '1 can (400 g)', 'tomatoes'],
            ['2 cans (14 oz) of beans (black)', '2 cans (14 oz)', 'beans', 'black'],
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
            ['1 l 3,5 % Milch', '1 l', '3,5 % Milch'],
            ['1 can 7up', '1 can', '7up'],
            ['500 g 00 flour', '500 g', '00 flour'],
            ['1–2 onions', '1–2', 'onions'],
            ['1⁄2 cup milk', '1⁄2 cup', 'milk'],
            ['* Bread ( fresh )', '', 'Bread', 'fresh'],
            ['• 2 rolls', '2', 'rolls'],
            ['3,5 % milk', '', '3,5 % milk'],
            ['(fresh)', '', '(fresh)'],
            ['Charcoal', '', 'Charcoal'],
        ];
    }

    #[DataProvider('units')]
    public function testKnowsCommonUnits(string $unit): void
    {
        foreach (["2 $unit", "2 $unit.", '2 ' . strtoupper($unit), "2$unit"] as $amount) {
            self::assertSame(['name' => 'Test', 'amount' => $amount, 'note' => ''], parseLine("$amount Test"));
            self::assertSame("$amount Test", ingredientLine(parseLine("$amount Test")));
        }
    }

    /** Written out on purpose instead of taken from the code. */
    public static function units(): array
    {
        $german = 'mg g kg ml cl dl l Gramm Kilo Kilogramm Pfund Milliliter Liter EL TL Esslöffel Teelöffel Tasse Tassen Prise Prisen Msp '
            . 'Messerspitze Messerspitzen Pfunde Kilos Stücke Portion Pakete Schachteln Kartons Tuben Netze Säcke Kisten Kästen Bunde Bünde Knollen Dutzend '
            . 'Handvoll Stk Stück Paar Portionen Pck Pkg Packung Packungen Päckchen Paket Schachtel Karton Dose Dosen Glas Gläser '
            . 'Becher Flasche Flaschen Beutel Tüte Tüten Tube Netz Sack Kiste Kasten Rolle Rollen Tafel Tafeln Riegel Würfel Bund Kopf Köpfe '
            . 'Knolle Zehe Zehen Stange Stangen Zweig Zweige Blatt Blätter Scheibe Scheiben';
        $english = 'gram grams kilo kilos kilogram kilograms milliliter milliliters millilitre millilitres liter liters litre litres oz ounce '
            . 'ounces lb lbs pound pounds tsp teaspoon teaspoons tbsp tbs tablespoon tablespoons cup cups pt pint pints qt quart quarts gal gallon '
            . 'gallons pinch pinches dash dashes handful handfuls pc pcs piece pieces pair pairs dozen stick sticks pack packs packet packets '
            . 'package packages box boxes carton cartons can cans tin tins jar jars bottle bottles bag bags tub tubs tube tubes sachet sachets '
            . 'case cases crate crates roll rolls bar bars loaf loaves bunch bunches head heads clove cloves stalk stalks sprig sprigs leaf leaves '
            . 'slice slices ear ears dozens ozs tsps tbsps pts qts gals pkg pkgs';
        $units = [...explode(' ', "$german $english"), 'fl oz', 'fluid ounce', 'fluid ounces', 'Hände voll'];
        return array_combine($units, array_map(fn ($unit) => [$unit], $units));
    }

    public function testThePreviewShowsTheFirstItems(): void
    {
        $items = array_map(fn ($name) => ['name' => $name], range('a', 'g'));

        self::assertSame('a, b, c, d, e, f …', preview($items));
        self::assertSame('a, b, c, d, e, f', preview(array_slice($items, 0, 6)));
    }
}
