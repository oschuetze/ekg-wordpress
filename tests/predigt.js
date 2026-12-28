// Predigt prüfen über den Link, Anzeige beim Gottesdienst, Transkript nur für Angemeldete, Untertiteldatei hochladen. Alle Texte sind erfunden, es wird keine KI gebraucht.
// Braucht wp im Pfad (oder WP=anderer Befehl) und das Konto admin (Passwort EKG_PASS, sonst „admin“). Aufruf: NODE_PATH=$(npm root -g) node tests/predigt.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const [video, termin, schluessel, adresse] = wp(`foreach ( get_posts( array( 'post_type' => array( 'veranstaltung', 'ekg_social_beitrag' ), 'numberposts' => -1, 'post_status' => 'any', 's' => 'Probe-Predigt' ) ) as $p ) { wp_delete_post( $p->ID, true ); }
    $alt = ekg_video_finden( 'ttttttttttt' ); if ( $alt ) { ekg_video_loeschen( $alt ); } delete_option( 'ekg_ki' );
    $t = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'Probe-Predigt Gottesdienst' ) ); update_post_meta( $t, 'ekg_beginn', '2026-09-13T10:00' ); wp_set_object_terms( $t, 'gottesdienst', 'terminart' );
    $v = ekg_video_speichern( 'ttttttttttt', array( 'titel' => 'Predigt 13.09.2026 - Markus 4,26-29 - Probe-Predigt vom Wachsen', 'zeit' => strtotime( '2026-09-13 12:00' ) ) ); ekg_video_verknuepfen( $v, $t, '2026-09-13', 'hand' );
    update_post_meta( $v, 'ekg_transkript', '[00:05] Es war einmal <img src=x onerror=alert(1)> ein Gärtner' . "\\n" . '[00:50] und er wartete' ); $s = str_repeat( 'ab', 20 );
    $p = ekg_predigt_setzen( $v, array( 'stand' => 'wartet', 'zusammenfassung' => 'Wir warten "wie" ein Gärtner -- [youtube] auf den Samen.', 'punkte' => array( 'Warten', 'Wachsen', 'Ernten' ), 'instagram' => 'Schaut rein.', 'schluessel' => hash( 'sha256', $s ), 'bis' => time() + 9999 ) );
    ekg_predigt_setzen( $v, array( 'karten' => array( 'standard' => ekg_predigt_karte( $v, $p, 'standard' ) ) ) ); echo "$v,$t,$v-$s," . get_permalink( $t );`).split(',');
  const b = await chromium.launch(); const js = [];
  const neu = async (breite = 1280) => { const s = await (await b.newContext({ viewport: { width: breite, height: 900 }, locale: 'de-DE' })).newPage(); s.on('pageerror', (e) => js.push(e.message)); s.on('dialog', (d) => { js.push('Dialog'); d.dismiss(); }); return s; };
  const s = await neu(); s.setDefaultTimeout(10000);
  let r = await s.goto(`${basis}/?predigt-pruefen=${video}-${'0'.repeat(40)}`); ok((await s.textContent('h1')).includes('gilt nicht mehr') && !(await s.locator('form.ekg-predigt-formular').count()), 'falscher Schlüssel zeigt nichts');
  r = await s.goto(`${basis}/?predigt-pruefen=${schluessel}`); const kopf = r.headers();
  ok(/no-store|no-cache/.test(kopf['cache-control']) && kopf['x-robots-tag'] === 'noindex' && kopf['referrer-policy'] === 'no-referrer', 'Link wird nicht gespeichert, gefunden oder weitergegeben', kopf);
  ok(await s.inputValue('#p-text') === 'Wir warten "wie" ein Gärtner -- [youtube] auf den Samen.', 'Text kommt unverändert ins Formular', await s.inputValue('#p-text'));
  await s.screenshot({ path: `${ziel}/predigt-pruefen.png`, fullPage: true });
  const h = await neu(390); await h.goto(`${basis}/?predigt-pruefen=${schluessel}`); ok(await h.evaluate(() => document.documentElement.scrollWidth) <= 390, 'passt aufs Handy');
  await h.goto(adresse); ok(!(await h.content()).includes('ekg-predigt') && !(await h.content()).includes('ekg-transkript'), 'vor der Freigabe steht beim Gottesdienst nichts');
  await s.click('button[value=ja]'); ok(await s.locator('form.ekg-predigt-formular').count() === 1, 'ohne Bildwahl geht es nicht weiter');
  await s.fill('#p-text', 'Wir warten geduldig wie ein Gärtner auf den Samen.'); ok(await s.inputValue('#p-stelle') === 'Markus 4,26-29', 'Bibelstelle aus dem Videotitel vorgeschlagen'); await s.fill('#p-bibel', 'Erfundener Bibeltext zur Probe.'); await s.fill('#p-1', 'Reifen'); await s.check('input[value=standard]'); await s.click('button[value=ja]');
  await s.waitForSelector('text=Die Zusammenfassung ist jetzt online'); ok(true, 'freigegeben'); await s.click('text=Auf der Website ansehen');
  ok(s.url().startsWith(adresse) && (await s.textContent('.ekg-video .ekg-predigt')).includes('Wir warten geduldig') && !(await s.locator('.ekg-transkript').count()), 'Zusammenfassung beim Gottesdienst, für Gäste ohne Transkript', s.url());
  await s.click('.ekg-bibeltext summary'); ok(/Erfundener Bibeltext zur Probe/.test(await s.innerText('.ekg-bibeltext')) && /© 2016 Deutsche Bibelgesellschaft/.test(await s.innerText('.ekg-bibeltext')), 'eingefügter Bibeltext mit Copyright beim Gottesdienst');
  wp(`delete_post_meta( ${termin}, 'ekg_bibeltext' );`); await h.goto(adresse); await h.click('.ekg-bibeltext summary'); ok(/Lutherbibel 1912/.test(await h.innerText('.ekg-bibeltext')) && await h.locator('.ekg-bibeltext sup').count() === 4 && await h.evaluate(() => document.documentElement.scrollWidth) <= 390, 'ohne eigenen Text die Lutherbibel 1912, passt aufs Handy'); await h.screenshot({ path: `${ziel}/bibeltext-handy.png`, fullPage: true });
  await s.screenshot({ path: `${ziel}/predigt-gottesdienst.png`, fullPage: true });
  await s.goto(`${basis}/predigten/`); const e = s.locator('.ekg-video', { hasText: 'Probe-Predigt' }); await e.locator('.ekg-predigt summary').click(); ok(await e.locator('.ekg-predigt p').first().isVisible(), 'in der Videoliste zum Aufklappen');
  await s.screenshot({ path: `${ziel}/predigt-liste.png` });
  r = await s.request.get(`${basis}/wp-admin/admin-ajax.php?action=ekg_transkript&video=${video}`); ok(r.status() === 400 && !(await r.text()).includes('Gärtner'), 'Transkript ist ohne Anmeldung nicht abrufbar', r.status());
  await s.goto(`${basis}/wp-login.php`); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', process.env.EKG_PASS || 'admin'); await Promise.all([s.waitForURL(/wp-admin/), s.click('#wp-submit')]);
  await s.goto(adresse); ok(!(await s.content()).includes('er wartete'), 'Transkript steht nicht im Quelltext'); await s.click('.ekg-transkript summary'); await s.waitForSelector('.ekg-transkript .zeit');
  ok((await s.textContent('.ekg-transkript')).includes('<img src=x') && !(await s.locator('.ekg-transkript img').count()), 'Transkript aufgeklappt, HTML darin bleibt Text'); await s.screenshot({ path: `${ziel}/predigt-transkript.png`, fullPage: true });
  await s.goto(`${basis}/wp-admin/admin.php?page=ekg-youtube&video=${video}`); ok(await s.inputValue('#p-text') === 'Wir warten geduldig wie ein Gärtner auf den Samen.', 'Verwaltung zeigt den freigegebenen Text');
  await s.setInputFiles('#p-datei', { name: 'x.srt', mimeType: 'text/plain', buffer: Buffer.from('kein Untertitel') }); await s.click('button:has-text("Hochladen")'); ok((await s.textContent('.notice-error')).includes('keine Untertitel'), 'falsche Datei wird abgelehnt');
  await s.setInputFiles('#p-datei', { name: 'x.srt', mimeType: 'text/plain', buffer: Buffer.from('1\n00:00:01,000 --> 00:00:02,000\nNeuer Text\n') }); await s.click('button:has-text("Hochladen")'); await s.waitForSelector('.notice-success'); ok(wp(`echo get_post_meta( ${video}, 'ekg_transkript', true );`) === '[00:01] Neuer Text', 'Untertiteldatei ist gespeichert');
  await s.click('text=Von der Website nehmen'); await s.waitForSelector('.notice-success'); await h.goto(adresse); ok(!(await h.content()).includes('Wir warten geduldig'), 'von der Website genommen');
  const beitrag = wp(`echo ekg_predigt( ${video} )['social'];`); await s.goto(`${basis}/wp-admin/post.php?post=${beitrag}&action=edit`); await s.waitForTimeout(4000); ok(!js.length, 'keine Fehler im Browser, auch nicht beim vorbereiteten Beitrag', js); await s.screenshot({ path: `${ziel}/predigt-social.png` });
  wp(`wp_delete_post( ${beitrag}, true ); ekg_video_loeschen( ${video} ); wp_delete_post( ${termin}, true );`);
  await b.close(); console.log(f ? `${f} FEHLER` : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
