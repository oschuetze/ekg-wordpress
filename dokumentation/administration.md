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

Unter **Benutzer** anlegen, Rolle wählen und unter **Zuständig für** den Bereich ankreuzen. Ohne Auswahl gilt die Kirchengemeinde. Später ändern Sie beides im Profil der Person. Eine Sprache ist nicht zu wählen, die Verwaltung ist für alle deutsch.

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
| Gebetsanliegen: Zuständige, Gebetsanliegen: Vertrauliches | Freigabe. Die Rolle macht nur wählbar, lesen darf erst, wer unter Gebetsanliegen > Einstellungen angekreuzt ist |
| Blöcke im Editor, Räume & Adressen, Gottesdienst-Texte, Absender für Anmeldungen, Kirchenjahr, Losungen, Newsletter-Listen, Push-Nachrichten, Spenden, YouTube | Administration |

Abschnitte, die nicht nach Bereichen getrennt sind, sehen nur Personen, die für die Kirchengemeinde zuständig sind.

Fest bei der Administration bleiben Formulare & Mail, KI-Zugang, ChurchTools, Social-Media-Zugänge, Einrichtung, Bereiche, Hauptmenü, Design, Benutzer, Plugins, Updates und diese Seite selbst.

### Kommentare

Kommentare sind auf der ganzen Website fest abgeschaltet, auch bei Bildern. Der Menüpunkt „Kommentare“ und „Einstellungen > Diskussion“ fehlen deshalb. Interne Notizen im Editor gehen weiter, Besucher sehen sie nicht.

## Einstellungen im Überblick

| Wo | Wofür |
| --- | --- |
| Gemeinde > Einrichtung | Angaben zur Gemeinde, Logo, Platz der Startseiten-Box (ganz oben oder unter dem Kirchenfenster), [Kirche und Personen auf der Startseite](#kirche-und-personen-auf-der-startseite) |
| Gemeinde > Formulare & Mail | Empfänger des Kontaktformulars, Mailversand |
| Gemeinde > Räume & Adressen | Räume, Adressen, Karten |
| Gemeinde > Gottesdienst-Texte | Textbausteine, Platzhalter `{ankommen}`, `{telefon}`, `{mail}` |
| Gemeinde > Blöcke im Editor | Welche Blöcke Redaktion und Freigabe angeboten werden |
| Gemeinde > ChurchTools | Abgleich der Gottesdienste |
| Gemeinde > Losungen, Spenden, YouTube | Tageslosung, Spendenformular und Bankverbindung, Videokanal und [Zusammenfassungen zu Predigten](predigt-zusammenfassungen.md) |
| Gemeinde > Kirchenjahr | Texte zu Sonntagen und Festen, Sätze „Bei uns“, Farbe an Karfreitag, siehe [Kirchenjahr](#kirchenjahr) |
| Gemeinde > KI-Zugang | Konto-ID und Token von Cloudflare für Predigt-Zusammenfassungen und Texte auf Social Media, siehe [Zusammenfassungen zu Predigten](predigt-zusammenfassungen.md#einmalig-einrichten). Dazu [Verbrauch und Warnung](predigt-zusammenfassungen.md#verbrauch-der-ki) |
| Gemeinde > Push-Nachrichten | Angemeldete Geräte, gesendete Nachrichten, Name auf dem Startbildschirm |
| Gemeinde > Rollen & Rechte | Abschnitte an andere Rollen geben, siehe [oben](#rollen--rechte) |
| Personen > Bereiche | Bereiche anlegen und umbenennen |
| Gebetsanliegen > Einstellungen | „Füreinander beten“ einschalten, Zuständige, Fristen, siehe [Gebetsanliegen](gebetsanliegen.md) |
| Newsletter > Listen | Listen, Zuständige, Mails je Stunde |
| Anmeldungen > Absender, Vorlagen | Absender der Mails, fertige Formulare |
| Social Media > Einstellungen | Kanäle verbinden, Testmodus, Zahlen freischalten |
| Social Media > Wochenvorschlag | Einschalten, Tag, Uhrzeit und Empfänger |
| Design > Menüs | Hauptmenü. Es beginnt mit „Start“. Wer den Punkt entfernt, bekommt ihn nicht wieder |

### Formulare & Mail

- **Empfänger:** je Formular Name, Mailadresse und ein Hinweis, wer die Nachricht bekommt. Beim Gemeindebüro ist zusätzlich eine Kopie möglich.
- **Versand:** Tragen Sie ein echtes Postfach der Gemeinde mit Mailserver, Port, Benutzername und Passwort ein. Ohne diese Angaben landen Mails leicht im Spam oder kommen gar nicht an, obwohl die Website keinen Fehler meldet. Das Passwort wird verschlüsselt gespeichert und nicht mehr angezeigt.

Alle Mails der Website gehen über dieses Postfach: Formulare, Freigaben, Anmeldungen und Newsletter.

### Kirche und Personen auf der Startseite

Unter „Was als Nächstes kommt“ können ein Foto der Kirche und daneben bis zu drei Personen stehen. Ohne Auswahl bleibt der Abschnitt unsichtbar.

1. In der Mediathek am Foto der Kirche das Copyright eintragen. Ohne diese Angabe wird das Foto nicht übernommen. Am besten ist es mindestens 1200 Pixel breit.
2. **Gemeinde > Einrichtung**, Abschnitt „Kirche und Personen auf der Startseite“: Foto, Seite und bei „Personen daneben“ die Funktion wählen, zum Beispiel „Pfarramt“.
3. **Startseite speichern** und die Startseite ansehen.

Eine Person erscheint nur mit Beitragsbild und dem Haken bei der Einwilligung. Fehlt jemand, unter **Personen** beides nachtragen. Welcher Teil eines Fotos zu sehen ist, bestimmen in der Mediathek der Fokuspunkt oder der Ausschnitt für Teaser.

### Bereiche

Für eine weitere Kita oder Einrichtung:

1. **Personen > Bereiche**, Name eintragen, **Neuer Bereich**.
2. **Gemeinde > Öffnungszeiten & Kontakt:** Kontaktdaten, Startseite des Bereichs, Farben, Logo und Kachel.
3. **Gemeinde > Einrichtung:** **Seitenstruktur anlegen** erzeugt Seiten und Menü des Bereichs. Was es schon gibt, bleibt unverändert.
4. **Gemeinde > Formulare & Mail:** Empfänger des Kontaktformulars.
5. Bei den Konten unter **Zuständig für** ankreuzen.

Umbenennen geht jederzeit. Die **Titelform** nicht ändern und einen Bereich nicht löschen, solange ihm Inhalte zugeordnet sind.

### Kategorien, Terminarten und Räume

| Wo | Gut zu wissen |
| --- | --- |
| Beiträge > Kategorien | Nur **Stellenangebot** hat eine Wirkung, siehe [Stellenanzeigen](autoren.md#nachricht-schreiben). Bitte nicht löschen. |
| Beiträge > Schlagwörter | Werden auf der Website nicht benutzt. |
| Termine > Terminarten | Sechs feste Arten mit je einer Farbe. Umbenennen geht, die **Titelform** muss bleiben. Eine zusätzliche Art hätte keine eigene Farbe. |
| Termine > Gottesdienstformen | Zum Beispiel „Ökumenisch“ oder „Jugendgottesdienst“. Neue Formen können Sie ergänzen. Beim Bearbeiten legen Sie unter **Erkennung im Titel** fest, bei welchem Wort ein Gottesdienst aus ChurchTools diese Form bekommt. |
| Termine > Räume | Mit ChurchTools kommen Räume von selbst dazu. Andere legen Sie hier an, danach die Adresse unter **Räume & Adressen**. |

### Räume & Adressen

Wählen Sie je Raum die Adresse eines Bereichs oder geben Sie eine andere ein. Unten lässt sich allen Räumen ohne Adresse auf einmal dieselbe geben. Die Adresse steht dann bei jedem Termin in diesem Raum, im abonnierten Kalender und in den Angaben für Google. Zieht ein Bereich um, ändern Sie nur dessen Kontaktdaten, seine Räume folgen von selbst.

### Gottesdienst-Texte

Hinweise zu Ankommen, Kinderkirche, Kirchencafé, Abendmahl und Taufe, die bei kommenden Gottesdiensten von selbst erscheinen. Ob ein Hinweis erscheint, entscheidet der Schalter am Gottesdienst oder der Eintrag in ChurchTools. Eine Änderung gilt sofort überall. Eine leere Überschrift schaltet den Hinweis ab. **Auf Voreinstellung zurücksetzen** holt die ursprünglichen Texte zurück.

### Blöcke im Editor

Die Tabelle legt je Inhaltsart fest, welche Blöcke Redaktion und Freigabe einfügen können. Was schon in einem Inhalt steht, bleibt erhalten und lässt sich bearbeiten. Lassen Sie **Einbettung** ausgeschaltet: Sie lädt sofort Inhalte fremder Anbieter, ohne Einwilligung.

### Spenden

Tragen Sie die Adresse des Twingle-Formulars und die Bankverbindung ein. Die IBAN wird beim Speichern geprüft. Ohne Formularadresse zeigt die Seite nur die Bankverbindung. Für ein einzelnes Projekt fügen Sie dort den Block **Spendenknopf für ein Projekt** ein. Der Zweck muss genauso geschrieben sein wie bei Twingle.

### Push-Nachrichten

Die Seite zeigt, wie viele Geräte je Bereich angemeldet sind und was verschickt wurde. Gesendet wird im Editor, siehe [Push-Nachricht senden](freigabe.md#push-nachricht-senden). Unter **Name auf dem Startbildschirm** steht, wie die Website auf dem Handy heißt, höchstens 12 bis 15 Zeichen sind dort zu sehen.

### Absender für Anmeldungen

Unter **Anmeldungen > Absender** stehen Name und Mailadresse, die beim Einrichten einer Anmeldung zur Wahl stehen. Der Mailserver verschickt nur Adressen, die es dort als Postfach gibt. Ohne Auswahl gilt der Absender aus **Formulare & Mail**.

### ChurchTools

Es wird **nur gelesen**, nie nach ChurchTools geschrieben. Legen Sie dort ein eigenes Konto mit möglichst wenig Rechten an. Der Abgleich läuft höchstens stündlich.

**Verbinden:** Unter **Gemeinde > ChurchTools** Adresse und Login-Token eintragen und **Speichern und Verbindung prüfen** wählen. Danach stehen Kalender und Dienste mit Namen zur Auswahl:

1. Kalender mit den Gottesdiensten wählen.
2. Bei den Diensten ankreuzen, was wofür zählt:
   - **Predigt** und **Orgel:** Der Name steht am Gottesdienst, sobald die Person zugesagt hat.
   - **Musikteam:** Ist jemand eingetragen, steht dort „mit Musikteam“, ohne Namen.
   - **Chor und weitere Musik:** Ist jemand eingetragen, steht dort der Name des Dienstes, zum Beispiel „mit Kirchenchor“ oder „mit Violine“. Namen von Personen erscheinen nicht.
   - **Kinderkirche**, **Kirchencafé und Ankommen:** Ist der Dienst eingeplant, erscheint der passende Hinweis, auch wenn noch niemand eingetragen ist. Steht statt einer Person „KEINE“ darin, erscheint nichts.
3. Festlegen, was als Raum gilt. Geräte wie Beamer nicht ankreuzen.
4. Raum für neue Gottesdienste und Monate im Voraus wählen.
5. **automatisch abgleichen** einschalten. **Speichern und jetzt abgleichen** startet sofort.

Was dabei gilt:

- Titel, Beginn und Ende kommen immer aus ChurchTools. In den übrigen Feldern bleiben Änderungen von Hand erhalten.
- Verschwindet ein Gottesdienst in ChurchTools, wird er zum Entwurf und die Freigabe bekommt eine Mail.
- Verschwinden auf einmal mehr als drei und zugleich mehr als die Hälfte, hält der Abgleich an. Meist fehlt dann ein Recht oder ein Kalender.

### Kirchenjahr

Die Daten aller Sonntage und Feste berechnet die Website für jedes Jahr selbst, hier ist nichts zu pflegen. Unter **Gemeinde > Kirchenjahr** ändern Sie die Texte:

- **Farbe an Karfreitag und Karsamstag:** Schwarz oder Violett, je nachdem, was in der Kirche hängt.
- **Bei uns:** ein Satz zu jedem Abschnitt, was Ihre Gemeinde dann feiert. Leer heißt: Der Satz fehlt auf der Website.
- **Erklärung zu jedem Tag:** Leeren Sie ein Feld, gilt wieder der mitgelieferte Text.

Zu sehen ist das Kirchenjahr an drei Stellen: auf der Seite **Kirchenjahr** (Block „Kirchenjahr“), als Streifen auf der Startseite und als Kasten auf der Seite jedes Gottesdienstes, der auf einen Sonntag oder ein Fest des Kirchenjahrs fällt. Bei kommenden Tagen nennt die Seite die Gottesdienste aus dem Kalender. Die Wochensprüche stehen in der Lutherbibel von 1912.

Die Seite **Kirchenjahr** legt das Plugin beim ersten Mal unter „Feste im Jahr“ an. Sie dürfen sie verschieben oder umbenennen, die Links ziehen mit.

### Losungen

Ab November holt sich die Website den neuen Jahrgang selbst. Klappt das nicht, bekommt die Adresse unter **Erinnerung** eine Mail. Öffnen Sie dann **Gemeinde > Losungen** und wählen Sie **Fehlende Jahrgänge jetzt holen**. Hilft das nicht, laden Sie bei losungen.de das Format „XML“ herunter und die ZIP-Datei hier unverändert hoch.

Die **Jahreslosung** ist etwas anderes, sie wird [von Hand angelegt](autoren.md#jahreslosung). Fehlt sie am 30. Dezember für das kommende Jahr oder ist sie noch nicht freigegeben, bekommen alle Administratoren einmal eine Mail.

### YouTube

Unter **Gemeinde > YouTube** die Kanal-ID eintragen, sie beginnt mit `UC`. Ohne Schlüssel kommen die 15 neuesten Videos und alle folgenden, mit einem kostenlosen API-Schlüssel auch die älteren. **Jetzt abrufen** holt neue Videos sofort.

Steht das Datum im Titel, ordnet die Website das Video dem Gottesdienst zu. Gab es an dem Tag mehrere, steht es oben unter **Bitte bestätigen**: richtigen Gottesdienst wählen und **Bestätigen**. In der Liste aller Videos lässt sich jede Zuordnung ändern. Das Linksymbol neben **Speichern** öffnet den zugeordneten Gottesdienst auf der Website.

Wie aus einer Predigt eine Zusammenfassung mit Bild für Social Media wird, steht unter [Zusammenfassungen zu Predigten](predigt-zusammenfassungen.md).

### KI-Hilfen im Editor

Das offizielle WordPress-Plugin „AI“ schlägt im Editor Titel, Auszug und Zusammenfassung vor. Es benutzt den Zugang aus **Gemeinde > KI-Zugang**.

1. Unter **Gemeinde > KI-Zugang** muss ein Zugang eingetragen sein.
2. **Plugins > Plugin hinzufügen**, nach „AI“ von WordPress.org suchen, installieren und aktivieren.
3. Unter **Einstellungen > AI** bei den Editor-Experimenten **nur** Titel, Textauszug und Zusammenfassung einschalten. Alles andere bleibt aus. Manches davon läuft von selbst oder braucht Bilder, das geht mit diesem Zugang nicht.
4. Wer die Hilfen benutzen darf, lässt sich dort bei jeder Funktion auf Rollen begrenzen. Ohne Auswahl sind es alle, die Inhalte bearbeiten.

Gut zu wissen:

- Unter **Einstellungen > Konnektoren** ist nichts einzutragen. Cloudflare steht dort nicht in der Liste, obwohl es verbunden ist.
- Ein Klick sendet Text, Titel, Auszug und Kategorien des Inhalts an Cloudflare, nicht aber den Namen der schreibenden Person. Für vertrauliche Texte die Hilfen nicht benutzen.
- Jeder Klick verbraucht etwas vom [Tageskontingent](predigt-zusammenfassungen.md#verbrauch-der-ki).
- WordPress nennt diese Funktionen Experimente. Ein Update des Plugins kann sie ändern oder entfernen.

### Newsletter

Legen Sie unter **Newsletter > Listen** eine Liste an und tragen Sie die Zuständigen ein. Auch Administratoren dürfen nur schreiben und senden, wenn sie dort stehen. Alle Schritte, auch das Übernehmen bisheriger Abonnenten, stehen unter [Newsletter schreiben und verwalten](newsletter.md).

### Social Media

Solange der **Testmodus** an ist, wird nichts gesendet. Wie Facebook, Instagram, Google und Canva verbunden werden, steht im [Konzept des Plugins](../wp-content/plugins/ekg-social/KONZEPT.md), Canva dort in Abschnitt 6. Danach verbindet jede Person ihr eigenes Canva-Konto, so wie unter [Bild in Canva gestalten](social-media.md#bild-in-canva-gestalten) beschrieben. Unter **Social Media > Einstellungen** stehen außerdem die Standard-Hashtags, der Standard-Hintergrund für Instagram, der Absender im Bild und der Hinweis statt eines Links. Dort steht auch die Adresse der [Instagram-Seite](social-media.md#nur-bei-instagram-die-seite-für-den-link-im-profil), die einmal ins Instagram-Profil gehört. Nach einem Umzug der Website auf eine andere Adresse tragen Sie sie dort neu ein.

**Wochenvorschlag einschalten**

1. Die Datenschutzerklärung um die Verarbeitung durch Cloudflare ergänzen.
2. Unter **Gemeinde > KI-Zugang** den Zugang eintragen, falls das für die Predigten noch nicht geschehen ist. Ohne ihn kommen Vorschläge mit den unveränderten Texten der Website.
3. Unter **Social Media > Wochenvorschlag** die Mailadressen eintragen. **Wer dort steht, darf über den Link in der Mail freigeben**, auch ohne Konto in WordPress.
4. Mit **Jetzt einen Vorschlag erstellen** ausprobieren, am besten im Testmodus. Danach Tag und Uhrzeit wählen und einschalten.

**Zahlen für „Was kommt an?“ freischalten:** „Gefällt mir“ und Kommentare erscheinen von selbst. Für „Gesehen“ und „Erreicht“ braucht die Meta-App zwei weitere Berechtigungen, siehe [Konzept, Abschnitt 4](../wp-content/plugins/ekg-social/KONZEPT.md). Danach unter **Social Media > Einstellungen** auf **Zahlen freischalten** klicken.

### Menüpunkte von WordPress

| Wo | Gut zu wissen |
| --- | --- |
| Design > Menüs | Jeder Bereich hat ein eigenes Menü. Oben das Menü wählen, Punkte hinzufügen, durch Ziehen ordnen und **Menü speichern**. |
| Design > Editor | Vorlagen, Kopf und Fuß. Änderungen dort überdecken spätere Updates des Themes, deshalb möglichst nicht benutzen. |
| Design > Themes, Schriften | Das Theme bringt seine Schriften mit. Nichts ändern. |
| Plugins | Neue Plugins nur nach Prüfung von Datenschutz und Pflege, siehe auch [Ausschalten ist nicht löschen](#ausschalten-ist-nicht-löschen). |
| Werkzeuge > Website-Zustand | Hinweise von WordPress zu Technik und Sicherheit. |
| Werkzeuge > Personenbezogene Daten exportieren oder löschen | Für Anfragen nach Auskunft oder Löschung. Enthalten sind Benutzerkonto, Newsletter und Anmeldungen zu Terminen, gesucht wird nach der E-Mail-Adresse. Das Löschen entfernt auch Anmeldungen zu Terminen, die noch bevorstehen: Der Platz geht an die Warteliste, das Team bekommt eine E-Mail, falls eingetragen. Wurde jemand von einer anderen Person mit angemeldet, sehen Sie unter **Anmeldungen** nach. |
| Werkzeuge > Theme- und Plugin-Dateieditor | Nicht benutzen. Ein Fehler legt die Website lahm, und das nächste Update überschreibt die Änderung. |
| Einstellungen > Allgemein | Titel der Website und die Mailadresse der Administration, an die Warnungen gehen. |
| Einstellungen > Lesen | Dort steht der Haken, der Suchmaschinen fernhält. Auf der echten Website muss er aus sein. |
| Einstellungen > Konnektoren | Verbindungen von WordPress zu KI-Diensten. Hier ist nichts einzutragen. Claude wird unter **Gemeinde > Claude** verbunden, Cloudflare unter **Gemeinde > KI-Zugang**. |
| Einstellungen > AI | Nur mit dem Plugin „AI“, siehe [KI-Hilfen im Editor](#ki-hilfen-im-editor). |

## Updates

Updates für WordPress und die `ekg`-Pakete stehen unter **Dashboard > Aktualisierungen**, mit dem Punkt „Was ist neu?“.

1. Sicherung von Datenbank und Dateien machen.
2. Aktualisieren.
3. Startseite, Kalender, eine Nachricht und das Kontaktformular prüfen.

Updates der `ekg`-Pakete verändern Ihre Eingaben nicht. Wie eine neue Fassung entsteht und freigegeben wird, steht unter [Veröffentlichen](entwickler.md#veröffentlichen).

## Sichern

Ein Backup umfasst **drei Teile**: Datenbank, `wp-content` und `wp-config.php`. Probieren Sie das Wiederherstellen einmal aus.

> **Die Schlüssel in `wp-config.php` nicht ändern.** Aus den „Salts“ wird der Schlüssel für gespeicherte Zugangsdaten, Anmeldungen, Gebetsanliegen, Newsletter-Adressen und Push abgeleitet. Mit neuen Salts ist all das nicht mehr lesbar. Müssen sie nach einem Angriff doch gewechselt werden, exportieren Sie vorher laufende Anmeldungen und geben Sie die Zugangsdaten danach neu ein.

## Ausschalten ist nicht löschen

**Deaktivieren** lässt alle Daten liegen. **Löschen** entfernt bei diesen Plugins auch die Daten: Anmeldung, Newsletter, Gebetsanliegen, Push, Losungen, YouTube mit allen Predigt-Zusammenfassungen und Transkripten, Spenden, die eigenen Texte zum Kirchenjahr, die Social-Media-Zugänge und die Claude-Verbindungen. Ausgaben und PDFs des Gemeindebriefs bleiben erhalten.

`ekg-testinhalte` legt erfundene Beispiele an und kann sie wieder entfernen. Beispiele, die jemand bearbeitet hat, bleiben. Vor dem Start der echten Website entfernen.

## Regelmäßig prüfen

- **Wöchentlich:** Aktualisierungen, liegengebliebene Freigaben
- **Monatlich:** Testmail, Bilder ohne Copyright (Mediathek, Filter „nur Bilder ohne Copyright“)
- **Vierteljährlich:** nicht verwendete Medien (Mediathek in der Listenansicht, Haken „nur nicht verwendete“ und dann „Filtern“). Vor dem Löschen prüfen: Links aus Mails oder von anderen Websites erkennt die Website nicht. Außerdem Konten, Rechte, Zwei-Faktor-Anmeldung, Backup
- **Im November und Dezember:** neuer Jahrgang der Losungen, Jahreslosung (fehlt sie, erinnert ab Dezember ein roter Knopf auf dem Dashboard), Schließzeiten

Kommt ein neuer externer Dienst hinzu, gehört er in die Datenschutzerklärung.

## Wenn etwas nicht geht

| Problem | Prüfen |
| --- | --- |
| Mails kommen nicht an | Gemeinde > Formulare & Mail, Testmail senden, Spam-Ordner |
| Geplantes geht nicht hinaus | Cronjob, Warnung in der Verwaltung |
| Seiten melden „nicht gefunden“ | Einstellungen > Permalinks öffnen und speichern |
| Neue Gottesdienste fehlen | Gemeinde > ChurchTools, letzter Abgleich und Meldung |
| Seite „Newsletter“ oder das Formular darauf fehlt | Es ist keine Liste eingeschaltet, oder der Block fehlt, siehe [Newsletter](newsletter.md#das-formular-auf-der-website) |
| Zu einer Predigt entsteht keine Zusammenfassung | Gemeinde > YouTube, Spalte „Zusammenfassung“, dann [Wenn etwas nicht klappt](predigt-zusammenfassungen.md#wenn-etwas-nicht-klappt) |
| Updates erscheinen nicht | Dashboard > Aktualisierungen, „Erneut prüfen“. Eine neue Fassung wird erst nach der Freigabe auf GitHub angeboten |
| Jemand sieht einen Menüpunkt nicht | Rolle und „Zuständig für“ im Profil, dann Rollen & Rechte |

Fehler im Code melden Sie als [Issue auf GitHub](https://github.com/oschuetze/ekg-wordpress/issues). Issues sind öffentlich, also keine Namen, Zugangsdaten oder Bildschirmfotos mit Personendaten.
