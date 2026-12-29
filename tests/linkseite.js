// Seite für den Link im Instagram-Profil: Ansicht, Links, Ausblenden in der Übersicht, Adresse in den Einstellungen.
// Braucht admin/admin, die Beispieldaten und wp im Pfad (oder WP=anderer Befehl). Leert die Liste der Sendungen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/linkseite.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const leeren = () => wp(`global $wpdb; $wpdb->query( 'DELETE FROM ' . EKG_Social_Planung::tabelle() );`);
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  leeren();
  const b = await chromium.launch(); const s = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'de-DE', reducedMotion: 'reduce' })).newPage();
  const js = []; s.on('pageerror', (e) => js.push(e.message)); s.setDefaultTimeout(15000);
  const breit = () => s.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  const laden = () => s.evaluate(async () => { for (const i of document.querySelectorAll('.ekg-insta img')) { i.loading = 'eager'; await i.decode().catch(() => {}); } });
  try {
    await s.goto(basis + '/instagram/'); ok(/Hier erscheint bald/.test(await s.innerText('main')) && await s.getByRole('link', { name: 'Alle Termine' }).count() >= 1, 'leer: Hinweis und Links'); await s.screenshot({ path: `${ziel}/linkseite-leer.png` });
    const n = +wp(`$i = 0; foreach ( get_posts( array( 'post_type' => array( 'post', 'veranstaltung' ), 'numberposts' => 7 ) ) as $p ) { EKG_Social_Planung::merken( $p->ID, array( 'instagram' => array( 'ok' => true, 'test' => false, 'url' => 'https://www.instagram.com/p/x/' ) ), array( 'instagram' => array( 'text' => 'Test' ) ) ); $i++; } echo $i;`);
    for (const [name, w, h] of [['handy', 390, 844], ['schmal', 320, 640], ['rechner', 1360, 1000]]) {
      await s.setViewportSize({ width: w, height: h }); await s.goto(basis + '/instagram/'); await laden();
      ok(await breit(), `${name}: nichts ragt heraus`); await s.screenshot({ path: `${ziel}/linkseite-${name}.png`, fullPage: true });
      const oben = await s.locator('.ekg-insta>li').evaluateAll((l) => l.filter((e) => Math.abs(e.offsetTop - l[0].offsetTop) < 2).length); ok(w > 1000 ? oben >= 3 : oben === 2, `${name}: ${oben} Spalten`);
    }
    const li = s.locator('.ekg-insta>li'); ok(await li.count() === n, 'alle geteilten Beiträge', [await li.count(), n]);
    ok(await s.locator('.ekg-insta img').evaluateAll((l) => l.every((i) => i.naturalWidth > 0)), 'alle Bilder laden');
    const href = await li.first().getByRole('heading').getByRole('link').getAttribute('href'), titel = (await li.first().getByRole('heading').innerText()).trim();
    await li.first().click({ position: { x: 40, y: 40 } }); await s.waitForURL(href); ok(true, 'Tipp aufs Bild öffnet den Beitrag');

    await s.setViewportSize({ width: 1360, height: 1000 });
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', process.env.EKG_PASS || 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    const liste = basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung&reiter=gesendet';
    await s.goto(liste); await s.locator('tbody tr', { hasText: titel }).getByRole('button', { name: 'Auf der Instagram-Seite ausblenden' }).click();
    ok(/steht nicht mehr auf der Instagram-Seite/.test(await s.innerText('.wrap')), 'ausgeblendet'); await s.screenshot({ path: `${ziel}/linkseite-uebersicht.png` });
    await s.goto(basis + '/instagram/'); ok(await li.count() === n - 1 && !(await s.locator(`.ekg-insta a[href="${href}"]`).count()), 'fehlt auf der Seite');
    await s.goto(liste); await s.locator('tbody tr', { hasText: titel }).getByRole('button', { name: 'Auf der Instagram-Seite wieder zeigen' }).click(); await s.goto(basis + '/instagram/'); ok(await li.count() === n, 'wieder da');
    await s.goto(basis + '/wp-admin/options-general.php?page=ekg-social'); const a = s.getByRole('link', { name: /\/instagram\/$/ }); ok(await a.count() === 1, 'Einstellungen nennen die Adresse fürs Profil'); await a.scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/linkseite-einstellungen.png` });
    ok(!js.length, 'keine Skriptfehler', js);
  } catch (e) { ok(false, 'abgebrochen', e.message); await s.screenshot({ path: `${ziel}/linkseite-abbruch.png` }); }
  await b.close(); leeren(); console.log(f ? `${f} Fehler` : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
