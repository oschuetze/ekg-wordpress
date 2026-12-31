// Seite „Kirchenjahr“ mit Maus, Tastatur, am Handy und ohne JavaScript, dazu Startseite und Gemeinde > Kirchenjahr. Stellt die Angaben wieder her.
// Aufruf: NODE_PATH=$(npm root -g) node tests/kirchenjahr.js [Bildordner]. Braucht demo.php, admin/admin und wp im Pfad (oder WP=anderer Befehl).
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : JSON.stringify(i) ?? ''); };
const url = basis + '/gemeindeleben/feste/kirchenjahr/';
(async () => {
  const vorher = wp(`echo base64_encode( serialize( get_option( 'ekg_kirchenjahr' ) ) );`), b = await chromium.launch();
  try {
    const neu = async (o) => { const p = await (await b.newContext({ deviceScaleFactor: bilder ? 2 : 1, ...o })).newPage(); p.on('pageerror', (e) => ok(false, 'JavaScript', e.message)); return p; };
    for (const [name, breite] of [['rechner', 1280], ['handy', 390], ['schmal', 320]]) {
      const p = await neu({ viewport: { width: breite, height: 900 } }), tag = () => p.locator('.kj-tag:visible h2').innerText();
      await p.goto(url); ok(await p.locator('.kj-tag:visible').count() === 1, name + ': genau eine Tafel offen');
      if (bilder) await p.screenshot({ path: `${bilder}/seite-${name}.png`, fullPage: true });
      const start = await tag(); await p.getByRole('button', { name: 'Danach' }).click(); const danach = await tag();
      ok(danach !== start, name + ': Danach blättert weiter', danach);
      const adresse = p.url(); await p.reload(); ok(adresse.includes('?kj=') && await tag() === danach, name + ': der Tag bleibt beim Neuladen', adresse);
      await p.getByRole('button', { name: 'Jetzt' }).click(); ok(await tag() === start, name + ': Jetzt führt zurück');
      await p.locator('.kj-fenster path[data-kj="0"]').first().click();
      ok(await tag() === '1. Advent' || (await tag()).includes('1. Sonntag im Advent'), name + ': Klick auf die erste Scheibe', await tag());
      ok(await p.getByRole('button', { name: 'Davor' }).getAttribute('aria-disabled') === 'true', name + ': davor kommt nichts');
      await p.locator('.kj-zeiten summary').nth(4).click(); const link = p.locator('.tage a:visible', { hasText: 'Karfreitag' }); await link.focus(); await p.keyboard.press('Enter');
      ok(await tag() === 'Karfreitag' && await p.evaluate(() => document.activeElement.textContent) === 'Karfreitag', name + ': Tag aus der Liste mit der Tastatur, der Fokus wandert mit', await tag());
      await p.waitForTimeout(1200); ok(await p.locator('.kj-tag:visible').evaluate((e) => { const k = e.getBoundingClientRect(); return k.top < innerHeight && k.bottom > 0; }), name + ': die Tafel ist im Bild');
      for (const s of [url, basis + '/']) { await p.goto(s); ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), name + ': nichts ragt hinaus, ' + s); }
      if (bilder) await p.locator('.kj-streifen').screenshot({ path: `${bilder}/startseite-${name}.png` });
    }
    const o = await neu({ javaScriptEnabled: false }); await o.goto(url); await o.locator('.kj-zeiten summary').nth(4).click(); await o.locator('.tage a:visible', { hasText: 'Karfreitag' }).click();
    ok(await o.locator('.kj-tag:visible h2').innerText() === 'Karfreitag' && await o.locator('.kj-blaettern').isHidden(), 'ohne JavaScript: Link zeigt den Tag, keine toten Knöpfe');

    /* Gottesdienst: Am Handy steht der Text vor dem Kasten, am Rechner liegt der Kasten daneben. Dazu ein Gottesdienst aus demo.php mit Hinweisen im Text. */
    const gd = wp(`foreach ( ekg_termine_liste( array( 'art' => 'gottesdienst', 'anzahl' => 20 ) ) as $t ) { if ( ekg_kj_tag_zum_termin( $t ) ) { echo ekg_termin_url( $t ); break; } }`);
    for (const breite of [390, 1280]) {
      const p = await neu({ viewport: { width: breite, height: 900 } }); await p.goto(gd); const [wann, text, kasten] = await p.evaluate(() => ['.termin-kopf', '.termin>.text', '.kj-kasten'].map((s) => document.querySelector(s).getBoundingClientRect()).map((r) => ({ x: r.x, y: r.y, unten: r.bottom })));
      ok(breite < 900 ? wann.unten <= text.y && text.unten <= kasten.y : kasten.x > text.x && wann.unten <= kasten.y, `${breite}: Reihenfolge beim Gottesdienst`, { wann, text, kasten });
    }

    /* Verwaltung */
    const v = await neu({ viewport: { width: 1280, height: 900 } }); await v.goto(basis + '/wp-login.php'); await v.fill('#user_login', 'admin'); await v.fill('#user_pass', 'admin'); await v.click('#wp-submit');
    const seite = basis + '/wp-admin/admin.php?page=ekg-kirchenjahr', speichern = async () => { await v.getByRole('button', { name: 'Speichern', exact: true }).click(); await v.locator('.notice-success').waitFor(); };
    await v.goto(seite); if (bilder) await v.screenshot({ path: `${bilder}/verwaltung.png`, fullPage: true });
    const alt = await v.locator('#kj-tag_kf').inputValue(); await speichern();
    ok(wp(`echo count( array_filter( array_keys( get_option( 'ekg_kirchenjahr' ) ), fn( $k ) => str_starts_with( $k, 'tag_' ) ) );`) === '0', 'unveränderte Texte werden nicht festgeschrieben');
    await v.selectOption('#kj-karfreitag', 'violett'); await v.locator('summary', { hasText: 'Passionszeit' }).last().click(); await v.fill('#kj-tag_kf', 'Probetext „mit“ \\ Zeichen'); await speichern();
    await v.goto(url + '?kj=' + wp(`echo array_column( ekg_kirchenjahr( ekg_kj_jahr( ekg_heute() ) ), 'datum', 'k' )['kf'];`));
    ok(await v.locator('.kj-tag:visible .kj-violett').count() === 1 && (await v.locator('.kj-tag:visible').innerText()).includes('Probetext „mit“ \\ Zeichen'), 'eigener Text und Violett auf der Website');
    await v.goto(seite); await v.locator('summary', { hasText: 'Passionszeit' }).last().click(); await v.fill('#kj-tag_kf', ''); await speichern(); ok(await v.locator('#kj-tag_kf').inputValue() === alt, 'geleert gilt wieder der mitgelieferte Text');
  } finally { wp(`update_option( 'ekg_kirchenjahr', unserialize( base64_decode( '${vorher}' ) ) );`); await b.close(); }
  console.log(f ? f + ' FEHLER' : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})();
