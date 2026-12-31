# EKG: WordPress für Kirchengemeinden

Plugins und Block-Theme für die Website einer evangelischen Kirchengemeinde mit Einrichtungen wie Kitas. Entstanden für die Evangelische Kirchengemeinde Neuhausen auf den Fildern, gebaut so, dass andere Gemeinden sie auch nutzen können.

| Paket | Aufgabe |
|---|---|
| `ekg-kern` | Bereiche, Personen, Öffnungszeiten, Jahreslosung, Startseiten-Boxen, Kontaktformulare, Mailrahmen, Bildnachweise, Freigabe, Updates |
| `ekg-termine` | Termine mit Wiederholung, Kalender, Kalender-Abo, Raumprüfung |
| `ekg-churchtools` | Gottesdienste, Räume und Belegung aus ChurchTools lesen |
| `ekg-anmeldung` | Anmeldung zu Terminen mit Warteliste, Kosten und Mails |
| `ekg-newsletter` | Newsletter mit Zuständigen je Liste, Anmeldung mit Bestätigung, Versand in Paketen |
| `ekg-gemeindebrief` | Ausgaben mit Archiv, Titelbild und Einleitung aus dem PDF |
| `ekg-losungen` | Tageslosung aus dem Jahrgang auf dem eigenen Server |
| `ekg-spenden` | Spendenseite mit Twingle-Formular und Bankverbindung |
| `ekg-kirchenjahr` | Kirchenjahr als rundes Fenster, Streifen auf der Startseite, Kasten beim Gottesdienst |
| `ekg-youtube` | Neue Videos übernehmen, Predigten den Gottesdiensten zuordnen und auf Wunsch mit KI zusammenfassen |
| `ekg-push` | Push-Nachrichten beim Veröffentlichen, je Bereich abonnierbar, ohne fremden Anbieter |
| `ekg-gebet` | „Füreinander beten“: Gebetsanliegen ohne Namen, andere beten mit, Rückmeldung über einen geheimen Link |
| `ekg-social` | Teilen auf Facebook, Instagram und im Google-Unternehmensprofil, auf Wunsch mit KI-Texten und einem Vorschlag pro Woche |
| `ekg-claude` | Mit Claude Texte schreiben und Angaben vorbereiten, zum Beispiel zu Bildern, Anmeldungen, Push und Social Media. Claude kennt die Website, alles landet unter „Zur Freigabe“ |
| `ekg-testinhalte` | Beispielinhalte für den Aufbau, auf Knopfdruck wieder entfernt |
| `ekg-kirchenfenster` | Theme mit eigenen Farben je Bereich |
| `ekg-gemeinde-neuhausen` | Alles, was nur zu Neuhausen gehört. Andere Gemeinden schreiben ihr eigenes, siehe [Anleitung](wp-content/plugins/ekg-gemeinde-neuhausen/AGENTS.md) |

Nötig sind WordPress ab 7.0 und PHP ab 8.1.

## Dokumentation

Anleitungen für [Besucherinnen und Besucher](dokumentation/besucher.md), [Autorinnen und Autoren](dokumentation/autoren.md), [Freigebende](dokumentation/freigabe.md), [Administration](dokumentation/administration.md) und [Entwicklung](dokumentation/entwickler.md). Die [Übersicht](dokumentation/README.md) zeigt, welche Rolle was darf.

## Installieren

Die ZIP-Dateien liegen bei der [neuesten Veröffentlichung](../../releases/latest). In WordPress unter Plugins > Plugin hochladen in dieser Reihenfolge installieren und aktivieren: das Gemeinde-Plugin, `ekg-kern`, `ekg-termine`, dann die übrigen nach Bedarf. Das Theme unter Design > Themes hochladen. Danach Gemeinde > Einrichtung > „Seitenstruktur anlegen“.

## Aktualisieren

`ekg-kern` ab 0.11.0 findet neue Fassungen aller installierten Pakete in diesem Repo. Sie erscheinen unter Dashboard > Aktualisierungen. Inhalte und Einstellungen liegen in der Datenbank und bleiben erhalten. Von einer älteren Fassung aus einmal `ekg-kern.zip` von Hand hochladen und „Ersetzen“ wählen, danach kommt alles andere von selbst.

Wer das Repo abspaltet und eigene Fassungen ausliefern will, ändert die Zeile `Update URI` in `ekg-kern.php`.

## Entwickeln

Regeln und Ablauf stehen in [AGENTS.md](AGENTS.md), Aufbau, Schnittstellen und Test-WordPress in der [Anleitung für die Entwicklung](dokumentation/entwickler.md).

## Lizenz

GPL-2.0-or-later, siehe [LICENSE](LICENSE). Ausnahmen:

- Logo, Impressum, Datenschutzerklärung und Angaben in `ekg-gemeinde-neuhausen` gehören der Kirchengemeinde Neuhausen und sind nicht zur Weiterverwendung freigegeben.
- Schrift Sarabun: SIL Open Font License, `OFL.txt` liegt jeweils daneben.
- PDF.js in `ekg-gemeindebrief`: Apache 2.0, mitgelieferte Teile siehe `assets/pdfjs`.
- Fotos in `ekg-testinhalte`: Urheber, Lizenz und Quelle je Bild stehen in [`includes/inhalte.php`](wp-content/plugins/ekg-testinhalte/includes/inhalte.php).
- Die Texte der Losungen sind nicht enthalten. Für sie gelten die Bedingungen von losungen.de.
