<?php
declare(strict_types=1);

// Frame and texts for the pages that people see.

const PROJECT_URL = 'https://hollesse.github.io/bring-import/';

const TEXTS = [
    'en' => [
        'ingredient' => 'ingredient', 'ingredients' => 'ingredients', 'available' => 'available for another %s',
        'left' => '%s left', 'until' => 'Available until %s', 'add' => 'Add to Bring!',
        'open' => 'Open in Bring!', 'hint' => 'In Bring! you can deselect what you already have.',
        'gone' => 'This list is no longer available', 'goneText' => 'Lists are only kept for a short time. Please create it again in the app it came from.',
        'made' => 'Made with Bring Import', 'madeText' => 'Bring Import turns any ingredient list into a page like this one, ready for the Bring! shopping app. It is free, open source and runs on your own web hosting.',
        'more' => 'Discover Bring Import',
        'lists' => 'Your lists', 'admin' => 'Lists', 'view' => 'View page', 'delete' => 'Delete', 'confirm' => 'Delete for good',
        'empty' => 'No lists right now', 'emptyText' => 'Lists sent to the API appear here until they expire.',
        'deleted' => 'The list has been deleted.', 'notDeleted' => 'The list could not be deleted. It may have expired.',
        'signIn' => 'Please sign in', 'signInText' => 'Use the user and the password from config.php.',
        'setup' => 'Not configured yet', 'setupText' => 'Copy config.sample.php to config.php and set a user and a password with at least 12 characters.',
    ],
    'de' => [
        'ingredient' => 'Zutat', 'ingredients' => 'Zutaten', 'available' => 'noch %s verfügbar',
        'left' => 'Noch %s', 'until' => 'Verfügbar bis %s', 'add' => 'Zu Bring! hinzufügen',
        'open' => 'In Bring! öffnen', 'hint' => 'In Bring! kannst du abwählen, was du schon hast.',
        'gone' => 'Diese Liste gibt es nicht mehr', 'goneText' => 'Listen werden nur kurz aufbewahrt. Bitte lege sie in der App, aus der sie kam, noch einmal an.',
        'made' => 'Erstellt mit Bring Import', 'madeText' => 'Bring Import macht aus jeder Zutatenliste eine Seite wie diese, bereit für die Einkaufs-App Bring!. Kostenlos, Open Source und auf deinem eigenen Webspace.',
        'more' => 'Bring Import kennenlernen',
        'lists' => 'Deine Listen', 'admin' => 'Listen', 'view' => 'Seite ansehen', 'delete' => 'Löschen', 'confirm' => 'Endgültig löschen',
        'empty' => 'Gerade keine Listen', 'emptyText' => 'Listen, die an die API gesendet werden, stehen hier bis zu ihrem Ablauf.',
        'deleted' => 'Die Liste ist gelöscht.', 'notDeleted' => 'Die Liste konnte nicht gelöscht werden. Vielleicht ist sie abgelaufen.',
        'signIn' => 'Bitte anmelden', 'signInText' => 'Benutzer und Passwort stehen in config.php.',
        'setup' => 'Noch nicht eingerichtet', 'setupText' => 'Kopiere config.sample.php als config.php und trage Benutzer und ein Passwort mit mindestens 12 Zeichen ein.',
    ],
];

function language(): string
{
    return preferredLanguage($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
}

function text(string $key): string
{
    return TEXTS[language()][$key];
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** "3 ingredients" */
function ingredientCount(array $list): string
{
    $count = count($list['items']);
    return $count . ' ' . text($count === 1 ? 'ingredient' : 'ingredients');
}

/** "3 ingredients, available for another 23 hours" */
function summary(array $list): string
{
    return ingredientCount($list) . ', '
        . sprintf(text('available'), remainingTime($list['expires'] - time(), language()));
}

/** Sends a whole page. $root leads from the page to the application folder, $head and $body are HTML. */
function sendPage(int $status, string $title, string $root, string $body, string $head = ''): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Vary: Accept-Language');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    $language = language();
    $title = h($title);
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="$language">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>$title</title>
    <link rel="icon" href="{$root}assets/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="{$root}assets/ds.css">
    $head</head>
    <body>
    $body
    </body>
    </html>
    HTML;
    exit;
}

/** A page with a short message instead of content. */
function sendMessage(int $status, string $title, string $text, string $root): never
{
    $title = h($title);
    $text = h($text);
    $brand = brand($root);
    sendPage($status, $title, $root, <<<HTML
    <main class="band sun fill">
      <div class="nav">$brand</div>
      <div class="split">
        <div class="stack"><h1>$title</h1><p class="lead">$text</p></div>
        <img class="art" src="{$root}assets/bag.svg" width="540" height="500" alt="">
      </div>
    </main>
    HTML);
}

function brand(string $root): string
{
    $url = PROJECT_URL . (language() === 'de' ? 'de/' : '');
    return "<a class=\"brand\" href=\"$url\"><img src=\"{$root}assets/logo.svg\" alt=\"\" width=\"40\" height=\"40\">Bring Import</a>";
}
