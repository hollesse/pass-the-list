<?php
declare(strict_types=1);

// Puts the files outside of the folder "versions" into a PHP file of the version: composer entries
// That way an update brings them along, see placeEntries() in app/versions/dev/src/update.php.

$app = dirname(__DIR__) . '/app';
$entries = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = substr($file->getPathname(), strlen($app) + 1);
    // Hosts and people change .htaccess, and the other two belong to the installation.
    if (preg_match('~^(versions|data)/|(^|/)\.|^(current|config)\.php$~', $path) !== 1) {
        $entries[$path] = file_get_contents($file->getPathname());
    }
}
uksort($entries, fn ($a, $b) => [$a !== 'start.php', $a] <=> [$b !== 'start.php', $b]); // the others need start.php
$file = "<?php\n// Created with \"composer entries\", do not edit. The files outside of the folder \"versions\", updates put them there.\n"
    . 'return ' . var_export($entries, true) . ";\n";
file_put_contents($argv[1] ?? "$app/versions/dev/src/entries.php", $file);
