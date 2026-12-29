<p align="center"><img src="website/logo.svg" width="112" alt="Logo von Bring Import"></p>
<h1 align="center">Bring Import</h1>
<p align="center">Verwandelt jede Zutatenliste in einen Link für die Einkaufs-App <a href="https://www.getbring.com">Bring!</a>.</p>
<p align="center"><a href="https://hollesse.github.io/bring-import/de/">Webseite</a> · <a href="openapi.yaml">API-Beschreibung</a> · <a href="README.md">English</a></p>

Bring! kann Zutaten von öffentlichen Rezeptseiten importieren. Bring Import legt so eine Seite für Listen
an, die keine haben: aus Apps, Skripten oder mehreren Rezepten zugleich. Du sendest eine Liste an eine
kleine API und bekommst einen Link, der sie in Bring! öffnet.

- Läuft auf einfachem Webspace mit PHP, mit Apache oder Nginx und ohne Datenbankserver
- Kein Konto und kein Passwort von Bring! nötig
- Jede App bekommt einen eigenen API-Token, mit oder ohne Ablaufdatum
- Listen laufen von selbst ab, normalerweise nach 24 Stunden
- Doppelte Zutaten werden zusammengefasst
- Jede Liste hat eine lesbare Seite, eine Verwaltung zeigt alle auf einen Blick und lässt sich abschalten

## Installation

Du brauchst einen öffentlichen Webspace mit HTTPS und PHP ab 8.1.

1. Die [neueste Version](https://github.com/hollesse/bring-import/releases/latest) herunterladen und entpacken.
2. Alles auf den Webspace laden, auch die Dateien `.htaccess`.
3. Prüfen, dass PHP in den Ordner `data` schreiben darf.
4. `https://example.org/bring-import/admin/` öffnen und das Admin-Konto anlegen. Der Einrichtungscode steht auf dem
   Webspace in der Datei `data/setup-code.php`. So ist sicher, dass die Installation dir gehört.
5. Einen API-Token für deine App anlegen und kopieren. Er wird nur einmal angezeigt.

### Apache

Mehr ist nicht nötig. Antwortet die API trotz richtigem Token mit 401, fehlt vermutlich die versteckte
Datei `.htaccess`.

### Nginx

Führt deine Seite schon PHP aus, ist nichts weiter nötig. Sonst gehört das in den Server-Block, den PHP-Socket
bitte anpassen:

```nginx
index index.php;

location ~ \.php$ {
    try_files $uri =404;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

Beide Varianten werden automatisch getestet. Adressen müssen nicht umgeschrieben werden. Bei anderen Servern
bitte darauf achten, dass sie PHP-Dateien ausführen und nie als Text ausliefern.

### Hinter einem Proxy

`config.sample.php` als `config.php` kopieren. `ipHeader` eintragen, damit die Bremse für Anmeldeversuche jeden Besucher
einzeln zählt. Verlangt die Verwaltung HTTPS, obwohl sich der Proxy darum kümmert, auch `baseUrl` eintragen. Dann muss
der Proxy alle Besucher auf HTTPS umleiten.

## Benutzen

```sh
curl https://example.org/bring-import/api/lists.php \
  -H 'Authorization: Bearer TOKEN' \
  -H 'Content-Type: application/json' \
  -d '{
    "title": "Einkaufsliste",
    "items": [
      { "name": "Karotten", "amount": 500, "unit": "g" },
      { "name": "Eier", "amount": 6 },
      { "name": "Petersilie", "note": "frisch" }
    ]
  }'
```

Die Antwort enthält `bringUrl`. Diesen Link auf dem Handy öffnen.

| Feld | Pflicht | Bedeutung |
| --- | --- | --- |
| `title` | ja | Name der Liste |
| `items[].name` | ja | Der Artikel, ohne Menge |
| `items[].amount` | nein | Zahl |
| `items[].unit` | nein | Freier Text wie `g` oder `ml`, nur zusammen mit `amount` |
| `items[].note` | nein | Zusatz |
| `expiresInHours` | nein | 1 bis 168, Standard 24 |

Grenzen, Fehler, Auflisten und Löschen beschreibt [openapi.yaml](openapi.yaml) (auf Englisch).

## Die Seiten

- **`lists/?id=…`** ist die öffentliche Seite einer Liste. Bring! liest sie, und Menschen sehen eine lesbare
  Liste mit einem Knopf für Bring!.
- **`admin/`** zeigt alle aktuellen Listen und API-Tokens. Dort kannst du Listen ansehen und löschen, Tokens anlegen
  und sperren.

Beide Seiten erscheinen je nach Browser auf Deutsch oder Englisch.

## Sicherheit

- Passwörter und Tokens werden nur als Hash gespeichert. Nach fünf Fehlversuchen ist die Anmeldung für diesen
  Anschluss 15 Minuten gesperrt.
- Jeder gültige Token darf alle Listen anlegen, auflisten und löschen. Gib ihn nur Apps, denen du vertraust.
- **Verwaltung abschalten**, wenn du sie nicht brauchst: Dann kann sich niemand anmelden, und deine Apps funktionieren
  weiter. Zum Einschalten löschst du auf dem Webspace `data/admin-off.php`. Über das Web geht das nicht.
- **Passwort vergessen?** Lösche auf dem Webspace `data/account.php` und öffne die Verwaltung. Dann kannst du ein neues
  Konto anlegen. Tokens und Listen bleiben erhalten.

## Wo liegen die Daten?

Jede Liste und jeder Token ist eine kleine Datei im Ordner `data` auf deinem Webspace. Ein direkter Aufruf der Datei zeigt
nichts. Nach dem Ablauf ist eine Liste nicht mehr abrufbar. Ihre Datei wird gelöscht, sobald jemand die
Liste oder die Verwaltung öffnet oder die nächste Liste angelegt wird.

Wer die Adresse einer Liste kennt, kann sie bis zum Ablauf lesen. Schreibe deshalb nichts Privates hinein.
Beim Import liest der Server von Bring! die Seite der Liste.

## Mitmachen

Fehlermeldungen und Pull Requests sind willkommen, siehe [CONTRIBUTING.md](CONTRIBUTING.md) (auf Englisch).
Sicherheitslücken bitte wie in [SECURITY.md](SECURITY.md) beschrieben melden.

## Lizenz

[MIT](LICENSE). Bring Import ist ein unabhängiges Projekt, nicht mit Bring! verbunden und nicht von Bring!
unterstützt. Bring! ist eine Marke des jeweiligen Inhabers.
