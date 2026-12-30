<?php
declare(strict_types=1);

// Puts openapi.yaml into a PHP file for the admin page: composer openapi
// Web servers run PHP files instead of delivering them, so only people who are signed in can see it.

require __DIR__ . '/../vendor/autoload.php';

$yaml = file_get_contents(__DIR__ . '/../openapi.yaml');
$json = json_encode(Symfony\Component\Yaml\Yaml::parse($yaml), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$file = "<?php\n// Created from openapi.yaml with \"composer openapi\", do not edit. The JSON has the same content, because PHP cannot read YAML.\n"
    . "return ['yaml' => <<<'YAML'\n$yaml\nYAML, 'json' => <<<'JSON'\n$json\nJSON];\n";
file_put_contents($argv[1] ?? __DIR__ . '/../app/versions/dev/src/openapi.php', $file);
