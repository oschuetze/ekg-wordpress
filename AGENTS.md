# Regeln für die Arbeit an diesem Repo

Es gibt keinen Build-Schritt. Texte, Namen und Kommentare sind deutsch.

## Dieses Repo ist öffentlich

- Keine Zugangsdaten, Tokens, internen Adressen oder Angaben zum Server. Solche Werte trägt ein Mensch in WordPress ein.
- Keine Namen, Mailadressen oder Fotos von Personen. Ausnahme sind Pflichtangaben im Impressum und in der Datenschutzerklärung. Tests benutzen `example.org`.
- Bilder und Schriften nur mit freier Lizenz und Quellenangabe.
- Was einmal hochgeladen ist, bleibt im Verlauf sichtbar. Vor dem Commit prüfen.

## Aufbau

- `wp-content/plugins/ekg-*` und `wp-content/themes/ekg-kirchenfenster` sind neutral. Alles, was nur zu Neuhausen gehört, steht in `ekg-gemeinde-neuhausen`.
- Eine Website läuft bereits damit. Updates dürfen Eingaben nie verändern oder löschen. Startwerte werden genau einmal übernommen.
- Fremde Bibliotheken liegen mit Lizenztext im Paket (Chart.js in `ekg-kern/assets/chartjs`, Lutherbibel 1912 in `ekg-termine/luther1912`) und laden nur auf Seiten, die sie brauchen.
- Neue Seiten oder Menüpunkte meldet ein Plugin über den Filter `ekg_bausteine` an.
- Datums- und Zeitfelder in der Verwaltung als `type="date"`, `"time"`, `"datetime-local"` oder `"month"` anlegen. `ekg-kern/assets/datumsfeld.js` zeigt sie von selbst als TT.MM.JJJJ und mit 24 Stunden.
- Kästen auf dem Dashboard meldet ein Plugin über den Filter `ekg_dashboard` an (siehe `ekg-kern/includes/dashboard.php`).
- Bilder in Kacheln und Listen gehen durch den Filter `ekg_teaserbild` (siehe `ekg-kern/includes/teaserbild.php`), damit der „Ausschnitt für Teaser“ gilt.
- Speichert ein Plugin Bilder oder Dateien aus der Mediathek in einem eigenen Feld oder einer Einstellung, meldet es sie über `ekg_bild_felder` oder `ekg_bild_einstellungen` an (siehe `ekg-kern/includes/bildverwendung.php`). Sonst gelten sie dort als nicht verwendet.
- KI-Aufrufe gehen nur über `ekg-kern/includes/ki.php` und nur im Hintergrund. Einzige Ausnahme sind Knöpfe im Editor über das WordPress-Plugin „AI“ (`ki-wordpress.php`). Was KI schreibt, erscheint erst nach der Freigabe durch einen Menschen.

## Jede Änderung an einem Paket

1. `Version` im Kopf erhöhen, dazu die Konstante `…_VERSION`, falls es sie gibt.
2. In `AENDERUNGEN.md` oben einen Abschnitt `## paket version` mit Punkten ergänzen. Sie erscheinen in WordPress, also für Leserinnen und Leser ohne Technikwissen schreiben.
3. `php werkzeuge/pakete.php /tmp/pakete` prüft beides und packt die ZIP-Dateien.

Auf `main` kommen Änderungen nur über einen Pull Request. Danach packt `.github/workflows/veroeffentlichen.yml` die Pakete und wartet, bis ein Mensch die Veröffentlichung auf GitHub freigibt (Actions > Lauf öffnen > „Review deployments“). **Nach der Freigabe wird alles auf `main` der echten Website als Update angeboten.** Nur Getestetes zusammenführen. Kommt vorher noch etwas auf `main`, gilt nur der neueste Lauf, er enthält alles.

`werkzeuge/getestet-bis.txt` nennt die WordPress-Version, mit der zuletzt getestet wurde.

Ändert sich die Bedienung, die passende Anleitung in `dokumentation/` mitändern. Reine Änderungen dort brauchen keine neue Version.

## Tests

Nur in einem Test-WordPress ausführen. Zuerst `php -S localhost:9100 tests/mock-churchtools.php` starten, dann `wp eval-file tests/demo.php` (erfundene Beispieldaten), danach `funktionen.php`, `suchmaschinen.php`, `youtube.php`, `anmeldung.php`, `gemeindebrief.php`, `newsletter.php`, `social.php`, `freigabe.php`, `rechte.php`, `claude.php`, `vorschau.php`, `dashboard.php`, `bildverwendung.php`, `kommentare.php`, `sprache.php`, `stellen.php`, `startbox.php`, `startfoto.php`, `canva.php`, `social-ki.php`, `ki-verbrauch.php`, `predigt.php`, `bibeltext.php`, `webp.php`, `kirchenjahr.php` und `testinhalte.php` ebenso. `ki-wordpress.php` braucht das Plugin „AI“ (`wp plugin install ai --activate`). Im Browser mit Playwright: `ansicht.js`, `lange-woerter.js`, `untermenue.js`, `kontrast.js`, `browser.js`, `abkuerzungen.js`, `vorauswahl.js`, `gemeindebrief.js`, `youtube.js`, `anmeldung.js`, `newsletter.js`, `social.js`, `fokusfeld.js`, `formatfilter.js`, `bildausschnitt.js`, `teaserbild.js`, `terminbilder.js`, `freigabe.js`, `rechte.js`, `anzahl.js`, `claude.js`, `vorschau.js`, `kopf.js`, `bildverwendung.js`, `startbox.js`, `startfoto.js`, `passwort.js`, `datumsfeld.js`, `canva.js`, `social-ki.js`, `predigt.js`, `linkseite.js`, `personenreihe.js`, `kirchenjahr.js`, `galerie.js`, `ki-wordpress.js`. `funktionen.php` erwartet frische Beispieldaten.

Für `ekg-gebet`: `gebet.php` und `gebet.js`, beide brauchen `tests/mock-push.php` und löschen alle Gebetsanliegen im Test-WordPress. Was `gebet.js` sonst braucht, steht dort oben.

Für `ekg-push`: `PHP_CLI_SERVER_WORKERS=8 php -S localhost:9200 tests/mock-push.php` starten, dann `push.php` (löscht alle Geräte und Push-Nachrichten im Test-WordPress) und im Browser `push.js`. Was `push.js` sonst braucht, steht dort oben.
