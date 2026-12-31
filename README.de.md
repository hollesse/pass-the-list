<p align="center"><img src="website/logo.svg" width="112" alt="Logo von Pass the List"></p>
<h1 align="center">Pass the List</h1>
<p align="center">Teile Einkaufslisten, die andere mit einem Fingertipp in <a href="https://www.getbring.com">Bring!</a> übernehmen.</p>
<p align="center"><a href="https://hollesse.github.io/pass-the-list/de/">Webseite</a> · <a href="openapi.yaml">API-Beschreibung</a> · <a href="README.md">English</a></p>

In Bring! teilst du eine ganze Liste mit festen Leuten. Pass the List ist für alles andere: Stelle eine Liste
zusammen, schicke den Link an wen du willst, und die anderen übernehmen sie in ihre eigene Bring!-Liste. Wer kein
Bring! hat, liest sie einfach auf der Seite.

Auch deine Rezepte sind hier gut aufgehoben: mit Bild, Portionen und Schritten, privat oder geteilt, wie du magst.

Apps und Skripte können ebenfalls Listen und Rezepte anlegen, über eine kleine API.

- Liste tippen oder einfügen, später bearbeiten und den Link teilen
- Rezepte sammeln und wiederfinden, jedes mit einem Link teilen, den du ein- und ausschaltest
- Portionen eines Rezepts umrechnen oder aus mehreren Rezepten eine Einkaufsliste machen
- Läuft auf einfachem Webspace mit PHP, mit Apache oder Nginx und ohne Datenbankserver
- Kein Konto und kein Passwort von Bring! nötig
- Jede App bekommt einen eigenen API-Token, mit oder ohne Ablaufdatum
- Listen laufen nach höchstens 30 Tagen von selbst ab, wenn du sie nicht verlängerst
- Doppelte Artikel aus der API werden zusammengefasst
- Jede Liste hat eine lesbare Seite, eine Verwaltung zeigt alle auf einen Blick und lässt sich abschalten

## Installation

Du brauchst einen öffentlichen Webspace mit HTTPS und PHP ab 8.1.

1. Lade `pass-the-list-v….zip` aus der [neuesten Version](https://github.com/hollesse/pass-the-list/releases)
   herunter, nicht „Source code“, und entpacke die Datei.
2. Lade den Ordner `pass-the-list` auf deinen Webspace, auch die versteckten Dateien `.htaccess`.
3. PHP muss in den Ordner `data` schreiben dürfen. Meistens geht das schon. Wenn nicht, siehst du es im nächsten
   Schritt.
4. Öffne `https://example.org/pass-the-list/admin/` und lege dein Admin-Konto an. Der Einrichtungscode steht auf dem
   Webspace in der Datei `data/setup-code.php`. So ist sicher, dass die Installation dir gehört.
5. Wähle „Neue Liste“ oder lege einen API-Token für deine App an. Der Token wird nur einmal angezeigt.

### Apache

Mehr ist nicht nötig.

### Nginx

Füge das in deinen Server-Block ein und passe den PHP-Socket an. Führt deine Seite schon PHP aus, brauchst du nur die
letzte Regel. Sie verhindert, dass andere herausfinden, welche Version läuft. Heißt dein Ordner anders, passe
`pass-the-list` an:

```nginx
index index.php;

location ~ \.php$ {
    try_files $uri =404;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}

location ~ /(\.ht|pass-the-list/versions/) {
    deny all;
}
```

Adressen müssen nicht umgeschrieben werden. Achte bei anderen
Servern darauf, dass sie PHP-Dateien ausführen und nie als Text ausliefern.

### Hinter einem Proxy

Kopiere `config.sample.php` als `config.php` und trage ein:

- `ipHeader`, zum Beispiel `X-Forwarded-For`, damit die Begrenzung der Anmeldeversuche jeden Besucher einzeln zählt.
  Das ist nur sicher, wenn alle Anfragen über den Proxy kommen.
- `baseUrl`, wenn die Links deiner Listen eine falsche Adresse enthalten oder die Verwaltung HTTPS verlangt, obwohl
  sich der Proxy darum kümmert. Der Proxy muss dann alle Besucher auf HTTPS umleiten.

### Aktualisieren

Es gibt zwei Wege: mit einem Klick in den Einstellungen oder per FTP. Listen, Rezepte, Tokens und Einstellungen bleiben bei beiden.

Pass the List sucht nie von selbst nach Updates und installiert keins ohne dich. Willst du von neuen Versionen erfahren,
wähle auf [GitHub](https://github.com/hollesse/pass-the-list) „Watch“, „Custom“ und „Releases“. Was neu ist, steht im
[Changelog](CHANGELOG.md) (auf Englisch). Welche Version läuft, steht in den Einstellungen.

#### Mit einem Klick

Das geht ab Version 0.1.0-alpha.4. Ältere Versionen musst du einmal per FTP aktualisieren.

1. Öffne in der Verwaltung die „Einstellungen“ und wähle „Nach Updates suchen“.
2. Gibt es eine neue Version, gib dein Passwort ein und wähle „Installieren“.
3. Lass die Seite offen, bis dort „Das Update ist installiert.“ steht.

Vor dem Installieren prüft dein Server das Siegel des Projekts. Danach probiert dein Browser die neue Version aus, während
Besucher noch die alte sehen. Klappt etwas nicht, läuft die alte Version weiter. Nutzt du eine Vorabversion wie
`1.1.0-alpha.1`, werden dir auch Vorabversionen angeboten.

PHP braucht dafür die Erweiterungen `curl`, `openssl` und `zip` und Schreibrechte im Ordner der Anwendung. Fehlt etwas, steht es auf
der Seite, und du kannst per FTP aktualisieren. `config.php`, `.htaccess` und deine Dateien in `data` ändern Updates nie.

Zum Abschalten dieser Updates kopierst du `config.sample.php` als `config.php` und setzt `'updates' => false`.

#### Per FTP

Das geht immer. Du brauchst es, wenn PHP auf deinem Webspace nicht in die Ordner schreiben darf, dann steht es in den Einstellungen.

1. Lade `pass-the-list-v….zip` aus dem [Release](https://github.com/hollesse/pass-the-list/releases) herunter und entpacke die Datei.
2. Sichere den Ordner `data` von deinem Webspace und, falls vorhanden, `config.php`.
3. Lade den Inhalt des Ordners `versions` in den Ordner `versions` auf deinem Webspace. Die bisherige Version bleibt
   daneben liegen.
4. Lade danach alles andere hoch und überschreibe vorhandene Dateien. Ordner müssen zusammengeführt werden, nicht
   ersetzt: In `data` liegen dein Konto, deine Tokens, deine Listen und deine Rezepte.
5. Öffne die Einstellungen und prüfe, ob dort die neue Version steht.

Die Reihenfolge ist wichtig: `current.php` schaltet auf die neue Version um, sie muss dann schon vollständig da sein.

#### Zurück zur vorherigen Version

Jede Version hat ihren eigenen Ordner in `versions`. Trage den Namen des vorherigen in die zweite Zeile der Datei
`current.php` ein.

Ein Update mit einem Klick behält die vorherige Version und löscht ältere. Nach einem Update per FTP kannst du ältere Ordner
selbst löschen, nur nie den, der in `current.php` steht.

### Wenn etwas nicht klappt

| Das siehst du | Das hilft |
| --- | --- |
| „Bitte HTTPS benutzen“ oder Status 403 | Öffne die Adresse mit `https://` am Anfang. |
| „Der Ordner data ist nicht beschreibbar“ | Gib PHP Schreibrechte für `data`, im Dateimanager deines Hosters oder per FTP. |
| „The second line of current.php has to be …“ | Lade den Ordner `versions` vollständig hoch und trage den Namen des Ordners darin in die zweite Zeile von `current.php` ein. |
| „Zu viele Versuche“ | Warte 15 Minuten oder lösche die Dateien `data/attempts-….php`. Erscheint es schon beim ersten Versuch, darf PHP nicht in `data` schreiben. |
| Status 401 trotz richtigem Token | Prüfe, ob die versteckte Datei `.htaccess` hochgeladen ist (Apache). |
| Bring! zeigt keine Zutaten | Der Server von Bring! muss die Seite öffnen können. Localhost, Heimnetze und Ordner mit Passwortschutz erreicht er nicht. |

## Eine Liste teilen

1. Wähle in der Verwaltung „Neue Liste“ und gib die Artikel ein, zum Beispiel `500 g Karotten (frisch)`. Jeder
   Eintrag wird in Menge, Artikel und Hinweis aufgeteilt, und du kannst alles anpassen. Fügst du mehrere Zeilen ein,
   wird jede ein eigener Artikel. Gängige deutsche und englische Einheiten werden erkannt, zum Beispiel
   `g`, `EL`, `Dosen` oder `Bund`.
2. Wähle, wie lange die Liste verfügbar ist (ohne Änderung 7 Tage), und die Sprache der Seite. Alle sehen die Seite
   in dieser Sprache.
3. Speichere die Liste und wähle „Teilen“. Am Handy öffnet sich das Teilen-Menü, am Computer wird der Link kopiert.

Beim Bearbeiten bleibt der Link gleich, und du kannst die Liste verlängern. Wer die Liste schon in Bring! übernommen hat, bekommt Änderungen nicht mit.

## Rezepte

Rezepte haben in der Verwaltung einen eigenen Bereich „Rezepte“. Sie bleiben, bis du sie löschst.

1. Wähle „Neues Rezept“ und gib Name, Portionen und Zutaten ein. Bild, Zeit und Schritte sind freiwillig. Einen Schritt
   verschiebst du, indem du ihn am Griff ziehst. Dein Browser verkleinert das Bild und entfernt Angaben wie den
   Aufnahmeort.
2. Ein neues Rezept ist privat. Zum Teilen tippst du oben auf „Privat“ und wählst „Mit Link“. Alle mit dem Link können
   es sehen, bis du wieder „Privat“ wählst. Teilst du es noch einmal, ist es derselbe Link wie vorher.
3. Mit − und + änderst du die Portionen, deine Besucher auch, und die Mengen passen sich an. „Zu Bring! hinzufügen“
   nimmt die Mengen, die auf der Seite stehen.

„Zu Bring! hinzufügen“ geht auch bei privaten Rezepten. Bring! bekommt dann einen Link, der 5 Minuten gilt. Danach führt
der Link zum Rezept, den Bring! sich merkt, ins Leere. Bring! übernimmt Name, Bild und Zutaten, aber nicht die Schritte.

„Einkaufsliste erstellen“ übernimmt die Zutaten mehrerer Rezepte in eine neue Liste und zählt gleiche zusammen. Vor dem
Speichern kannst du alles ändern.

## API

Setze deine Adresse und deinen Token ein. Das Beispiel ist für die Kommandozeile von macOS und Linux.

```sh
curl https://example.org/pass-the-list/api/lists.php \
  -H 'Authorization: Bearer TOKEN' \
  -H 'Content-Type: application/json' \
  -d '{
    "title": "Einkaufsliste",
    "language": "de",
    "items": [
      { "name": "Karotten", "amount": 500, "unit": "g" },
      { "name": "Eier", "amount": 6 },
      { "name": "Petersilie", "note": "frisch" }
    ]
  }'
```

Die Antwort enthält zwei Links:

- `url` ist die öffentliche Seite der Liste, zum Teilen.
- `bringUrl` öffnet die Liste in Bring!. Benutze ihn auf dem Handy.

| Feld | Pflicht | Bedeutung |
| --- | --- | --- |
| `title` | ja | Name der Liste |
| `items[].name` | ja | Der Artikel, ohne Menge |
| `items[].amount` | nein | Zahl |
| `items[].unit` | nein | Freier Text wie `g` oder `ml`, nur zusammen mit `amount` |
| `items[].note` | nein | Zusätzliche Angabe, zum Beispiel `frisch` |
| `expiresInHours` | nein | 1 bis 720 (30 Tage), Standard 24 |
| `language` | nein | Sprache der Seite und der Mehrzahl von Einheiten, `de` oder `en`, Standard `en`. Am besten immer angeben |

Rezepte haben eine eigene Adresse `api/recipes.php`, mit denselben Feldern `title`, `items` und `language`. Statt
`expiresInHours` gibt es diese Felder, alle freiwillig:

| Feld | Bedeutung |
| --- | --- |
| `servings` | Portionen, 1 bis 100, Standard 4. Am besten immer angeben |
| `minutes` | Wie lange es dauert |
| `steps` | Liste von Texten, höchstens 50 |
| `image` | JPEG-Bild in Base64, höchstens 2 MiB |
| `shared` | `false` hält das Rezept privat, `url` und `bringUrl` sind dann `null`. Standard `true` |

Kommt ein Artikel in einer Liste mehrfach vor, werden gleiche Einheiten addiert, auch bei Einzahl und Mehrzahl: 1 `Dose` und
1 `Dose` werden zu „2 Dosen“. Umgerechnet wird nicht: 1 `kg` und 500 `g` werden zu „1 kg (+ 500 g)“.

Grenzen, Fehler, Auflisten und Löschen beschreibt [openapi.yaml](openapi.yaml) (auf Englisch). Die Seite „API“ in der
Verwaltung zeigt dieselbe Beschreibung, und du kannst dort jede Anfrage ausprobieren.

**Kompatibilität:** Ab Version 1.0.0 funktionieren innerhalb einer Hauptversion bestehende Felder und Adressen weiter. Neue freiwillige
Felder können in Anfragen und Antworten dazukommen. Ignoriere deshalb Felder in Antworten, die du nicht kennst.
Unbekannte Felder in Anfragen werden abgelehnt, damit Tippfehler auffallen. Neue Sprachen und Einheiten können
dazukommen, und der Wortlaut zusammengefasster Einträge und Fehlermeldungen kann sich ändern. Werte bei Fehlern
deshalb den Status und `errors[].pointer` aus.

## Sicherheit

- Passwörter und Tokens werden nur als Hash gespeichert. Nach fünf Fehlversuchen ist die Anmeldung für diesen
  Anschluss bis zu 15 Minuten gesperrt.
- Jeder gültige Token darf alle Listen und Rezepte anlegen, auflisten und löschen. Gib ihn nur Apps, denen du vertraust.
- **Verwaltung abschalten**, wenn du sie nicht brauchst: Dann kann sich niemand anmelden, und deine Apps funktionieren
  weiter. Zum Einschalten löschst du auf dem Webspace `data/admin-off.php`. Über das Web geht das nicht.
- **Passwort vergessen?** Lösche auf dem Webspace `data/account.php` und öffne die Verwaltung. Dann kannst du mit
  einem neuen Code aus `data/setup-code.php` ein neues Konto anlegen. Tokens, Listen und Rezepte bleiben erhalten.

## Wo liegen die Daten?

Jede Liste, jedes Rezept, jedes Bild und jeder Token ist eine kleine Datei im Ordner `data` auf deinem Webspace. Ein direkter Aufruf der Datei zeigt
nichts. Nach dem Ablauf ist eine Liste nicht mehr abrufbar. Ihre Datei wird gelöscht, sobald jemand die
Liste oder die Verwaltung öffnet oder die nächste Liste angelegt wird.

Wer die Adresse einer Liste kennt, kann sie bis zum Ablauf lesen. Schreibe deshalb nichts Privates hinein.
Beim Import liest der Server von Bring! die Seite der Liste. Dasselbe gilt für ein Rezept, solange du es teilst.

## Datenschutz

Betreibst du Pass the List, bist du dafür verantwortlich. Das wird gespeichert oder protokolliert:

- Cookies für die Anmeldung und die Sprache der Verwaltung, Besucher von Listen und Rezepten bekommen keins
- nach einem Fehlversuch bei der Anmeldung ein Hash der IP-Adresse in `data/attempts-….php`, gelöscht bei einem der
  nächsten Versuche, und die IP-Adresse im Fehlerprotokoll von PHP
- dein Benutzername, Anmeldesitzungen sowie die Namen der Tokens und wann sie zuletzt benutzt wurden
- die Listen selbst, bis sie ablaufen, und die Rezepte, bis du sie löschst

Dein Webserver protokolliert möglicherweise zusätzlich jeden Aufruf, auch die Adressen der Listen. Die Seiten laden
nichts von anderen Servern.

## Mitmachen

Fehlermeldungen und Pull Requests sind willkommen, siehe [CONTRIBUTING.md](CONTRIBUTING.md) (auf Englisch).
Sicherheitslücken bitte wie in [SECURITY.md](SECURITY.md) beschrieben melden.

## Lizenz

[MIT](LICENSE). Pass the List ist ein unabhängiges Projekt, nicht mit Bring! verbunden und nicht von Bring!
unterstützt. Bring! ist eine Marke des jeweiligen Inhabers.
