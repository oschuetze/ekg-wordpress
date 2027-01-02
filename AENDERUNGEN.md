# Änderungen

Neueste Fassung je Paket zuerst. Die Überschrift muss genau „## paket version“ lauten, die Punkte erscheinen in WordPress unter „Details der Version ansehen“ und in der Veröffentlichung auf GitHub.

## ekg-kern 0.49.0
- Neuer Knopf „Bilddaten bearbeiten“ unter dem Beitragsbild: Alle Angaben zum Bild lassen sich direkt ändern, auch am Handy: Copyright, „Nicht beschneiden“, Ausschnitt für Teaser, wichtigster Bildbereich, Alternativtext und Titel. Das Bild muss dafür nicht mehr in der Mediathek gesucht werden.
- Wählen Sie im Editor ein Bild ohne Copyright aus, öffnet sich dasselbe Fenster. Nach dem Eintragen setzen Sie das Bild mit einem Knopf ein.
- Am Rechner stehen die Copyright-Felder im Auswahlfenster jetzt auch dann oben, wenn schon ein Beitragsbild gesetzt ist. Bisher rutschten sie dort ganz nach unten.

## ekg-kern 0.48.1
- Vor dem Copyright eines Bildes steht jetzt überall auf der Website das Zeichen ©. So wirkt der Name am Foto nicht mehr wie der Name der gezeigten Person.
- In der Mediathek müssen Sie dafür nichts ändern. Steht dort schon ein ©, kommt kein zweites dazu. Bei „KI-generiert“ und gemeinfreien Bildern bleibt es weg.

## ekg-termine 0.18.0
- Auf der Seite eines Gottesdienstes steht die Bibelstelle nur noch als Link. Der Bibeltext zum Aufklappen entfällt, ebenso das Feld „Bibeltext“ beim Bearbeiten.
- Bereits eingefügte Texte werden nicht gelöscht, sie erscheinen nur nicht mehr.

## ekg-youtube 1.5.0
- Beim Prüfen einer Predigt entfällt das Feld „Bibeltext“. Die Bibelstelle lässt sich weiterhin ändern. Sie steht beim Gottesdienst als Link.

## ekg-kern 0.48.0
- Die Startseite kann jetzt ein Foto der Kirche und daneben Personen mit Foto zeigen, zum Beispiel das Pfarramt. Ausgewählt wird beides unter Gemeinde > Einrichtung im Abschnitt „Kirche und Personen auf der Startseite“. Bis dahin ändert sich nichts.
- Personen erscheinen dort nur mit Beitragsbild und festgehaltener Einwilligung. Wer noch kein Foto hat, kommt von selbst dazu, sobald eines eingetragen ist.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.24.0 aktualisieren.

## ekg-kirchenfenster 0.24.0
- Startseite: neuer Abschnitt mit einem Foto der Kirche und Personen unter „Was als Nächstes kommt“. Er erscheint, sobald unter Gemeinde > Einrichtung etwas ausgewählt ist. Dafür ist „EKG Kern“ ab 0.48.0 nötig.

## ekg-newsletter 1.1.0
- Neuer Knopf „Als Newsletter vorbereiten“ bei veröffentlichten Nachrichten und Terminen. Er legt einen Newsletter-Entwurf mit Titel, Bild, Text und Link zur Website an. Bei Terminen stehen auch Zeit, Ort und Eintritt dabei.
- Verschickt wird dabei nichts. Sie prüfen den Entwurf, ändern ihn bei Bedarf und verschicken ihn wie jede andere Ausgabe.
- Den Knopf sehen nur die Zuständigen einer Newsletter-Liste. Wer für mehrere Listen zuständig ist, wählt vorher die passende.
- Was in Mailprogrammen nicht funktioniert, zum Beispiel Videos, bleibt weg. Der Entwurf nennt es rechts im Kasten „Versand“.

## ekg-kern 0.47.1
- Dashboard, Kasten „KI-Status“: Bei Cloudflare steht jetzt ein grüner Haken, wenn der KI-Zugang eingetragen ist. Das rote Kreuz war falsch, die KI-Hilfen haben trotzdem funktioniert.

## ekg-kern 0.47.0
- Das offizielle WordPress-Plugin „AI“ kann jetzt den KI-Zugang der Gemeinde benutzen. Im Editor schlägt es auf Knopfdruck Titel, Auszug und Zusammenfassung vor. Gespeichert wird erst, wenn Sie den Vorschlag übernehmen und speichern.
- Ohne das Plugin „AI“ ändert sich nichts. Wie man es einschaltet, steht in der Anleitung für die Administration.
- Der Verbrauch zählt unter Gemeinde > KI-Zugang mit, auch für die Warnung per Mail.

## ekg-kern 0.46.0
- Gemeinde > KI-Zugang zeigt jetzt, wie viel vom kostenlosen Tageskontingent der KI heute verbraucht ist, dazu die letzten sieben Tage.
- Wird das Kontingent knapp, bekommen alle Administratoren eine Mail, ab Werk bei 80 %. Eine weitere kommt, wenn es ganz verbraucht ist. Beides lässt sich dort ausschalten, die Grenze ist einstellbar.
- Für genaue Zahlen von Cloudflare braucht das Token ein zusätzliches Leserecht. Die Schritte stehen auf der Seite. Ohne das Recht schätzt die Website den Verbrauch selbst.

## ekg-kirchenfenster 0.23.2
- Startseite: Beim nächsten Gottesdienst steht der Name des Sonntags im Kirchenjahr nicht mehr. Auf der Seite des Gottesdienstes bleibt er.

## ekg-kirchenjahr 1.0.1
- Startseite: Der Name des Sonntags beim nächsten Gottesdienst entfällt. Der Streifen „Jetzt im Kirchenjahr“ und der Kasten beim Gottesdienst bleiben.

## ekg-kern 0.45.0
- Kasten „Für Mitarbeitende“ am Fuß der Website: „Zur Freigabe“ zählt nur noch, was zum Bereich der aufgerufenen Seite gehört. Auf den Seiten einer Kita stehen dort also keine Einträge der Kirchengemeinde mehr. Der Link öffnet die Liste gleich passend gefiltert.
- Die Liste „Zur Freigabe“ hat oben eine Zeile „Bereiche“. Damit wechseln Sie zwischen allen Einträgen und einem einzelnen Bereich.

## ekg-kirchenfenster 0.23.1
- Große Ansicht von Galeriebildern am Handy: Das Bild sitzt jetzt in der Mitte des sichtbaren Bereichs. Copyright und Pfeile verschwinden nicht mehr hinter den Leisten des Browsers.

## ekg-kirchenfenster 0.23.0
- Stehen auf einer Seite mehrere Bilder als Galerie zusammen, öffnen sie sich beim Antippen groß. Dort geht es mit den Pfeilen oder am Handy mit Wischen zum nächsten Bild. Das gilt auch für alle vorhandenen Galerien.
- Bildunterschrift und Copyright stehen bei Galerien jetzt unter dem Bild statt darauf, auch in der großen Ansicht.

## ekg-gebet 1.1.3
- Seite zum eigenen Anliegen: Der geheime Link steht nur noch direkt nach dem Abschicken da. Wer später über ihn zurückkommt, sieht ihn nicht noch einmal und fragt sich nicht mehr, ob es ein neuer ist.

## ekg-gebet 1.1.2
- Fehler behoben: Wer beim Gebetsanliegen einen Namen angab, landete auf „Seite nicht gefunden“, und das Anliegen kam nicht an. Ohne Namen war alles in Ordnung.

## ekg-kirchenfenster 0.22.3
- Seite eines Gottesdienstes am Handy: Der Text des Termins steht jetzt vor dem Kasten „Dieser Tag im Kirchenjahr“. Am Computer bleibt der Kasten rechts neben dem Text.

## ekg-kern 0.44.1
- Fehlt die Jahreslosung für das laufende Jahr, zeigt die Startseite keine mehr. Bisher blieb dann die alte stehen. Frühere Jahreslosungen stehen weiter im Archiv „Jahreslosung“.
- Der Text der Erinnerung am 30. Dezember ist entsprechend angepasst.

## ekg-kern 0.44.0
- Fehlt am 30. Dezember die Jahreslosung für das kommende Jahr oder ist sie noch nicht freigegeben, bekommen alle Administratoren eine Mail als Erinnerung, einmal im Jahr und mit Link zum Anlegen oder Prüfen.

## ekg-kern 0.43.0
- Die Liste der Jahreslosungen in der Verwaltung zeigt jetzt das Jahr. Ein Klick auf die Überschrift „Jahr“ sortiert danach.
- Fehlt ab Dezember die Jahreslosung für das kommende Jahr, steht auf dem Dashboard im Schnellzugriff ein roter Knopf „Neue Jahreslosung“ mit der Jahreszahl. Er bleibt auch im neuen Jahr stehen, bis sie angelegt ist. Das Jahr ist beim Anlegen darüber schon eingetragen.

## ekg-gebet 1.1.1
- Beim Formular für ein Anliegen steht jetzt „So geht es weiter“ über „Sofort mit jemandem reden“.

## ekg-kern 0.42.0
- Die Verwaltung und die Anmeldeseite sind jetzt für alle fest auf Deutsch. Das Feld „Sprache“ im Benutzerprofil und beim Anlegen eines Benutzers entfällt, ebenso die Sprachauswahl auf der Anmeldeseite.

## ekg-kirchenfenster 0.22.2
- Startseite: Kirchenjahr, Jahreslosung und die täglichen Losungen stehen jetzt unter der Überschrift „Durch das Jahr“ und heben sich so vom Block darüber ab.

## ekg-kirchenfenster 0.22.1
- Startseite: Der Streifen „Jetzt im Kirchenjahr“ steht jetzt weiter unten, direkt vor der Jahreslosung und den täglichen Losungen.

## ekg-kirchenfenster 0.22.0
- Die Startseite zeigt unter den Losungen einen Streifen „Füreinander beten“, wenn das Plugin „EKG Gebetsanliegen“ eingeschaltet ist.

## ekg-gebet 1.1.0
- Auf der Startseite lädt ein Streifen zum Mitbeten ein. Er nennt die Zahl der Anliegen, nie ihren Text. In den Einstellungen lässt er sich abschalten. Dafür braucht es auch das Design ab Version 0.22.0.
- Unter „Gemeinde > Rollen & Rechte“ legen Sie fest, welche Rollen Gebetsanliegen lesen dürfen, für vertrauliche getrennt. Nur diese Personen stehen in den Einstellungen zur Wahl. Voreingestellt sind Freigabe und Administration.
- Ist jemand mit einer anderen Rolle schon angekreuzt, bleibt das Häkchen stehen. Die Person liest aber erst wieder mit, wenn ihre Rolle vorgesehen ist. Die Einstellungen weisen darauf hin.
- Einstellungen: Bei „Bezeichnung im Formular“ stehen jetzt „der Pfarrer“, „die Pfarrerin“, „das Pfarrteam“ und „das Gemeindebüro“ zur Wahl. Eine schon gespeicherte Bezeichnung bleibt erhalten.
- Im Formular steht nicht mehr, das Pfarrteam prüfe die Anliegen. Dort heißt es jetzt „eine Person, die wir damit beauftragt haben“.

## ekg-gemeinde-neuhausen 1.13.1
- Vorlage der Datenschutzerklärung: Vertrauliche Gebetsanliegen lesen nur die Personen, die eigens dafür bestimmt sind. Ihre bestehende Seite ändert sich dadurch nicht.

## ekg-kirchenjahr 1.0.0
- Neues Plugin. Die Seite „Kirchenjahr“ zeigt alle Sonntage und Feste vom 1. Advent bis zum Ewigkeitssonntag als rundes Fenster, für jeden Tag eine Scheibe in seiner Farbe. Ein Klick erklärt den Tag und nennt den Wochenspruch und die Gottesdienste aus dem Kalender.
- Auf der Startseite steht, welche Zeit im Kirchenjahr gerade ist und welcher Tag als Nächstes kommt.
- Auf der Seite eines Gottesdienstes erklärt ein Kasten den Sonntag oder das Fest.
- Die Daten berechnet die Website für jedes Jahr selbst. Texte und die Farbe an Karfreitag ändern Sie unter „Gemeinde > Kirchenjahr“.

## ekg-kirchenfenster 0.21.0
- Ist das neue Plugin „EKG Kirchenjahr“ aktiv, zeigt die Startseite einen Streifen „Jetzt im Kirchenjahr“ und beim nächsten Gottesdienst den Namen des Sonntags. Auf der Seite eines Gottesdienstes kommt ein Kasten dazu.

## ekg-gemeinde-neuhausen 1.13.0
- Startwerte für das neue Plugin „EKG Kirchenjahr“: Sätze, was wir in Neuhausen in jedem Abschnitt feiern.

## ekg-gebet 1.0.0
- Neu: „Füreinander beten“. Besucherinnen und Besucher schicken ein Gebetsanliegen, auf Wunsch ohne Namen. Andere beten mit und tippen auf „Ich habe gebetet“.
- Wer ein Anliegen schickt, sieht über einen geheimen Link, wie viele Menschen mitgebetet haben. Auf Wunsch kommt diese Rückmeldung per Mail.
- Jedes Anliegen wird vor dem Veröffentlichen gelesen, und zwar nur von den Personen, die Sie dafür eintragen. Vertrauliche Anliegen gehen nur an die Seelsorge.
- Wer mitbeten möchte, bekommt bei neuen Anliegen eine Nachricht per Mail oder Push. Der Text des Anliegens steht nie darin.
- Nach vier Wochen wird ein Anliegen gelöscht. Die Frist können Sie ändern.
- Nach dem Aktivieren ist alles ausgeschaltet. Einschalten können Sie es unter „Gebetsanliegen > Einstellungen“.

## ekg-push 1.2.0
- Vorbereitet für „Füreinander beten“: Wer die Push-Nachrichten der Website ausschaltet, bekommt weiter Bescheid bei neuen Gebetsanliegen, und umgekehrt.

## ekg-gemeinde-neuhausen 1.12.0
- Datenschutzerklärung: Abschnitt zu den Gebetsanliegen ergänzt. Er gilt nur für neu angelegte Seiten. Eine vorhandene Datenschutzerklärung bleibt, wie sie ist.

## ekg-kern 0.41.2
- Seite einer Person: Die Aufgabe, zum Beispiel „Vorsitz“, steht nur noch einmal da, oben unter dem Namen.

## ekg-kern 0.41.1
- Liste „Alle Personen“: Die Spalten „Aufgabe“ und „E-Mail“ stehen jetzt rechts von „Funktionen“.

## ekg-kern 0.41.0
- Neu: Unter „Personen > Reihenfolge“ ziehen Sie die Personen einer Gruppe, zum Beispiel des Kirchengemeinderats, mit der Maus an ihren Platz. Mit den Pfeilen daneben geht es auch am Handy und mit der Tastatur.
- Jede Gruppe hat ihre eigene Reihenfolge. Wer in mehreren Gruppen steht, kann in der einen vorn und in der anderen hinten stehen.
- Solange Sie dort nichts speichern, bleibt auf der Website alles, wie es ist. Neue Personen stehen in einer sortierten Gruppe zunächst am Ende.
- Die Liste „Alle Personen“ zeigt jetzt auch die Aufgabe und die E-Mail-Adresse. Die Adresse sehen dort nur Konten, die die Person bearbeiten dürfen.

## ekg-kirchenfenster 0.20.1
- Untermenü oben rechts auf den Unterseiten: Die aktuelle Seite ist jetzt mit einer dunkleren Fläche hinterlegt statt mit einem Quadrat vor dem Text. Dadurch brechen die Menüpunkte auf jeder Seite gleich um, und beim Durchklicken verschiebt sich nichts mehr.
- Im Untermenü ist immer nur eine Seite hervorgehoben. Bisher waren es auf der Seite „Seelsorge“ zwei, auch „Hilfsangebote“.

## ekg-social 0.9.2
- Dashboard: Im Kasten „Schnellzugriff“ gibt es jetzt auch den Knopf „Neuer Social-Media-Beitrag“. Ihn sehen alle, die Beiträge für Social Media vorbereiten dürfen.

## ekg-social 0.9.1
- Mail zum Wochenvorschlag: Jeder Beitragstext steht jetzt in einem eigenen Kasten. So ist klar zu erkennen, wo er endet und wo die Hinweise zur Mail beginnen.

## ekg-kern 0.40.0
- Die Seiten laden schneller: Bilder im Format PNG, zum Beispiel Plakate und Grafiken, zeigt die Website jetzt in einer viel kleineren WebP-Fassung. Sie entsteht von selbst im Hintergrund, auch für schon vorhandene Bilder.
- Die Originale in der Mediathek bleiben unverändert. Mails, Social Media und die Vorschau beim Teilen benutzen weiter das PNG. Sie müssen nichts tun.

## ekg-social 0.9.0
- Neu: Die KI schreibt auf Knopfdruck für jeden Kanal einen eigenen Text, persönlich für Instagram, sachlich für Facebook und Google. Der Knopf „Texte schreiben lassen“ steht in der Leiste „Auf Social Media teilen“. Datum, Ort, Link und Hashtags setzt die Website selbst dazu. Sie lesen und ändern die Texte, gesendet wird nichts von allein.
- Neu: der Wochenvorschlag. Einmal in der Woche sucht die Website aus Terminen, Gottesdiensten, Nachrichten und vorbereiteten Beiträgen den besten Anlass und schickt dazu einen fertigen Beitrag per Mail. Über den Link in der Mail lässt er sich ohne Anmeldung ändern, freigeben oder auslassen. Ohne Freigabe erscheint nichts. Einschalten und Empfänger eintragen: Social Media > Wochenvorschlag.
- Neu: „Was kommt an?“ zeigt Monat für Monat, welche Beiträge auf Instagram und Facebook gut ankamen. „Gefällt mir“ und Kommentare erscheinen von selbst. Für „Gesehen“ und „Erreicht“ schaltet die Administration unter Social Media > Einstellungen die Zahlen einmal frei.
- Für die KI-Texte braucht es den KI-Zugang unter Gemeinde > KI-Zugang, derselbe wie für die Predigt-Zusammenfassungen. Vor dem Einschalten bitte die Datenschutzerklärung ergänzen.

## ekg-kern 0.39.1
- Die Seite „KI-Zugang“ nennt jetzt auch Social Media als Verwendung.

## ekg-kern 0.39.0
- Das Hauptmenü der Kirchengemeinde beginnt jetzt mit „Start“, so wie bei den Kitas. Der Punkt entsteht einmal von selbst, sobald die Administration nach dem Update die Verwaltung öffnet. Unter Design > Menüs lässt er sich umbenennen, verschieben oder entfernen.

## ekg-social 0.8.0
- Neu: die Seite „Instagram“. Links in Instagram-Texten sind nicht anklickbar, deshalb zeigt diese Seite, was Sie zuletzt von der Website aus auf Instagram geteilt haben. Ein Tipp aufs Bild öffnet die Nachricht, den Termin oder den Gottesdienst. Sie füllt sich von selbst.
- Tragen Sie die Adresse der Seite einmal in Ihrem Instagram-Profil als Link ein. Sie steht unter Social Media > Einstellungen beim „Hinweis statt Link“.
- Unter Social Media > Geplant & gesendet lässt sich ein Beitrag auf dieser Seite ausblenden, zum Beispiel wenn Sie ihn auf Instagram gelöscht haben.

## ekg-kern 0.38.0
- Neu: Jede Kita kann ihr eigenes Logo haben. Es steht auf der Kachel unter „Unsere Kitas“ auf der Startseite und oben auf allen Seiten der Kita. Auswählen oder ändern lässt es sich unter Gemeinde > Öffnungszeiten & Kontakt. Dafür bitte auch das Theme EKG Kirchenfenster aktualisieren.

## ekg-kirchenfenster 0.20.0
- Die Logos der Kitas stehen auf den Kacheln der Startseite und im Kopf der Kita-Seiten anstelle der farbigen Quadrate. Dafür bitte auch EKG Kern aktualisieren.

## ekg-gemeinde-neuhausen 1.11.0
- Die Logos der Kita Hirtenweg und des Kindergartens Horber Wald von der alten Website sind voreingestellt. Sie liegen schon in der Mediathek.

## ekg-kern 0.37.0
- Im Kasten „Für Mitarbeitende“ öffnen „Nachrichten“, „Termine“, „Besondere Veranstaltungen“, „Seiten“ und „Ansprechpartner“ jetzt gleich die Liste des Bereichs, auf dessen Seite Sie gerade sind, zum Beispiel einer Kita. Über der Liste zeigt „Alle“ wieder alles.

## ekg-youtube 1.4.2
- In der Liste der Videos öffnet jetzt ein Knopf mit Linksymbol rechts neben „Speichern“ den zugeordneten Gottesdienst. Er ersetzt den Textlink darunter.

## ekg-youtube 1.4.1
- Unter Gemeinde > YouTube steht in der Liste der Videos jetzt bei jedem zugeordneten Gottesdienst der Link „Gottesdienst ansehen“.

## ekg-termine 0.17.0
- Beim Gottesdienst steht im Feld „Bibeltext“ jetzt schon der Text der Lutherbibel von 1912. Ein Link öffnet dieselbe Stelle in der Lutherbibel 2017. Wer den Text von dort einfügt, muss nichts ankreuzen: Die Copyright-Angabe wechselt von selbst.

## ekg-youtube 1.4.0
- Beim Prüfen einer Predigt ist der Bibeltext mit der Lutherbibel von 1912 vorausgefüllt. Ein Link führt zur Stelle in der Lutherbibel 2017, und unter dem Feld steht, welche Copyright-Angabe erscheint. Dafür bitte auch EKG Termine aktualisieren.
- Der Text für Social Media steht dort jetzt immer offen und ist nicht mehr eingeklappt.
- Transkript und Hinweis darüber nutzen jetzt die ganze Breite des Kastens.

## ekg-youtube 1.3.2
- Die Google-Verbindung für Untertitel nutzt jetzt Client-ID und Clientschlüssel mit, die unter Einstellungen > Social Media beim Google-Unternehmensprofil stehen. Sie müssen nichts doppelt eintragen. In der Google Cloud Console fehlt dann nur noch eine zweite Weiterleitungs-URI, die Adresse steht unter Gemeinde > YouTube.

## ekg-termine 0.16.0
- Neu: Beim Gottesdienst lässt sich der Bibeltext aufklappen. Steht eine Bibelstelle dabei, erscheint der Text der Lutherbibel von 1912 von selbst. Er liegt auf Ihrem eigenen Server.
- Im Kasten „Gottesdienst“ gibt es das Feld „Bibeltext (Lutherbibel 2017)“. Ein dort eingefügter Text ersetzt den alten, die Copyright-Angabe setzt die Website dazu.

## ekg-youtube 1.3.1
- Wer eine Predigt über den Link in der Mail prüft, kann dort auch die Bibelstelle und den Bibeltext aus der Lutherbibel 2017 eintragen. Beides erscheint nach der Freigabe beim Gottesdienst. Dafür bitte auch EKG Termine aktualisieren.

## ekg-youtube 1.3.0
- Neu: Zusammenfassungen zu Predigten. Aus den Untertiteln eines Videos schreibt KI eine kurze Zusammenfassung, nennt die Hauptpunkte der Predigt und erzeugt zwei Bilder für Social Media.
- Wer gepredigt hat, bekommt eine Mail mit einem Link. Dort lassen sich alle Texte ändern, ein Bild wählen und das Ganze freigeben oder ablehnen, ohne Anmeldung. Ist keine Mailadresse hinterlegt, geht die Mail an einen Ersatzkontakt. Vor der Freigabe erscheint nichts.
- Nach der Freigabe steht die Zusammenfassung beim Gottesdienst und unter „Predigten & Videos“. Bild und Text liegen als vorbereiteter Beitrag unter Social Media, geteilt wird nichts von selbst.
- Das vollständige Transkript sehen nur Angemeldete, zum Aufklappen beim Video.
- Eingerichtet wird das unter Gemeinde > YouTube. Bis dahin ändert sich nichts. Dafür bitte auch EKG Kern aktualisieren.

## ekg-kern 0.36.0
- Neue Seite Gemeinde > KI-Zugang, nur für Administratoren: Hier steht der Zugang zu einem KI-Dienst (Cloudflare) einmal für die ganze Website. Zurzeit nutzen ihn die Zusammenfassungen zu Predigten. Ohne Eintrag bleibt KI ausgeschaltet.

## ekg-social 0.7.0
- Beitragsbilder und Bilder im Text lassen sich jetzt direkt in Canva gestalten. Die Knöpfe stehen unter dem Beitragsbild und in der Leiste über dem Bild. Das fertige Bild kommt von selbst zurück in den Editor, Herunterladen und Hochladen entfallen.
- Copyright „Canva“ mit Link und „Nicht beschneiden“ trägt die Website dabei selbst ein. Beginnen Sie mit einem Foto, bleibt dessen Copyright erhalten.
- Auch die Redaktion kann ihr Canva-Konto verbinden und benutzen. Teilen und Einplanen auf Social Media bleiben bei der Freigabe.
- „Canva verbinden“ im Editor führte zu der Meldung, der Link sei abgelaufen. Das ist behoben.

## ekg-kirchenfenster 0.19.12
- Alle Kacheln auf der Startseite und den Kita-Seiten haben jetzt denselben schmalen grauen Rahmen: Nachrichten, Termine und besondere Veranstaltungen. So bleiben sie auch dann getrennt, wenn zwei weiße Bilder aneinanderstoßen. Die kleinen Bilder in den Listen haben ihn ebenfalls.
- Stehen unter „Aktuelles“ nur zwei Nachrichten nebeneinander, beide mit dem Text unter dem Bild, sind ihre farbigen Textflächen jetzt gleich hoch.

## ekg-kirchenfenster 0.19.11
- Hat eine Seite rechts oben kein Untermenü, nutzt die Überschrift jetzt die ganze Breite. „Kindertagesstätte Hirtenweg“ steht dadurch am Rechner in einer Zeile.

## ekg-anmeldung 1.3.0
- „Werkzeuge > Personenbezogene Daten exportieren“ und „… löschen“ erfassen jetzt auch die Anmeldungen zu Terminen. Gesucht wird nach der E-Mail-Adresse, mit der sich jemand angemeldet hat.
- Beim Löschen verschwinden alle Anmeldungen dieser Adresse, auch zu Terminen, die noch bevorstehen. Frei gewordene Plätze gehen an die Warteliste, und das Team des Termins bekommt eine E-Mail, falls eine Adresse dafür eingetragen ist.

## ekg-kirchenfenster 0.19.9
- Im Streifen „Wir suchen Verstärkung“ auf der Startseite steht jetzt jede Stelle in einer eigenen Zeile, mit weniger Abstand dazwischen.

## ekg-claude 1.4.0
- Claude kann jetzt Bilder in der Mediathek finden und neue Angaben dafür vorschlagen: Copyright, Copyright-Link, Alternativtext, Titel, Beschriftung und „Nicht beschneiden“, auch für viele Bilder auf einmal.
- Claude kann Vorlagen für Anmeldungen entwerfen und Termine mit einer Vorlage verknüpfen. Freischalten müssen Sie das Formular selbst.
- Claude kann Push-Nachrichten und die Texte für Facebook, Instagram und Google vorbereiten. Senden, Teilen und Planen bleiben bei Ihnen.
- Diese Vorschläge stehen unter „Zur Freigabe“ mit einer Prüfseite „Bisher“ und „Neu“. Dort geben Sie frei oder verwerfen.
- Bei Anmeldungen sieht Claude nur die Anzahl, nie Namen oder Angaben. Freigeben kann Claude weiterhin nichts.

## ekg-kern 0.35.2
- „Zur Freigabe“: War „Sichtbar bis“ oder „Hervorheben bis“ leer, stand im Vergleich das heutige Datum. Jetzt bleibt das Feld dort leer.

## ekg-claude 1.3.0
- Claude kann jetzt neben dem Text auch die Angaben an Inhalten lesen und vorschlagen: Kategorien wie „Stellenangebot“, Bereich, „Zusätzlich anzeigen in“, „Gehört zu Seite“, „Sichtbar bis“ und „Hervorheben bis“, bei Seiten die übergeordnete Seite und die Reihenfolge.
- Bei Terminen gehen jetzt auch Wiederholungen mit ausfallenden Tagen, Adresse, „Abgesagt“, „Besondere Veranstaltung“, Terminart und alle Angaben zum Gottesdienst. Titel, Beginn und Ende aus ChurchTools bleiben gesperrt.
- Bei Gemeindebriefen lassen sich Ausgabe, Heftnummer und Monate ändern.
- Alles wartet wie bisher unter „Zur Freigabe“, dort steht jede geänderte Angabe mit altem und neuem Wert. Namen zu Predigt und Orgel, die nicht auf der Website stehen, bekommt Claude nicht zu sehen.

## ekg-kirchenfenster 0.19.8
- Nachrichten mit eigenem „Ausschnitt für Teaser“ zeigen unter „Aktuelles“ jetzt auch in den kleinen Kacheln den Kurztext. Auf schmalen Bildschirmen entfällt er dort, wo kein Platz ist.

## ekg-kern 0.35.1
- „Ausschnitt für Teaser“: Der Rahmen stimmt jetzt genau mit dem gespeicherten Ausschnitt überein. Auf manchen Bildschirmen fehlte bisher ein Teil am rechten Rand. Bitte schon gewählte Ausschnitte einmal öffnen und den Rahmen neu setzen.
- Die Vorschau zeigt jetzt die Formate, die unter „Aktuelles“ wirklich vorkommen.

## ekg-kirchenfenster 0.19.7
- Bei Nachrichten mit eigenem „Ausschnitt für Teaser“ steht der Text unter „Aktuelles“ jetzt neben oder unter dem Bild und verdeckt es nicht mehr.

## ekg-kern 0.35.0
- Neu beim Bild in der Mediathek: „Ausschnitt für Teaser“. Ziehen Sie einen Rahmen auf, und Kacheln und Listen zeigen nur diesen Teil, zum Beispiel das Foto aus einem Plakat ohne die Schrift. Auf der Seite der Nachricht oder des Termins bleibt das ganze Bild stehen.
- Der Ausschnitt lässt sich jederzeit ändern oder entfernen, das hochgeladene Bild bleibt unverändert. Er gilt auch, wenn „Nicht beschneiden“ angehakt ist.
- Bitte EKG Termine und das Theme mit aktualisieren, damit der Ausschnitt überall erscheint.

## ekg-termine 0.15.1
- Termine auf der Startseite und im Kalender zeigen den „Ausschnitt für Teaser“, wenn beim Bild einer gewählt ist.

## ekg-kirchenfenster 0.19.6
- Das Fenster oben auf der Startseite und die Liste „Aktuelles“ zeigen den „Ausschnitt für Teaser“, wenn beim Bild einer gewählt ist.

## ekg-kirchenfenster 0.19.5
- Die Kästen auf der Seite „Jahreslosung“ haben jetzt dasselbe Magenta wie die Jahreslosung auf der Startseite. Vorher waren sie fast schwarz.

## ekg-claude 1.2.0
- Claude kann jetzt auch Gemeindebriefe finden und lesen und Verbesserungen an Titel und Einleitung vorschlagen. Wie alles andere warten sie unter „Zur Freigabe“. Eine neue Ausgabe legen Sie weiter selbst mit dem PDF an.

## ekg-gemeindebrief 1.2.2
- Steht im Heft ein Foto mit Namen neben dem Text, rutscht der Name beim Auslesen nicht mehr mitten in einen Satz. Er steht jetzt als eigener Absatz am Ende, und die Absätze bleiben erhalten. Schon veröffentlichte Ausgaben ändern sich dadurch nicht.

## ekg-kern 0.34.1
- Beim Anlegen eines neuen Benutzers lässt sich jetzt gleich ankreuzen, für welche Bereiche die Person zuständig ist. Vorher ging das erst danach im Profil.

## ekg-kern 0.34.0
- Datum und Uhrzeit stehen in der Verwaltung und im Editor jetzt überall in deutscher Schreibweise: 24.12.2026 und 18:30. Bisher zeigte ein englisch eingestellter Browser 12/24/2026 und 06:30 PM.
- Das gilt für alle Felder, zum Beispiel bei Terminen, Nachrichten, Startseiten-Boxen, Anmeldungen, Öffnungszeiten, Newsletter, Gemeindebrief und Social Media. Der Kalender zum Aufklappen ist ebenfalls deutsch, Sie können das Datum auch eintippen.
- Schon eingetragene Daten bleiben unverändert.

## ekg-kirchenfenster 0.19.4
- Der Streifen „Wir suchen Verstärkung“ auf der Startseite hat jetzt das kräftigere Orange der Termine und hebt sich besser von den Nachrichten ab.

## ekg-kirchenfenster 0.19.3
- Beim Gemeindebrief stehen rechts im Kopf jetzt auch die anderen Seiten aus „Termine & Aktuelles“, in der Übersicht und bei jeder Ausgabe. Der Menüpunkt „Termine & Aktuelles“ ist dort jetzt ebenfalls hervorgehoben.

## ekg-newsletter 1.0.3
- Beim Planen des Versands wählen Sie die Uhrzeit jetzt immer im 24-Stunden-Format. Vorher zeigte ein englisch eingestellter Browser „AM“ und „PM“ an.

## ekg-kirchenfenster 0.19.2
- Der Text in der Startseiten-Box nutzt die Breite der Box und bricht nicht mehr schon nach etwa zwei Dritteln um.

## ekg-kern 0.33.2
- Beim Auswählen eines Bildes steht „Bildbeschriftung“ jetzt in einer Zeile. Vorher rutschte das „g“ allein in die nächste.

## ekg-kern 0.33.1
- Startseiten-Boxen mit Gottesdiensten zeigen im Editor jetzt einen Hinweis: Dort steht nur der Text, die Gottesdienste kommen auf der Startseite aus dem Kalender dazu. Ein Link führt direkt zur Vorschau.
- Die Vorschau zeigt auch Gottesdienste, die schon vorbei sind. So lässt sich die Box vom Vorjahr als Vorlage vollständig ansehen. Auf der Startseite selbst fallen vergangene Tage weiter weg.

## ekg-newsletter 1.0.2
- Beim Bestätigen steht jetzt „Möchten Sie den Newsletter „…“ per E-Mail bekommen?“. Vorher fehlte das Wort „Newsletter“ vor dem Namen. Dasselbe gilt beim Abbestellen und in den Mails.

## ekg-kirchenfenster 0.19.1
- Die Passwortabfrage geschützter Seiten passt jetzt zur Website: ein ruhiger Kasten mit Eingabefeld und farbigem Knopf „Inhalt anzeigen“. Bei einem falschen Passwort steht ein klarer Hinweis direkt am Feld.

## ekg-termine 0.15.0
- Unter „Was als Nächstes kommt“ richtet sich die Aufteilung nach dem Format der Fotos. Ein einzelnes Querformat-Foto steht am Rechner groß neben zwei Terminen, wie unter „Aktuelles“.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.19.0 aktualisieren.

## ekg-kirchenfenster 0.19.0
- Fotos im Querformat stehen unter „Was als Nächstes kommt“ in schmalen Kacheln und am Handy in voller Breite über dem Text. Vorher war nur ein schmaler, hoher Streifen davon zu sehen.
- Fotos im Hochformat bleiben neben dem Text. „Nicht beschneiden“ und der wichtigste Bildbereich gelten weiter.
- „Donnerstag“ bricht in halb breiten Kacheln am Handy nicht mehr mitten im Wort um.
- Bitte zusammen mit „EKG Termine“ 0.15.0 aktualisieren.

## ekg-claude 1.1.0
- Claude kann jetzt auch Startseiten-Boxen lesen, anlegen und überarbeiten, mit Zeitraum, Knopf und den Gottesdiensten aus dem Kalender. Dafür ist „EKG Kern“ ab 0.33.0 nötig.
- Wie bei allem anderen wartet jeder Vorschlag unter „Zur Freigabe“. Boxen gehören zur Kirchengemeinde, nur wer dafür zuständig ist, kann sie über Claude bearbeiten.

## ekg-kern 0.33.0
- Neu ist der Menüpunkt „Startseiten-Boxen“: ein Kasten für besondere Anlässe, zum Beispiel alle Weihnachtsgottesdienste oder der Beginn einer Anmeldung. Er hat Titel, kurzen Text und auf Wunsch einen Knopf.
- „Zeigen von“ und „Zeigen bis“ legen fest, wann die Box auf der Startseite steht. Danach verschwindet sie von selbst und bleibt als Vorlage in der Liste. Mit „Kopieren“ übernehmen Sie den Text im nächsten Jahr.
- Für Weihnachten oder Ostern genügt ein Zeitraum: Die Box zeigt dann alle Gottesdienste dieser Tage aus dem Kalender, mit Uhrzeit und Link.
- Unter „Gemeinde > Einrichtung“ wählen Sie, ob die Box ganz oben oder unter dem Kirchenfenster steht.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.18.0 aktualisieren.

## ekg-kirchenfenster 0.18.0
- Die Startseite zeigt die Startseiten-Boxen aus „EKG Kern“ 0.33.0, je nach Einstellung über oder unter dem Kirchenfenster.

## ekg-termine 0.14.2
- Im Kasten „Nächste Termine“ auf dem Dashboard steht bei Gottesdiensten kein roter Hinweis mehr, wenn sie keinen eigenen Text haben. Der Text ist dort freiwillig. Fehlt bei einem Bild das Copyright, steht das weiterhin da.

## ekg-kern 0.32.0
- Nachrichten haben unter „Zuordnung“ das neue Feld „Sichtbar bis“. Es ersetzt „Stelle offen bis“ aus 0.31.0. Danach verschwindet die Nachricht von der Startseite, aus „Aktuelles“ und von den zugeordneten Seiten. Ohne Datum bleibt sie unbegrenzt sichtbar.
- Der direkte Link zu einer abgelaufenen Nachricht geht weiter und zeigt oben einen Hinweis. Auch die Suche findet sie noch.
- Neue Kategorie „Stellenangebot“: Sie macht eine Nachricht zur Stellenanzeige. Die Anzeige steht dann von selbst auf der Startseite und auf der Seite „Stellenangebote“.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.17.0 aktualisieren.

## ekg-kirchenfenster 0.17.0
- Der Streifen „Wir suchen Verstärkung“ zeigt alle Nachrichten der Kategorie „Stellenangebot“, bis ihr „Sichtbar bis“ vorbei ist.
- Abgelaufene Nachrichten zeigen oben den Hinweis „Diese Nachricht ist nicht mehr aktuell“.

## ekg-kern 0.31.0
- Nachrichten haben unter „Zuordnung“ das neue Feld „Stelle offen bis“. Damit wird eine Nachricht zur Stellenanzeige und steht bis zu diesem Tag auf der Startseite.
- Ist der Tag vorbei, verschwindet die Anzeige auch von der Seite, zu der sie gehört. Unter „Aktuelles“ bleibt sie erhalten.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.16.0 aktualisieren.

## ekg-kirchenfenster 0.16.0
- Unter „Aktuelles“ auf der Startseite steht ein schmaler Streifen „Wir suchen Verstärkung“ mit allen offenen Stellen und einem Link zu den Stellenangeboten. Ist keine Stelle offen, fehlt er.
- Der Streifen erscheint, sobald bei einer Stellenanzeige „Stelle offen bis“ ausgefüllt ist (ab „EKG Kern“ 0.31.0).

## ekg-kern 0.30.0
- Kommentare sind jetzt auf der ganzen Website fest abgeschaltet, auch bei Bildern und bei allem, was später dazukommt. Niemand kann mehr einen Kommentar abschicken.
- Der Menüpunkt „Kommentare“, das Symbol in der oberen Leiste und „Einstellungen > Diskussion“ sind ausgeblendet.
- Interne Notizen im Editor funktionieren weiter. Besucherinnen und Besucher sehen sie nicht.

## ekg-kern 0.29.0
- In der Mediathek steht bei jedem Bild und jeder Datei „Verwendet in“: alle Seiten, Nachrichten, Termine und andere Stellen, mit Link zum Bearbeiten. Auch Entwürfe und das Logo zählen mit.
- Die Listenansicht der Mediathek zeigt die Fundstellen in einer eigenen Spalte. Mit dem Haken „nur nicht verwendete“ sehen Sie alle Medien ohne Fundstelle.
- Bitte zusammen mit „EKG Social“ 0.6.1, „EKG Push“ 1.1.3 und „EKG Gemeindebrief“ 1.2.1 aktualisieren, sonst fehlen deren Bilder und PDFs in der Anzeige.

## ekg-social 0.6.1
- Die Mediathek zeigt bei „Verwendet in“ auch Bilder, die nur für Social Media ausgewählt sind.

## ekg-push 1.1.3
- Die Mediathek zeigt bei „Verwendet in“ auch Bilder, die nur für eine Push-Nachricht ausgewählt sind.

## ekg-gemeindebrief 1.2.1
- Die Mediathek zeigt bei „Verwendet in“ auch die PDFs der Ausgaben.

## ekg-kern 0.28.1
- Das Feld „Website“ ist jetzt auch auf der Seite „Benutzer hinzufügen“ ausgeblendet.

## ekg-kern 0.28.0
- Ist das Plugin „Two Factor“ eingeschaltet, zeigt ein neuer Kasten auf dem Dashboard, wer die Zwei-Faktor-Anmeldung nutzt: Administratoren mit Namen, alle anderen Rollen nur als Zahl. Den Kasten sieht nur die Administration.
- Fehlt sie bei einem Administrator, steht oben auf dem Dashboard ein roter Hinweis mit einem Knopf zum Einrichten.

## ekg-churchtools 0.7.1
- Aus dem Dienst „Orgel“ kommt jetzt auch der Name, sobald die Person zugesagt hat. Alle anderen Namen aus der Musik bleiben intern.
- Bitte zusammen mit „EKG Termine“ 0.14.1 aktualisieren.

## ekg-termine 0.14.1
- Am Gottesdienst steht, wer Orgel spielt, zum Beispiel „mit Orgel (Kim Beispiel)“. Der Schalter „Namen auf der Website zeigen“ gilt auch dafür.

## ekg-churchtools 0.7.0
- Neue Spalte „Chor und weitere Musik“ in der Tabelle der Dienste. Ist dort jemand eingetragen, steht der Name des Dienstes am Gottesdienst, zum Beispiel „mit Kirchenchor“, „mit Posaunenchor“ oder „mit Violine“. Namen von Personen erscheinen nicht.
- Chöre und einige Instrumente erkennt die Website bis zum nächsten Speichern selbst. Andere Dienste können Sie anhaken.
- Bitte zusammen mit „EKG Termine“ 0.14.0 aktualisieren.
- Die Spalte „Pfarrer/in“ in der Tabelle der Dienste entfällt. Den Namen zeigt weiterhin „Predigt“.

## ekg-termine 0.14.0
- Neues Feld „Weitere Musik“ am Gottesdienst, zum Beispiel für Kirchenchor, Posaunenchor oder Violine. Die Angabe steht auf der Terminseite, in den Listen und auf der Startseite.
- Das Feld „Pfarrer/in“ am Gottesdienst entfällt.

## ekg-kirchenfenster 0.15.2
- Die Angabe „Pfarrer/in“ beim nächsten Gottesdienst auf der Startseite entfällt.

## ekg-churchtools 0.6.0
- Aus dem Dienstplan kommen jetzt auch Pfarrer/in, Orgel und Musikteam. Pfarrerinnen und Pfarrer stehen mit Namen am Gottesdienst, sobald sie zugesagt haben. Orgel und Musikteam erscheinen ohne Namen, wenn dort jemand eingetragen ist.
- Welche Dienste das auslösen, ist unter Gemeinde > ChurchTools in der Tabelle „Dienste“ ankreuzbar. Bis zum ersten Speichern erkennt die Website sie am Namen. Eine frühere Auswahl bleibt erhalten.
- „Kein Abendmahl“, „keine Taufen“ und „Taufe entfällt“ werden zuverlässiger als Absage erkannt.
- Bitte zusammen mit „EKG Termine“ 0.13.0 aktualisieren.

## ekg-termine 0.13.0
- Am Gottesdienst gibt es neue Angaben: Pfarrer/in, Orgel und Musikteam. Sie stehen auf der Terminseite und in den Listen. Wer selbst predigt, wird nur einmal genannt.
- Neuer Text „Abendmahl“ unter Gemeinde > Gottesdienst-Texte. Er erscheint von selbst bei kommenden Gottesdiensten mit Abendmahl.

## ekg-gemeinde-neuhausen 1.10.0
- Startwert für den neuen Text zum Abendmahl. Unter Gemeinde > Gottesdienst-Texte lässt er sich ändern.

## ekg-kirchenfenster 0.15.1
- Beim nächsten Gottesdienst auf der Startseite stehen auch Pfarrer/in, Orgel und Musikteam.

## ekg-kern 0.27.0
- Vorschau-Link: Einen Entwurf können jetzt auch Personen ohne Konto lesen. Im Editor rechts unter „Vorschau-Link“ einen Link erzeugen und verschicken. Er gilt 14 Tage oder bis zur Veröffentlichung und lässt sich jederzeit ungültig machen.
- Neuer Block „Infobox“ für kurze Hinweise in drei Arten: Information, Wichtig und Tipp.
- Neuer Block „Zeitleiste“ für Ereignisse in zeitlicher Folge, zum Beispiel die Geschichte einer Kirche.
- Neuer Block „Diagramm“: Balken, Säulen, Linie, Kreis und Fortschrittsbalken. Zahlen lassen sich direkt aus Excel einfügen. Unter jedem Diagramm mit Achsen oder Kreis stehen die Zahlen auch als Tabelle.
- Das Benutzerprofil ist aufgeräumt. Syntaxhervorhebung, Farbschema, Tastaturbefehle, Website und biografische Angaben sind ausgeblendet, schon Eingetragenes bleibt erhalten. Anwendungspasswörter gibt es nur noch bei Konten, die schon welche haben.
- Bitte zusammen mit „EKG Kirchenfenster“ 0.15.0 aktualisieren, dort steht das Aussehen der neuen Blöcke.

## ekg-kirchenfenster 0.15.0
- Das Hauptmenü bleibt beim Blättern oben stehen, auf dem Handy die Zeile „Menü“.
- Die Anmeldeseite und „Passwort vergessen“ haben jetzt Logo, Schrift und Farben der Website.
- Aussehen für die neuen Blöcke Infobox, Zeitleiste und Diagramm, auch in den Farben der Kitas.
- Der Abspieler für Audiodateien ist nicht mehr breiter als der Text.

## ekg-kirchenfenster 0.14.4
- Auf der Startseite steht der Kurztext am Rechner jetzt auch in den kleineren Kacheln unter „Aktuelles“, wenn er neben oder unter dem ganzen Bild Platz hat. Auf der breiten Kachel mit zugeschnittenem Foto steht er in höchstens zwei Zeilen. In den schmalsten Kacheln und dort, wo er zu viel vom Foto verdecken würde, bleibt er weg.

## ekg-kirchenfenster 0.14.3
- Absätze und Listen auf Seiten, in Nachrichten und bei Terminen sind jetzt so breit wie die großen Bilder. Bisher brach der Text deutlich früher um.

## ekg-kern 0.26.0
- Das Dashboard hat eigene Kästen: „Schnellzugriff“ mit Knöpfen für neue Nachricht, neuen Termin und neuen Gemeindebrief, „Zur Freigabe“ mit allem, was wartet, und „Aktualisierungen“ mit den verfügbaren Updates (nur für Administratoren).
- Jede Person sieht nur die Kästen, die zu ihrer Rolle und ihren Bereichen passen. Über „Ansicht anpassen“ oben rechts lässt sich jeder Kasten aus- und wieder einblenden, verschieben geht mit der Maus.
- Die Kästen „Schneller Entwurf“, „WordPress-Veranstaltungen und Neuigkeiten“ und „Willkommen“ entfallen bei allen.

## ekg-termine 0.12.0
- Neuer Kasten „Nächste Termine“ auf dem Dashboard: die Termine der eigenen Bereiche in den nächsten 14 Tagen. Ein roter Hinweis zeigt, wo noch der Text oder bei einem Bild das Copyright fehlt. Braucht EKG Kern ab 0.26.0.

## ekg-anmeldung 1.2.0
- Neuer Kasten „Anmeldungen“ auf dem Dashboard: laufende Anmeldungen mit belegten Plätzen, Warteliste und Anmeldeschluss. Zahlen sehen nur Administratoren und die Personen, die beim Termin eingetragen sind, Namen stehen dort keine. Braucht EKG Kern ab 0.26.0.

## ekg-social 0.6.0
- Neuer Kasten „Geplante Beiträge“ auf dem Dashboard: was als Nächstes auf Facebook, Instagram und im Google-Profil erscheint, ob die Freigabe noch fehlt und ob in den letzten 14 Tagen etwas nicht gesendet wurde. Braucht EKG Kern ab 0.26.0.

## ekg-push 1.1.2
- Der Hinweis auf die Push-Nachrichten steht neben dem Kalender jetzt unter „Kalender abonnieren“ statt darüber. Auf dem Handy bleibt er über der Terminliste.

## ekg-termine 0.11.1
- Über dem Kalender steht nicht mehr, wie viele Termine es sind. Ist ein Filter gesetzt, steht dort weiterhin, wonach ausgewählt wurde.
- Besondere Veranstaltungen sind im Kalender nur noch farblich hervorgehoben, der Schriftzug „Besondere Veranstaltung“ entfällt. Vorleseprogramme nennen beides weiterhin.

## ekg-kirchenfenster 0.14.2
- In den Kacheln, zum Beispiel unter „Hilfsangebote“, stehen die Überschriften einer Reihe jetzt alle auf einer Höhe. Bisher rutschten sie je nach Länge des Textes nach oben oder unten.
- Auf den Kacheln der Kitas stehen auch die Links am unteren Rand auf einer Höhe.

## ekg-kirchenfenster 0.14.1
- Die Auswahl „Nachrichten pro Seite“ und „Videos pro Seite“ steht jetzt in derselben Zeile wie die Seitenzahlen. Auf dem Handy rutscht sie darunter, wenn der Platz nicht reicht.
- Unter den Videos stehen die Kästchen der Seitenzahlen wieder auf gleicher Höhe.

## ekg-claude 1.0.1
- Claude kann jetzt auch vorhandene Seiten, Nachrichten und Termine überarbeiten. In der ersten Fassung hat Claude dieses Werkzeug wegen eines Fehlers nicht angenommen und konnte nur Neues anlegen.
- Seiten, auf denen nur eine einzelne Angabe fehlt, gelten nicht mehr als leer. Die Startseite und andere Seiten, die sich von selbst füllen, auch nicht.

## ekg-claude 1.0.0
- Neues Plugin: Texte für die Website im Gespräch mit Claude schreiben. Claude kennt dabei alle veröffentlichten Seiten, Nachrichten und Termine und nicht nur den einen Text.
- Alles, was Claude schreibt, wartet unter „Zur Freigabe“. Veröffentlichen kann nur ein Mensch in WordPress. Bis dahin bleibt die bisherige Fassung online.
- Claude sieht keine Anmeldungen, keine Newsletter-Adressen, keine passwortgeschützten Seiten und keine Entwürfe anderer.
- So geht es: Gemeinde > Claude öffnen und der Anleitung folgen. Dort lässt sich die Verbindung auch wieder trennen. Wer die Verbindung nutzen darf, steht unter Gemeinde > Rollen & Rechte. In der Vorgabe sind es Administration und Freigabe.

## ekg-gemeinde-neuhausen 1.9.1
- Die Vorlage der Datenschutzerklärung hat einen Abschnitt „Texte schreiben mit Claude“. Eine schon ausgefüllte Datenschutzerklärung bleibt unverändert, dort den Abschnitt bitte selbst einfügen.

## ekg-gemeindebrief 1.2.0
- Die Übersicht ordnet die Ausgaben nach dem Jahr der Heftnummer und zeigt zum Beispiel „Heft 1/2025, Dezember bis Februar“. Bisher stand dieses Heft unter 2024, weil es im Dezember erscheint.
- Neue Felder im Kasten „Gemeindebrief“: Heftnummer und Monate. Beide sind freiwillig. Ohne Heftnummer steht wie bisher der Monat da.
- Zeigen Titelbilder den ganzen Druckbogen, erscheint unter „Gemeindebriefe“ ein Hinweis mit dem Knopf „Titelbilder neu erzeugen“. Er erstellt sie aus den PDFs, die bisherigen Bilder bleiben in der Mediathek.
- Die Titelbilder in der Übersicht sind größer.

## ekg-gemeinde-neuhausen 1.9.0
- Heftnummer und Monate der Gemeindebriefe von 2016 bis 1/2027 werden einmalig nachgetragen, abgelesen von den Umschlägen. Bitte zusammen mit „EKG Gemeindebrief“ aktualisieren.

## ekg-kirchenfenster 0.14.0
- Plakate und andere hochkante Bilder mit dem Haken „Nicht beschneiden“ sind in den Kacheln jetzt wieder ganz zu sehen und dabei größer als früher. Der Text oder das Datum steht daneben. Der Haken gilt damit überall. Bitte zusammen mit „EKG Kern“ aktualisieren.

## ekg-kern 0.24.2
- Die Hilfe beim Haken „Nicht beschneiden“ erklärt jetzt: Mit Haken ist immer das ganze Bild zu sehen. Ohne Haken füllt das Bild seine Fläche, und der „Wichtigste Bildbereich“ bestimmt den Ausschnitt.

## ekg-kirchenfenster 0.13.2
- Auf Unterseiten beginnt das Untermenü rechts neben der Überschrift jetzt auf derselben Linie wie der Text im Kasten darunter, zum Beispiel „Weitere Nachrichten“. Die Überschrift hat dadurch mehr Platz.
- In schmalen Fenstern, etwa auf dem Tablet, stehen lange Untermenüs in einer Spalte statt in zwei gedrängten.

## ekg-kirchenfenster 0.13.1
- Hochkante Bilder mit dem Haken „Nicht beschneiden“, zum Beispiel Plakate, füllen auf der Startseite jetzt ihre ganze Kachel. Bisher waren sie dort sehr klein, mit viel leerem Platz daneben. In den Listen und auf der eigenen Seite sind sie weiter vollständig zu sehen. Breite Schriftzüge bleiben überall ganz. Bitte zusammen mit „EKG Kern“ aktualisieren.

## ekg-kern 0.24.1
- Welcher Teil eines hochkanten Bildes in der Kachel erscheint, bestimmt der „Wichtigste Bildbereich“ in der Mediathek. Ist dort nichts gesetzt, erscheint bei Bildern mit dem Haken „Nicht beschneiden“ der obere Teil.

## ekg-kern 0.24.0
- Neu: Ist eine Nachricht oder ein Termin über „Gehört zu Seite“ einer Seite zugeordnet, steht dort jetzt der Kasten „Mehr dazu“ mit einem Knopf zu dieser Seite. Bisher führte der Weg nur von der Seite zur Nachricht. Bitte zusammen mit dem Theme „EKG Kirchenfenster“ aktualisieren.
- Sind mehrere Seiten zugeordnet, bekommt jede einen Knopf. Seiten, die noch nicht veröffentlicht sind, erscheinen nicht.

## ekg-kirchenfenster 0.13.0
- Der Kasten „Mehr dazu“ steht am Rechner neben dem Text. Auf dem Handy steht er bei Nachrichten unter dem Text und bei Terminen unter Zeit und Ort. Dafür bitte auch „EKG Kern“ aktualisieren.

## ekg-kern 0.23.1
- Fehlt beim Speichern das Copyright eines Bildes, nennt die Meldung jetzt auch, wo das Bild steht: als Beitragsbild oder im Text. Bisher war das nicht zu erkennen, wenn Sie gerade das Beitragsbild getauscht hatten und ein weiteres Bild im Text stand.

## ekg-social 0.5.8
- Beim Auswählen eines Bildes stehen die Filter für Typ, Datum und Format jetzt ordentlich nebeneinander. Bisher war „Nach Format filtern“ abgeschnitten und sah aus wie eine halb aufgeklappte Liste unter „Nach Datum filtern“.
- In schmalen Fenstern und auf dem Handy stehen die Filter und die Suche in zwei Reihen und überdecken sich nicht mehr.

## ekg-kirchenfenster 0.12.1
- Behoben: Lange Wörter wie „Jugendreferent/Jugendreferentin“ machten Nachrichten und andere Kästen auf dem Handy breiter als den Bildschirm. Jetzt bleibt alles in der Breite, auf allen Seiten.
- Überschriften brechen nach einem Schrägstrich um. Auf dem Handy werden nur noch lange Wörter getrennt, und nicht mehr nach zwei Buchstaben wie bei „Ad-vents“.

## ekg-kirchenfenster 0.12.0
- Neu: Unter der Liste der Nachrichten lässt sich auswählen, wie viele Nachrichten auf einer Seite stehen, zum Beispiel 20, 50 oder 100. Beim Weiterblättern bleibt die Auswahl erhalten.
- Wie viele es ohne Auswahl sind, steht wie bisher unter „Einstellungen > Lesen“.

## ekg-youtube 1.2.0
- Neu: Auch unter den Predigten und Videos lässt sich die Anzahl pro Seite auswählen. Dafür bitte auch das Theme „EKG Kirchenfenster“ aktualisieren.

## ekg-kirchenfenster 0.11.1
- Stehen oben auf der Startseite mehrere besondere Veranstaltungen, zeigen die Karten nur noch Foto, Datum und Titel. Die Zeile mit Wochentag und Raum entfällt.

## ekg-social 0.5.7
- Die Anleitung zum Einrichten von Canva beschreibt jetzt die neue Oberfläche bei Canva, Schritt für Schritt.
- Die Anleitung für Facebook und Instagram erklärt genauer, welche Berechtigungen die App bei Meta braucht und was bei der Meldung „Invalid Scopes“ zu tun ist.
- Die Hinweise in den Einstellungen unter „Canva“ nennen die Stellen so, wie sie dort jetzt heißen. An bestehenden Verbindungen und Eingaben ändert sich nichts.

## ekg-kern 0.23.0
- Neu: In der Mediathek und beim Auswählen eines Bildes gibt es den Haken „Nicht beschneiden“. Er ist für Bilder mit Schrift, Logos und Plakate gedacht. Die Website zeigt solche Bilder dann immer vollständig.
- Alle anderen Bilder werden weiter passend zugeschnitten. Haben Sie beim Bild den „Wichtigsten Bildbereich“ gesetzt, richtet sich der Ausschnitt jetzt auch auf der Website danach.

## ekg-kirchenfenster 0.11.0
- Bilder mit dem Haken „Nicht beschneiden“ stehen auf der Startseite, bei Terminen, in den Listen und auf der eigenen Seite ganz auf weißer Fläche. Text, Datum und Bildnachweis liegen daneben und verdecken nichts. Bitte zusammen mit „EKG Kern“ aktualisieren.

## ekg-social 0.5.6
- Der Hinweis beim „Wichtigsten Bildbereich“ nennt jetzt auch die Website.

## ekg-youtube 1.1.0
- Der Schalter „Livestream“ am Termin, der Knopf „Zum Livestream“ auf der Seite des Gottesdienstes und das Feld für die Adresse des Livestreams sind entfernt. Predigtvideos erscheinen wie bisher.

## ekg-termine 0.11.0
- Im Termin wählen Sie den Raum jetzt im Kasten „Raum und Raumprüfung“. Direkt darunter steht, ob er frei ist. Der getrennte Kasten „Räume“ entfällt.
- Unter „Was als Nächstes kommt“ steht der Hinweis „Besondere Veranstaltung“ nicht mehr. Im Kalender bleibt er.

## ekg-kirchenfenster 0.10.0
- Neu: Oben auf der Startseite stehen jetzt bis zu drei besondere Veranstaltungen gleich groß neben dem nächsten Gottesdienst. Bisher war dort nur die nächste zu sehen.
- Gibt es nur eine besondere Veranstaltung, sieht der Kopfbereich aus wie bisher. Ab der vierten stehen sie unter „Darauf freuen wir uns“.

## ekg-termine 0.10.0
- Was oben auf der Startseite steht, erscheint jetzt zusätzlich unter „Was als Nächstes kommt“, sobald es zu den nächsten Terminen gehört. Nur der nächste Gottesdienst wird dort nicht wiederholt.

## ekg-termine 0.9.0
- Neu: Unter „Gemeinde > Gottesdienst-Texte“ stehen Texte zu Ankommen, Kinderkirche, Kirchencafé und Taufe. Sie erscheinen von selbst auf den Seiten der kommenden Gottesdienste, für die sie gelten. Eine Änderung dort gilt sofort für alle.
- Neue Schalter am Gottesdienst: „Kinderkirche parallel“, „Kirchencafé im Anschluss“ und „Ankommen vor Beginn“. Die Uhrzeit fürs Ankommen berechnet die Website aus dem Beginn.
- Bei eingeschalteter Taufe heißt es jetzt „Taufe möglich“ statt „Wir feiern: Taufe“, dazu erscheint Ihr Text zur Anmeldung. Schreiben Sie im Gottesdienst selbst etwas zur Taufe, gilt nur Ihr Text.

## ekg-churchtools 0.5.0
- Neu: Kinderkirche und Kirchencafé kommen aus dem Dienstplan in ChurchTools. Ist das Kirchencafé eingeplant, erscheint auch „Ankommen“. Steht im Dienst statt einer Person „KEINE“, erscheint nichts.
- Unter „Gemeinde > ChurchTools“ kreuzen Sie an, welche Dienste die Hinweise auslösen. Passende Namen sind schon angehakt. Der ChurchTools-Benutzer muss die Dienstgruppe sehen dürfen.
- Namen der Eingeteilten werden nicht gespeichert und erscheinen nie auf der Website. Von Hand geänderte Angaben bleiben erhalten.

## ekg-gemeinde-neuhausen 1.8.0
- Die Gottesdienst-Texte sind ausgefüllt, der Text zur Taufe mit dem Wortlaut der bisherigen Website.

## ekg-kirchenfenster 0.9.9
- Auf der Startseite stehen beim nächsten Gottesdienst jetzt auch Ankommen, Kinderkirche, Kirchencafé und „Taufe möglich“.

## ekg-social 0.5.4
- Behoben: Im Instagram-Bild ragt ein langer Name der Kirchengemeinde nicht mehr in die farbigen Scheiben rechts unten. Er wird etwas kleiner geschrieben und, wenn das nicht reicht, auf zwei Zeilen verteilt.

## ekg-kern 0.22.0
- Die „Dringende Meldung“ gibt es nicht mehr. Das Feld unter „Gemeinde > Öffnungszeiten & Kontakt“ und der Link im Kasten „Für Mitarbeitende“ sind entfernt, der rote Balken erscheint auf keiner Seite mehr.
- Alle anderen Angaben auf dieser Seite bleiben unverändert.

## ekg-kirchenfenster 0.9.8
- Der rote Balken für die „Dringende Meldung“ ist entfernt. Sonst ändert sich am Aussehen nichts.

## ekg-social 0.5.2
- Neu: In Nachrichten, Seiten und Terminen steht in der rechten Spalte jetzt der Knopf „Auf Social Media teilen“. Er öffnet die Einstellungen für Facebook, Instagram und Google mit Text, Bild und Planung. Bisher ging das nur über das kleine Teilen-Symbol oben rechts, das leicht zu übersehen war und auf dem Handy fehlte.
- Darunter steht, welche Konten verbunden sind. Wie bisher wird nichts von selbst gesendet, sondern erst nach „Jetzt teilen“ oder „Einplanen“.

## ekg-kern 0.21.0
- Neu: Im Kontaktformular der Kirchengemeinde gibt es eine dritte Auswahl „Website-Team“ für Fehler auf der Website, Rückmeldungen und Wünsche dazu.
- Diese Nachrichten gehen an alle Administratoren der Website. Soll stattdessen ein bestimmtes Postfach sie bekommen, tragen Sie es unter „Gemeinde > Formulare & Mail“ ein. Dort lassen sich auch der Name und der Hinweis ändern.

## ekg-gemeinde-neuhausen 1.7.4
- Die Anleitung zum Anpassen für andere Gemeinden nennt den neuen Empfänger „Website-Team“. Auf der Website ändert sich dadurch nichts.

## ekg-social 0.5.0
- Neu: Der wichtigste Bildbereich lässt sich jetzt direkt in der Mediathek setzen, zum Beispiel gleich nach dem Hochladen. Bild anklicken, dann unter „Wichtigster Bildbereich“ auf die Stelle klicken, die beim Teilen sichtbar bleiben soll. Darunter steht, wie das Bild bei Facebook, Instagram und Google zugeschnitten wird.
- Das Feld gibt es auch in jedem Fenster zur Bildauswahl. Es ist derselbe Punkt wie in der Seitenleiste „Teilen“, bereits gesetzte Punkte bleiben erhalten.

## ekg-kern 0.20.0
- Neu: Die Seite „Gemeinde > Rollen & Rechte“ zeigt, was „Redaktion“, „Freigabe“ und Administratoren dürfen. Administratoren legen dort je Abschnitt fest, welche Rolle ihn benutzen darf, zum Beispiel Öffnungszeiten, Räume, YouTube oder Losungen.
- Voreinstellung: Öffnungszeiten & Kontakt pflegt die „Freigabe“, alle übrigen Abschnitte sehen nur noch Administratoren.
- Passwörter, Mailversand, Benutzer und Updates bleiben immer bei den Administratoren. Das lässt sich nicht umstellen.
- Die Rollen, die WordPress mitbringt („Redakteur“, „Autor“, „Mitarbeiter“, „Abonnent“), verschwinden aus der Auswahl. Hat noch jemand eine davon, bleibt sie bestehen, bis die Person eine andere Rolle bekommt. Wer das ist, steht auf der neuen Seite.

## ekg-termine 0.8.2
- „Räume & Adressen“ sehen in der Voreinstellung nur noch Administratoren. Mit EKG Kern 0.20.0 lässt sich das unter „Gemeinde > Rollen & Rechte“ ändern.

## ekg-youtube 1.0.4
- „YouTube“ sehen in der Voreinstellung nur noch Administratoren, auch die Zuordnung der Videos zu Gottesdiensten. Mit EKG Kern 0.20.0 lässt sich das unter „Gemeinde > Rollen & Rechte“ ändern.

## ekg-losungen 1.0.4
- „Losungen“ sehen in der Voreinstellung nur noch Administratoren. Mit EKG Kern 0.20.0 lässt sich das unter „Gemeinde > Rollen & Rechte“ ändern.

## ekg-push 1.1.1
- Die Übersicht „Push-Nachrichten“ sehen in der Voreinstellung nur noch Administratoren. Mit EKG Kern 0.20.0 lässt sich das unter „Gemeinde > Rollen & Rechte“ ändern. Verschicken geht im Editor wie bisher.

## ekg-spenden 1.0.2
- Mit EKG Kern 0.20.0 lässt sich unter „Gemeinde > Rollen & Rechte“ festlegen, wer die Angaben zu Spenden pflegt. Voreingestellt sind wie bisher nur Administratoren.

## ekg-newsletter 1.0.1
- Bei den Listen steht jetzt dabei, dass mehrere Personen für einen Newsletter zuständig sein können.
- Mit EKG Kern 0.20.0 lässt sich unter „Gemeinde > Rollen & Rechte“ festlegen, wer Listen und Zuständige verwaltet. Voreingestellt sind wie bisher nur Administratoren.

## ekg-anmeldung 1.1.2
- Mit EKG Kern 0.20.0 lässt sich unter „Gemeinde > Rollen & Rechte“ festlegen, wer die Absender für Anmeldungen einträgt. Voreingestellt sind wie bisher nur Administratoren.

## ekg-social 0.4.3
- Die Einstellungen für Facebook, Instagram und Google sind leichter zu finden: Unter „Gemeinde > Einrichtung“ steht ein Abschnitt „Social Media“ mit einem Link dorthin. Er zeigt auch, welche Konten verbunden sind. Dafür muss EKG Kern 0.19.1 installiert sein.
- Auch im Menü „Social Media“ gibt es jetzt den Punkt „Einstellungen“.

## ekg-kern 0.19.1
- Gemeinde > Einrichtung: Andere Plugins können dort einen eigenen Abschnitt zeigen, zum Beispiel mit einem Link zu ihren Einstellungen.

## ekg-kern 0.19.0
- Neu: Wer die Rolle „Redaktion“ hat, kann jetzt auch Veröffentlichtes ändern. Bis zur Freigabe bleibt die bisherige Fassung online. Der Weg: auf der Website unten „Diese Seite ändern“ wählen, bearbeiten und „Zur Überprüfung einreichen“.
- Neu: Wer für den Bereich freigibt, bekommt eine Mail mit einem Link. Er führt zur Seite „Was ist neu?“, die alte und neue Fassung nebeneinander zeigt. Dort lässt sich die Änderung freigeben, in der Vorschau ansehen oder mit einer Nachricht zurückgeben.
- Neu: Das Menü „Zur Freigabe“ zeigt alles, was auf eine Prüfung wartet, in einer Liste: Nachrichten, Termine, Seiten, Personen, Jahreslosungen und Gemeindebriefe. Im Kasten „Für Mitarbeitende“ steht dafür ein gemeinsamer Link mit der Anzahl.
- Wird die veröffentlichte Fassung zwischendurch geändert, geht nichts verloren: Übernommen wird nur, was in der Änderung wirklich anders ist. Doppelt Geändertes ist beim Prüfen gekennzeichnet.
- Für eingereichte Jahreslosungen kommt jetzt ebenfalls eine Mail.

## ekg-termine 0.8.1
- Beim Prüfen einer Änderung stehen Beginn, Ort, Wiederholung und die übrigen Angaben in lesbarer Form da. Dafür muss EKG Kern 0.19.0 installiert sein.
- Die Raumprüfung meldet bei der Änderung eines Termins nicht den Termin selbst als Belegung.

## ekg-churchtools 0.4.2
- Auch in einer Änderung, die auf Freigabe wartet, bleiben Titel, Beginn und Ende eines Gottesdienstes aus ChurchTools gesperrt.

## ekg-gemeindebrief 1.1.4
- Gemeindebriefe, die auf Freigabe warten, stehen jetzt in der gemeinsamen Liste „Zur Freigabe“ und nicht mehr als eigener Link im Kasten „Für Mitarbeitende“. Dafür muss EKG Kern 0.19.0 installiert sein.

## ekg-social 0.4.2
- Eingereichte Social-Media-Beiträge stehen jetzt auch in der gemeinsamen Liste „Zur Freigabe“, mit dem geplanten Zeitpunkt. Dafür muss EKG Kern 0.19.0 installiert sein.
- Bei Nachrichten und Terminen in dieser Liste steht dabei, wenn sie schon für Social Media eingeplant sind.
- Wer eine Änderung an etwas Veröffentlichtem vorbereitet, sieht dort die Seitenleiste „Auf Social Media teilen“ nicht. Geteilt wird immer der veröffentlichte Inhalt.

## ekg-social 0.4.1
- „Social Media > Geplant & gesendet“ hat einen neuen Reiter „Freigabe fehlt“. Er zeigt vorbereitete Social-Media-Beiträge und schon eingeplante Inhalte, die noch niemand freigegeben hat, das Dringendste zuerst.

## ekg-kern 0.18.0
- Neue Inhalte haben ihren Bereich jetzt schon vorausgewählt: Wer auf einer Seite der Kirchengemeinde „Neu anlegen“ wählt, bekommt die Kirchengemeinde, auf den Seiten einer Kita diese Kita. Das gilt für den Kasten „Für Mitarbeitende“ und für „Neu“ in der Leiste ganz oben.
- In der Verwaltung zählt der Bereich, nach dem die Liste gerade gefiltert ist. Sonst ist der eigene Bereich gewählt, bei mehreren die Kirchengemeinde, wenn sie dazugehört.
- Eine neue Seite übernimmt den Bereich der übergeordneten Seite, sobald diese gewählt ist. Ändern lässt sich der Bereich weiterhin.

## ekg-social 0.4.0
- Neu: Beiträge lassen sich für einen bestimmten Tag und eine Uhrzeit planen. Das geht in der Seitenleiste „Auf Social Media teilen“ unter „Für später planen“, bei Nachrichten, Terminen, Seiten und Social-Media-Beiträgen.
- Neu: Menü „Social Media“ mit einem Vorrat an Beiträgen, die nur auf Social Media erscheinen und nicht auf der Website. Sie lassen sich in Ruhe vorbereiten. Senden und Planen geht wie bei Nachrichten, hinaus geht nur, was freigegeben ist.
- Neu: Die Seite „Social Media > Geplant & gesendet“ zeigt, was ansteht, was gesendet wurde und was nicht geklappt hat. Dort lässt sich die Zeit ändern, eine Planung löschen und ein alter Beitrag mit „Nochmal planen“ wiederholen.
- Es zählt immer, was zum geplanten Zeitpunkt am Beitrag steht. Abgesagte oder vorbeigegangene Termine und gelöschte Beiträge gehen nicht mehr hinaus. Klappt etwas nicht, kommt eine Mail an die Person, die geplant hat.
- Gesendet wird beim ersten Aufruf der Website nach dem geplanten Zeitpunkt, nachts also manchmal später. Nach mehr als 12 Stunden Verspätung wird nicht mehr gesendet, sondern gemeldet.
- Bei Serien nennt der Textvorschlag den nächsten Termin.

## ekg-kern 0.17.0
- Der Filter heißt jetzt in allen Listen „Bereiche“ und sieht überall gleich aus. Bei den Funktionen hieß er bisher „Gehört zu“, ebenso die Spalte dort.
- Auch bei Seiten und Personen steht die Zeile „Bereiche“ jetzt über der Liste, mit der Zahl der Einträge. Sie ersetzt das Auswahlfeld „Alle Bereiche“.
- Beim Bearbeiten heißt das Feld „Gehört zu“ jetzt „Bereich“, denn dort wird genau einer gewählt.

## ekg-anmeldung 1.1.1
- Anmeldungen: Die Übersicht zeigt jetzt den Bereich jedes Termins und lässt sich danach filtern. Dafür muss EKG Kern 0.17.0 installiert sein.

## ekg-kern 0.16.2
- Beiträge und Termine: Über der Liste steht jetzt eine Zeile „Bereich“ mit der Kirchengemeinde und den Kitas, dahinter die Zahl der Einträge. Ein Klick zeigt nur diesen Bereich. Das bisherige Auswahlfeld „Alle Bereiche“ entfällt dort.
- Suche, Status und Monat lassen sich damit kombinieren.

## ekg-kern 0.16.1
- Personen > Funktionen: Die Tabelle lässt sich jetzt nach „Gehört zu“ filtern, zum Beispiel nur die Gruppen einer Kita. Die Auswahl steht über der Tabelle, dahinter die Zahl der Funktionen.

## ekg-gemeindebrief 1.1.3
- Das Feld „Bereiche“ entfällt beim Bearbeiten einer Ausgabe und in der Liste. Ein Gemeindebrief gehört jetzt immer der Kirchengemeinde.
- Bearbeiten, freigeben und neu anlegen kann ihn, wer für die Kirchengemeinde zuständig ist. Push-Nachrichten dazu gehen an alle, die die Kirchengemeinde abonniert haben.
- Steht bei einer vorhandenen Ausgabe ein anderer Bereich, wechselt er beim nächsten Speichern.

## ekg-newsletter 1.0.0
- Neues Plugin für Newsletter. Es muss einmal von Hand hochgeladen werden, danach kommen Updates von selbst.
- Jede Liste hat zuständige Personen. Nur sie schreiben und versenden, ohne sie lässt sich eine Liste nicht einschalten.
- Bestellt wird über ein Formular auf der Website, wirksam erst nach der Bestätigung per Mail. Jede Ausgabe enthält einen Link zum Abbestellen, danach ist die Adresse sofort gelöscht.
- Eine Ausgabe entsteht im normalen Editor. Vor dem Versand gibt es Vorschau und Testmail, auf Wunsch einen Zeitpunkt.
- Öffnungen und Klicks werden nicht ausgewertet.

## ekg-gemeinde-neuhausen 1.7.3
- Datenschutzerklärung: neuer Abschnitt zum Newsletter. Er kommt nur auf neue Websites von selbst. Ist die Seite „Datenschutz“ schon gefüllt, bleibt sie unverändert und der Abschnitt muss dort eingefügt werden.

## ekg-youtube 1.0.3
- Startseite: Der Knopf „Video ansehen“ steht beim neuesten Video jetzt unter dem Bild, so wie beim Gemeindebrief. Ein Klick auf das Bild startet das Video weiterhin.
- Auf der Seite „Predigten“ und bei den Gottesdiensten bleibt der Knopf im Bild.

## ekg-testinhalte 1.3.0
- Neues Beispiel: ein Termin mit Anmeldung, drei Plätzen und Warteliste. Dafür muss das Plugin EKG Anmeldungen aktiv sein.
- Neues Beispiel: ein Newsletter mit Testliste, einer Ausgabe als Entwurf und einer Seite zum Bestellen. Dafür muss das Plugin EKG Newsletter aktiv sein.
- Gibt es schon Testinhalte, kommen die neuen Beispiele unter Gemeinde > Testinhalte mit „Neue Beispiele ergänzen“ dazu. Die vorhandenen bleiben, wie sie sind.
- „Alle Testinhalte entfernen“ löscht auch Probeanmeldungen und die Testliste samt Adressen.

## ekg-push 1.1.0
- Unten auf jeder Seite steht jetzt ein Link „Push-Nachrichten“: bei der Kirchengemeinde unter „Folgen Sie uns“, bei den Kitas unter „Schnell gefunden“.
- Im Kalender weist ein kleiner Kasten auf die Push-Nachrichten hin.
- Ist die Seite „Push-Nachrichten“ nicht veröffentlicht, erscheinen Link und Kasten nicht.

## ekg-push 1.0.1
- Push-Nachrichten gehen nach dem Veröffentlichen immer sofort hinaus. Bisher konnte es dauern, bis wieder jemand die Website aufrief.

## ekg-push 1.0.0
- Neu: Push-Nachrichten aufs Handy und auf den Rechner, ohne App und ohne fremden Anbieter.
- Beim Veröffentlichen von Nachrichten, Terminen, Gemeindebriefen und Seiten lässt sich eine Push-Nachricht mitschicken, mit eigenem Text und Bild. Voreingestellt ist aus.
- Auf der neuen Seite „Push-Nachrichten“ schalten Besucherinnen und Besucher sie ein und wählen die Bereiche, zum Beispiel nur eine Kita.
- Unter Gemeinde > Push-Nachrichten stehen die Zahl der Geräte und alle verschickten Nachrichten.

## ekg-gemeinde-neuhausen 1.7.2
- Datenschutzerklärung ergänzt: Abschnitt „Push-Nachrichten“.
- Eine schon gefüllte Seite „Datenschutz“ ändert sich dadurch nicht, der Abschnitt wird dort in WordPress eingefügt.

## ekg-gemeindebrief 1.1.2
- Startseite: Das Titelbild beginnt auf gleicher Höhe wie das Video daneben. Die helle Fläche um den Gemeindebrief entfällt dort, auf der Seite mit allen Ausgaben bleibt sie.

## ekg-termine 0.8.0
- Neue Seite Gemeinde > Räume & Adressen: Dort legen Sie für jeden Raum fest, wo er liegt. Zur Schnellauswahl stehen die Kirchengemeinde und die Kitas mit ihrer Adresse bereit, jede andere Adresse lässt sich eintippen. Räume ohne Adresse können Sie auf einmal zuordnen.
- Die Adresse des Raums steht dann bei jedem Termin in diesem Raum, im Kalender-Abo und in den Angaben für Google. Das gilt auch für die Gottesdienste aus ChurchTools. Solange ein Raum keine Adresse hat, bleibt alles wie bisher.
- Termin ohne Raum: Ort und Adresse tragen Sie wie gewohnt frei ein. Ist ein Raum gewählt, zeigt der Editor stattdessen dessen Adresse. Bereits eingetragene Adressen bleiben erhalten und haben Vorrang.

## ekg-kern 0.16.0
- Kurzbeschreibung für Google: Unter dem Treffer kann jetzt der Auszug der Seite stehen. Fehlt er, nimmt die Website den Anfang des Textes. Den Auszug tragen Sie im Editor rechts bei der Seite ein.
- Für die Startseite gibt es das neue Feld „Beschreibung der Website“ unter Gemeinde > Einrichtung.
- Beim Teilen eines Links, etwa in WhatsApp, erscheint eine Vorschau mit Titel, Text und Beitragsbild. Ohne Beitragsbild steht dort das Icon der Website. Porträts von Personen werden dafür nie verwendet.
- Google kann Adresse, Telefon, Öffnungszeiten und angekündigte Schließtage von Gemeindebüro und Kitas auswerten. Die Angaben kommen aus Gemeinde > Öffnungszeiten & Kontakt, einzutragen ist nichts.

## ekg-termine 0.7.4
- Im Titel für Google und im Browser-Tab steht bei Terminen das Datum, zum Beispiel „Gottesdienst, 27. Dezember 2026“. Regelmäßige Termine nennen ihren Rhythmus, zum Beispiel „jeden Montag“. Auf der Seite selbst ändert sich nichts.
- Die Kurzbeschreibung eines Termins nennt Zeit und Ort. Dafür ist ekg-kern 0.16.0 nötig.

## ekg-kern 0.15.1
- Der untere Link auf den Kacheln der Kitas („Anmeldung & Kontakt“) lässt sich je Kita ändern, mit eigenem Text und einer Seite zur Auswahl. Sie finden das unter Gemeinde > Öffnungszeiten & Kontakt bei der Kita im Abschnitt „Kachel in der Übersicht“.
- Ohne Eingabe bleibt alles, wie es war.

## ekg-gemeindebrief 1.1.1
- Startseite: Titelbild und Text passen wieder in den Kasten. Ein querformatiges Titelbild steht dort über dem Text, ein hochformatiges daneben.
- Titel der Ausgabe: Wird die Jahreszahl eingetippt, bleibt der Titel nicht mehr bei „Dezember 2“ stehen.

## ekg-kirchenfenster 0.9.7
- Kitas: Die Wegzeile über der Überschrift beginnt jetzt bei der Kita statt bei der Kirchengemeinde. Auf der Startseite der Kita entfällt sie.
- Nachrichten, Termine und Personen einer Kita führen in der Wegzeile zurück zu den Seiten dieser Kita.
- Zur Kirchengemeinde geht es weiterhin über den Link ganz oben auf jeder Kita-Seite.

## ekg-gemeindebrief 1.1.0
- Faltblätter werden richtig verarbeitet: Stehen mehrere Abschnitte auf einer langen PDF-Seite, erkennt das Plugin sie und behandelt jeden wie eine eigene Seite.
- Neuer Knopf „Ansehen und auswählen“: Alle Seiten oder Abschnitte erscheinen als kleine Bilder. Ein Klick bestimmt, woraus das Titelbild und woraus die Einleitung entsteht. Die nächste Ausgabe schlägt dieselbe Auswahl vor.
- Text in mehreren Spalten kommt in der richtigen Reihenfolge und mit den richtigen Absätzen an, ohne Seitenzahl und Kopfzeile. Die Überschrift wird als Überschrift übernommen.
- „Text übernehmen“ nimmt den ganzen Text. Wer nur einen Teil möchte, markiert ihn vorher.
- Querformatige Titelbilder werden größer gezeigt.
- Schon angelegte Ausgaben bleiben unverändert.

## ekg-gemeinde-neuhausen 1.7.1
- Gemeindebrief: Vorschlag für die erste Ausgabe ist Abschnitt 2 als Titelbild und Abschnitt 3 als Einleitung.

## ekg-kern 0.15.0
- Karte von OpenStreetMap bei der Anfahrt, für die Kirchengemeinde und für jede Kita mit eigener Adresse. Sie lädt erst nach einem Klick auf „Karte laden“.
- Auf den Seiten „Anmeldung & Kontakt“ der Kitas kommt der Abschnitt „Anfahrt“ dazu. Eine schon bearbeitete Seite bleibt, wie sie ist: Dort bitte im Editor den Block „Karte (Zwei-Klick)“ einfügen.
- Der Punkt auf der Karte steht bei der Kirchengemeinde unter Gemeinde > Einrichtung, bei den Kitas unter Gemeinde > Öffnungszeiten & Kontakt.
- Adresse und Link zu OpenStreetMap bleiben stehen, wenn die Karte geladen ist.

## ekg-gemeinde-neuhausen 1.7.0
- Kartenpunkte für Christuskirche, Kita Hirtenweg und Kindergarten Horber Wald, dazu die Anschriften der beiden Kitas. Schon eingetragene Angaben bleiben.

## ekg-kirchenfenster 0.9.6
- Personenlisten: Die Namen nebeneinander stehen auf einer Linie, auch wenn nur manche Fotos einen Bildnachweis haben.

## ekg-kirchenfenster 0.9.5
- Vorschaubild in der Themenübersicht und bei den Aktualisierungen. Es zeigt eine erfundene Gemeinde, die Fotos sind gemeinfrei (CC0, StockSnap und PxHere).

## ekg-kirchenfenster 0.9.4
- Suche im Kopf: Der Rahmen um das ausgewählte Feld ragt nicht mehr in den Knopf „Suchen“.

## ekg-anmeldung 1.1.0
- Fragen im Anmeldeformular lassen sich als „Gesundheitsangabe“ ankreuzen, zum Beispiel Allergien. Sie sind dann immer freiwillig.
- Trägt jemand dort etwas ein, verlangt das Formular eine eigene ausdrückliche Einwilligung. Der Text steht unter „Einrichten“ und lässt sich ändern.
- Die Liste zeigt, ob die Einwilligung vorliegt. Bei einem Widerruf löscht ein Knopf nur die Gesundheitsangaben, die Anmeldung bleibt.
- Bestehende Fragen bleiben unverändert. Wer schon nach Allergien oder Ähnlichem fragt, kreuzt „Gesundheitsangabe“ dort bitte selbst an.

## ekg-gemeinde-neuhausen 1.6.1
- Datenschutzerklärung ergänzt: Einwilligung bei Gesundheitsangaben, Besuchsstatistik mit IONOS WebAnalytics, Speicherdauer der Server-Protokolle.
- Eine schon gefüllte Seite „Datenschutz“ ändert sich dadurch nicht, sie wird in WordPress bearbeitet.

## ekg-kern 0.14.0
- Das Icon im Browser-Tab lässt sich unter Gemeinde > Einrichtung auswählen. Ein Gemeinde-Plugin kann es als Startwert mitbringen.

## ekg-gemeinde-neuhausen 1.6.0
- Bringt das Icon der bisherigen Website mit, das violette Kreuz. Ein schon gewähltes Website-Icon bleibt.

## ekg-losungen 1.0.3
- Über den beiden Versen stehen keine Überschriften mehr („Losung“, „Lehrtext“). Bibelstellen und Quellenangabe bleiben.

## ekg-testinhalte 1.2.0
- Beide Kitas haben ein erfundenes Team mit Gruppen, darunter eine Person, die die Kita und eine Gruppe leitet.
- Hat eine Einrichtung noch keine eigenen Gruppen, entstehen zwei Testgruppen. Beim Entfernen der Testinhalte verschwinden sie wieder.
- Damit alles erscheint: unter Gemeinde > Testinhalte die alten Testinhalte entfernen und neu anlegen.

## ekg-kern 0.13.0
- Bei Personen im Kita-Team lässt sich je Gruppe „leitet diese Gruppe“ ankreuzen. Auf der Teamseite steht die Person dann dort ganz oben, mit „Gruppenleitung“ unter dem Namen.
- Eine Gruppe kann zu einer Einrichtung gehören. Die Spalte „Gehört zu“ unter Personen > Funktionen zeigt es an.
- Bei einer Person stehen nur die Gruppen ihrer Einrichtung und die allgemeinen Funktionen zur Auswahl.

## ekg-gemeinde-neuhausen 1.5.0
- Füchse, Hasen und Eulen gehören zur Kindertagesstätte Hirtenweg.

## ekg-kern 0.12.1
- Personen, Beiträge, Termine und Seiten lassen sich in der Verwaltung nach Bereich filtern, zum Beispiel nur die Kita Hirtenweg.

## ekg-testinhalte 1.1.2
- Neuer Testtermin „Ausflug mit Bild“, er steht unter „Was als Nächstes kommt“.
- Damit er erscheint: unter Gemeinde > Testinhalte die alten Testinhalte entfernen und neu anlegen.

## ekg-kern 0.12.0
- Teamseiten der Kitas: Gruppen haben eine feste Reihenfolge, einstellbar unter Personen > Funktionen.
- Konten mit der Rolle „Freigabe“ legen Gruppen selbst an.
- Unter einem Kita-Team steht ein Knopf für eine Nachricht an die Kita, nicht mehr unter jeder Person einer an das Gemeindebüro.
- Die Reihenfolge der Personen steht jetzt im Kasten „Person“.

## ekg-gemeinde-neuhausen 1.4.0
- Gruppen für die Teamseiten der Kitas: Füchse, Hasen, Eulen, Sprachförderung, Hauswirtschaftlicher Bereich, Freiwilliges Soziales Jahr.

## ekg-kirchenfenster 0.9.3
- Teamseiten der Kitas: auf dem Handy zwei Personen nebeneinander, ohne Fotos eine schlichte Namensliste.

## ekg-kern 0.11.0
- Neue Fassungen aller EKG-Plugins und des Themes erscheinen unter Dashboard > Aktualisierungen.
- Unter Gemeinde > Einrichtung steht, wann zuletzt nach Updates gesucht wurde.

## ekg-anmeldung 1.0.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-churchtools 0.4.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-gemeinde-neuhausen 1.3.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-gemeindebrief 1.0.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-kirchenfenster 0.9.2
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-losungen 1.0.2
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-social 0.3.4
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-spenden 1.0.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-termine 0.7.3
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-testinhalte 1.1.1
- Bekommt Updates über GitHub, sonst unverändert.

## ekg-youtube 1.0.2
- Bekommt Updates über GitHub, sonst unverändert.
