<?php
// Created with "composer entries", do not edit. The files outside of the folder "versions", updates put them there.
return array (
  'start.php' => '<?php
// Returns the folder of the active version. Its name is in the second line of current.php, so changing that file switches the version.
// Updates do not replace this file and the entry points, so they have to work with every version.

const ROOT = __DIR__;

return (function (): string {
    // While an update is being installed, the browser of the admin tries out the new version with a secret address.
    $trial = is_string($_GET[\'trial\'] ?? null) ? hash(\'sha256\', $_GET[\'trial\']) : \'\';
    $content = $trial === \'\' ? \'\' : (string) @file_get_contents(ROOT . \'/data/trial.php\');
    if (preg_match(\'/^<\\?php exit; \\?>\\s+([a-f0-9]{64}) (\\d+) ([a-z0-9][a-z0-9.-]*)\\s*$/Di\', $content, $match)
        && hash_equals($match[1], $trial) && (int) $match[2] > time() && is_dir(ROOT . "/versions/$match[3]")) {
        ini_set(\'display_errors\', \'0\'); // so that an error leads to status 500
        return ROOT . "/versions/$match[3]";
    }
    // Read as text. The first line keeps web servers from showing which version is running.
    $content = (string) @file_get_contents(ROOT . \'/current.php\');
    $found = preg_match(\'/^<\\?php exit; \\?>\\s+([a-z0-9][a-z0-9.-]*)\\s*$/Di\', $content, $match);
    $folder = ROOT . \'/versions/\' . ($match[1] ?? \'\');
    if (!$found || !is_dir($folder)) {
        http_response_code(500);
        header(\'Content-Type: text/plain; charset=utf-8\');
        header(\'Cache-Control: no-store\');
        exit("The second line of current.php has to be the name of a folder in \\"versions\\".\\n");
    }
    return $folder;
})();
',
  'admin/index.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/admin.php\';
',
  'api/lists.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/api.php\';
',
  'api/recipes.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/recipes.php\';
',
  'assets/index.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/asset.php\';
',
  'config.sample.php' => '<?php
// Optional, mostly needed behind a proxy: copy this file to config.php and fill it in.
return [
    // Public address of this folder, for example https://example.org/pass-the-list
    // Leave empty to derive it from the request. With https:// the application relies on the proxy
    // to redirect all visitors to HTTPS.
    \'baseUrl\' => \'\',

    // Header in which your proxy sends the address of the visitor, for example X-Forwarded-For.
    // Without it, five failed attempts by anyone block signing in for everybody.
    // Only set it if all requests come through the proxy, otherwise the limit can be bypassed.
    \'ipHeader\' => \'\',

    // Whether the settings page can look for updates and install them. With false, only you can, for example with FTP.
    \'updates\' => true,
];
',
  'index.php' => '<?php
// The application folder itself has no content, the admin page is the place to start.
header(\'Location: admin/\');
',
  'lists/index.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/list.php\';
',
  'recipes/index.php' => '<?php
require (require __DIR__ . \'/../start.php\') . \'/recipe.php\';
',
);
