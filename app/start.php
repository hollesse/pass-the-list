<?php
// Returns the folder of the active version. Its name is in current.txt, so changing that file switches the version.
// Updates do not replace this file and the entry points, so they have to work with every version.

const ROOT = __DIR__;

return (function (): string {
    $version = trim((string) @file_get_contents(ROOT . '/current.txt'));
    $folder = ROOT . "/versions/$version";
    if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/Di', $version) || !is_dir($folder)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit("The file current.txt has to contain the name of a folder in \"versions\".\n");
    }
    return $folder;
})();
