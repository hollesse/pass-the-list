<?php
// Returns the folder of the active version. Its name is in the second line of current.php, so changing that file switches the version.
// Updates do not replace this file and the entry points, so they have to work with every version.

const ROOT = __DIR__;

return (function (): string {
    // While an update is being installed, the browser of the admin tries out the new version with a secret address.
    $trial = is_string($_GET['trial'] ?? null) ? hash('sha256', $_GET['trial']) : '';
    $content = $trial === '' ? '' : (string) @file_get_contents(ROOT . '/data/trial.php');
    if (preg_match('/^<\?php exit; \?>\s+([a-f0-9]{64}) (\d+) ([a-z0-9][a-z0-9.-]*)\s*$/Di', $content, $match)
        && hash_equals($match[1], $trial) && (int) $match[2] > time() && is_dir(ROOT . "/versions/$match[3]")) {
        ini_set('display_errors', '0'); // so that an error leads to status 500
        return ROOT . "/versions/$match[3]";
    }
    // Read as text. The first line keeps web servers from showing which version is running.
    $content = (string) @file_get_contents(ROOT . '/current.php');
    $found = preg_match('/^<\?php exit; \?>\s+([a-z0-9][a-z0-9.-]*)\s*$/Di', $content, $match);
    $folder = ROOT . '/versions/' . ($match[1] ?? '');
    if (!$found || !is_dir($folder)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit("The second line of current.php has to be the name of a folder in \"versions\".\n");
    }
    return $folder;
})();
