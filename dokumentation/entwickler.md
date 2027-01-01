# Anleitung für die Entwicklung

Zurück zur [Übersicht](README.md). Verbindlich sind die Regeln in [AGENTS.md](../AGENTS.md). Diese Datei erklärt, wie alles zusammenhängt.

## Aufbau

Ein Block-Theme und mehrere Plugins, ohne Build-Schritt: PHP, JavaScript und CSS laufen so, wie sie im Repo liegen. Texte, Namen und Kommentare sind deutsch.

| Paket | Aufgabe |
| --- | --- |
| `ekg-kern` | Grundlage: Bereiche, Rollen, Freigabe, Personen, Öffnungszeiten, Startseiten-Boxen, Formulare, Dashboard, Updates, Blöcke, KI-Zugang |
| `ekg-termine` | Termine, Serien, Räume, Kalender, ICS, Bibeltext zum Gottesdienst |
| `ekg-churchtools` | Liest Gottesdienste aus ChurchTools |
| `ekg-anmeldung` | Anmeldungen zu Terminen |
| `ekg-newsletter` | Listen, Ausgaben, Versand |
| `ekg-push` | Web-Push |
| `ekg-gebet` | Gebetsanliegen, Zählen der Gebete, Nachrichten per Mail und über `ekg-push` |
| `ekg-social` | Facebook, Instagram, Google, Seite für den Link im Instagram-Profil, dazu Canva |
| `ekg-youtube` | Videos des Kanals, Zuordnung zum Gottesdienst, Predigt-Zusammenfassungen |
| `ekg-claude` | MCP-Schnittstelle, nur Vorschläge |
| `ekg-gemeindebrief`, `ekg-losungen`, `ekg-spenden`, `ekg-kirchenjahr` | je eine Funktion |
| `ekg-testinhalte` | Erfundene Beispiele für eine neue Website |
| `ekg-gemeinde-neuhausen` | Alles, was nur zu dieser Gemeinde gehört |
| `ekg-kirchenfenster` (Theme) | Gestaltung, Templates, Suche |

Alle Plugins brauchen `ekg-kern`, `ekg-churchtools` und `ekg-anmeldung` auch `ekg-termine`. Der Kern läuft allein und darf nichts voraussetzen, was in einem anderen Plugin steht.

### Gemeinde-Plugin

Plugins und Theme sind neutral. Namen, Adressen, Texte, Seitenstruktur und Farben einer Gemeinde liefert das Gemeinde-Plugin über Filter. Wie das geht, steht in [dessen AGENTS.md](../wp-content/plugins/ekg-gemeinde-neuhausen/AGENTS.md). Startwerte werden genau einmal übernommen, danach gelten die Eingaben in WordPress.

## Datenmodell

- **Inhaltstypen:** `post` (Nachricht), `page`, `veranstaltung`, `person`, `jahreslosung`, `gemeindebrief`, `ekg_ausgabe`, `ekg_video`, `ekg_social_beitrag`, `ekg_startbox` (Startseiten-Box), `ekg_vorschlag` (Vorschläge von Claude, die nicht am Inhalt selbst stehen)
- **Taxonomien:** `bereich`, `funktion`, `terminart`, `gottesdiensttyp`, `raum`
- **Eigene Tabellen** (mit Präfix): `ekg_anmeldungen`, `ekg_newsletter_abos`, `ekg_newsletter_post`, `ekg_gebet_anliegen`, `ekg_gebet_abos`, `ekg_push_abos`, `ekg_push_nachrichten`, `ekg_social_sendungen`, `ekg_termine_daten`

### Bereiche und Rechte

Jeder Inhalt gehört zu genau einem `bereich`. Der Hauptbereich steht in `EKG_HAUPTBEREICH`. Rollen: `ekg_redaktion`, `ekg_freigabe`, `administrator`. Prüfen Sie immer das Recht am einzelnen Inhalt (`current_user_can( 'edit_post', $id )`), nie die Rolle.

Abschnitte der Verwaltung meldet ein Plugin über `ekg_abschnitte` an und prüft sie mit `ekg_darf_abschnitt()` und `ekg_abschnitt_recht()`. Dann erscheinen sie auf der Seite „Rollen & Rechte“.

### Arbeitskopien

Ändert die Redaktion etwas Veröffentlichtes, entsteht eine Arbeitskopie. `_ekg_aenderung_von` verweist auf das Original, `_ekg_aenderung_basis` hält dessen Stand beim Anlegen fest. Bei der Freigabe werden nur Felder übernommen, die sich gegenüber der Basis geändert haben. Neue eigene Felder brauchen einen Namen über `ekg_feldnamen`, damit der Vergleich lesbar ist. Besonderheiten regelt `ekg_aenderung_feld`.

### Zugangsdaten und Personendaten

`EKG_Krypt` im Kern verschlüsselt mit einem Schlüssel aus den Salts der `wp-config.php`. Zugangsdaten und Personendaten nie im Klartext speichern, protokollieren oder in Fehlermeldungen ausgeben. Wer personenbezogene Daten speichert, braucht eine Löschfrist und eine `uninstall.php`.

### KI

Aufrufe gehen nur über `ekg-kern/includes/ki.php`, zurzeit an Cloudflare Workers AI. Ein anderer Anbieter wird nur dort ausgetauscht.

| Funktion | Zweck |
| --- | --- |
| `ekg_ki_bereit()` | Ist ein Zugang eingetragen? |
| `ekg_ki_text()`, `ekg_ki_json()` | Text oder strukturierte Antwort |
| `ekg_ki_bild()` | Bild zu einer Beschreibung |
| `ekg_ki_stand()` | Verbrauch von heute, siehe `ki-verbrauch.php`. Dort stehen auch Kontingent und Preise je Modell. Wer ein Modell wechselt, trägt den neuen Preis ein. |

Ein Aufruf kann bis zu einer Minute dauern, deshalb nur im Hintergrund über WP-Cron. Einzige Ausnahme sind Knöpfe im Editor, siehe unten. Bei Fehlern kommt ein `WP_Error` zurück, dessen Code die Art nennt, zum Beispiel `ekg_ki_kontingent`. Was KI schreibt, erscheint erst nach der Freigabe durch einen Menschen.

Als Beispiel dient `ekg-youtube/includes/predigt.php`: Die Arbeit läuft in kleinen Schritten (`EKG_PREDIGT_SCHRITTE`), der Stand steht als Post-Meta `ekg_predigt` am Video. Das Transkript liegt in `ekg_transkript` und darf nie öffentlich ausgegeben werden.

`ki-wordpress.php` meldet Cloudflare bei der KI-Schnittstelle von WordPress als Anbieter `ekg-cloudflare` an (`class-ki-anbieter.php`). Das Plugin „AI“ benutzt ihn für Titel, Auszug und Zusammenfassung. Der Anbieter kann nur Text, ohne Bilder, Gespräche und Werkzeuge. Die Datei ergänzt außerdem die englischen Vorgaben des Plugins um deutsche Regeln, lässt den Namen der schreibenden Person weg und entfernt die Zusammenfassung für ganze Listen, weil sie an der Freigabe vorbei schreibt. Nach einem Update des Plugins `tests/ki-wordpress.php` und `tests/ki-wordpress.js` laufen lassen.

## PNG-Bilder als WebP

`ekg-kern/includes/webp.php` legt im Hintergrund zu jedem PNG der Mediathek und seinen Größen eine WebP-Fassung in `uploads/ekg-webp` an und tauscht nur im `<img>` auf der Website die Adresse. `wp_get_attachment_image_url()` liefert weiter das PNG, weil Mails und Social Media nicht überall WebP können.

## Schnittstellen

### Filter

| Filter | Zweck |
| --- | --- |
| `ekg_bausteine` | Seiten und Menüpunkte anmelden |
| `ekg_dashboard`, `ekg_dashboard_entfernen`, `ekg_schnellzugriff` | Dashboard |
| `ekg_abschnitte` | Abschnitte für „Rollen & Rechte“ |
| `ekg_freigaben` | Einträge für „Zur Freigabe“ |
| `ekg_feldnamen`, `ekg_aenderung_feld`, `ekg_aenderung_ohne_skripte` | Arbeitskopien |
| `ekg_bereich_typen`, `ekg_verknuepfbare_typen`, `ekg_kopierbar` | Inhaltstypen mit Bereich, Zuordnung, Kopieren |
| `ekg_bloecke` | Angebot im Editor |
| `ekg_gemeinde`, `ekg_gemeinde_abschnitte`, `ekg_hinweistexte`, `ekg_abkuerzungen` | Angaben der Gemeinde |
| `ekg_bild_felder`, `ekg_bild_einstellungen` | „Verwendet in“ in der Mediathek: Felder und Einstellungen, die Bilder oder Dateien enthalten |
| `ekg_teaserbild`, `ekg_teaser_masse` | „Ausschnitt für Teaser“: das fertige `<img>` einer Kachel und die Maße, nach denen sie sich richtet |
| `ekg_mail_logo` | Logo in Mails |
| `ekg_beschreibung`, `ekg_teilen`, `ekg_schema`, `ekg_termine_schema`, `ekg_suchangaben` | Suchmaschinen und Teilen |
| `ekg_raumpruefung` | Weitere Belegungen |
| `ekg_push_typen`, `ekg_push_dienste`, `ekg_push_adresse_erlaubt`, `ekg_push_manifest` | Push |
| `ekg_push_geraet_gebraucht`, `ekg_push_adresse_gewechselt` | Push: Ein anderes Plugin stellt auf demselben Gerät etwas zu |
| `ekg_social_post_types` | Teilbare Inhaltstypen |
| `ekg_gemeindebrief_bereich_waehlbar`, `ekg_losungen_adresse`, `ekg_update_quelle`, `ekg_wp_rollen_entfernen` | Einzelne Einstellungen |
| `ekg_heute`, `ekg_jetzt` | Datum und Uhrzeit, für Tests verstellbar |
| `ekg_titeldaten`, `ekg_suchtypen` | Theme: Kopfbereich und Suche |

### Aktionen

`ekg_anzeige_geaendert`, `ekg_einrichtung`, `ekg_rechte_hinweise`, `ekg_kopiert`, `ekg_aenderung_uebernommen`

Die Parameter stehen jeweils beim Aufruf im Code: `grep -rnE "(apply_filters|do_action)\( 'ekg_" wp-content`.

### Blöcke

```php
ekg_block( $name, $titel, $beschreibung, $icon, $attribute, $callback, $ort );
```

Die Funktion steht in `ekg-kern/includes/hilfen.php`. Blöcke werden auf dem Server ausgegeben. `$ort` legt fest, wo der Block angeboten wird: `seite`, `ueberall` oder `vorlage`.

### REST

| Route | Zweck |
| --- | --- |
| `ekg/v1/vorschau/{id}` | Vorschau-Links |
| `ekg/v1/raumpruefung` | Belegung eines Raums |
| `ekg/v1/bibeltext` | Text der Lutherbibel 1912 zu einer Bibelstelle |
| `ekg-push/v1/*` | Geräte an- und abmelden |
| `ekg-gebet/v1/geraet` | Push bei neuen Gebetsanliegen an- und abmelden |
| `ekg-social/v1/*` | Teilen und Planen, KI-Texte, Canva |
| `ekg-claude/v1/*` | MCP und Anmeldung |

### WP-CLI

`wp ekg gemeinde` prüft die Angaben des Gemeinde-Plugins auf Fehler, `wp ekg struktur` legt die Seitenstruktur an.

### Wiederkehrende Aufgaben

| Rhythmus | Aufgaben |
| --- | --- |
| Stündlich | `ekg_herzschlag`, `ekg_ct_abgleich`, `ekg_youtube_abruf`, `ekg_social_nachsehen`, `ekg_gebet_stuendlich` |
| Zweimal täglich | `ekg_anmeldung_taeglich`, `ekg_newsletter_taeglich` |
| Täglich | `ekg_serien_verlaengern`, `ekg_losungen_taeglich`, `ekg_social_statistik_holen` |
| Bei Bedarf | `ekg_predigt_weiter`, `ekg_push_weiter`, `ekg_newsletter_weiter`, `ekg_gebet_weiter`, `ekg_anmeldung_post`, `ekg_anmeldung_erinnern`, `ekg_social_faellig`, `ekg_social_ki`, `ekg_social_woche_weiter` |

Lange Arbeiten in kleine Pakete teilen und neu einplanen, weil viele Hoster lange Aufrufe abbrechen.

## Test-WordPress

Nie gegen die echte Website testen: `demo.php` und mehrere Tests legen Inhalte an und löschen sie wieder. Sie brauchen PHP, MariaDB oder MySQL, [WP-CLI](https://wp-cli.org/de/) und für die Browsertests Node mit Playwright.

Im Verzeichnis eines leeren WordPress, `REPO` zeigt auf dieses Repo:

```sh
wp core install --url=http://localhost:8080 --title=Test --admin_user=admin \
  --admin_password=admin --admin_email=admin@example.org --skip-email
ln -s "$REPO"/wp-content/plugins/ekg-* wp-content/plugins/
ln -s "$REPO"/wp-content/themes/ekg-kirchenfenster wp-content/themes/

wp theme activate ekg-kirchenfenster
wp plugin activate ekg-kern ekg-gemeinde-neuhausen
wp plugin activate ekg-termine
wp plugin activate ekg-anmeldung ekg-churchtools ekg-claude ekg-gebet ekg-gemeindebrief \
  ekg-kirchenjahr ekg-losungen ekg-newsletter ekg-push ekg-social ekg-spenden ekg-youtube
wp rewrite structure '/%postname%/'
wp ekg gemeinde
wp --user=1 ekg struktur
```

Dann in eigenen Fenstern `php -S localhost:9100 "$REPO"/tests/mock-churchtools.php` und den Webserver `PHP_CLI_SERVER_WORKERS=4 wp server --port=8080` starten. Zum Schluss:

```sh
wp eval-file "$REPO"/tests/demo.php
wp rewrite flush
```

**Webserver:** `wp server` benutzen, nicht `php -S` ohne Router-Skript. Sonst antwortet `/termine.ics` mit 404 und Prüfungen scheitern, obwohl der Code stimmt.

**Bekannte Einschränkung:** `tests/demo.php` und `tests/youtube.php` lesen Beispielfotos aus einem festen Verzeichnis, das nicht im Repo liegt. Passen Sie den Pfad am Anfang der Dateien an und legen Sie dort eigene freie Bilder mit denselben Namen ab.

## Tests ausführen

Die vollständige Liste und Reihenfolge steht in [AGENTS.md](../AGENTS.md#tests).

```sh
wp --user=1 eval-file "$REPO"/tests/funktionen.php
NODE_PATH=$(npm root -g) node "$REPO"/tests/ansicht.js /tmp/bilder
```

Die Browsertests lesen `EKG_URL`, `EKG_PASS` und `WP` aus der Umgebung, wo sie gebraucht werden. Stolperfallen:

- `funktionen.php` erwartet frische Beispieldaten und keine zusätzlichen Konten. Weitere Freigabe-Konten bekommen Mails, die der Test nicht erwartet.
- `newsletter.php` braucht `php -d sendmail_path=/bin/true`.
- `freigabe.php` vor `freigabe.js` ausführen.
- `social.js` allein laufen lassen, unter Last gibt es Zeitfehler.
- `anzahl.js` braucht viele erzeugte Nachrichten.
- `canva.js`, `social.js` und `social-ki.js` nicht gleichzeitig ausführen, sie ändern die Einstellungen von Social Media.
- `linkseite.js` leert die Liste der Sendungen.
- Canva, YouTube, Google und Cloudflare sind in den Tests nachgestellt, Zugänge brauchen Sie dafür nicht.
- `gebet.php` und `gebet.js` löschen alle Gebetsanliegen im Test-WordPress.
- `push.php` löscht alle Geräte und Push-Nachrichten im Test-WordPress. Was `push.js` braucht, steht am Anfang der Datei.

## Eine Änderung machen

1. Branch von `main` anlegen.
2. Ändern und die passenden Tests ausführen.
3. Bei jedem geänderten Paket `Version` und, falls vorhanden, die Konstante `…_VERSION` erhöhen.
4. In [AENDERUNGEN.md](../AENDERUNGEN.md) oben `## paket version` ergänzen, verständlich für Menschen ohne Technikwissen.
5. `php werkzeuge/pakete.php /tmp/pakete` prüft beides und packt die ZIP-Dateien.
6. Ändert sich die Bedienung, die passende Anleitung in `dokumentation/` mitändern.
7. Pull Request öffnen.

Reine Änderungen an der Dokumentation brauchen keine neue Version.

Grundsätze:

- Ein Update darf Eingaben nie verändern oder löschen.
- Ausgaben maskieren, Eingaben prüfen, Nonce und Recht bei jeder Aktion.
- Fremde Dienste erst nach einem Klick laden. Ausnahme ist bisher das Spendenformular.
- Mit Tastatur, Screenreader und am Handy benutzbar, auch mit langen Wörtern.
- Keine Personendaten, Zugangsdaten oder Serverangaben ins Repo. Der Verlauf bleibt sichtbar.

## Veröffentlichen

1. Der Pull Request kommt auf `main`.
2. Die GitHub Action packt die Pakete und **wartet auf die Freigabe durch einen Menschen**: Actions > Lauf öffnen > „Review deployments“.
3. Danach stehen die ZIP-Dateien und `versionen.json` in der neuesten Veröffentlichung.
4. Jede Website mit `ekg-kern` findet das Update dort und bietet es an. Installiert wird es von der Administration.

Nach der Freigabe wird **alles** auf `main` angeboten. Warten mehrere Läufe, gilt nur der neueste. Nach einem Test mit einer neuen WordPress-Version `werkzeuge/getestet-bis.txt` anpassen.
