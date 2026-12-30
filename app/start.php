<?php
// Returns the folder of the active version. Its name is in the second line of current.php, so changing that file switches the version.
// Updates do not replace this file and the entry points, so they have to work with every version.

const ROOT = __DIR__;

return (function (): string {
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
