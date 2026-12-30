<?php
declare(strict_types=1);

// The page "api" of the admin area: shows openapi.yaml and sends requests with the script api.js.

/** The description of the API, as YAML and decoded. */
function openApi(): array
{
    $file = require __DIR__ . '/openapi.php';
    return [$file['yaml'], json_decode($file['json'], true, 64, JSON_THROW_ON_ERROR)];
}

function sendOpenApi(): never
{
    header('Content-Type: application/yaml; charset=utf-8');
    header('Content-Disposition: attachment; filename="openapi.yaml"');
    echo openApi()[0];
    exit;
}

function apiPage(): string
{
    $t = texts();
    $api = openApi()[1];
    $base = baseUrl(config('baseUrl'), $_SERVER, 1);
    $endpoints = '';
    foreach ($api['paths'] as $path => $methods) {
        foreach ($methods as $method => $operation) {
            $endpoints .= endpoint($api, $base, $path, strtoupper($method), $operation);
        }
    }
    $tokens = pageUrl('tokens');
    $download = h(pageUrl('api') . '&file=openapi.yaml');
    return <<<HTML
    <p>{$t['apiText']}</p>
    <div class="actions"><a class="button" href="$download">{$t['download']}</a></div>
    <label class="field">{$t['apiToken']}<input type="password" autocomplete="off" spellcheck="false" placeholder="ptl_…" aria-describedby="token-hint" data-token></label>
    <p class="note" id="token-hint">{$t['apiTokenText']} <a href="$tokens">{$t['create']}</a></p>
    <div class="endpoints">
    $endpoints</div>
    HTML;
}

function endpoint(array $api, string $base, string $path, string $method, array $operation): string
{
    $t = texts();
    $id = h($operation['operationId']);
    $summary = h($operation['summary']);
    $description = paragraphs($operation['description'] ?? '');
    $isPublic = ($operation['security'] ?? null) === [];
    $access = $isPublic ? "<p class=\"note\">{$t['noToken']}</p>" : '';
    $address = h($base . $path);
    $relative = h('..' . $path);

    $parameters = array_map(fn ($parameter) => resolve($api, $parameter), $operation['parameters'] ?? []);
    $inputs = implode('', array_map(function (array $parameter): string {
        $name = h($parameter['name']);
        $pattern = h(trim($parameter['schema']['pattern'] ?? '.*', '^$'));
        return "<label class=\"field\"><code>$name</code><input name=\"$name\" required pattern=\"$pattern\" autocomplete=\"off\" autocapitalize=\"none\" spellcheck=\"false\" data-parameter></label>";
    }, $parameters));

    $body = $operation['requestBody']['content']['application/json'] ?? null;
    $fields = '';
    if ($body) {
        $fields = "<h3>{$t['fields']}</h3>" . schemaFields($api, $body['schema']);
        $examples = array_column($body['examples'], 'value', 'summary');
        $first = h(prettyJson(reset($examples)));
        $options = implode('', array_map(
            fn ($summary, $value) => '<option value="' . h(prettyJson($value)) . '">' . h($summary) . '</option>',
            array_keys($examples),
            $examples,
        ));
        $inputs .= "<label class=\"field\">{$t['example']}<select data-examples>$options</select></label>"
            . "<label class=\"field\">{$t['body']}<textarea rows=\"14\" spellcheck=\"false\" data-body>$first</textarea></label>";
    }

    $responses = '';
    foreach ($operation['responses'] as $status => $response) {
        $responses .= response($api, (string) $status, resolve($api, $response));
    }
    $kind = $method === 'DELETE' ? 'danger solid' : 'primary';
    return <<<HTML
    <details class="endpoint" id="$id">
      <summary><b class="method">$method</b><code>$path</code><span>$summary</span></summary>
      <div class="stack">
        $description$access
        $fields
        <h3>{$t['responses']}</h3>
        <dl class="fields">$responses</dl>
        <h3>{$t['tryOut']}</h3>
        <form class="stack" data-request="$method" data-url="$relative" data-address="$address" data-public="$isPublic">
          $inputs
          <p class="label">{$t['command']}</p>
          <pre tabindex="0"><code data-command></code></pre>
          <div class="actions"><button class="button $kind">{$t['send']}</button></div>
          <div class="stack" role="status" data-answer data-failed="{$t['noAnswer']}" hidden><p class="label"></p><pre class="tall" tabindex="0"><code></code></pre></div>
        </form>
      </div>
    </details>

    HTML;
}

/** Shows the fields of successful answers and examples of others. Errors look the same everywhere. */
function response(array $api, string $status, array $response): string
{
    $text = h($response['description']);
    $content = $response['content']['application/json'] ?? $response['content']['application/problem+json'] ?? [];
    $more = $status[0] === '2' && $content ? schemaFields($api, $content['schema']) : '';
    if (isset($content['example'])) {
        $more .= '<pre tabindex="0"><code>' . h(prettyJson($content['example'])) . '</code></pre>';
    }
    $more = $more === '' ? '' : '<details><summary>' . h(text('details')) . "</summary><div class=\"stack\">$more</div></details>";
    return "<dt><code>$status</code></dt><dd>$text$more</dd>";
}

/** All fields of an object, those of nested objects and arrays too. */
function schemaFields(array $api, array $schema): string
{
    $rows = '';
    $walk = function (array $schema, string $prefix) use (&$walk, &$rows, $api): void {
        foreach ($schema['properties'] ?? [] as $name => $field) {
            $field = resolve($api, $field);
            $required = in_array($name, $schema['required'] ?? [], true) ? ', <b>' . h(text('required')) . '</b>' : '';
            $rows .= '<dt><code>' . h($prefix . $name) . '</code></dt><dd><p class="note">' . h(limits($field)) . "$required</p>"
                . paragraphs($field['description'] ?? '') . '</dd>';
            $isArray = $field['type'] === 'array';
            $walk($isArray ? resolve($api, $field['items']) : $field, $prefix . $name . ($isArray ? '[].' : '.'));
        }
    };
    $walk(resolve($api, $schema), '');
    return "<dl class=\"fields\">$rows</dl>";
}

/** "string, min 1, max 120" */
function limits(array $schema): string
{
    $parts = [$schema['format'] ?? $schema['type']];
    if (isset($schema['enum'])) {
        $parts[] = implode(' | ', $schema['enum']);
    }
    foreach (['minimum' => 'min', 'minLength' => 'min', 'minItems' => 'min', 'maximum' => 'max', 'maxLength' => 'max', 'maxItems' => 'max', 'default' => 'default'] as $key => $word) {
        if (isset($schema[$key])) {
            $parts[] = "$word $schema[$key]";
        }
    }
    return implode(', ', $parts);
}

function resolve(array $api, array $part): array
{
    if (!isset($part['$ref'])) {
        return $part;
    }
    foreach (explode('/', substr($part['$ref'], 2)) as $key) {
        $api = $api[$key];
    }
    return $api;
}

function prettyJson(array $value): string
{
    // Two spaces, so that the examples fit on a phone.
    $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return preg_replace_callback('/^ +/m', fn ($match) => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
}

/** Paragraphs and `code` of a description. */
function paragraphs(string $text): string
{
    $parts = array_filter(array_map('trim', explode("\n\n", $text)));
    return implode('', array_map(fn ($part) => '<p>' . preg_replace('/`([^`]+)`/', '<code>$1</code>', h($part)) . '</p>', $parts));
}
