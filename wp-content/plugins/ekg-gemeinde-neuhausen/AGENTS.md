# Gemeinde-Plugin: Aufbau und Anleitung

Diese Beschreibung richtet sich an Menschen und an KI-Agenten, die ein solches Plugin für eine andere Kirchengemeinde bauen.

## Wozu es dient

Die Plugins `ekg-kern`, `ekg-termine`, `ekg-churchtools`, `ekg-social`, `ekg-losungen`, `ekg-gemeindebrief`, `ekg-anmeldung`, `ekg-youtube`, `ekg-spenden`, `ekg-kirchenjahr`, `ekg-claude` und das Theme `ekg-kirchenfenster` sind neutral. Alles, was nur zu einer Gemeinde gehört, steht in einem eigenen kleinen Plugin wie diesem. Es enthält nur Daten und die wenigen Zeilen, die sie an EKG Kern weitergeben.

**Es liefert Startwerte.** EKG Kern (ab 0.8.0) übernimmt jeden Wert genau einmal in die Datenbank. Danach zählt nur, was in WordPress steht. Was dort geändert, geleert oder gelöscht wurde, kommt auch nach einem Update dieses Plugins nicht zurück. Ein neuer Wert in `gemeinde.json` wirkt deshalb nur, wenn es ihn vorher noch nicht gab. Einen schon übernommenen Wert ändert man in WordPress.

**Seiten und Menü** entstehen erst mit dem Knopf „Seitenstruktur anlegen“ unter Gemeinde > Einrichtung. Vorhandene Seiten und Menüs bleiben dabei unverändert.

## Dateien

| Datei | Inhalt |
|---|---|
| `ekg-gemeinde-NAME.php` | Plugin-Kopf und der Filter `ekg_gemeinde`, der `gemeinde.json` liefert |
| `gemeinde.json` | alle Angaben, UTF-8 |
| `seiten/impressum.html`, `seiten/datenschutz.html` | Impressum und Datenschutzerklärung als WordPress-Blöcke, siehe unten |
| `logo.png` | Logo (PNG, JPG oder WebP), am besten 180 Pixel hoch, angezeigt werden höchstens 90 |
| `icon.png` | Icon im Browser-Tab (PNG), quadratisch, am besten 512 Pixel. Wird nur gesetzt, wenn in WordPress noch kein Website-Icon gewählt ist |
| `AGENTS.md` | diese Beschreibung |

## Für eine andere Gemeinde

1. Ordner kopieren und umbenennen, zum Beispiel `ekg-gemeinde-musterstadt`. Die PHP-Datei genauso nennen.
2. Im Plugin-Kopf `Plugin Name`, `Description` und `Author` anpassen, `Version` auf 1.0.0 setzen. Die Zeile `Update URI` entfernen, Updates für ein eigenes Gemeinde-Plugin liefert dieses Repo nicht. Den übrigen PHP-Code nicht ändern. Nur bei einem Logo mit anderer Endung den Dateinamen anpassen, ohne Logo den Teil `+ array( 'logo' => … )` entfernen.
3. `gemeinde.json` neu schreiben. **Jeder Abschnitt und jedes Feld ist freiwillig.** Fehlt etwas, gilt die neutrale Vorgabe.
4. Logo und Icon austauschen. Ohne eigenes Icon den Teil `'icon' => …` entfernen. **`seiten/impressum.html` und `seiten/datenschutz.html` neu schreiben oder löschen**, sie nennen die Gemeinde, ihre Vertretung und ihre Dienstleister.
5. Prüfen (siehe unten), dann den Ordner als ZIP packen. Der Ordner selbst muss im ZIP liegen.

Es darf immer nur ein Gemeinde-Plugin aktiv sein.

## Regeln

- **Keine Zugangsdaten.** ChurchTools-Token, Mailpasswort und andere Geheimnisse trägt ein Mensch in WordPress ein. EKG Kern übernimmt sie von hier nicht.
- **Keine Mailadressen von Personen.** Empfänger der Formulare werden unter Gemeinde > Formulare & Mail eingetragen. Ausnahme ist das Impressum, dort sind sie Pflicht.
- **Nichts erfinden.** Unbekannte Angaben weglassen und die Gemeinde fragen, besonders Adressen, Kanäle und ChurchTools-Nummern.
- **`slug` nie nachträglich ändern.** Er verbindet die Angabe mit den Inhalten. Erlaubt sind Kleinbuchstaben, Ziffern und Bindestriche, Umlaute als ae, oe, ue.
- Gültiges JSON: keine Kommentare, kein Komma nach dem letzten Eintrag.

## Abschnitte in `gemeinde.json`

### `gemeinde`

| Feld | Wirkung | Ohne Angabe |
|---|---|---|
| `name` | Name im Fuß und am Logo | Titel der Website |
| `kurzname` | steht unter dem Namen einer Kita | `name` |
| `ortsname` | „Neu in Musterstadt?“ auf der Startseite | „Neu hier?“ |
| `kartenadresse` | Adresse bei der Anfahrt | Anschrift aus Öffnungszeiten & Kontakt |
| `kartenpunkt` | Punkt auf der Karte bei der Anfahrt, Breite und Länge: `48.12345, 9.12345` | nur Adresse und Link, keine Karte |

### `kanaele`

`youtube`, `instagram`, `facebook`: vollständige Adressen. Sie stehen im Fuß. Andere Kanäle gibt es nicht.

### `gemeindebuero`

`zeiten` und `zeiten_text`: Öffnungszeiten des Gemeindebüros und der Satz darüber, aufgebaut wie bei den Bereichen.

### `bereiche`

Kitas oder andere Einrichtungen mit eigenem Menü, eigenen Farben und eigenem Kontaktformular. Die Kirchengemeinde selbst (`kirchengemeinde`) gibt es immer, sie gehört nicht hierher. Eine Gemeinde ohne Einrichtungen lässt den Abschnitt weg, dann fehlen auch alle Hinweise auf Kitas.

| Feld | Bedeutung |
|---|---|
| `slug` | Pflicht |
| `name` | Pflicht, voller Name |
| `startseite` | Adresse der Startseite, zum Beispiel `/kita-sonnenschein/`. Ohne Angabe `/slug/` |
| `farben` | `petrol`, `wald` oder `gemeinde` (wie die Kirchengemeinde). Ohne Angabe wechseln sich die ersten beiden ab |
| `logo` | Dateiname eines Bildes, das schon in der Mediathek liegt, zum Beispiel `logo-sonnenschein.png`. Steht im Kopf der Seiten dieser Einrichtung und auf ihrer Kachel. Ohne Angabe stehen dort farbige Quadrate und nur der Name |
| `formular` | Name des Empfängers im Kontaktformular, zum Beispiel „Leitung der Kita Sonnenschein“. Ohne Angabe `name` |
| `strasse`, `plz`, `ort` | Anschrift der Einrichtung. Wird nur übernommen, wenn in WordPress noch keine steht |
| `kartenpunkt` | Punkt auf der Karte der Seite „Anmeldung & Kontakt“, wie bei `gemeinde` |
| `zeiten` | Öffnungszeiten je Wochentag (`montag` bis `sonntag`), siehe unten |
| `zeiten_text` | Satz über den Öffnungszeiten |

Jeder Tag hat eine Liste von Zeiten mit `von` und `bis` (immer zweistellig, `07:15`). `name` ist freiwillig und für Tage gedacht, an denen verschiedene Zeiten gelten:

```json
"zeiten": {
	"montag": [ { "von": "07:15", "bis": "13:30" } ],
	"dienstag": [
		{ "name": "mit Mittagessen", "von": "07:15", "bis": "14:15" },
		{ "name": "ohne Mittagessen", "von": "07:15", "bis": "13:15" }
	]
}
```

Schließzeiten gehören nicht hierher. Sie ändern sich jedes Jahr und werden in WordPress eingetragen, die Jahresübersicht entsteht daraus von selbst.

Je Bereich entstehen fünf Seiten (Startseite, Unsere Kita, Team, Aktuelles & Termine, Anmeldung & Kontakt) und ein Menü.

### `kontakt`

Das Formular der Kirchengemeinde hat drei feste Empfänger, `gemeindebuero`, `pfarrer` und `homepage` (Rückmeldungen zur Website, ab EKG Kern 0.21.0). Alle haben `name` (Beschriftung) und `hinweis` (Satz, wer die Nachricht bekommt). Vorgabe sind „Gemeindebüro“, „Pfarramt“ und „Website-Team“ mit passenden Sätzen. Der Hinweis beim Gemeindebüro soll die Kopie an das Pfarramt nennen.

### `gottesdienstformen`

Liste mit `slug` und `name`. `erkennung` ist freiwillig: Kommt dieses Wort im Titel eines Gottesdienstes aus ChurchTools vor, bekommt er diese Form. Ohne Angabe gilt der Name. Für die Kürzel `im-gruenen`, `jugend`, `kinderkirche`, `oekumenisch`, `senioren` und `taufe` ist die Erkennung eingebaut. Diese sechs legt EKG Termine auch ohne Gemeinde-Plugin an.

### `terminarten`

Die sechs Terminarten sind fest, weil jede ihre Farbe hat. Nur der Name lässt sich ändern: `"terminarten": { "gruppe": "Kreise" }`. Kürzel: `gottesdienst`, `konzert`, `jugend`, `kinder-familie`, `gruppe`, `veranstaltung`.

### `raeume`

Liste mit `slug` und `name`. Gleiche Namen wie in ChurchTools verwenden, dann verbindet der Abgleich die Räume von selbst.

### `funktionen`

Zusätzliche Funktionen für Ansprechpartner und Gruppen für Kita-Teams (zum Beispiel „Sternengruppe“), Liste mit `slug`, `name` und freiwillig `reihe` und `bereich`. `bereich` ist der `slug` der Einrichtung, zu der eine Gruppe gehört, ohne Angabe steht sie überall zur Auswahl. Sie sind die Überschriften auf den Teamseiten. Kleine Zahlen bei `reihe` stehen oben, am besten in Zehnerschritten. Namen von Personen gehören nicht hierher, die werden in WordPress eingetragen. Schon vorhanden: `pfarramt`, `gemeindebuero`, `kirchengemeinderat`, `jugendreferent`, `mesnerdienst`, `hausmeister`, `kita-leitung`, `kita-team`.

### `churchtools`

| Feld | Bedeutung |
|---|---|
| `url` | Adresse der eigenen Installation, mit `https://` |
| `kalender` | Nummer des Gottesdienst-Kalenders |
| `dienste` | Nummern der Predigtdienste, mit Komma getrennt. Nur deren Namen werden öffentlich |
| `raum` | `slug` des Raums für neue Gottesdienste |

Die Nummern sind in jeder Installation anders. Nicht aus diesem Beispiel übernehmen.

### `spenden`

Nur mit dem Plugin `ekg-spenden`. Startwerte der Spendenseite:

| Feld | Bedeutung |
|---|---|
| `twingle` | Adresse des Formulars, beginnt mit `https://spenden.twingle.de/` und endet auf `/widget` |
| `inhaber`, `bank`, `iban`, `bic` | Bankverbindung. Eine IBAN mit falscher Prüfsumme zeigt die Website nicht an |
| `bar` | Hinweis zur Barzahlung |

### `kirchenjahr`

Nur mit dem Plugin `ekg-kirchenjahr`. Später änderbar unter Gemeinde > Kirchenjahr.

| Feld | Bedeutung |
|---|---|
| `karfreitag` | Farbe an Karfreitag und Karsamstag: `schwarz` (Vorgabe) oder `violett` |
| `bei_advent`, `bei_weihnachten`, `bei_epiphanias`, `bei_vorpassion`, `bei_passion`, `bei_ostern`, `bei_pfingsten`, `bei_trinitatis`, `bei_ende` | Satz „Bei uns“ zum jeweiligen Abschnitt: was die Gemeinde dann feiert |

### `gottesdiensttexte`

Hinweise auf den Seiten kommender Gottesdienste. Später änderbar unter Gemeinde > Gottesdienst-Texte.

| Feld | Bedeutung |
|---|---|
| `ankommen_titel`, `kinderkirche_titel`, `kirchencafe_titel`, `abendmahl_titel`, `taufe_titel` | Überschrift. Ohne Angabe erscheint dieser Hinweis nicht |
| `ankommen_text`, `kinderkirche_text`, `kirchencafe_text`, `abendmahl_text`, `taufe_text` | Text darunter, freiwillig. Zeilen trennt `\n` |
| `ankommen_minuten` | Minuten vor Beginn, ohne Angabe 15 |

`{ankommen}` wird zur Uhrzeit, `{telefon}` und `{mail}` werden zu den Angaben der Kirchengemeinde.

### `youtube`

Nur mit dem Plugin `ekg-youtube`. `kanal` ist die Kanal-ID (beginnt mit `UC`), nicht der Name mit @. Einen API-Schlüssel nicht hier eintragen.

### `gemeindebrief`

Nur mit dem Plugin `ekg-gemeindebrief`. `titelbild` und `einleitung` sind die Nummern der Seiten, aus denen bei der ersten Ausgabe Titelbild und Einleitung entstehen. Ohne Angabe 1 und 3. Bei einem Faltblatt mit mehreren Abschnitten auf einer langen PDF-Seite zählen die Abschnitte. Jede weitere Ausgabe übernimmt die Auswahl der vorigen.

`hefte` ist nur nach einem Umzug nützlich: Es trägt bei vorhandenen Ausgaben Heftnummer und Monate nach, je Ausgabe (Jahr und Monat) eine Zeile. Schon ausgefüllte Ausgaben bleiben unverändert. Bei neuen Ausgaben stehen beide Angaben im Kasten „Gemeindebrief“.

```json
"hefte": { "2024-12": "1/2025 Dezember bis Februar" }
```

### `bloecke`

Freiwillig. Weicht die Gemeinde bei der Blockauswahl im Editor von der Voreinstellung ab, steht hier je Inhaltsart (`post`, `veranstaltung`, `person`, `jahreslosung`, `page`), was dazukommt und was wegfällt:

```json
"bloecke": { "post": { "an": [ "core/columns" ], "aus": [ "core/audio" ] } }
```

Ändern lässt sich die Auswahl jederzeit unter Gemeinde > Blöcke im Editor. Wer dort schon gespeichert hat, behält seine Auswahl.

### `seiten`

Ergänzt und ändert die Grundstruktur. Schlüssel ist der Pfad der Seite.

- `"hilfe/besuchsdienst": false` lässt eine Seite weg. Unterseiten müssen dann auch weg.
- `"spenden": { "titel": "…", "text": "…" }` ändert Titel und Kurztext. Der Kurztext steht unter der Überschrift und auf Kacheln, ein Satz genügt.
- Ein neuer Pfad legt eine weitere Seite an. Die übergeordnete Seite muss es geben. `nach` nennt den Pfad der Seite, hinter der sie stehen soll.
- `inhalt` ist freiwillig und enthält WordPress-Blöcke als Text. Ohne Angabe steht dort ein markierter Platzhalter.

Grundstruktur:

| Pfad | Titel |
|---|---|
| `start` | Startseite |
| `aktuelles` | Aktuelles |
| `gottesdienste` | Gottesdienste |
| `gottesdienste/formen` | Gottesdienstformen |
| `gottesdienste/abendmahl` | Abendmahl |
| `gottesdienste/kirche-im-gruenen` | Kirche im Grünen |
| `gemeindeleben` | Gemeindeleben |
| `gemeindeleben/kinder-familien` | Kinder & Familien |
| `gemeindeleben/jugend` | Jugend |
| `gemeindeleben/erwachsene` | Erwachsene |
| `gemeindeleben/senioren` | Senioren |
| `gemeindeleben/musik` | Musik |
| `gemeindeleben/feste` | Feste im Jahr |
| `mitmachen` | Mitmachen & Ehrenamt |
| `kitas` | Unsere Kitas |
| `lebensfeste` | Lebensfeste & Hilfe |
| `lebensfeste/taufe` | Taufe |
| `lebensfeste/konfirmation` | Konfirmation |
| `lebensfeste/trauung` | Trauung |
| `lebensfeste/bestattung` | Bestattung |
| `lebensfeste/kircheneintritt` | Kircheneintritt |
| `hilfe` | Hilfsangebote |
| `hilfe/seelsorge` | Seelsorge |
| `hilfe/diakonie` | Diakonie |
| `hilfe/nachbarschaftshilfe` | Nachbarschaftshilfe |
| `hilfe/besuchsdienst` | Besuchsdienst |
| `ueber-uns` | Über uns |
| `ueber-uns/ansprechpartner` | Ansprechpartner |
| `ueber-uns/gemeindebuero` | Gemeindebüro |
| `ueber-uns/kirchengemeinderat` | Kirchengemeinderat |
| `ueber-uns/kirche` | Kirche & Räume |
| `ueber-uns/geschichte` | Geschichte |
| `ueber-uns/partner` | Kirchenbezirk & Partner |
| `ueber-uns/stellenangebote` | Stellenangebote |
| `spenden` | Spenden |
| `neu-hier` | Neu hier? |
| `kontakt` | Kontakt & Anfahrt |
| `mitarbeitende` | Für Mitarbeitende |
| `a-z` | A–Z |
| `impressum` | Impressum |
| `datenschutz` | Datenschutz |
| `barrierefreiheit` | Barrierefreiheit |

`kitas` gibt es nur, wenn es weitere Bereiche gibt. Die Seiten `start`, `aktuelles`, `kontakt`, `neu-hier`, `gottesdienste`, `a-z`, `mitarbeitende`, `impressum`, `datenschutz`, `barrierefreiheit` und `ueber-uns/ansprechpartner` verlinkt das Theme fest. Sie müssen bleiben.

### `menue`

Ersetzt das Hauptmenü der Kirchengemeinde vollständig. Fehlt der Abschnitt, gilt ein Menü aus der Grundstruktur. Am besten sechs, höchstens sieben Hauptpunkte, zwei Ebenen.

Ein Punkt ist der Pfad einer Seite (`"spenden"`) oder ein Objekt:

- `ziel`: Pfad einer Seite, eine Adresse der Website mit Schrägstrich am Anfang (`/termine/`) oder eine vollständige Adresse
- `titel`: Beschriftung. Pflicht, wenn `ziel` keine Seite ist, sonst freiwillig
- `unter`: Liste der Unterpunkte in derselben Schreibweise

Kalender (`/termine/`) und Jahreslosung (`/jahreslosung/`) sind keine Seiten und brauchen immer die Form mit Schrägstrich.

## Impressum und Datenschutzerklärung

EKG Kern (ab 0.10.0) trägt die Texte aus `seiten/` genau einmal ein, wenn die Administration die Verwaltung öffnet, und nur auf Seiten, auf denen noch der unberührte Platzhalter „Text folgt“ steht. Danach ändert man sie in WordPress. Eine geänderte Datei wirkt auf einer bestehenden Website nicht mehr.

Die Datenschutzerklärung beschreibt, was die Plugins wirklich tun. Ändert sich daran etwas (neuer Dienst, andere Speicherdauer, Newsletter, Push), muss auch der Text geändert werden. Fehlende Angaben stehen als `<span class="platzhalter">…</span>` im Text und erscheinen rosa. Rechtstexte immer von der zuständigen Stelle prüfen lassen.

## Kleinstes Beispiel

```json
{
	"gemeinde": { "name": "Evangelische Kirchengemeinde Musterstadt", "ortsname": "Musterstadt" },
	"raeume": [ { "slug": "kirche", "name": "Kirche" } ],
	"menue": [
		"gottesdienste",
		{ "ziel": "/termine/", "titel": "Termine", "unter": [ "aktuelles" ] },
		"kontakt"
	]
}
```

## Prüfen

1. In einem Test-WordPress `ekg-kern` und `ekg-termine` aktivieren, dann das Gemeinde-Plugin.
2. `wp ekg gemeinde` prüft die Angaben und nennt jeden Fehler. Ohne Kommandozeile stehen die Fehler unter Gemeinde > Einrichtung.
3. `wp ekg struktur` oder den Knopf „Seitenstruktur anlegen“ ausführen.
4. Startseite, Fuß, Menü, Kontaktformular und die Startseite jedes Bereichs ansehen. Nirgends darf noch der Name einer anderen Gemeinde stehen.

## Bei jeder Änderung

`Version` im Plugin-Kopf erhöhen. Liegt das Plugin in einem eigenen Ordner außerhalb des gemeinsamen Repos, die ZIP neu packen und hochladen.
