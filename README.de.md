<p align="center"><img src="website/logo.svg" width="112" alt="Logo von Bring Import"></p>
<h1 align="center">Bring Import</h1>
<p align="center">Verwandelt jede Zutatenliste in einen Link für die Einkaufs-App <a href="https://www.getbring.com">Bring!</a>.</p>
<p align="center"><a href="https://hollesse.github.io/bring-import/de/">Webseite</a> · <a href="openapi.yaml">API-Beschreibung</a> · <a href="README.md">English</a></p>

Bring! kann Zutaten von öffentlichen Rezeptseiten importieren. Bring Import legt so eine Seite für Listen
an, die keine haben: aus Apps, Skripten oder mehreren Rezepten zugleich. Du sendest eine Liste an eine
kleine API und bekommst einen Link, der sie in Bring! öffnet.

- Läuft auf einfachem Webspace mit PHP, mit Apache oder Nginx und ohne Datenbankserver
- Kein Konto und kein Passwort von Bring! nötig
- Das Anlegen ist mit Basic Auth geschützt
- Listen laufen von selbst ab, normalerweise nach 24 Stunden
- Doppelte Zutaten werden zusammengefasst

## Installation

Du brauchst einen öffentlichen Webspace mit HTTPS und PHP ab 8.1.

1. Die [neueste Version](https://github.com/hollesse/bring-import/releases/latest) herunterladen und entpacken.
2. `config.sample.php` als `config.php` kopieren, Benutzer und ein Passwort mit mindestens 12 Zeichen eintragen.
3. Alles auf den Webspace laden, auch die Dateien `.htaccess`.
4. Prüfen, dass PHP in den Ordner `data` schreiben darf.

### Apache

Mehr ist nicht nötig, die mitgelieferten Dateien `.htaccess` reichen aus. Viele einfache Webspaces nutzen
Apache oder einen kompatiblen Server.

### Nginx

Nginx ignoriert `.htaccess`. Diese Regel gehört in den Server-Block, Ordner und PHP-Socket bitte anpassen:

```nginx
location ^~ /bring-import/ {
    rewrite ^ /bring-import/index.php break;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php-fpm.sock;
}
```

Die Regel schickt jede Anfrage an die Anwendung. Andere Dateien im Ordner werden so nie direkt ausgeliefert.

Beide Varianten werden automatisch getestet. Bei anderen Servern bitte darauf achten, dass sie PHP-Dateien
ausführen und nie als Text ausliefern.

## Benutzen

```sh
curl -u bring-import:PASSWORT https://example.org/bring-import/api/lists \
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

Grenzen, Fehler und das Löschen einer Liste beschreibt [openapi.yaml](openapi.yaml) (auf Englisch).

Antwortet der Server mit 404, werden die Adressen vermutlich nicht umgeschrieben. Auf vielen Servern hilft es,
`/index.php` vor den Pfad zu setzen: `https://example.org/bring-import/index.php/api/lists`.

## Wo liegen die Daten?

Jede Liste ist eine kleine Datei im Ordner `data` auf deinem Webspace. Ein direkter Aufruf der Datei zeigt
nichts. Nach dem Ablauf ist eine Liste nicht mehr abrufbar. Ihre Datei wird gelöscht, sobald jemand die
Liste noch einmal öffnet oder die nächste angelegt wird.

Wer die Adresse einer Liste kennt, kann sie bis zum Ablauf lesen. Schreibe deshalb nichts Privates hinein.
Beim Import liest der Server von Bring! die Seite der Liste.

## Mitmachen

Fehlermeldungen und Pull Requests sind willkommen, siehe [CONTRIBUTING.md](CONTRIBUTING.md) (auf Englisch).
Sicherheitslücken bitte wie in [SECURITY.md](SECURITY.md) beschrieben melden.

## Lizenz

[MIT](LICENSE). Bring Import ist ein unabhängiges Projekt, nicht mit Bring! verbunden und nicht von Bring!
unterstützt. Bring! ist eine Marke des jeweiligen Inhabers.
