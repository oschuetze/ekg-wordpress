// Social Media mit KI im Browser: Texte in der Seitenleiste, Wochenvorschlag prüfen und freigeben, „Was kommt an?“. Die KI ist nachgebaut.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und den Testmodus. Leert die Liste der Sendungen. Aufruf: NODE_PATH=$(npm root -g) node tests/social-ki.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const weg = () => wp(`global $wpdb; $wpdb->query( 'DELETE FROM ' . EKG_Social_Planung::tabelle() ); foreach ( get_posts( array( 'post_type' => array( 'veranstaltung', 'ekg_social_beitrag' ), 'numberposts' => -1, 'post_status' => array( 'any', 'trash' ), 's' => 'KI-Browsertest' ) ) as $p ) { wp_delete_post( $p->ID, true ); } foreach ( array( 'ekg_social_woche_lauf', 'ekg_social_woche', 'ekg_social_statistik', 'ekg_social_woche_sperre' ) as $o ) { delete_option( $o ); }`);
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  weg(); const kiVorher = wp(`echo base64_encode( serialize( get_option( 'ekg_ki' ) ) ); update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'test' ) ) );`);
  // Vorschlag ohne KI erzeugen, den Link aus der Mail lesen
  const [termin, schluessel] = wp(`$b = wp_date( 'Y-m-d', time() + 9 * DAY_IN_SECONDS ) . 'T19:00'; $foto = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0;
    $t = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'KI-Browsertest [Singen]', 'post_content' => '<p>Wir singen gemeinsam bekannte Lieder. Alle sind eingeladen, Vorkenntnisse braucht niemand.</p>', 'meta_input' => array( 'ekg_beginn' => $b, 'ekg_ort' => 'Saal' ) ) ); set_post_thumbnail( $t, $foto );
    update_option( 'ekg_social_woche', array( 'mails' => array( 'buero@example.org' ), 'an' => true, 'tag' => 1, 'zeit' => '09:00', 'seit' => time() ) );
    update_option( 'ekg_social_woche_lauf', array( 'stand' => 'texte', 'hand' => true, 'ohne_ki' => true, 'beginn_am' => time(), 'grund' => 'Alle können kommen.', 'kandidat' => array( 'id' => $t, 'beginn' => $b, 'ende' => '', 'ort' => 'Saal' ) ) );
    add_filter( 'pre_wp_mail', static function ( $x, $m ) use ( $t ) { preg_match( '/social-vorschlag=([a-f0-9]{40})/', $m['message'], $s ); echo $t, ' ', $s[1]; return true; }, 10, 2 ); EKG_Social_Woche::arbeiten(); wp_clear_scheduled_hook( EKG_Social_Woche::HAKEN );`).split(' ');
  const b = await chromium.launch(); const kontext = async (o = {}) => b.newContext({ viewport: { width: 1360, height: 1100 }, locale: 'de-DE', timezoneId: 'Europe/Berlin', reducedMotion: 'reduce', ...o });
  const js = []; const neu = async (o) => { const s = await (await kontext(o)).newPage(); s.on('pageerror', (e) => js.push(e.message)); s.setDefaultTimeout(15000); return s; };
  const breit = (s) => s.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  try {
    /* Prüfseite, ohne Anmeldung am Handy */
    const h = await neu({ viewport: { width: 390, height: 844 } }); const link = `${basis}/?social-vorschlag=${schluessel}`;
    const a = await h.goto(link); const kopf = a.headers(); ok(a.status() === 200 && /no-store|no-cache/.test(kopf['cache-control']) && kopf['x-robots-tag'] === 'noindex' && kopf['referrer-policy'] === 'no-referrer', 'Link öffnet sich ohne Anmeldung, nicht in Suchmaschinen', kopf);
    ok(/Vorschlag für Social Media/.test(await h.innerText('h1')) && (await h.locator('.ekg-woche textarea').count()) === 3, 'Texte für drei Kanäle'); ok(await breit(h), 'passt aufs Handy');
    ok((await h.locator('.motive img').count()) === 2 && await h.locator('.motive img').evaluateAll((x) => x.every((i) => i.complete && i.naturalWidth === 1080) && x[0].src !== x[1].src), 'zwei Bilder zur Wahl');
    ok(/KI-Browsertest \[Singen\]/.test(await h.getByLabel('Text für Facebook').inputValue()), 'eckige Klammern bleiben'); await h.screenshot({ path: `${ziel}/woche-handy.png`, fullPage: true });
    ok((await h.locator('.ekg-woche :is(input,textarea,select):not([type=hidden])').evaluateAll((x) => x.filter((e) => !e.labels.length).length)) === 0, 'jedes Feld ist beschriftet');
    for (const n of ['Facebook', 'Instagram', 'Google-Profil']) { await h.getByLabel(`Auf ${n} veröffentlichen`).uncheck(); } await h.getByRole('button', { name: 'Freigeben und einplanen' }).click(); ok(/mindestens einen Kanal/.test(await h.locator('[role=alert]').innerText()), 'ohne Kanal: Fehlermeldung');
    await h.getByLabel('Auf Instagram veröffentlichen').check(); await h.getByLabel('Text für Instagram').fill('Singt mit! "Alle" [zusammen]'); await h.getByLabel('Ohne Foto').check(); await h.getByLabel('Uhrzeit').selectOption('18:30'); await h.getByRole('button', { name: 'Freigeben und einplanen' }).click();
    ok(/Eingeplant/.test(await h.innerText('h1')) && /18:30 Uhr auf Instagram/.test(await h.innerText('main')), 'freigegeben und eingeplant', await h.innerText('main')); await h.screenshot({ path: `${ziel}/woche-fertig.png`, fullPage: true });
    const gespeichert = JSON.parse(wp(`$p = EKG_Social_Planung::liste( array( 'geplant' ) )[0]; echo wp_json_encode( EKG_Social_Vorschlag::effektiv( get_post( $p->post_id ) ) + array( 'k' => $p->kanaele ) );`)); ok(gespeichert.instagram.text === 'Singt mit! "Alle" [zusammen]' && gespeichert.bild_id === 0 && gespeichert.k.join() === 'instagram', 'Änderungen gelten', gespeichert);
    await h.getByRole('button', { name: /Planung zurückziehen/ }).click(); ok(/Vorschlag/.test(await h.innerText('h1')) && (await h.getByLabel('Text für Instagram').inputValue()) === 'Singt mit! "Alle" [zusammen]', 'zurückgezogen, Änderungen bleiben');
    const d = await neu(); await d.goto(link); await d.screenshot({ path: `${ziel}/woche.png`, fullPage: true });

    /* Verwaltung */
    const s = await neu(); await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    ok(/wartet auf Freigabe/.test(await s.innerText('#wpbody-content')), 'Dashboard nennt den wartenden Vorschlag');
    await s.goto(`${basis}/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-woche`); ok(/KI-Browsertest .* wartet auf Freigabe/.test(await s.innerText('.wrap')), 'Seite „Wochenvorschlag“ zeigt den Stand'); await s.screenshot({ path: `${ziel}/woche-verwaltung.png`, fullPage: true });
    await s.getByLabel('Mail an').fill('buero@example.org\nkaputt'); await s.getByRole('button', { name: 'Speichern' }).click(); ok(/ungültig/.test(await s.innerText('.wrap')) && (await s.getByLabel('Mail an').inputValue()) === 'buero@example.org', 'falsche Mailadresse wird gemeldet');
    await h.reload(); await h.getByRole('button', { name: 'Diese Woche auslassen' }).click(); ok(/ausgelassen/i.test(await h.innerText('h1')), 'ausgelassen');

    wp(`$b = array(); foreach ( array( array( 'Nacht der Lichter', 412, 268, 31, 4, 9 ), array( 'Neue Konfirmandengruppe', 205, 140, 12, 1, 2 ), array( 'Kleidersammlung', 98, 71, 5, 0, 0 ) ) as $i => $x ) { $b["instagram:$i"] = array( 'id' => "$i", 'url' => 'https://www.instagram.com/p/' . $i . '/', 'zeit' => strtotime( wp_date( 'Y-m-01' ) ) + 12 * HOUR_IN_SECONDS, 'text' => $x[0], 'kanal' => 'instagram', 'gesehen' => $x[1], 'erreicht' => $x[2], 'gefaellt' => $x[3], 'kommentare' => $x[4], 'geteilt' => $x[5], 'gespeichert' => 1 ); } update_option( 'ekg_social_statistik', array( 'stand' => time(), 'fehler' => array(), 'beitraege' => $b ) );`);
    await s.goto(`${basis}/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-statistik`); ok(/Gesehen\s*715/.test(await s.innerText('.ekg-st-kacheln')) && /Nacht der Lichter/.test(await s.locator('.ekg-st tbody tr').first().innerText()), 'Monatsübersicht mit Summe, das Beste zuerst', await s.innerText('.wrap')); await s.screenshot({ path: `${ziel}/statistik.png`, fullPage: true });
    await s.setViewportSize({ width: 390, height: 844 }); ok(await breit(s), 'Übersicht passt aufs Handy'); await s.screenshot({ path: `${ziel}/statistik-handy.png`, fullPage: true }); await s.setViewportSize({ width: 1360, height: 1100 });
    await s.getByRole('link', { name: /^←/ }).click(); ok(/nichts erschienen/.test(await s.innerText('.wrap')), 'Vormonat leer');

    /* Seitenleiste im Editor */
    let fragen = 0; const gesendet = []; await s.route(/ki-texte/, async (r) => { if (r.request().method() === 'POST') { gesendet.push(r.request().postDataJSON()); return r.fulfill({ json: { stand: 'laeuft' } }); } return r.fulfill({ json: ++fragen < 2 ? { stand: 'laeuft' } : { stand: 'fertig', texte: { facebook: 'KI Facebook', instagram: 'KI Instagram', google: 'KI Google' }, bild_titel: 'KI Titel', hinweise: ['Diese Zahl steht nicht in der Vorlage: 99.'] } }); });
    await s.goto(`${basis}/wp-admin/post.php?post=${termin}&action=edit`); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await s.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    await s.locator('.ekg-social-einstieg').getByRole('button').click(); const l = s.locator('.ekg-social'); await l.waitFor(); await l.getByRole('button', { name: 'Instagram', exact: true }).click(); await l.getByLabel('Titel im Bild').fill('Mein Titel');
    await l.getByRole('button', { name: 'Texte schreiben lassen' }).click(); ok(await l.getByRole('button', { name: 'Die KI schreibt …' }).isDisabled(), 'während die KI schreibt, ist der Knopf gesperrt'); await l.getByText('Bitte prüfen:').waitFor();
    ok(gesendet[0].titel === 'KI-Browsertest [Singen]' && /Saal$/.test(gesendet[0].termin) && /termine/.test(gesendet[0].link), 'Titel, Termin und Link gehen mit', gesendet); const text = l.locator('.is-opened').filter({ hasText: 'Titel im Bild' }).getByLabel('Text', { exact: true });
    ok((await text.inputValue()) === 'KI Instagram' && (await l.getByLabel('Titel im Bild').inputValue()) === 'KI Titel', 'Texte stehen bei den Kanälen'); await s.locator('.ekg-social-ki').scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/ki-texte.png` });
    await l.getByRole('button', { name: 'Rückgängig' }).click(); ok((await l.getByLabel('Titel im Bild').inputValue()) === 'Mein Titel' && /KI-Browsertest/.test(await text.inputValue()), 'Rückgängig stellt den alten Stand her');
    ok(js.length === 0, 'keine Skriptfehler', js);
  } catch (e) { f++; console.log('FEHLER Abbruch', e.message); } finally { await b.close(); weg(); wp(`$x = unserialize( base64_decode( '${kiVorher}' ) ); false === $x ? delete_option( 'ekg_ki' ) : update_option( 'ekg_ki', $x );`); }
  console.log(f ? `${f} FEHLER` : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})();
