<?php
declare(strict_types=1);

require_once __DIR__ . '/../Unit/ServingsTest.php'; // for its picture

use PHPUnit\Framework\Attributes\DataProvider;

/** Recipes: the API, the public page and the admin pages. */
final class RecipesTest extends ServerTestCase
{
    private const RECIPE = [
        'title' => 'Soup', 'servings' => 4, 'minutes' => 95, 'steps' => ['Cut', 'Cook </script><b>'],
        'items' => [['name' => 'Carrots', 'amount' => 500, 'unit' => 'g'], ['name' => 'Oil', 'amount' => 1, 'unit' => 'tbsp'], ['name' => 'Oil', 'amount' => 1.5, 'unit' => 'tbsp']],
    ];
    private const FORM = ['action' => 'save-recipe', 'id' => '', 'title' => 'Soup', 'servings' => '4', 'minutes' => '', 'language' => 'en', 'image' => '', 'items' => ['500 g carrots']];

    private string $cookie = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->storeToken(null);
        $this->cookie = '';
    }

    public function testTheApiNeedsAToken(): void
    {
        foreach (['GET', 'POST', 'DELETE'] as $method) {
            self::assertSame(401, $this->call($method, '/api/recipes.php', null, null)['status']);
        }
        self::assertSame(405, $this->call('PUT', '/api/recipes.php')['status']);
    }

    public function testCreatesShowsAndDeletesARecipe(): void
    {
        $answer = $this->create(['image' => $this->picture()]);
        $recipe = $answer['json'];

        self::assertSame(201, $answer['status']);
        self::assertContains("Location: $recipe[url]", $answer['headers']);
        self::assertSame(['Soup', 4, 95, true], [$recipe['title'], $recipe['servings'], $recipe['minutes'], $recipe['shared']]);
        self::assertStringEndsWith('&baseQuantity=4&requestedQuantity=4', $recipe['bringUrl']);
        self::assertSame(['recipes' => [$recipe]], $this->call('GET', '/api/recipes.php')['json']);
        self::assertSame(['lists' => []], $this->call('GET', '/api/lists.php')['json']);

        $page = $this->visit($recipe['url']);
        self::assertStringContainsString('3 ingredients, 1 hour 35 minutes', $page['body']);
        self::assertStringContainsString('<li>Cook &lt;/script&gt;&lt;b&gt;</li>', $page['body']);
        $data = $this->data($page['body']);
        self::assertSame(['500 g Carrots', '1 tbsp Oil', '1.5 tbsp Oil'], $data['recipeIngredient']);
        self::assertSame(['4', 'PT95M', 'Cook </script><b>'], [$data['recipeYield'], $data['totalTime'], $data['recipeInstructions'][1]['text']]);
        $image = $this->visit($data['image']);
        self::assertContains('Content-Type: image/jpeg', $image['headers']);
        self::assertSame(cleanJpeg(ServingsTest::jpeg()), $image['body']);

        self::assertSame(204, $this->call('DELETE', "/api/recipes.php?id=$recipe[id]")['status']);
        self::assertSame(404, $this->call('DELETE', "/api/recipes.php?id=$recipe[id]")['status']);
        self::assertSame(404, $this->visit($recipe['url'])['status']);
        self::assertSame([], [...$this->files('recipe'), ...$this->files('image')]);
    }

    public function testListsAndRecipesAreNotMixedUp(): void
    {
        $recipe = $this->create()['json'];
        $list = $this->call('POST', '/api/lists.php', ['title' => 'x', 'items' => [['name' => 'x']]])['json'];

        self::assertSame(404, $this->call('GET', "/lists/?id=$recipe[id]")['status']);
        self::assertSame(404, $this->call('GET', "/recipes/?id=$list[id]")['status']);
        self::assertSame(422, $this->call('POST', '/api/lists.php', self::RECIPE)['status']);
        self::assertSame(422, $this->create(['expiresInHours' => 24])['status']);
    }

    #[DataProvider('wrongFields')]
    public function testRejectsWrongFields(string $pointer, array $fields): void
    {
        $answer = $this->create($fields);

        self::assertSame(422, $answer['status']);
        self::assertSame([$pointer], array_column($answer['json']['errors'], 'pointer'));
        self::assertSame([], [...$this->files('recipe'), ...$this->files('image')]);
    }

    public static function wrongFields(): array
    {
        return [
            'no servings' => ['/servings', ['servings' => 0]],
            'too many servings' => ['/servings', ['servings' => 101]],
            'servings as text' => ['/servings', ['servings' => '4']],
            'minutes' => ['/minutes', ['minutes' => 0]],
            'empty minutes' => ['/minutes', ['minutes' => null]],
            'steps as text' => ['/steps', ['steps' => 'Cook']],
            'too many steps' => ['/steps', ['steps' => array_fill(0, 51, 'Cook')]],
            'empty step' => ['/steps/1', ['steps' => ['Cook', ' ']]],
            'long step' => ['/steps/0', ['steps' => [str_repeat('a', 1001)]]],
            'step as a number' => ['/steps/0', ['steps' => [1]]],
            'not Base64' => ['/image', ['image' => '???']],
            'not a picture' => ['/image', ['image' => base64_encode('<script>')]],
            'shared as text' => ['/shared', ['shared' => 'no']],
        ];
    }

    public function testChangesTheServings(): void
    {
        $url = $this->create()['json']['url'];
        $page = $this->visit("$url&servings=2")['body'];

        self::assertStringContainsString('<b>2 servings</b>', $page);
        self::assertSame(['250 g Carrots', '½ tbsp Oil', '¾ tbsp Oil'], $this->data($page)['recipeIngredient']);
        self::assertSame('2', $this->data($page)['recipeYield']);
        self::assertStringContainsString('servings%3D2&amp;source=web&amp;baseQuantity=2&amp;requestedQuantity=2', $page);
        foreach (['0', '101', 'x', '-1', '1.5'] as $wrong) {
            self::assertStringContainsString('<b>4 servings</b>', $this->visit("$url&servings=$wrong")['body'], $wrong);
        }
        self::assertStringContainsString('<b>4 servings</b>', $this->visit("$url&servings[]=2")['body']);
    }

    public function testAPrivateRecipeIsOnlyOpenForBringForAShortTime(): void
    {
        $recipe = $this->create(['shared' => false, 'image' => $this->picture()]);
        $id = $recipe['json']['id'];
        self::assertSame([false, null, null], [$recipe['json']['shared'], $recipe['json']['url'], $recipe['json']['bringUrl']]);
        self::assertStringNotContainsString('Location:', implode("\n", $recipe['headers']));
        self::assertSame(404, $this->call('GET', "/recipes/?id=$id")['status']);
        self::assertSame(404, $this->call('GET', "/recipes/?id=$id&image=1")['status']);
        self::assertStringContainsString('name="password"', $this->open("recipe&id=$id&bring=1")['body']);

        $this->signUp();
        $answer = $this->open("recipe&id=$id&servings=8&bring=1");
        self::assertSame(303, $answer['status']);
        self::assertSame(1, preg_match('/^Location: (https:\/\/api\.getbring\.com\S+)$/m', implode("\n", $answer['headers']), $match));
        parse_str(parse_url($match[1], PHP_URL_QUERY), $query);
        self::assertSame(['8', '8'], [$query['baseQuantity'], $query['requestedQuantity']]);

        $page = $this->visit($query['url']);
        self::assertSame('1000 g Carrots', $this->data($page['body'])['recipeIngredient'][0]);
        self::assertStringNotContainsString('data-share', $page['body']);
        self::assertSame(200, $this->visit($this->data($page['body'])['image'])['status'], 'Bring! may ask more than once');
        parse_str(parse_url($query['url'], PHP_URL_QUERY), $address);
        $other = $this->create(['shared' => false])['json']['id'];
        self::assertSame(404, $this->call('GET', "/recipes/?id=$other&pass=$address[pass]")['status']);
        self::assertSame(404, $this->call('GET', "/recipes/?id=$id&pass[]=$address[pass]")['status']);

        [$file] = $this->files('pass');
        self::assertStringNotContainsString($address['pass'], $file . file_get_contents($file));
        $pass = $this->stored($file);
        self::assertEqualsWithDelta(time() + 300, $pass['expires'], 5);
        file_put_contents($file, "<?php exit; ?>\n" . json_encode(['expires' => time() - 1] + $pass));
        self::assertSame(404, $this->visit($query['url'])['status']);
        touch($file, time() - 400);
        $this->open("recipe&id=$other&bring=1");
        self::assertCount(1, $this->files('pass'), 'Old ones are deleted');
        self::assertFileDoesNotExist($file);
    }

    public function testSharingCanBeTurnedOnAndOff(): void
    {
        $id = $this->create(['shared' => false])['json']['id'];
        $this->signUp();
        $page = "?page=recipe&id=$id";

        self::assertStringContainsString("&id=$id&message=recipeShared", $this->location($this->submit(['action' => 'share-recipe', 'id' => $id] + $this->form(), $page)));
        self::assertSame(200, $this->call('GET', "/recipes/?id=$id")['status']);
        self::assertStringContainsString("/recipes/?id=$id", $this->open("recipe&id=$id")['body']);
        $this->submit(['action' => 'unshare-recipe', 'id' => $id] + $this->form(), $page);
        self::assertSame(404, $this->call('GET', "/recipes/?id=$id")['status']);
        $this->submit(['action' => 'share-recipe', 'id' => $id], $page);
        self::assertSame(404, $this->call('GET', "/recipes/?id=$id")['status'], 'Other websites cannot share it');
    }

    public function testSavesAndChangesARecipeInTheEditor(): void
    {
        $this->signUp();
        $answer = $this->save(['minutes' => '20', 'image' => $this->picture(), 'steps' => ['Cut', ' ', 'Cook']]);
        self::assertSame(1, preg_match('/id=([a-f0-9]{32})&message=recipeSaved/', $this->location($answer), $match));
        $recipe = $this->stored($this->files('recipe')[0]);
        self::assertSame([4, 20, ['Cut', 'Cook'], false], [$recipe['servings'], $recipe['minutes'], $recipe['steps'], $recipe['shared']]);
        self::assertSame(200, $this->open("recipe&id=$match[1]&image=1")['status']);
        self::assertStringContainsString('data-words="Soup carrots"', $this->open('recipes')['body']);
        self::assertStringContainsString('value="keep"', $this->open("edit-recipe&id=$match[1]")['body']);

        $this->submit(['action' => 'share-recipe', 'id' => $match[1]] + $this->form(), '?page=recipe');
        $this->save(['id' => $match[1], 'title' => 'Better soup', 'image' => 'keep']);
        $changed = $this->stored($this->files('recipe')[0]);
        self::assertSame(['Better soup', null, true, $recipe['image'], $recipe['created']], [$changed['title'], $changed['minutes'], $changed['shared'], $changed['image'], $changed['created']]);
        $this->save(['id' => $match[1], 'image' => $this->picture()]);
        self::assertCount(1, $this->files('image'), 'The old picture is deleted');
        self::assertStringNotContainsString($recipe['image'], $this->files('image')[0]);
        $this->save(['id' => $match[1], 'image' => '']);
        self::assertSame([], $this->files('image'));

        $this->submit(['action' => 'delete-recipe', 'id' => $match[1]] + $this->form());
        self::assertSame([], $this->files('recipe'));
    }

    #[DataProvider('wrongForms')]
    public function testShowsWrongRecipesAgain(array $fields, string $message): void
    {
        $this->signUp();
        $answer = $this->save($fields + ['title' => 'My "soup"', 'steps' => ['Cook <b>']]);

        self::assertSame(422, $answer['status']);
        self::assertStringContainsString($message, $answer['body']);
        self::assertStringContainsString('Cook &lt;b&gt;', $answer['body']);
        self::assertSame([], [...$this->files('recipe'), ...$this->files('image')]);
    }

    public static function wrongForms(): array
    {
        return [
            'no name' => [['title' => ' '], 'Please enter a name'],
            'no ingredients' => [['items' => ['']], 'Please enter a name'],
            'no servings' => [['servings' => ''], 'Please enter a name'],
            'minutes' => [['minutes' => '0'], 'Please enter 1 to 2880 minutes'],
            'long step' => [['steps' => ['Cook <b>', str_repeat('a', 1001)]], 'At most 50 steps'],
            'too many ingredients' => [['items' => array_fill(0, 201, 'Milk')], 'At most 200 ingredients'],
            'no picture' => [['image' => 'bm8='], 'This picture cannot be read'],
            'deleted' => [['id' => str_repeat('a', 32)], 'has been deleted in the meantime'],
        ];
    }

    public function testARejectedRecipeKeepsItsNewPicture(): void
    {
        $this->signUp();
        $answer = $this->save(['title' => ' ', 'image' => $this->picture()]);

        self::assertStringContainsString('name="image" value="' . base64_encode(cleanJpeg(ServingsTest::jpeg())) . '"', $answer['body']);
    }

    public function testMakesAShoppingListFromRecipes(): void
    {
        [$soup, $cake] = [$this->create()['json']['id'], $this->create(['title' => 'Cake', 'servings' => 2, 'items' => [['name' => 'carrots', 'amount' => 100, 'unit' => 'g']]])['json']['id']];
        $this->signUp();
        $collect = fn (array $fields) => $this->submit($fields + ['action' => 'collect-recipes'] + $this->form(), '?page=shopping');
        self::assertStringContainsString("servings[$soup]", $this->open('shopping')['body']);

        $answer = $collect(['recipes' => [$soup, $cake], 'servings' => [$soup => '8', $cake => '1']]);
        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('value="Soup, Cake"', $answer['body']);
        self::assertStringContainsString('name="amounts[]" value="1050 g"', $answer['body']);
        self::assertStringContainsString('name="amounts[]" value="5 tbsp"', $answer['body']);
        self::assertSame([], $this->files('list'), 'Nothing is stored before saving');

        self::assertSame(422, $collect([])['status']);
        self::assertSame(422, $collect(['recipes' => [$soup], 'servings' => [$soup => '0']])['status']);
        self::assertSame(422, $collect(['recipes' => [['x'], '../account'], 'servings' => 'x'])['status']);
    }

    /** Going back and forth between versions must not lose recipes. */
    public function testReadsRecipesWithoutLaterFields(): void
    {
        $id = str_repeat('a', 32);
        file_put_contents(self::$dir . '/data/recipe-' . hash('sha256', $id) . '.php', "<?php exit; ?>\n" . json_encode(
            ['id' => $id, 'created' => 1, 'title' => 'Old', 'items' => [], 'servings' => 2, 'language' => 'en'],
        ));

        self::assertSame(['Old', false, null], array_values(array_intersect_key($this->call('GET', '/api/recipes.php')['json']['recipes'][0], ['title' => 1, 'shared' => 1, 'url' => 1])));
    }

    private function create(array $fields = []): array
    {
        return $this->call('POST', '/api/recipes.php', $fields + self::RECIPE);
    }

    private function picture(): string
    {
        return base64_encode(ServingsTest::jpeg());
    }

    /** Opens an address of the installation like somebody without an account. */
    private function visit(string $url): array
    {
        self::assertStringStartsWith(self::$base, $url);
        return $this->call('GET', substr($url, strlen(self::$base)), null, null);
    }

    private function data(string $page): array
    {
        self::assertSame(1, preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $page, $match));
        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    private function files(string $kind): array
    {
        clearstatcache();
        return glob(self::$dir . "/data/$kind-*");
    }

    private function stored(string $file): array
    {
        return json_decode(explode("\n", file_get_contents($file), 2)[1], true);
    }

    private function save(array $fields): array
    {
        return $this->submit($fields + $this->form() + self::FORM, '?page=edit-recipe');
    }

    private function signUp(): void
    {
        $this->open('');
        preg_match('/Setup code: (\S+)/', file_get_contents(self::$dir . '/data/setup-code.php'), $match);
        self::assertSame(303, $this->submit(['code' => $match[1], 'user' => 'admin', 'password' => 'a-long-password'])['status']);
    }

    private function form(): array
    {
        self::assertSame(1, preg_match('/name="form" value="([^"]+)"/', $this->open('lists')['body'], $match));
        return ['form' => $match[1]];
    }

    private function location(array $answer): string
    {
        self::assertSame(1, preg_match('/^Location: (.+)$/m', implode("\n", $answer['headers']), $match), $answer['body']);
        return $match[1];
    }

    private function open(string $page): array
    {
        return $this->call('GET', "/admin/?page=$page", headers: ["Cookie: $this->cookie"]);
    }

    private function submit(array $fields, string $page = ''): array
    {
        $answer = $this->call('POST', "/admin/$page", http_build_query($fields), type: 'application/x-www-form-urlencoded', headers: ["Cookie: $this->cookie"]);
        if (preg_match('/^Set-Cookie: ([^;]+)/mi', implode("\n", $answer['headers']), $match)) {
            $this->cookie = $match[1];
        }
        return $answer;
    }
}
