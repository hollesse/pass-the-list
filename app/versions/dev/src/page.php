<?php
declare(strict_types=1);

// Frame and texts for the pages that people see.

require __DIR__ . '/assets.php';

// Pages explain an error in HTML instead of JSON.
set_exception_handler(function (Throwable $e): void {
    logError($e);
    sendMessage(500, text('broken'), text('brokenText'), '../');
});

const PROJECT_URL = 'https://hollesse.github.io/pass-the-list/';

const TEXTS = [
    'en' => [
        'ingredient' => 'item', 'ingredients' => 'items', 'available' => 'available for another %s',
        'add' => 'Add to Bring!',
        'share' => 'Share', 'linkCopied' => 'Link copied', 'hint' => 'In Bring! you can deselect what you already have.',
        'gone' => 'This list is no longer available', 'goneText' => 'Lists are only kept for a short time. Please ask the person who sent you the link.',
        'made' => 'Made with Pass the List', 'madeText' => 'Pass the List turns any shopping list into a page like this one, which you can share and add to the Bring! shopping app. It is free, open source and runs on your own web hosting.',
        'more' => 'Discover Pass the List',
        'delete' => 'Delete', 'cancel' => 'Cancel', 'admin' => 'Admin', 'menu' => 'Menu', 'signOut' => 'Sign out', 'settings' => 'Settings',
        'lists' => 'Lists', 'noLists' => 'No lists right now. Create one, or let an app send it to the API.',
        'newList' => 'New list', 'edit' => 'Edit list', 'change' => 'Edit', 'save' => 'Save', 'title' => 'Name', 'titleExample' => 'Barbecue on Saturday',
        'items' => 'Items', 'item' => 'Item', 'amount' => 'Amount', 'note' => 'Note', 'newItem' => 'New item', 'addItem' => 'Add', 'remove' => 'Remove', 'itemExample' => '500 g carrots (fresh)',
        'itemsText' => '“Add” or Enter splits the line into amount, item and note. You can also paste several lines at once.',
        'language' => 'Language', 'pageLanguage' => 'Language of the page', 'availableFor' => 'Available for', 'keep' => 'As before, another %s',
        'listSaved' => 'The list has been saved. Now you can share it.',
        'incomplete' => 'Please enter a name for the list and at least one item. Every item needs a name too.', 'tooLong' => 'At most 200 items are possible, with up to 200 characters each.',
        'recipes' => 'Recipes', 'recipe' => 'Recipe', 'newRecipe' => 'New recipe', 'edit-recipe' => 'Edit recipe', 'noRecipes' => 'No recipes yet. Create one, or let an app send it to the API.',
        'search' => 'Search recipes', 'searchExample' => 'Name or ingredient', 'noMatch' => 'No recipe matches.', 'sharedNote' => 'shared',
        'recipeItem' => 'ingredient', 'recipeItems' => 'ingredients', 'serving' => 'serving', 'servings' => 'servings', 'fewer' => 'Fewer servings', 'moreServings' => 'More servings',
        'ingredientList' => 'Ingredients', 'ingredientName' => 'Ingredient', 'newIngredient' => 'New ingredient', 'recipeExample' => 'Carrot soup', 'servingsField' => 'Servings', 'minutesField' => 'Minutes (optional)',
        'ingredientsText' => '“Add” or Enter splits the line into amount, ingredient and note. You can also paste several lines at once.',
        'picture' => 'Picture', 'choosePicture' => 'Choose picture', 'removePicture' => 'Remove picture', 'pictureFailed' => 'This picture cannot be read. Please choose another one, best a JPEG or PNG.',
        'recipeSaved' => 'The recipe has been saved.', 'recipeDeleted' => 'The recipe has been deleted.', 'recipeShared' => 'The recipe is shared now.', 'recipePrivate' => 'The recipe is private again.',
        'incompleteRecipe' => 'Please enter a name, 1 to 100 servings and at least one ingredient. Every ingredient needs a name too.', 'recipeTooLong' => 'At most 200 ingredients are possible, with up to 200 characters each.', 'wrongMinutes' => 'Please enter 1 to 2880 minutes, or leave the field empty.',
        'recipeGone' => 'This recipe has been deleted in the meantime. If you save it, it gets a new link.',
        'shareLink' => 'Share link', 'visibility' => 'Who can see the recipe', 'private' => 'Private', 'privateText' => 'Only you can see it', 'withLink' => 'With link', 'withLinkText' => 'Everyone with the link can see it',
        'askRecipe' => 'Delete this recipe?', 'askRecipeText' => 'It is gone for good, and its link stops working.',
        'shopping' => 'Shopping list from recipes', 'shoppingText' => 'Choose recipes and servings. Equal ingredients are added up, and you can still change everything before you save the list.', 'createShopping' => 'Create shopping list', 'noChoice' => 'Please choose at least one recipe, with 1 to 100 servings.', 'servingsOf' => 'Servings of %s',
        'noRecipe' => 'This recipe is not available', 'noRecipeText' => 'It has been deleted or is no longer shared. Please ask the person who sent you the link.',
        'preparation' => 'Preparation', 'steps' => 'Steps', 'step' => 'Step', 'newStep' => 'New step', 'move' => 'Move: drag, or use the arrow keys', 'stepExample' => 'Peel and slice the carrots.',
        'stepsText' => 'If you paste several lines, each one becomes a step.',
        'stepsTooLong' => 'At most 50 steps are possible, with up to 1000 characters each.',
        'signInAgain' => 'Please sign in again. What you entered will still be there.', 'restored' => 'Your entries are back, but not saved yet.',
        'listGone' => 'This list has expired in the meantime. If you save it, it gets a new link.',
        'askList' => 'Delete this list?', 'askListText' => 'Its page and the link for Bring! will stop working right away.',
        'tokens' => 'API tokens', 'tokensText' => 'Every app that sends lists or recipes needs a token. Create a separate one for each app, so you can revoke it on its own.',
        'noTokens' => 'No tokens yet.', 'name' => 'Name', 'nameExample' => 'Meal planner', 'valid' => 'Valid for', 'create' => 'Create token',
        'days30' => '30 days', 'days90' => '90 days', 'days365' => '1 year', 'days0' => 'No expiry',
        'newToken' => 'Copy the new token now. It will not be shown again.', 'copy' => 'Copy', 'copied' => 'Copied',
        'validFor' => 'valid for another %s', 'forever' => 'no expiry', 'expired' => 'expired', 'used' => 'last used %s', 'unused' => 'never used',
        'askToken' => 'Delete this token?', 'askTokenText' => 'The app that uses it can no longer send anything.',
        'api' => 'API', 'apiText' => 'This is how apps send lists and recipes. You can try everything out here. The requests are real: they create and delete lists and recipes of this installation.',
        'download' => 'Download openapi.yaml', 'apiToken' => 'API token for trying it out', 'apiTokenText' => 'It is not stored, and is gone when you leave this page.',
        'noToken' => 'Works without a token.', 'fields' => 'Fields', 'required' => 'required', 'responses' => 'Responses', 'details' => 'Details',
        'tryOut' => 'Try it out', 'example' => 'Example', 'body' => 'Content', 'command' => 'As a command', 'send' => 'Send', 'noAnswer' => 'No answer. Is the server reachable?',
        'updates' => 'Updates', 'updatesText' => 'Your server only asks GitHub when you choose “Look for updates”. It installs nothing that is not sealed by the project.',
        'updateSearch' => 'Look for updates', 'updateNone' => 'You have the newest version.', 'updateFound' => 'Version %s is available.', 'updateNews' => 'What is new?',
        'updateInstall' => 'Install', 'updateHint' => 'Please enter your password again. Your lists, recipes, tokens and settings stay.', 'updateRuns' => 'Installing …',
        'updateTrial' => 'The new version is being tried out. Please keep this page open.', 'updated' => 'The update is installed.',
        'wrongPassword' => 'The password is not correct.',
        'updateBroken' => 'The new version does not work on your web hosting. Nothing has been changed, the previous one is still running.',
        'updateFalse' => 'The update is not genuine or damaged, so it has not been installed. If this happens again in ten minutes, please report it to the project.',
        'updateOffline' => 'GitHub cannot be reached at the moment. Please try again later.',
        'updateChanged' => 'There is a different version by now. Please look for updates again.', 'updateBusy' => 'An update is already running.',
        'updateFtp' => 'Version %s changes files in folders that PHP may not write to on your web hosting. Please install it by FTP, as described in the readme.',
        'updateEntries' => 'Some files of this version are missing or old, and PHP may not replace them on your web hosting. Please upload the whole version by FTP, as described in the readme.',
        'updatePhp' => 'The new version needs PHP %s or newer. You can usually choose it in the settings of your web hosting.',
        'updateExtensions' => 'Your web hosting lacks PHP extensions for updates: %s. You can still install updates by FTP.',
        'updateWrite' => 'PHP may not write to the folder of the application. You can still install updates by FTP.',
        'updateSpace' => 'There is not enough space on your web hosting.',
        'updateKnown' => 'The file data/updates.php is damaged. Delete it by FTP and try again.',
        'switchOff' => 'Switch off the admin page', 'switchOffText' => 'If you do not need it at the moment, switch it off. Then nobody can sign in, and your apps keep working.',
        'switchOffButton' => 'Switch off', 'askOff' => 'Switch off the admin page?',
        'askOffText' => 'To switch it on again, delete the file data/admin-off.php on your web hosting.',
        'off' => 'The admin page is switched off', 'offText' => 'To switch it on again, delete the file data/admin-off.php on your web hosting.',
        'listDeleted' => 'The list has been deleted.', 'tokenDeleted' => 'The token has been deleted.',
        'failed' => 'That did not work', 'failedText' => 'Please open the admin page again and repeat the step.',
        'setup' => 'Create your admin account', 'setupButton' => 'Create account',
        'code' => 'Setup code', 'codeText' => 'It is in the file data/setup-code.php on your web hosting. This proves that the installation is yours.',
        'user' => 'User', 'password' => 'Password', 'passwordText' => 'At least 12 characters.',
        'signIn' => 'Sign in', 'signInButton' => 'Sign in',
        'wrongCode' => 'The setup code is not correct.', 'badAccount' => 'Please enter a user and a password with at least 12 characters. The limit is 72, umlauts and emoji count more than once.',
        'wrongLogin' => 'User or password is not correct.', 'tooMany' => 'Too many attempts. Please try again in 15 minutes.',
        'unsafe' => 'Please use HTTPS', 'unsafeText' => 'Without HTTPS, others could read your password. Open this page with https:// in front. If a proxy handles HTTPS, set baseUrl in config.php.',
        'broken' => 'Something went wrong', 'brokenText' => 'The error log of your web hosting contains the cause. Often it is a typing error in config.php.',
        'version' => 'Version %s',
        'readOnly' => 'The data folder is not writable', 'readOnlyText' => 'Allow PHP to write to the folder data, then reload this page.',
    ],
    'de' => [
        'ingredient' => 'Artikel', 'ingredients' => 'Artikel', 'available' => 'noch %s verfügbar',
        'add' => 'Zu Bring! hinzufügen',
        'share' => 'Teilen', 'linkCopied' => 'Link kopiert', 'hint' => 'In Bring! kannst du abwählen, was du schon hast.',
        'gone' => 'Diese Liste gibt es nicht mehr', 'goneText' => 'Listen werden nur kurz aufbewahrt. Frag am besten die Person, die dir den Link geschickt hat.',
        'made' => 'Erstellt mit Pass the List', 'madeText' => 'Pass the List macht aus jeder Einkaufsliste eine Seite wie diese, zum Teilen und Übernehmen in die Einkaufs-App Bring!. Kostenlos, Open Source und auf deinem eigenen Webspace.',
        'more' => 'Pass the List kennenlernen',
        'delete' => 'Löschen', 'cancel' => 'Abbrechen', 'admin' => 'Verwaltung', 'menu' => 'Menü', 'signOut' => 'Abmelden', 'settings' => 'Einstellungen',
        'lists' => 'Listen', 'noLists' => 'Gerade keine Listen. Lege eine an oder lass sie von einer App an die API senden.',
        'newList' => 'Neue Liste', 'edit' => 'Liste bearbeiten', 'change' => 'Bearbeiten', 'save' => 'Speichern', 'title' => 'Name', 'titleExample' => 'Grillen am Samstag',
        'items' => 'Artikel', 'item' => 'Artikel', 'amount' => 'Menge', 'note' => 'Hinweis', 'newItem' => 'Neuer Artikel', 'addItem' => 'Hinzufügen', 'remove' => 'Entfernen', 'itemExample' => '500 g Karotten (frisch)',
        'itemsText' => '„Hinzufügen“ oder Enter teilt die Zeile in Menge, Artikel und Hinweis auf. Du kannst auch mehrere Zeilen auf einmal einfügen.',
        'language' => 'Sprache', 'pageLanguage' => 'Sprache der Seite', 'availableFor' => 'Verfügbar für', 'keep' => 'Wie bisher, noch %s',
        'listSaved' => 'Die Liste ist gespeichert. Jetzt kannst du sie teilen.',
        'incomplete' => 'Bitte gib einen Namen für die Liste und mindestens einen Artikel ein. Auch jeder Artikel braucht einen Namen.', 'tooLong' => 'Möglich sind höchstens 200 Artikel mit je bis zu 200 Zeichen.',
        'recipes' => 'Rezepte', 'recipe' => 'Rezept', 'newRecipe' => 'Neues Rezept', 'edit-recipe' => 'Rezept bearbeiten', 'noRecipes' => 'Noch keine Rezepte. Lege eins an oder lass es von einer App an die API senden.',
        'search' => 'Rezepte suchen', 'searchExample' => 'Name oder Zutat', 'noMatch' => 'Kein Rezept passt dazu.', 'sharedNote' => 'geteilt',
        'recipeItem' => 'Zutat', 'recipeItems' => 'Zutaten', 'serving' => 'Portion', 'servings' => 'Portionen', 'fewer' => 'Weniger Portionen', 'moreServings' => 'Mehr Portionen',
        'ingredientList' => 'Zutaten', 'ingredientName' => 'Zutat', 'newIngredient' => 'Neue Zutat', 'recipeExample' => 'Karottensuppe', 'servingsField' => 'Portionen', 'minutesField' => 'Minuten (optional)',
        'ingredientsText' => '„Hinzufügen“ oder Enter teilt die Zeile in Menge, Zutat und Hinweis auf. Du kannst auch mehrere Zeilen auf einmal einfügen.',
        'picture' => 'Bild', 'choosePicture' => 'Bild auswählen', 'removePicture' => 'Bild entfernen', 'pictureFailed' => 'Dieses Bild lässt sich nicht lesen. Bitte wähle ein anderes, am besten JPEG oder PNG.',
        'recipeSaved' => 'Das Rezept ist gespeichert.', 'recipeDeleted' => 'Das Rezept ist gelöscht.', 'recipeShared' => 'Das Rezept ist jetzt geteilt.', 'recipePrivate' => 'Das Rezept ist wieder privat.',
        'incompleteRecipe' => 'Bitte gib einen Namen, 1 bis 100 Portionen und mindestens eine Zutat ein. Auch jede Zutat braucht einen Namen.', 'recipeTooLong' => 'Möglich sind höchstens 200 Zutaten mit je bis zu 200 Zeichen.', 'wrongMinutes' => 'Bitte gib 1 bis 2880 Minuten ein oder lass das Feld leer.',
        'recipeGone' => 'Dieses Rezept wurde inzwischen gelöscht. Wenn du es speicherst, bekommt es einen neuen Link.',
        'shareLink' => 'Link teilen', 'visibility' => 'Wer das Rezept sieht', 'private' => 'Privat', 'privateText' => 'Nur du siehst es', 'withLink' => 'Mit Link', 'withLinkText' => 'Alle mit dem Link sehen es',
        'askRecipe' => 'Dieses Rezept löschen?', 'askRecipeText' => 'Es ist dann endgültig weg, und sein Link funktioniert nicht mehr.',
        'shopping' => 'Einkaufsliste aus Rezepten', 'shoppingText' => 'Wähle Rezepte und Portionen. Gleiche Zutaten werden zusammengezählt, und vor dem Speichern kannst du noch alles ändern.', 'createShopping' => 'Einkaufsliste erstellen', 'noChoice' => 'Bitte wähle mindestens ein Rezept mit 1 bis 100 Portionen.', 'servingsOf' => 'Portionen für %s',
        'noRecipe' => 'Dieses Rezept ist nicht verfügbar', 'noRecipeText' => 'Es wurde gelöscht oder wird nicht mehr geteilt. Frag am besten die Person, die dir den Link geschickt hat.',
        'preparation' => 'Zubereitung', 'steps' => 'Schritte', 'step' => 'Schritt', 'newStep' => 'Neuer Schritt', 'move' => 'Verschieben: ziehen oder Pfeiltasten benutzen', 'stepExample' => 'Karotten schälen und in Scheiben schneiden.',
        'stepsText' => 'Fügst du mehrere Zeilen ein, wird jede ein eigener Schritt.',
        'stepsTooLong' => 'Möglich sind höchstens 50 Schritte mit je bis zu 1000 Zeichen.',
        'signInAgain' => 'Bitte melde dich noch einmal an. Deine Eingaben bleiben erhalten.', 'restored' => 'Deine Eingaben sind wieder da, aber noch nicht gespeichert.',
        'listGone' => 'Diese Liste ist inzwischen abgelaufen. Wenn du sie speicherst, bekommt sie einen neuen Link.',
        'askList' => 'Diese Liste löschen?', 'askListText' => 'Ihre Seite und der Link für Bring! funktionieren dann sofort nicht mehr.',
        'tokens' => 'API-Tokens', 'tokensText' => 'Jede App, die Listen oder Rezepte sendet, braucht einen Token. Lege pro App einen eigenen an, dann kannst du ihn einzeln sperren.',
        'noTokens' => 'Noch keine Tokens.', 'name' => 'Name', 'nameExample' => 'Essensplaner', 'valid' => 'Gültig', 'create' => 'Token anlegen',
        'days30' => '30 Tage', 'days90' => '90 Tage', 'days365' => '1 Jahr', 'days0' => 'Unbegrenzt',
        'newToken' => 'Kopiere den neuen Token jetzt. Er wird nicht noch einmal angezeigt.', 'copy' => 'Kopieren', 'copied' => 'Kopiert',
        'validFor' => 'noch %s gültig', 'forever' => 'unbegrenzt gültig', 'expired' => 'abgelaufen', 'used' => 'zuletzt benutzt am %s', 'unused' => 'noch nie benutzt',
        'askToken' => 'Diesen Token löschen?', 'askTokenText' => 'Die App, die ihn benutzt, kann dann nichts mehr senden.',
        'api' => 'API', 'apiText' => 'So senden Apps Listen und Rezepte. Du kannst hier alles ausprobieren. Die Anfragen sind echt: Sie legen Listen und Rezepte dieser Installation an und löschen sie. Die Beschreibungen gibt es nur auf Englisch.',
        'download' => 'openapi.yaml herunterladen', 'apiToken' => 'API-Token zum Ausprobieren', 'apiTokenText' => 'Er wird nicht gespeichert und ist weg, sobald du die Seite verlässt.',
        'noToken' => 'Funktioniert ohne Token.', 'fields' => 'Felder', 'required' => 'Pflicht', 'responses' => 'Antworten', 'details' => 'Einzelheiten',
        'tryOut' => 'Ausprobieren', 'example' => 'Beispiel', 'body' => 'Inhalt', 'command' => 'Als Befehl', 'send' => 'Senden', 'noAnswer' => 'Keine Antwort. Ist der Server erreichbar?',
        'updates' => 'Updates', 'updatesText' => 'Dein Server fragt nur bei GitHub nach, wenn du „Nach Updates suchen“ wählst. Er installiert nichts, was nicht vom Projekt versiegelt ist.',
        'updateSearch' => 'Nach Updates suchen', 'updateNone' => 'Du hast die neueste Version.', 'updateFound' => 'Version %s ist verfügbar.', 'updateNews' => 'Was ist neu?',
        'updateInstall' => 'Installieren', 'updateHint' => 'Bitte gib dein Passwort noch einmal ein. Listen, Rezepte, Tokens und Einstellungen bleiben.', 'updateRuns' => 'Wird installiert …',
        'updateTrial' => 'Die neue Version wird ausprobiert. Bitte lass diese Seite offen.', 'updated' => 'Das Update ist installiert.',
        'wrongPassword' => 'Das Passwort stimmt nicht.',
        'updateBroken' => 'Die neue Version funktioniert auf deinem Webspace nicht. Es wurde nichts geändert, die bisherige läuft weiter.',
        'updateFalse' => 'Das Update ist nicht echt oder beschädigt und wurde deshalb nicht installiert. Passiert das in zehn Minuten wieder, melde es bitte dem Projekt.',
        'updateOffline' => 'GitHub ist gerade nicht erreichbar. Bitte versuche es später noch einmal.',
        'updateChanged' => 'Inzwischen gibt es eine andere Version. Bitte suche noch einmal nach Updates.', 'updateBusy' => 'Es läuft schon ein Update.',
        'updateFtp' => 'Version %s ändert Dateien in Ordnern, in die PHP auf deinem Webspace nicht schreiben darf. Bitte installiere sie per FTP, wie in der Anleitung beschrieben.',
        'updateEntries' => 'Einige Dateien dieser Version fehlen oder sind veraltet, und PHP darf sie auf deinem Webspace nicht ersetzen. Bitte lade die ganze Version per FTP hoch, wie in der Anleitung beschrieben.',
        'updatePhp' => 'Die neue Version braucht PHP %s oder neuer. Das kannst du meist in den Einstellungen deines Webspace wählen.',
        'updateExtensions' => 'Deinem Webspace fehlen PHP-Erweiterungen für Updates: %s. Per FTP kannst du weiter aktualisieren.',
        'updateWrite' => 'PHP darf nicht in den Ordner der Anwendung schreiben. Per FTP kannst du weiter aktualisieren.',
        'updateSpace' => 'Auf deinem Webspace ist nicht genug Platz.',
        'updateKnown' => 'Die Datei data/updates.php ist beschädigt. Lösche sie per FTP und versuche es noch einmal.',
        'switchOff' => 'Verwaltung abschalten', 'switchOffText' => 'Brauchst du sie gerade nicht, schalte sie ab. Dann kann sich niemand anmelden, und deine Apps funktionieren weiter.',
        'switchOffButton' => 'Abschalten', 'askOff' => 'Verwaltung abschalten?',
        'askOffText' => 'Zum Einschalten löschst du auf deinem Webspace die Datei data/admin-off.php.',
        'off' => 'Die Verwaltung ist abgeschaltet', 'offText' => 'Zum Einschalten löschst du auf deinem Webspace die Datei data/admin-off.php.',
        'listDeleted' => 'Die Liste ist gelöscht.', 'tokenDeleted' => 'Der Token ist gelöscht.',
        'failed' => 'Das hat nicht geklappt', 'failedText' => 'Bitte öffne die Verwaltung neu und wiederhole den Schritt.',
        'setup' => 'Admin-Konto anlegen', 'setupButton' => 'Konto anlegen',
        'code' => 'Einrichtungscode', 'codeText' => 'Er steht auf deinem Webspace in der Datei data/setup-code.php. So ist sicher, dass die Installation dir gehört.',
        'user' => 'Benutzer', 'password' => 'Passwort', 'passwordText' => 'Mindestens 12 Zeichen.',
        'signIn' => 'Anmelden', 'signInButton' => 'Anmelden',
        'wrongCode' => 'Der Einrichtungscode stimmt nicht.', 'badAccount' => 'Bitte gib einen Benutzer und ein Passwort mit mindestens 12 Zeichen ein. Höchstens 72 sind möglich, Umlaute und Emojis zählen mehrfach.',
        'wrongLogin' => 'Benutzer oder Passwort stimmt nicht.', 'tooMany' => 'Zu viele Versuche. Bitte versuche es in 15 Minuten noch einmal.',
        'unsafe' => 'Bitte HTTPS benutzen', 'unsafeText' => 'Ohne HTTPS könnten andere dein Passwort mitlesen. Öffne diese Seite mit https:// am Anfang. Kümmert sich ein Proxy um HTTPS, trage baseUrl in config.php ein.',
        'broken' => 'Etwas ist schiefgelaufen', 'brokenText' => 'Die Ursache steht im Fehlerprotokoll deines Webspace. Oft ist es ein Tippfehler in config.php.',
        'version' => 'Version %s',
        'readOnly' => 'Der Ordner data ist nicht beschreibbar', 'readOnlyText' => 'Erlaube PHP, in den Ordner data zu schreiben, und lade diese Seite neu.',
    ],
];

const LANGUAGE_NAMES = ['en' => 'English', 'de' => 'Deutsch'];

const TRASH_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>';
const LOCK_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 11h12v9H6zM8.5 11V7.5a3.5 3.5 0 0 1 7 0V11"/></svg>';
const LINK_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14l4-4M8.5 11.5l-2 2a3 3 0 0 0 4.2 4.2l2-2M15.5 12.5l2-2a3 3 0 0 0-4.2-4.2l-2 2"/></svg>';
const CHECK_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
const PEN_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l1-4.5L16 4.5l3.5 3.5L8.5 19zM13.5 7l3.5 3.5"/></svg>';
const GRIP_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5h.01M15 5h.01M9 12h.01M15 12h.01M9 19h.01M15 19h.01"/></svg>';
const MINUS_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>';
const PLUS_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>';
const SHARE_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3M7.5 7.5L12 3l4.5 4.5M5 12v8h14v-8"/></svg>';
const MENU_ICON = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path class="bars" d="M3 6h18M3 12h18M3 18h18"/><path class="cross" d="M5 5l14 14M19 5L5 19"/></svg>';

/**
 * The language of the page. The page of a list or recipe sets its language, whoever looks at it. The admin page
 * remembers the choice in a cookie. Everything else follows the browser.
 */
function language(?string $set = null): string
{
    static $language = null;
    $chosen = $_COOKIE['pass-the-list-language'] ?? null;
    return $language = $set ?? $language
        ?? (in_array($chosen, LANGUAGES, true) ? $chosen : preferredLanguage($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
}

function text(string $key): string
{
    return TEXTS[language()][$key];
}

/** All texts in the current language, ready for HTML. */
function texts(): array
{
    return array_map(h(...), TEXTS[language()]);
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** "3 items" */
function ingredientCount(array $list): string
{
    $count = count($list['items']);
    return $count . ' ' . text($count === 1 ? 'ingredient' : 'ingredients');
}

/** "3 items, available for another 23 hours" */
function summary(array $list): string
{
    return ingredientCount($list) . ', '
        . sprintf(text('available'), remainingTime($list['expires'] - time(), language()));
}

/** "valid for another 29 days, last used 29 Dec 2026" */
function tokenSummary(array $token): string
{
    $rest = $token['expires'] === null ? null : $token['expires'] - time();
    $valid = match (true) {
        $rest === null => text('forever'),
        $rest <= 0 => text('expired'),
        default => sprintf(text('validFor'), remainingTime($rest, language())),
    };
    $used = $token['used'] === null
        ? text('unused')
        : sprintf(text('used'), date(language() === 'de' ? 'j.n.Y' : 'j M Y', $token['used']));
    return "$valid, $used";
}

/** Sends a whole page. $root leads from the page to the application folder, $head and $body are HTML. */
function sendPage(int $status, string $title, string $root, string $body, string $head = '', bool $sendsRequests = false): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Vary: Accept-Language');
    $connect = $sendsRequests ? " connect-src 'self';" : '';
    header("Content-Security-Policy: default-src 'none';$connect script-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    $language = language();
    [$icon, $style] = [asset($root, 'logo.svg'), asset($root, 'ds.css')];
    $title = h($title);
    echo <<<HTML
    <!DOCTYPE html>
    <html lang="$language">
    <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>$title</title>
    <link rel="icon" href="$icon" type="image/svg+xml">
    <link rel="stylesheet" href="$style">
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
    $bag = asset($root, 'bag.svg');
    sendPage($status, $title, $root, <<<HTML
    <main class="band sun fill">
      <div class="nav">$brand</div>
      <div class="split">
        <div class="stack"><h1>$title</h1><p class="lead">$text</p></div>
        <img class="art" src="$bag" width="540" height="500" alt="">
      </div>
    </main>
    HTML);
}

/** Opens the share menu of a phone or copies the link. The script share.js shows the button. $url is HTML. */
function shareButton(string $title, string $url, string $label = 'share'): string
{
    $title = h($title);
    $label = h(text($label));
    $done = h(text('linkCopied'));
    return "<button class=\"button share\" type=\"button\" hidden data-share=\"$url\" data-title=\"$title\" data-done=\"$done\">" . SHARE_ICON . "<span>$label</span></button>";
}

/** The entries of a receipt, as HTML. */
function itemRows(array $items): string
{
    return implode("\n", array_map(function (array $item): string {
        $note = $item['note'] === '' ? '' : ' <span class="note">' . h($item['note']) . '</span>';
        return '<li><span>' . h($item['name']) . $note . '</span><b>' . h($item['amount']) . '</b></li>';
    }, $items));
}

/** What messengers and Bring! read from the page of a list or a recipe. $json comes from recipeJson(). */
function sharingHead(string $title, array $items, string $url, ?string $image, string $json): string
{
    $image = $image === null ? asset(h(baseUrl(config('baseUrl'), $_SERVER, 1) . '/'), 'share.png') : h($image);
    [$title, $preview, $url] = [h($title), h(preview($items)), h($url)];
    $script = asset('../', 'share.js');
    return <<<HTML
    <meta property="og:type" content="website">
    <meta property="og:title" content="$title">
    <meta property="og:description" content="$preview">
    <meta property="og:url" content="$url">
    <meta property="og:image" content="$image">
    <script type="application/ld+json">$json</script>
    <script src="$script" defer></script>

    HTML;
}

/** Tells visitors what made this page. */
function projectFooter(): string
{
    $t = texts();
    $url = projectUrl();
    return <<<HTML
    <footer class="band leaf">
      <div class="split">
        <div class="stack"><h2>{$t['made']}</h2><p>{$t['madeText']}</p></div>
        <div class="actions"><a class="button" href="$url">{$t['more']}</a></div>
      </div>
    </footer>
    HTML;
}

/** The project website in the language of the page. */
function projectUrl(): string
{
    return PROJECT_URL . (language() === 'de' ? 'de/' : '');
}

/** A choice of the languages, for a list or a recipe. */
function languageField(string $chosen): string
{
    $options = '';
    foreach (LANGUAGE_NAMES as $code => $name) {
        $options .= "<option value=\"$code\"" . ($chosen === $code ? ' selected' : '') . ">$name</option>";
    }
    return '<label class="field">' . h(text('pageLanguage')) . "<select name=\"language\">$options</select></label>";
}

function brand(string $root): string
{
    $url = projectUrl();
    $logo = asset($root, 'logo.svg');
    return "<a class=\"brand\" href=\"$url\"><img src=\"$logo\" alt=\"\" width=\"40\" height=\"40\">Pass the List</a>";
}
