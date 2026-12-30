# Auf Social Media teilen: Konzept und Einrichtung

Stand: 29.12.2026 · Version 0.9.0 (KI-Texte, Wochenvorschlag, „Was kommt an?“) · Plugins `ekg-social` und `ekg-termine`

## 1. Ziel

Etwa ein- bis zweimal pro Woche soll eine Seite, ein Beitrag oder ein Termin der Website auf **Facebook**, **Instagram** und im **Google-Unternehmensprofil** erscheinen. Pro Kanal lässt sich der Text anpassen, das Bild wird automatisch passend zugeschnitten. Beiträge lassen sich vorbereiten, für Tag und Uhrzeit planen und später wiederholen. Es gibt keine Kosten und kein Abo. X ist bewusst weggelassen, weil das automatische Posten dort Geld kostet.

Zusätzlich gibt das Plugin `ekg-termine` für jeden Termin strukturierte Daten nach schema.org aus. So kann Google ihn in der Suche als Veranstaltung zeigen, ganz ohne Social Media.

## 2. Bedienung im Editor

In der rechten Spalte des Block-Editors steht der Knopf **„Auf Social Media teilen“**, oben rechts gibt es dafür auch ein Teilen-Symbol. Beide öffnen die Seitenleiste „Auf Social Media teilen“ mit fünf Bereichen:

1. **Bild:** Standard ist das Beitragsbild, ein anderes lässt sich wählen. Mit einem Klick ins Bild setzt man den **wichtigsten Bildbereich** (Fokuspunkt). Darunter zeigen drei Vorschauen sofort, wie das Bild für Facebook (1,91 : 1), Google (4 : 3) und Instagram (4 : 5 oder 1 : 1) zugeschnitten wird. Der Fokuspunkt wird am Bild gespeichert und gilt überall, wo das Bild geteilt wird. Er lässt sich auch gleich in der **Mediathek** beim Bild setzen, im Feld „Wichtigster Bildbereich“.
2. **Facebook:** Schalter an/aus und Textfeld. Der Vorschlag lautet: Titel, bei Terminen Datum und Ort, Auszug, Link.
3. **Instagram:** Schalter, Bildformat (Hochformat oder Quadrat), **Text im Bild** und Beitragstext.
   - Das Plugin setzt **Titel, Datum/Uhrzeit und Ort ins Bild**, in einer festen Vorlage im Kirchenfenster-Stil: oben der Hintergrund, unten eine farbige Scheibe mit Blei und zwei kleinen Scheiben rechts. Farbe wählbar: Aubergine, Magenta oder Hell (Rosé). Die Texte sind aus der Seite vorausgefüllt und lassen sich ändern. Darunter steht eine **Live-Vorschau**, genau das Bild, das gesendet wird.
   - **Hintergrund** in dieser Reihenfolge: eigenes Bild für Instagram („Hintergrund aus der Mediathek“ oder „Hintergrund in Canva gestalten“), sonst das Foto des Beitrags, sonst der **Standard-Hintergrund** aus den Einstellungen, sonst ein Fenstermuster in den Gemeindefarben. (So von Oliver entschieden, 24.12.2026.)
   - Wer den Text schon in Canva gestaltet hat, schaltet „Titel, Datum und Ort ins Bild setzen“ aus.
   - Der Beitragstext enthält statt des Links den Hinweis „Link in der Bio“ und die Standard-Hashtags. Links sind auf Instagram nicht anklickbar.
4. **Google-Unternehmensprofil:** Art des Beitrags, also **Neuigkeit** oder **Veranstaltung**. Bei Terminen ist „Veranstaltung“ vorausgewählt, Titel, Beginn und Ende kommen aus dem Termin. Dazu gibt es eine Schaltfläche („Mehr erfahren“, „Anmelden“ …), die zur Seite führt.
5. **Eigenes Bild pro Kanal:** In jedem Kanal-Bereich gibt es „Bild aus der Mediathek“ (bei Instagram „Hintergrund …“). Im Auswahlfenster steht der neue Filter **„Alle Formate / Instagram Hochformat / …“** (siehe Abschnitt 3).
   **Mit Canva** (wenn eingerichtet): In jedem Kanal-Bereich gibt es **„In Canva gestalten“**. Canva öffnet sich in einem neuen Tab mit einem Design in genau der richtigen Größe. Als Startbild dient der Zuschnitt nach Fokuspunkt. Dort kann man Text aufs Bild setzen, Vorlagen und Markenfarben nutzen, Hintergründe entfernen oder KI-Bilder erzeugen. Mit **„Zurück zur Website“** oben in Canva kommt man wieder in den Editor, und das fertige Bild wird automatisch als Bild für diesen Kanal übernommen. „Aus Canva übernehmen“ holt den aktuellen Stand auch ohne diesen Knopf. „Wieder das gemeinsame Bild nehmen“ macht es rückgängig.
6. **Senden:** Ein Knopf, „Jetzt teilen“, danach eine Rückfrage, an welche Kanäle gesendet wird. Danach erscheint pro Kanal das Ergebnis mit Link zum Beitrag oder eine verständliche Fehlermeldung.
7. **Für später planen:** Tag und Uhrzeit wählen, „Einplanen“. Gesendet wird an die eingeschalteten Kanäle, und zwar mit dem Text und Bild, die dann am Beitrag stehen. Ein Entwurf lässt sich schon einplanen, muss bis dahin aber freigegeben sein.

**Vorrat:** Unter „Social Media > Beitrag vorbereiten“ entstehen Beiträge, die nur auf Social Media erscheinen. Auf der Website sind sie nicht zu sehen. Ein Link ist freiwillig. „Freigeben“ heißt hier: darf gesendet werden.

**Übersicht:** „Social Media > Geplant & gesendet“ zeigt Geplantes, Gesendetes und Fehlgeschlagenes, dazu unter „Freigabe fehlt“ alles Vorbereitete oder Eingeplante, das noch niemand freigegeben hat. Dort lässt sich die Zeit ändern, eine Planung löschen und mit „Nochmal planen“ ein alter Beitrag wiederholen.

**KI-Texte, Wochenvorschlag und „Was kommt an?“** sind in der [Anleitung](../../../dokumentation/social-media.md) beschrieben. Grundsätze: Die KI entwirft nur, ein Mensch gibt frei. Datum, Ort, Link und Hashtags setzt die Website. Die KI erzeugt hier keine Bilder.

Regeln:
- Solange niemand einen Text ändert, folgt der Vorschlag automatisch Titel und Auszug. Wer einen Text ändert, behält seine Fassung. „Vorschlag wiederherstellen“ setzt sie zurück.
- Teilen geht erst, wenn die Seite **veröffentlicht und gespeichert** ist. Vorher würden Link und Bild ins Leere zeigen.
- Pro Kanal steht „Zuletzt geteilt am … von …“ mit Link, damit nichts aus Versehen doppelt erscheint.
- Teilen dürfen nur Personen, die auch veröffentlichen dürfen (Rolle Autor, Redakteur oder Administrator).
- **Testmodus** (Standard, bis die Konten verbunden sind): Es wird nichts gesendet. Die Seitenleiste zeigt das zugeschnittene Bild und die Daten, die gesendet würden.

## 3. Technik und Datenmodell

| Teil | Wo | Inhalt |
|---|---|---|
| Einstellungen | Option `ekg_social_settings` | Meta-App-ID und -Geheimnis, Graph-API-Version, Google-Client-ID und -Geheimnis, Hashtags, Instagram-Hinweis, Testmodus |
| Verbindung Meta | Option `ekg_social_meta` | Facebook-Seite (ID, Name, Seiten-Token), verknüpftes Instagram-Konto (ID, Name) |
| Verbindung Google | Option `ekg_social_google` | Refresh-Token, gewählter Standort `accounts/…/locations/…` |
| Canva | Option `ekg_social_settings` (Client-ID, Secret), Benutzer-Meta `ekg_social_canva_token` (pro Person, verschlüsselt), Post-Meta `ekg_social_canva`, für Beitragsbilder und Bilder im Text Benutzer-Meta `ekg_social_canva_bilder` | Je Kanal: Design-ID, Bearbeitungslink, Format, Person, übernommenes Bild |
| Texte pro Beitrag | Post-Meta `ekg_social` (JSON) | Bild-ID, eigenes Bild je Kanal (`bilder`, z. B. aus Canva), je Kanal: an/aus, Text, Instagram-Format, Google-Typ, Event-Titel, Beginn, Ende, Schaltfläche. Leere Texte bedeuten „Vorschlag verwenden“. |
| Vorrat | Inhaltstyp `ekg_social_beitrag`, Post-Meta `ekg_social_link` | Nicht öffentlich, auch nicht über REST |
| Planung | Tabelle `ekg_social_sendungen`, Cron-Haken `ekg_social_faellig` und stündlich `ekg_social_nachsehen` | Beitrag, Zeitpunkt (UTC), Kanäle, Stand (geplant, laeuft, fertig, fehler, gestoppt), Ergebnis, Person |
| KI-Texte | `class-ki.php`, Cron-Haken `ekg_social_ki`, kurzlebiger Zwischenstand je Beitrag und Person | Läuft im Hintergrund über `ekg-kern/includes/ki.php`, die Seitenleiste fragt nach |
| Wochenvorschlag | `class-woche.php`, Optionen `ekg_social_woche` (Einstellungen) und `ekg_social_woche_lauf` (aktueller Vorschlag), Cron-Haken `ekg_social_woche_weiter`, Post-Meta `ekg_social_quelle`, `ekg_social_beginn`, `ekg_social_ort` | Der Vorschlag ist ein normaler Beitrag im Vorrat. Links gelten 7 Tage, gespeichert ist nur ihre Prüfsumme. Vor dem Senden wird verglichen, ob der Anlass noch stimmt. |
| Statistik | `class-statistik.php`, Option `ekg_social_statistik`, täglich `ekg_social_statistik_holen` | Summen je Beitrag (gesehen, erreicht, Gefällt mir, Kommentare, geteilt, gespeichert), 400 Tage lang, keine Namen |
| Protokoll | Post-Meta `ekg_social_protokoll` (JSON) | Die letzten 30 Sendungen: Kanal, Zeit, Person, Erfolg, Link oder Fehler |
| Instagram-Bild | Einstellungen `ig_hintergrund` (Medien-ID), `absender`; Felder in `ekg_social.instagram`: `overlay`, `bild_titel`, `bild_zeile`, `bild_ort`, `stil` | Fertige Bilder als `uploads/ekg-social/ig-<Beitrag>-<Prüfsumme>.jpg`, alte Vorschauen werden nach einer Stunde gelöscht. Schrift Sarabun (OFL-Lizenz) liegt im Plugin unter `assets/fonts`. |
| Format | Medien-Meta `ekg_format` | `ig_hoch`, `ig_quadrat`, `facebook`, `google`, `quer`, `hoch`; beim Hochladen gesetzt, vorhandene Bilder werden einmalig nachgetragen |
| Fokuspunkt | Medien-Meta `ekg_fokus` | `{ "x": 0.5, "y": 0.3 }`, Werte 0 bis 1 |
| Zuschnitte | `wp-content/uploads/ekg-social/` | JPEGs je Bild und Format, z. B. `123-ig_hoch-a1b2c3d4.jpg`. Ein neuer Fokuspunkt erzeugt eine neue Datei, die alte wird gelöscht. |
| Termine | Inhaltstyp `veranstaltung`, Post-Meta `ekg_beginn`, `ekg_ende`, `ekg_ort`, `ekg_strasse`, `ekg_plz`, `ekg_stadt`, `ekg_eintritt`, `ekg_abgesagt` | Grundstock für den Termine-Typ des Themes |

**Zuschnitt ohne KI:** Für jedes Format wird der größtmögliche Ausschnitt mit dem richtigen Seitenverhältnis so gelegt, dass der Fokuspunkt möglichst in der Mitte liegt, ohne über den Bildrand zu gehen. WordPress schneidet dann mit seinem eingebauten Bildeditor zu (GD oder Imagick). Kleine Bilder werden nicht hochgerechnet. Formate: Facebook 1200 × 630, Google 1200 × 900, Instagram 1080 × 1350 oder 1080 × 1080. Einen Bildteil, der fehlt, kann das nicht dazuerfinden. Dafür müsste man ein Bild ausweiten, und das gibt es kostenlos nicht verlässlich. Mit Canva geht das jetzt doch: Dort lässt sich ein Bild mit KI erweitern oder neu erzeugen (Abschnitt 6).

**Instagram-Bild mit Text:** Erzeugt der Server selbst mit der PHP-Bildbibliothek GD und FreeType (bei üblichen Hostern vorhanden), ohne externen Dienst. Lange Titel werden kleiner gesetzt (höchstens vier Zeilen), die Datumszeile bleibt möglichst einzeilig. Fehlt GD mit FreeType, zeigt die Seitenleiste einen Hinweis, und Instagram bekommt das Bild ohne Text.

**Formatfilter in der Mediathek:** WordPress filtert von Haus aus nur nach Dateityp und Datum. Das Plugin ordnet jedes Bild nach Seitenverhältnis ein (2 % Toleranz): Instagram Hochformat 4 : 5, Quadrat 1 : 1, Facebook/Link-Vorschau 1,91 : 1, Google/klassisches Foto 4 : 3, anderes Quer- oder Hochformat. Der Filter erscheint in der Mediathek (Raster und Liste) und in jedem Bildauswahl-Fenster, auch in der Teilen-Seitenleiste und bei der Wahl des Standard-Hintergrunds. Normale Kamerafotos (4 : 3) landen unter „Google / klassisches Foto“.

**Schnittstellen** (alle kostenlos):
- Facebook: `POST /{page-id}/photos` (Bild mit Text) oder `/{page-id}/feed` (Link-Beitrag ohne Bild), Meta Graph API v26.0.
- Instagram: `POST /{ig-id}/media` (Container mit Bild-URL und Text), warten bis `status_code = FINISHED`, dann `POST /{ig-id}/media_publish`. Grenze: 100 Beiträge pro 24 Stunden.
- Google: `POST https://mybusiness.googleapis.com/v4/accounts/…/locations/…/localPosts` mit `topicType` STANDARD oder EVENT.

**Sicherheit und Datenschutz:**
- Tokens und Geheimnisse werden verschlüsselt gespeichert, der Schlüssel kommt aus den Salts der `wp-config.php`.
- Alle Aufrufe laufen vom Server zu Meta bzw. Google. Besucher der Website laden nichts von Meta oder Google, es gibt keine Tracker und keine Einbettungen (DSG-EKD).
- Auf Fotos mit erkennbaren Personen, besonders Kindern, muss die Einwilligung **ausdrücklich auch Social Media** umfassen, nicht nur die Website.

## 4. Einrichtung Facebook und Instagram

Einmalig, etwa 30 Minuten. Die Menüs bei Meta ändern sich oft, die Begriffe können leicht abweichen.

Voraussetzungen:
- Die Gemeinde hat eine **Facebook-Seite**, und die Person, die einrichtet, hat dort volle Kontrolle.
- Das Instagram-Konto ist ein **Profi-Konto** (Unternehmen oder Creator) und mit der Facebook-Seite **verknüpft**. Das geht in der Instagram-App unter Einstellungen → Kontenübersicht oder in der Meta Business Suite.

Schritte:
1. Auf [developers.facebook.com](https://developers.facebook.com/) mit dem eigenen Facebook-Konto anmelden und als Entwickler registrieren (kostenlos).
2. **App erstellen**, Typ bzw. Anwendungsfall „Business“, Name z. B. „Website der Kirchengemeinde“. Ein Business-Portfolio kann man zuordnen, muss es aber nicht.
3. Zwei Anwendungsfälle hinzufügen und jeweils über das **Dashboard** anpassen. Ohne diese Berechtigungen bricht das Verbinden ab:
   - **„Manage everything on your Page“** (Alles auf deiner Seite verwalten): bei `pages_read_engagement` und `pages_manage_posts` jeweils auf **„Add“** (Hinzufügen) klicken. `pages_show_list` und `business_management` sind schon dabei.
   - **„Manage messaging & content on Instagram“** (Nachrichten und Inhalte auf Instagram verwalten): links **„API setup with Facebook Login“** wählen, nicht „Instagram Login“. Beim Verwalten von Inhalten auf **„Add all required permissions“** klicken. Danach unter **„Permissions and features“** prüfen, ob `instagram_basic` und `instagram_content_publish` hinzugefügt sind.
4. Unter Facebook Login for Business → Einstellungen die **Weiterleitungs-URI** aus „Einstellungen → Social Media“ in WordPress eintragen. Sie sieht so aus: `https://ihre-gemeinde.de/wp-admin/admin-post.php?action=ekg_social_meta_cb`.
5. Unter App-Einstellungen → Allgemein **App-ID** und **App-Geheimschlüssel** kopieren und in WordPress eintragen. Dort auch Datenschutz-URL und App-Domain eintragen.
6. Die App im **Entwicklungsmodus lassen**. Jede Person, die verbinden soll, unter App-Rollen als Administrator oder Entwickler eintragen. Dann ist **keine App-Prüfung** und keine Unternehmensverifizierung nötig.
7. In WordPress auf **„Mit Facebook verbinden“** klicken, die Seite der Gemeinde und das Instagram-Konto anhaken und alle Berechtigungen erlauben.
8. Testmodus aus und einen ersten Beitrag teilen.

Berechtigungen, die abgefragt werden: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `instagram_basic`, `instagram_content_publish`, `business_management`.

**Zahlen für „Was kommt an?“ (freiwillig):** Für „Gesehen“ und „Erreicht“ in der App zusätzlich `read_insights` (Anwendungsfall Seite) und `instagram_manage_insights` (Anwendungsfall Instagram) hinzufügen, dann in WordPress auf „Zahlen freischalten“ klicken. Das normale Verbinden fragt diese beiden nicht ab, damit es nicht scheitert, wenn sie fehlen. Facebook liefert die Werte erst ab 100 „Gefällt mir“ für die Seite ([Meta](https://developers.facebook.com/docs/graph-api/reference/v26.0/insights)), Google zu einzelnen Beiträgen seit 2023 gar nicht mehr ([Google](https://developers.google.com/my-business/content/sunset-dates)).

**Fehlermeldung „Invalid Scopes: …“ beim Verbinden:** Der App fehlen die Berechtigungen, die in der Meldung stehen. In Schritt 3 beim passenden Anwendungsfall hinzufügen (`pages_…` bei der Seite, `instagram_…` bei Instagram) und in WordPress noch einmal auf „Mit Facebook verbinden“ klicken.

Quellen: Meta zum [Anwendungsfall Seite](https://developers.facebook.com/documentation/development/create-an-app/pages-use-case) und zum [Anwendungsfall Instagram](https://developers.facebook.com/documentation/development/create-an-app/instagram-use-case), Stand Dezember 2026.

Das Seiten-Token läuft nicht ab. Es wird aber ungültig, wenn die verbindende Person ihr Facebook-Passwort ändert, ihre Seitenrolle verliert oder die App entfernt. Dann einfach neu verbinden. Meta stellt Graph-Versionen nach etwa zwei Jahren ab. Dann in den Einstellungen die neue Version eintragen (v26.0 erschien im Juli 2026).

## 5. Einrichtung Google-Unternehmensprofil

Einmalig, etwa 30 Minuten Arbeit, dazu **Wartezeit für die Freischaltung** (einige Tage bis Wochen).

Voraussetzungen: Das Unternehmensprofil der Gemeinde ist **bestätigt** (verifiziert), auf der Website verlinkt und schon eine Weile aktiv. Die einrichtende Person ist Inhaber oder Verwalter.

Schritte:
1. In der [Google Cloud Console](https://console.cloud.google.com/) ein Projekt anlegen, z. B. „EKG Website“. Eine Abrechnung oder Kreditkarte ist dafür nicht nötig.
2. **API-Zugang beantragen**: Formular „Business Profile APIs – Zugriffsanfrage“ in der Google-Hilfe für Unternehmensprofil-APIs, mit der Projektnummer. Bis zur Freigabe ist das Kontingent 0 und jeder Aufruf schlägt fehl.
3. Nach der Freigabe unter „APIs & Dienste → Bibliothek“ aktivieren: **My Business Account Management API**, **My Business Business Information API** und **Google My Business API** (für die Beiträge).
4. **OAuth-Zustimmungsbildschirm**: Typ „Extern“, App-Name, Support-E-Mail. Dann **„App veröffentlichen“ / In Produktion**. Im Status „Test“ verfällt die Verbindung nach 7 Tagen. Die Warnung „App nicht überprüft“ beim Anmelden darf man für den Eigengebrauch wegklicken.
5. **Anmeldedaten → OAuth-Client-ID** vom Typ „Webanwendung“ erstellen. Als autorisierte Weiterleitungs-URI die Adresse aus WordPress eintragen (`…/wp-admin/admin-post.php?action=ekg_social_google_cb`).
6. Client-ID und Clientschlüssel in WordPress eintragen, speichern, **„Mit Google verbinden“** klicken und ggf. den Standort wählen.

Google-Beiträge: höchstens 1500 Zeichen. Veranstaltungstitel höchstens 58 Zeichen. Neuigkeiten sind nach etwa sechs Monaten nicht mehr sichtbar, Veranstaltungen nach ihrem Ende.

## 6. Einrichtung Canva

Die Gemeinde hat **Canva für gemeinnützige Organisationen**. Damit sind die Pro-Funktionen frei, darunter Premium-Vorlagen, Markenset, Hintergrund entfernen und **KI-Bilder** (Magic Media bzw. Dream Lab, mit monatlichem Kontingent). Die Anbindung nutzt die kostenlose **Canva Connect API**.

So funktioniert es technisch:
1. „In Canva gestalten“ lädt den Zuschnitt als Asset hoch (`POST /v1/asset-uploads`) und legt ein Design in Kanalgröße an (`POST /v1/designs`, Typ „custom“, z. B. 1080 × 1350). Der Bearbeitungslink bekommt eine kurze Kennung (`correlation_state`) mit Kanal und Beitrag.
2. Nach „Zurück zur Website“ leitet Canva auf die Rückkehr-URL mit einem signierten Token (`correlation_jwt`). Das Plugin prüft die Signatur mit den öffentlichen Schlüsseln von Canva und öffnet den Beitrag wieder.
3. Die Seitenleiste exportiert das Design als JPEG (`POST /v1/exports`), lädt es in die Mediathek und setzt es als Bild für den Kanal. Ein älteres Canva-Bild desselben Kanals wird dabei gelöscht.

**Beitragsbilder und Bilder im Text** (`class-canva-bild.php`, `assets/canva-bild.js`): Hier geht das Startbild in voller Größe an Canva. Der Editor bleibt offen. Die Rückkehr-Seite meldet sich per `BroadcastChannel` bei seinem Tab, der das Bild holt und einsetzt. Antwortet er nicht, öffnet sie den gespeicherten Inhalt mit `?ekg_canva_bild=…`. Voriges wird nie gelöscht, weil es noch online stehen kann. Copyright, Alternativtext und Fokuspunkt kommen vom Startbild oder vom vorigen Stand.

Verbinden und gestalten darf, wer Inhalte bearbeitet und Bilder hochlädt, also auch die Redaktion.

Canva wird **pro Person** verbunden. Canva-Bearbeitungslinks gelten nämlich nur für das Konto, das das Design angelegt hat. Die Designs landen in den „Projekten“ dieser Person in Canva. Die Links gelten 30 Tage. Danach legt „In Canva gestalten“ ein neues Design an.

Einrichtung, einmalig, etwa 20 Minuten (Stand Dezember 2026, nach der [Anleitung von Canva](https://www.canva.dev/docs/connect/creating-integrations/); einzelne deutsche Bezeichnungen können abweichen):
1. Unter [canva.com/developers/apps](https://www.canva.com/developers/apps) mit dem Canva-Konto anmelden und **„App erstellen“** wählen. Verlangt Canva dabei die Zwei-Faktor-Anmeldung, zuerst im Canva-Konto einschalten.
2. Bei „Wie wird deine App auf Canva zugreifen?“ **„Nutzer melden sich bei Canva an“** wählen. „Canva-APIs ohne Benutzeranmeldung verwenden“ passt nicht zu diesem Plugin und wird nach Verbrauch abgerechnet. Die Auswahl lässt sich später nicht mehr ändern.
3. **App-Name** eintragen, höchstens 18 Zeichen, z. B. „Gemeinde-Website“.
4. Bei der Frage, wer die App nutzen darf, **„Alle auf Canva“ (Anyone on Canva)** wählen. Eine App nur für das eigene Team gibt es nur mit Canva Enterprise. Dann die App erstellen.
5. Links **„Outside Canva“** öffnen und auf **„Start integrating“** klicken. Erst danach erscheinen die folgenden Abschnitte. **„Canva REST APIs“** muss eingeschaltet sein.
6. **Credentials:** Client-ID kopieren und das Client-Secret erzeugen. Das Secret wird nur einmal angezeigt. Beides in WordPress unter Einstellungen → Social Media bei „Canva“ eintragen und speichern.
7. **Scopes** anhaken:
   - `design:content`: Lesen und Schreiben
   - `design:meta`: Lesen
   - `asset`: Lesen und Schreiben
   - `profile`: Lesen
8. **Redirect URLs:** Bei „URL 1“ die Weiterleitungs-URL aus WordPress eintragen: `https://ihre-gemeinde.de/wp-json/ekg-social/v1/canva/oauth`.
9. **Return navigation** einschalten und die Rückkehr-URL aus WordPress eintragen: `https://ihre-gemeinde.de/wp-json/ekg-social/v1/canva/rueckkehr`.
10. In WordPress **„Mit Canva verbinden“** klicken, entweder in den Einstellungen oder im Editor beim Beitragsbild.

Zieht die Website auf eine andere Adresse um, müssen die beiden URLs aus Schritt 8 und 9 bei Canva angepasst werden.

**Offene Frage zur Freigabe:** Zum Verbinden des eigenen Kontos muss die App nicht bei Canva zur Prüfung eingereicht werden. Ob auch andere aus dem Team sie ohne diese Prüfung nutzen können, geht aus der Canva-Dokumentation nicht hervor. Wenn andere beim Verbinden abgewiesen werden, gibt es zwei Wege: die App bei Canva zur Prüfung einreichen (vorher die lokale Test-URL entfernen) oder in WordPress mit dem gemeinsamen Canva-Zugang der Gemeinde verbinden.

Grenzen: Ein Design je Kanal und Beitrag, bei Beitragsbildern und Bildern im Text beliebig viele. Exportiert wird nur die erste Seite. Premium-Elemente, für die die Lizenz fehlt, lassen den Export scheitern. Mit dem Nonprofit-Konto ist das selten. Canva erlaubt pro Person 20 Design-Anlagen pro Minute und 500 Exporte pro Tag, für 1–2 Posts pro Woche mehr als genug.

## 7. Termine in der Google-Suche (schema.org)

Das Plugin `ekg-termine` legt den Inhaltstyp **Termine** an (`/termine/…`) mit dem Kasten „Termin“ im Editor: Beginn, Ende, Ort, Adresse, Eintritt, Abgesagt. Auf jeder Terminseite steht im `<head>` ein JSON-LD-Block `schema.org/Event` mit Name, Beginn, Ende, Ort und Adresse, Veranstalter, Beschreibung, Bild und Eintritt. Bei „Abgesagt“ wird `EventCancelled` gesetzt.

Der Block erscheint nur, wenn **Beginn, Ort und Stadt** ausgefüllt sind. Ohne diese Angaben lehnt Google ihn ab. Prüfen lässt sich das mit dem [Test für Rich-Suchergebnisse](https://search.google.com/test/rich-results). Ob und wann Google den Termin hervorhebt, entscheidet Google. Gottesdienste als Serie sind ein Fall für später: Jeder Termin wird einzeln ausgegeben.

## 8. Was der Prototyp (noch) nicht kann

- Auf die Minute genau senden. Geplantes geht beim ersten Seitenaufruf nach dem Zeitpunkt hinaus (WP-Cron), spätestens 12 Stunden danach, sonst gar nicht. Genauer wird es, wenn ein Dienst alle 5 bis 15 Minuten `/wp-cron.php` aufruft.
- KI-Texte und Statistik sind nur mit nachgebauten Antworten von Meta geprüft, die KI selbst mit erfundenen Beispielen.
- Mehrere Bilder (Karussell) und Videos/Reels.
- Einbettung ins Block-Theme: Die beiden Plugins sind eigenständig. Das spätere Theme kann den Termine-Typ übernehmen oder erweitern (Hervorheben, Kalenderfilter, Kalender-Abo).
- **Getestet** (24.12.2026, WordPress 7.2 mit SQLite, Chromium): Aktivieren, Einstellungsseite mit Wahl des Standard-Hintergrunds, Seitenleiste mit Fokuspunkt, Vorschauen und Instagram-Live-Vorschau (aktualisiert sich bei Textänderung), Hintergrund aus der Mediathek, Formatfilter in Mediathek-Raster, -Liste und Bildauswahl-Fenster, Instagram-Bilder in allen drei Farben und beiden Formaten auch ohne Foto, Testmodus-Teilen an alle drei Kanäle, Event-JSON-LD, Weiterleitung zur Canva-Anmeldung, Abweisen einer gefälschten Canva-Rückkehr. Dazu 30 automatische Kurztests. **Nicht getestet**: echte Aufrufe bei Meta, Google und Canva, denn dafür braucht es die Zugänge der Gemeinde und eine öffentlich erreichbare Website.

## 9. Installation

1. Die Ordner `ekg-social` und `ekg-termine` nach `wp-content/plugins/` kopieren.
2. Unter Plugins beide aktivieren. Danach einmal Einstellungen → Permalinks speichern, falls `/termine/` nicht gleich funktioniert.
3. Einstellungen → Social Media: zuerst im Testmodus ausprobieren, dann wie in Abschnitt 4 bis 6 die Konten verbinden.

Voraussetzungen: WordPress 6.5 oder neuer, PHP 8.1 oder neuer mit `sodium` und GD oder Imagick (bei üblichen Hostern vorhanden).
