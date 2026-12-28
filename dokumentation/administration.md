# Anleitung für die Administration

Zurück zur [Übersicht](README.md). Diese Anleitung gilt für WordPress-Konten mit der Rolle **Administrator**.

> Dieses Repo ist öffentlich. Zugangsdaten, Serveradressen und Namen gehören nicht in diese Datei. Bewahren Sie sie im Passwortspeicher der Gemeinde auf.

## Einrichten

Voraussetzungen: PHP und WordPress mindestens in der Version, die im Kopf der Plugins steht, und HTTPS. Die Pakete liegen als ZIP bei den [Veröffentlichungen](https://github.com/oschuetze/ekg-wordpress/releases/latest).

1. **Plugins installieren** und einschalten: zuerst das Gemeinde-Plugin und `ekg-kern`, dann `ekg-termine`, danach die übrigen. Alle brauchen `ekg-kern`, `ekg-churchtools` und `ekg-anmeldung` auch `ekg-termine`.
2. **Theme** `ekg-kirchenfenster` hochladen und aktivieren.
3. **Einstellungen > Permalinks** auf „Beitragsname“ stellen.
4. **Gemeinde > Einrichtung:** „Seitenstruktur anlegen“ erzeugt Seiten und Menü. Vorhandenes bleibt erhalten.
5. **Gemeinde > Formulare & Mail** ausfüllen und mit **Speichern und Testmail an mich senden** prüfen. Bleibt das Feld für das Website-Team leer, gehen dessen Mails an alle Administratoren.
6. **Cronjob** einrichten, siehe unten.
7. **Konten** anlegen und Bereiche zuweisen.

Eine andere Kirchengemeinde ersetzt `ekg-gemeinde-neuhausen` durch ein eigenes Gemeinde-Plugin, siehe [Entwicklung](entwickler.md#gemeinde-plugin).

### Cronjob

WordPress erledigt Aufgaben wie geplante Beiträge, Abgleich und Löschfristen sonst nur, wenn jemand die Website besucht. Lassen Sie deshalb vom Hoster regelmäßig `https://IHRE-DOMAIN/wp-cron.php` aufrufen, am besten stündlich, mindestens viermal am Tag. Bleiben die Aufgaben länger als einen Tag liegen, erscheint in der Verwaltung eine Warnung.

## Konten und Rechte

Unter **Benutzer** anlegen, Rolle wählen und im Profil unter **Zuständig für** den Bereich ankreuzen. Ohne Auswahl gilt die Kirchengemeinde.

- **Redaktion** schreibt und reicht ein.
- **Freigabe** prüft und veröffentlicht. Jeder Bereich sollte mindestens zwei Personen haben, damit bei Urlaub nichts liegen bleibt. Gibt es keine, geht die Mail an die Administrationsadresse.
- **Administrator** nur an wenige Personen vergeben.

Die üblichen WordPress-Rollen verschwinden, sobald niemand sie mehr hat.

Hört jemand auf: Konto löschen und die Inhalte einem anderen Konto zuweisen, nicht mitlöschen. Denken Sie auch an Social-Media-Zugänge, Newsletter-Zuständigkeit und den Zugriff auf Anmeldungen.

### Zwei-Faktor-Anmeldung

Mit dem Plugin „Two Factor“ fragt WordPress beim Anmelden zusätzlich nach einem Code, zum Beispiel aus einer App auf dem Handy. Alle Administratoren sollten das einschalten: oben rechts auf den eigenen Namen, **Profil bearbeiten**, Abschnitt des Plugins. Jede Person richtet es selbst ein. Erzeugen Sie dabei auch Wiederherstellungscodes für den Fall, dass das Handy verloren geht.

Solange es bei einem Administrator fehlt, steht auf dem Dashboard ein roter Hinweis. Der Kasten **Zwei-Faktor-Anmeldung** zeigt den Stand: Administratoren mit Namen, andere Rollen nur als Zahl. Beides sieht nur die Administration.

### Rollen & Rechte

Unter **Gemeinde > Rollen & Rechte** geben Sie einzelne Abschnitte an Redaktion oder Freigabe weiter:

| Abschnitt | Voreinstellung |
| --- | --- |
| Öffnungszeiten & Kontakt | Freigabe, im eigenen Bereich |
| Mit Claude schreiben | Freigabe |
| Blöcke im Editor, Räume & Adressen, Gottesdienst-Texte, Absender für Anmeldungen, Losungen, Newsletter-Listen, Push-Nachrichten, Spenden, YouTube | Administration |

Abschnitte, die nicht nach Bereichen getrennt sind, sehen nur Personen, die für die Kirchengemeinde zuständig sind.

Fest bei der Administration bleiben Formulare & Mail, ChurchTools, Social-Media-Zugänge, Einrichtung, Bereiche, Hauptmenü, Design, Benutzer, Plugins, Updates und diese Seite selbst.

### Kommentare

Kommentare sind auf der ganzen Website fest abgeschaltet, auch bei Bildern. Der Menüpunkt „Kommentare“ und „Einstellungen > Diskussion“ fehlen deshalb. Interne Notizen im Editor gehen weiter, Besucher sehen sie nicht.

## Einstellungen im Überblick

| Wo | Wofür |
| --- | --- |
| Gemeinde > Einrichtung | Angaben zur Gemeinde, Logo, Platz der Startseiten-Box (ganz oben oder unter dem Kirchenfenster) |
| Gemeinde > Formulare & Mail | Empfänger des Kontaktformulars, Mailversand |
| Gemeinde > Räume & Adressen | Räume, Adressen, Karten |
| Gemeinde > Gottesdienst-Texte | Textbausteine, Platzhalter `{ankommen}`, `{telefon}`, `{mail}` |
| Gemeinde > Blöcke im Editor | Welche Blöcke Redaktion und Freigabe angeboten werden |
| Gemeinde > ChurchTools | Abgleich der Gottesdienste |
| Gemeinde > Losungen, Spenden, YouTube | Tageslosung, Spendenformular und Bankverbindung, Videokanal |
| Gemeinde > Push-Nachrichten | Übersicht der gesendeten Nachrichten |
| Personen > Bereiche | Bereiche anlegen und umbenennen |
| Newsletter > Listen | Listen, Zuständige, Mails je Stunde |
| Anmeldungen > Absender, Vorlagen | Absender der Mails, fertige Formulare |
| Social Media > Einstellungen | Kanäle verbinden, Testmodus |
| Design > Menüs | Hauptmenü |

### ChurchTools

Es wird **nur gelesen**, nie nach ChurchTools geschrieben. Legen Sie dort ein eigenes Konto mit möglichst wenig Rechten an. Der Abgleich läuft höchstens stündlich.

- Titel, Beginn und Ende kommen immer aus ChurchTools. In den übrigen Feldern bleiben Änderungen von Hand erhalten.
- Verschwindet ein Gottesdienst in ChurchTools, wird er zum Entwurf und die Freigabe bekommt eine Mail.
- Verschwinden auf einmal mehr als drei und zugleich mehr als die Hälfte, hält der Abgleich an. Meist fehlt dann ein Recht oder ein Kalender.

### Losungen

Ab November holt sich die Website den neuen Jahrgang selbst. Klappt das nicht, bekommen Sie eine Mail. Dann laden Sie die Datei unter **Gemeinde > Losungen** von Hand hoch.

### YouTube

Ohne Schlüssel erscheinen die 15 neuesten Videos des Kanals. Steht das Datum im Titel, ordnet die Website das Video dem Gottesdienst zu. Gibt es mehrere passende, steht dort „bitte bestätigen“.

### Newsletter

Legen Sie eine Liste an und tragen Sie die Zuständigen ein. Auch Administratoren dürfen nur schreiben und senden, wenn sie dort stehen. Mit der ersten eingeschalteten Liste entsteht die Seite „Newsletter“. Stellen Sie die Mails je Stunde passend zu den Grenzen Ihres Mailanbieters ein.

### Social Media

Solange der **Testmodus** an ist, wird nichts gesendet. Wie Facebook, Instagram, Google und Canva verbunden werden, steht im [Konzept des Plugins](../wp-content/plugins/ekg-social/KONZEPT.md).

## Updates

Updates für WordPress und die `ekg`-Pakete stehen unter **Dashboard > Aktualisierungen**, mit dem Punkt „Was ist neu?“.

1. Sicherung von Datenbank und Dateien machen.
2. Aktualisieren.
3. Startseite, Kalender, eine Nachricht und das Kontaktformular prüfen.

Updates der `ekg`-Pakete verändern Ihre Eingaben nicht. Wie eine neue Fassung entsteht und freigegeben wird, steht unter [Veröffentlichen](entwickler.md#veröffentlichen).

## Sichern

Ein Backup umfasst **drei Teile**: Datenbank, `wp-content` und `wp-config.php`. Probieren Sie das Wiederherstellen einmal aus.

> **Die Schlüssel in `wp-config.php` nicht ändern.** Aus den „Salts“ wird der Schlüssel für gespeicherte Zugangsdaten, Anmeldungen, Newsletter-Adressen und Push abgeleitet. Mit neuen Salts ist all das nicht mehr lesbar. Müssen sie nach einem Angriff doch gewechselt werden, exportieren Sie vorher laufende Anmeldungen und geben Sie die Zugangsdaten danach neu ein.

## Ausschalten ist nicht löschen

**Deaktivieren** lässt alle Daten liegen. **Löschen** entfernt bei diesen Plugins auch die Daten: Anmeldung, Newsletter, Push, Losungen, YouTube, Spenden, die Social-Media-Zugänge und die Claude-Verbindungen. Ausgaben und PDFs des Gemeindebriefs bleiben erhalten.

`ekg-testinhalte` legt erfundene Beispiele an und kann sie wieder entfernen. Beispiele, die jemand bearbeitet hat, bleiben. Vor dem Start der echten Website entfernen.

## Regelmäßig prüfen

- **Wöchentlich:** Aktualisierungen, liegengebliebene Freigaben
- **Monatlich:** Testmail, Bilder ohne Copyright (Mediathek, Filter „nur Bilder ohne Copyright“)
- **Vierteljährlich:** nicht verwendete Medien (Mediathek in der Listenansicht, Haken „nur nicht verwendete“ und dann „Filtern“). Vor dem Löschen prüfen: Links aus Mails oder von anderen Websites erkennt die Website nicht. Außerdem Konten, Rechte, Zwei-Faktor-Anmeldung, Backup
- **Im November und Dezember:** neuer Jahrgang der Losungen, Jahreslosung, Schließzeiten

Kommt ein neuer externer Dienst hinzu, gehört er in die Datenschutzerklärung.

## Wenn etwas nicht geht

| Problem | Prüfen |
| --- | --- |
| Mails kommen nicht an | Gemeinde > Formulare & Mail, Testmail senden, Spam-Ordner |
| Geplantes geht nicht hinaus | Cronjob, Warnung in der Verwaltung |
| Seiten melden „nicht gefunden“ | Einstellungen > Permalinks öffnen und speichern |
| Neue Gottesdienste fehlen | Gemeinde > ChurchTools, letzter Abgleich und Meldung |
| Seite „Newsletter“ fehlt | Es ist keine Liste eingeschaltet |
| Updates erscheinen nicht | Dashboard > Aktualisierungen, „Erneut prüfen“. Eine neue Fassung wird erst nach der Freigabe auf GitHub angeboten |
| Jemand sieht einen Menüpunkt nicht | Rolle und „Zuständig für“ im Profil, dann Rollen & Rechte |

Fehler im Code melden Sie als [Issue auf GitHub](https://github.com/oschuetze/ekg-wordpress/issues). Issues sind öffentlich, also keine Namen, Zugangsdaten oder Bildschirmfotos mit Personendaten.
