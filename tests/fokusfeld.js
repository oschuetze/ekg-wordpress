// Fokuspunkt in der Mediathek: klicken, ziehen, Tastatur, Handy, „Medien bearbeiten“ und Abgleich mit der Seitenleiste „Teilen“.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/fokusfeld.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const id = +wp(`echo get_posts( array( 'post_type' => 'attachment', 'title' => 'Krippenspiel', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids' ) )[0];`);
  const punkt = () => wp(`echo implode( ',', EKG_Social_Images::focus( ${id} ) );`), nah = (ist, x, y) => { const [a, b] = ist.split(',').map(Number); return Math.abs(a - x) < 0.02 && Math.abs(b - y) < 0.02; };
  const copyright = wp(`echo get_post_meta( ${id}, 'ekg_copyright', true );`);
  wp(`delete_post_meta( ${id}, 'ekg_fokus' );`);
  let beitrag = 0;
  const b = await chromium.launch(); const k = await b.newContext({ viewport: { width: 1360, height: 1000 }, deviceScaleFactor: 2, locale: 'de-DE', reducedMotion: 'reduce' }); const s = await k.newPage();
  const js = []; s.on('pageerror', (e) => js.push(e.message)); s.setDefaultTimeout(15000);
  const bild = (n) => s.screenshot({ path: `${ziel}/fokusfeld-${n}.png` });
  const gespeichert = (tun, seite = s) => Promise.all([seite.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('save-attachment-compat')), tun()]);
  const stelle = async (feld, x, y) => { await feld.locator('.ekg-fokus-bild').scrollIntoViewIfNeeded(); const r = await feld.locator('.ekg-fokus-bild').boundingBox(); return [r.x + r.width * x, r.y + r.height * y]; };
  try {
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(`${basis}/wp-admin/upload.php?item=${id}`); const feld = s.locator('.ekg-fokus'); await feld.waitFor();
    await feld.locator('img').evaluate((i) => i.decode()); ok(await feld.locator('.ekg-fokus-ausschnitt').count() === 4, 'vier Ausschnitte');
    const vorher = await feld.locator('.ekg-fokus-ausschnitt').nth(1).evaluate((e) => e.style.backgroundPosition);
    let p = await stelle(feld, 0.2, 0.3); await gespeichert(() => s.mouse.click(...p)); ok(nah(punkt(), 0.2, 0.3), 'Klick speichert', punkt());
    ok(vorher !== await feld.locator('.ekg-fokus-ausschnitt').nth(1).evaluate((e) => e.style.backgroundPosition), 'Vorschau folgt dem Punkt');
    const imBrowser = await feld.locator('.ekg-fokus-ausschnitt').evaluateAll((a) => a.map((e) => e.style.backgroundPosition.split(' ').map((n) => Math.round(parseFloat(n))).join()));
    await bild('mediathek');
    await s.reload(); await feld.waitFor(); const vomServer = await feld.locator('.ekg-fokus-ausschnitt').evaluateAll((a) => a.map((e) => e.style.backgroundPosition.split(' ').map((n) => Math.round(parseFloat(n))).join()));
    ok(imBrowser.join(';') === vomServer.join(';') && nah((await feld.locator('.ekg-fokus-punkt').evaluate((e) => e.style.left + ',' + e.style.top)).replace(/(\d+)%/g, (_, n) => n / 100), 0.2, 0.3), 'nach dem Neuladen gleich, Browser und Server rechnen gleich', [imBrowser, vomServer]);
    p = await stelle(feld, 0.4, 0.4); const q = await stelle(feld, 0.8, 0.6); await s.mouse.move(...p); await s.mouse.down(); await s.mouse.move(...q, { steps: 5 }); await gespeichert(() => s.mouse.up()); ok(nah(punkt(), 0.8, 0.6), 'Ziehen speichert', punkt());
    await feld.getByLabel('Von links').focus(); await gespeichert(async () => { for (let i = 0; i < 5; i++) await s.keyboard.press('ArrowDown'); }); ok(nah(punkt(), 0.75, 0.6), 'Pfeiltasten im Zahlenfeld', punkt());
    ok(await feld.getByLabel('Von links').evaluate((e) => e === document.activeElement), 'Tastaturfokus bleibt im Feld');
    // Inzwischen anderswo geändert: Das Copyright zu speichern darf den Punkt nicht zurücksetzen.
    await s.reload(); await feld.waitFor(); wp(`update_post_meta( ${id}, 'ekg_fokus', array( 'x' => 0.1, 'y' => 0.1 ) );`);
    await gespeichert(async () => { await s.locator('[id$="-ekg_copyright"]').fill('Beispielfoto: Test'); await s.keyboard.press('Tab'); }); ok(nah(punkt(), 0.1, 0.1), 'Copyright speichern lässt den Punkt stehen', punkt());

    await s.goto(`${basis}/wp-admin/post.php?post=${id}&action=edit`); await feld.waitFor(); await feld.locator('img').evaluate((i) => i.decode()); p = await stelle(feld, 0.6, 0.25); await s.mouse.click(...p); await bild('einzelseite');
    await s.click('#publish'); await s.waitForURL(/message=/); ok(nah(punkt(), 0.6, 0.25), '„Medien bearbeiten“ speichert mit „Aktualisieren“', punkt());

    // Seitenleiste „Teilen“ und Auswahlfenster im selben Editor
    beitrag = +wp(`$i = wp_insert_post( array( 'post_title' => 'Test: Fokusfeld', 'post_status' => 'draft' ) ); set_post_thumbnail( $i, ${id} ); echo $i;`);
    await s.goto(`${basis}/wp-admin/post.php?post=${beitrag}&action=edit`); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await s.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'ekg-social/ekg-social-sidebar'); });
    const leiste = s.locator('.ekg-social'), links = leiste.locator('.components-focal-point-picker-control input').first(); await links.waitFor(); await s.waitForFunction(() => document.querySelector('.ekg-social .components-focal-point-picker-control input').value === '60'); ok(true, 'Seitenleiste zeigt den Punkt aus der Mediathek');
    await leiste.getByRole('button', { name: /^Anderes Bild/ }).click(); const fenster = s.locator('.media-modal:visible'); await fenster.getByRole('tab', { name: 'Mediathek' }).click(); await fenster.locator(`.attachment[data-id="${id}"]`).waitFor();
    if (!await fenster.locator('.ekg-fokus').count()) await fenster.locator(`.attachment[data-id="${id}"]`).click();
    const imFenster = fenster.locator('.ekg-fokus'); await imFenster.waitFor(); await imFenster.locator('img').evaluate((i) => i.decode()); p = await stelle(imFenster, 0.3, 0.7); await gespeichert(() => s.mouse.click(...p)); ok(nah(punkt(), 0.3, 0.7), 'Auswahlfenster speichert', punkt()); await bild('auswahlfenster');
    await s.keyboard.press('Escape'); await s.waitForTimeout(500); ok(Math.abs(+await links.inputValue() - 30) < 2, 'Seitenleiste übernimmt die Änderung', await links.inputValue());
    await links.fill('90'); await links.blur(); await s.waitForTimeout(2500); ok(nah(punkt(), 0.9, 0.7), 'Seitenleiste speichert', punkt());
    await leiste.getByRole('button', { name: /^Anderes Bild/ }).click(); await fenster.getByRole('tab', { name: 'Mediathek' }).click(); await fenster.locator(`.attachment[data-id="${id}"]`).waitFor(); if (!await imFenster.count()) await fenster.locator(`.attachment[data-id="${id}"]`).click(); await imFenster.waitFor();
    ok(Math.abs(+await imFenster.getByLabel('Von links').inputValue() - 90) < 2, 'Auswahlfenster zeigt den Stand der Seitenleiste', await imFenster.getByLabel('Von links').inputValue());

    // Handy: antippen setzt, blättern nicht
    const h = await b.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 2, storageState: await k.storageState() }), t = await h.newPage(); t.on('pageerror', (e) => js.push(e.message));
    await t.goto(`${basis}/wp-admin/upload.php?item=${id}`); const klein = t.locator('.ekg-fokus'); await klein.waitFor(); await klein.locator('img').evaluate((i) => i.decode()); p = await stelle(klein, 0.5, 0.2);
    const c = await h.newCDPSession(t); await c.send('Input.synthesizeScrollGesture', { x: p[0], y: p[1], yDistance: -120, gestureSourceType: 'touch' }); await t.waitForTimeout(800); ok(nah(punkt(), 0.9, 0.7), 'Blättern mit dem Finger verstellt nichts', punkt());
    p = await stelle(klein, 0.5, 0.2); await gespeichert(() => t.touchscreen.tap(...p), t); ok(nah(punkt(), 0.5, 0.2), 'Antippen speichert', punkt());
    const r = await klein.boundingBox(); ok(r.x >= 0 && r.x + r.width <= 390, 'passt aufs Handy', r); await t.screenshot({ path: `${ziel}/fokusfeld-handy.png` });
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await bild('fehler'); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  wp(`delete_post_meta( ${id}, 'ekg_fokus' ); update_post_meta( ${id}, 'ekg_copyright', ${JSON.stringify(copyright).replace(/\$/g, '\\$')} ); if ( ${beitrag} ) { wp_delete_post( ${beitrag}, true ); }`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
