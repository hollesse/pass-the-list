<?php
declare(strict_types=1);

// Styles, scripts and pictures. A file that is in neither list is not delivered.

// For the pages of lists and for signing in.
const PUBLIC_ASSETS = ['ds.css', 'logo.svg', 'bag.svg', 'flag-en.svg', 'flag-de.svg', 'share.js', 'share.png'];
// The admin page delivers these after signing in.
const ADMIN_ASSETS = ['admin.js', 'api.js'];
const ASSET_TYPES = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png'];

/** The address of a file, as HTML. It changes with the content, so browsers load it again after an update. */
function asset(string $root, string $file): string
{
    $folder = in_array($file, ADMIN_ASSETS, true) ? 'admin' : 'assets';
    return "$root$folder/?file=$file&amp;v=" . substr(hash_file('sha256', __DIR__ . "/../assets/$file"), 0, 12);
}

function sendAsset(mixed $name, array $allowed): never
{
    if (!in_array($name, $allowed, true)) {
        http_response_code(404);
        exit;
    }
    $file = __DIR__ . "/../assets/$name";
    header('Content-Type: ' . ASSET_TYPES[pathinfo($name, PATHINFO_EXTENSION)]);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: ' . ($allowed === PUBLIC_ASSETS ? 'public' : 'private') . ', max-age=31536000, immutable');
    readfile($file);
    exit;
}
