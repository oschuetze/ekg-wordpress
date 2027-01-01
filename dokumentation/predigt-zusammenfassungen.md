# Zusammenfassungen zu Predigten

Erscheint eine Predigt bei YouTube, kann die Website daraus eine kurze Zusammenfassung, die Hauptpunkte und zwei Bilder für Social Media vorbereiten. Geschrieben wird das von KI, freigegeben immer von einem Menschen.

1. Die Website holt die Untertitel des Videos.
2. KI schreibt Zusammenfassung und Hauptpunkte und erzeugt zwei Bilder.
3. Wer gepredigt hat, bekommt eine Mail mit einem Link zum Prüfen.
4. Nach der Freigabe steht die Zusammenfassung beim Gottesdienst und unter „Predigten & Videos“. Ein Beitrag für Social Media liegt vorbereitet bereit.

## Sie haben gepredigt und eine Mail bekommen

Öffnen Sie **Prüfen und freigeben**. Eine Anmeldung ist nicht nötig, der Link gilt 60 Tage. Ein zweiter Link in der Mail führt zum Video auf der Website.

- **Zusammenfassung:** Lesen Sie genau. Untertitel enthalten Hörfehler, und KI kann etwas falsch verstehen. Achten Sie auf Namen, Bibelstellen und darauf, ob es Ihre Aussage trifft.
- **Bibelstelle und Bibeltext:** Die Bibelstelle ist meist schon eingetragen. Der Text der Lutherbibel von 1912 steht schon da. Möchten Sie den von 2017 zeigen, öffnen Sie ihn über den Link und ersetzen Sie den ganzen Text. Die Copyright-Angabe wechselt von selbst. Die Felder fehlen, wenn das Video keinem Gottesdienst zugeordnet ist.
- **Hauptpunkte:** Sie stehen im Bild. Leere Zeilen fallen weg.
- **Bild:** Zur Wahl stehen zwei Bilder von der KI und der Standard-Hintergrund, oder kein Beitrag für Social Media. Ändern Sie die Punkte, setzt die Website die Schrift im Bild nach der Freigabe neu.
- **Text für Social Media:** Er steht unter den Bildern. Ändern Sie, was nicht passt.

**Freigeben und veröffentlichen** stellt die Zusammenfassung sofort online. Der Beitrag für Social Media wartet, bis das Team ihn prüft und teilt. Mit **Nicht veröffentlichen** erscheint nichts.

Wer den Link hat, kann freigeben. Geben Sie ihn deshalb nur an Personen weiter, die das für Sie tun sollen.

## Einmalig einrichten

Nur für die Administration.

1. **KI-Zugang:** Unter **Gemeinde > KI-Zugang** Konto-ID und Token von Cloudflare eintragen, dann **Speichern und testen**. Der Weg zum Token steht auf der Seite.
2. **Ersatzkontakt:** Unter **Gemeinde > YouTube**, Abschnitt „Predigt-Zusammenfassungen“, eine Mailadresse eintragen. Sie bekommt die Mail, wenn die Website keine passende Adresse findet.
3. **Adressen:** Die Website vergleicht den Namen bei „Predigt“ am Gottesdienst. Sie sucht zuerst unter **Weitere Adressen**, dann bei **Personen**, dann bei den Benutzerkonten. Bei Personen genügt eine eingetragene Adresse, sie muss nicht auf der Website erscheinen.
4. **Untertitel:** Mit Google verbinden, siehe unten, oder je Video eine Datei hochladen.
5. **Neue Videos** einschalten. Das gilt für Videos, die danach erscheinen und „Predigt“ oder „Gottesdienst“ im Titel tragen oder einem Gottesdienst zugeordnet sind.

### Untertitel von YouTube

YouTube gibt Untertitel nur an ein Google-Konto, das den Kanal verwaltet. Die Schritte stehen unter **Gemeinde > YouTube > Verbindung einrichten**. Ist unter **Einstellungen > Social Media** schon ein Zugang für das Google-Unternehmensprofil eingetragen, nutzt die Website ihn mit. Dann fehlt in der Google Cloud Console nur noch die zweite Weiterleitungs-URI, die dort steht. Die App muss dort auf „In production“ stehen, sonst endet die Verbindung nach sieben Tagen.

Ohne Verbindung laden Sie die Untertitel bei YouTube Studio als SRT herunter und beim Video auf der Website wieder hoch.

YouTube braucht nach dem Hochladen eines Videos oft einige Stunden für die Untertitel. Die Website sieht zehn Tage lang regelmäßig nach.

### Verbrauch der KI

**Gemeinde > KI-Zugang** zeigt, wie viel vom kostenlosen Tageskontingent heute verbraucht ist, und die letzten sieben Tage. Das gilt für Predigten, Social Media und die [KI-Hilfen im Editor](administration.md#ki-hilfen-im-editor) zusammen. Cloudflare rechnet dabei in „Neuronen“, 10.000 sind am Tag kostenlos. Um 1 Uhr nachts, im Sommer um 2 Uhr, beginnt das Kontingent neu.

- **Warnung:** Ab 80 % bekommen alle Administratoren eine Mail, höchstens eine am Tag. Eine weitere kommt, wenn nichts mehr übrig ist. Ausschalten und Grenze ändern geht auf derselben Seite.
- **Genaue Zahlen:** Das Token braucht dafür bei Cloudflare zusätzlich das Recht **Account > Account Analytics > Read**. Es lässt sich am vorhandenen Token ergänzen, neu eintragen müssen Sie es nicht. Ohne das Recht schätzt die Website den Verbrauch aus ihren eigenen Anfragen.

## Ein einzelnes Video

Unter **Gemeinde > YouTube** führt die Spalte **Zusammenfassung** zur Seite des Videos. Dort können Sie

- eine Zusammenfassung zu einem älteren Video erstellen,
- eine Untertiteldatei hochladen,
- die Mail noch einmal senden, der alte Link gilt dann nicht mehr,
- selbst freigeben, freigegebene Texte ändern oder von der Website nehmen,
- das Transkript löschen.

Die Bibelstelle und das Thema im Bild kommen aus dem Titel bei YouTube, zum Beispiel „Predigt 14.05.2026 - 1. Könige 8,22-28 - Das Staunen“.

## Das Transkript

Das vollständige Transkript ist nicht öffentlich und nicht in der Suche. Wer angemeldet ist, kann es beim Video aufklappen. Es ist nicht geprüft und kann Namen aus Hinweisen oder Gebeten enthalten.

## Datenschutz

Die Untertitel gehen zum Zusammenfassen an Cloudflare. Klären Sie das mit den Predigenden und ergänzen Sie die Datenschutzerklärung, bevor Sie es einschalten.

## Wenn etwas nicht klappt

| Anzeige | Was tun? |
| --- | --- |
| Untertitel fehlen | Mit Google verbinden oder eine Datei hochladen. |
| wartet auf Untertitel | Abwarten. Bei YouTube muss es eine deutsche Untertitelspur geben. |
| Tageskontingent verbraucht | Nichts, am nächsten Tag geht es von selbst weiter. Wie viel verbraucht ist, steht unter **Gemeinde > KI-Zugang**. |
| angehalten | Den Grund auf der Seite des Videos lesen, dann **Noch einmal versuchen**. |
| Die Anmeldung bei Google ist abgelaufen | Neu verbinden und den Status der Google-App prüfen. |
| Mail geht an: niemand | Ersatzkontakt eintragen. |
