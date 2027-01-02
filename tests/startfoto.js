// Kirche und Personen auf der Startseite: Formular unter Gemeinde > Einrichtung, Copyright-Pflicht, Ansicht.
// Braucht admin/admin, die Beispieldaten und wp im Pfad (oder WP=anderer Befehl). Stellt die Einstellung danach wieder her.
// Aufruf: NODE_PATH=$(npm root -g) node tests/startfoto.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const d = JSON.parse(wp(`$b = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'ekg_copyright' ) )[0]; $g = wp_insert_term( 'Probeamt', 'funktion' )['term_id']; $p = array(); foreach ( array( 'Probe Eins', 'Probe Zwei' ) as $n ) { $i = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => $n, 'post_content' => 'Text' ) ); wp_set_object_terms( $i, 'kirchengemeinde', 'bereich' ); wp_set_object_terms( $i, $g, 'funktion' ); set_post_thumbnail( $i, $b ); update_post_meta( $i, 'ekg_einwilligung', true ); update_post_meta( $i, 'ekg_aufgabe', 'Vorsitz im Kirchengemeinderat' ); $p[] = $i; } $alt = get_option( 'ekg_startfoto' ); delete_option( 'ekg_startfoto' ); echo wp_json_encode( array( 'bild' => $b, 'gruppe' => $g, 'personen' => $p, 'alt' => base64_encode( serialize( $alt ) ), 'copyright' => base64_encode( get_post_meta( $b, 'ekg_copyright', true ) ) ) );`).split('\n').pop());
  const copyright = (an) => wp(`update_post_meta( ${d.bild}, 'ekg_copyright', ${an ? `base64_decode( '${d.copyright}' )` : "''"} );`);
  const b = await chromium.launch(); const s = await (await b.newContext({ viewport: { width: 1360, height: 1000 }, locale: 'de-DE', reducedMotion: 'reduce' })).newPage(); s.setDefaultTimeout(10000);
  const js = []; s.on('pageerror', (e) => js.push(e.message));
  try {
    await s.goto(basis + '/'); ok(!(await s.locator('.startfoto').count()), 'ohne Auswahl unsichtbar');
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', process.env.EKG_PASS || 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    const einrichtung = basis + '/wp-admin/admin.php?page=ekg-einrichtung', speichern = () => Promise.all([s.waitForURL(/ekg_hinweis/), s.getByRole('button', { name: 'Startseite speichern' }).click()]);
    copyright(false); await s.goto(einrichtung); await s.locator('#sf-foto').evaluate((e, id) => { e.value = id; }, d.bild); await s.selectOption('#sf-funktion', String(d.gruppe)); await speichern();
    ok(/Copyright fehlt/.test(await s.locator('.notice-error').first().innerText()) && await s.inputValue('#sf-foto') === '0' && await s.inputValue('#sf-funktion') === String(d.gruppe), 'ohne Copyright nicht übernommen, Rest gespeichert');
    copyright(true); await s.click('#sf-waehlen'); const fenster = s.locator('.media-modal:visible'); const reiter = fenster.getByRole('tab', { name: /Mediathek|Media Library/ }); if (await reiter.count()) await reiter.click();
    await fenster.locator(`li.attachment[data-id="${d.bild}"]`).click(); await fenster.locator('.media-button-select').click();
    ok(await s.inputValue('#sf-foto') === String(d.bild) && await s.isVisible('#sf-bild'), 'Foto in der Mediathek gewählt');
    await s.fill('#sf-text', 'Unsere Kirche'); await s.selectOption('#sf-seite', { index: 1 }); await speichern(); await s.locator('#startfoto').scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/startfoto-einrichtung.png` });
    for (const [name, w] of [['rechner', 1360], ['tablet', 768], ['schmal', 320]]) {
      await s.setViewportSize({ width: w, height: 900 }); await s.goto(basis + '/'); await s.locator('.startfoto').scrollIntoViewIfNeeded();
      ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name}: nichts ragt heraus`);
      const m = await s.locator('.startfoto>li').evaluateAll((l) => l.map((e) => { const r = e.getBoundingClientRect(); return [r.top, r.height, e.querySelector('.bild').getBoundingClientRect().height].map(Math.round); }));
      ok(m.length === 3 && m[1][0] === m[2][0] && m[1][2] === m[2][2] && (w > 900) === (m[0][0] === m[1][0]), `${name}: Personen gleich hoch nebeneinander`, m);
      await s.locator('.wp-block-ekg-startfoto').screenshot({ path: `${ziel}/startfoto-${name}.png` });
    }
    await s.locator('.startfoto .mensch').first().click({ position: { x: 30, y: 60 } }); await s.waitForURL(/person\/probe-eins/); ok(true, 'Tipp aufs Foto öffnet die Person');
    ok(!js.length, 'keine Skriptfehler', js);
  } catch (e) { ok(false, 'abgebrochen', e.message); await s.screenshot({ path: `${ziel}/startfoto-abbruch.png` }); }
  await b.close(); copyright(true);
  wp(`foreach ( array( ${d.personen} ) as $i ) { wp_delete_post( $i, true ); } wp_delete_term( ${d.gruppe}, 'funktion' ); $alt = unserialize( base64_decode( '${d.alt}' ) ); false === $alt ? delete_option( 'ekg_startfoto' ) : update_option( 'ekg_startfoto', $alt );`);
  console.log(f ? `${f} Fehler` : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
