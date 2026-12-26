// Filterleiste der Mediathek: Alle Auswahlfelder sind ganz sichtbar und überdecken sich nicht, auch „Nach Format filtern“.
// Braucht admin/admin und mindestens ein Bild in der Mediathek.
// Aufruf: NODE_PATH=$(npm root -g) node tests/formatfilter.js [Bildordner]
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
require('fs').mkdirSync(ziel, { recursive: true });

/** Prüft die sichtbare Filterleiste und nennt alles, was abgeschnitten ist, sich überdeckt oder über den Bildern liegt. */
const pruefen = () => {
  const leiste = [...document.querySelectorAll('.attachments-browser .media-toolbar')].find((e) => e.offsetWidth), fehler = [];
  const teile = [...leiste.querySelectorAll('select, label, input[type="search"], button')].filter((e) => e.offsetWidth > 1 && !e.closest('.view-switch'));
  const name = (e) => e.id || e.htmlFor || e.className, r = teile.map((e) => e.getBoundingClientRect()), l = leiste.getBoundingClientRect();
  const bilder = [...leiste.parentElement.querySelectorAll('li.attachment')].find((e) => e.offsetWidth).getBoundingClientRect();
  teile.forEach((e, i) => {
    if (r[i].top < l.top - 1 || r[i].bottom > l.bottom + 1 || r[i].left < l.left - 1 || r[i].right > l.right + 1) fehler.push(name(e) + ' abgeschnitten');
    if (r[i].bottom > bilder.top + 1) fehler.push(name(e) + ' über den Bildern');
    teile.forEach((g, j) => { if (j > i && r[i].left < r[j].right - 1 && r[j].left < r[i].right - 1 && r[i].top < r[j].bottom - 1 && r[j].top < r[i].bottom - 1) fehler.push(name(e) + ' überdeckt ' + name(g)); });
  });
  if (!leiste.querySelector('#ekg-format-filter')?.offsetWidth) fehler.push('Formatfilter fehlt');
  return fehler;
};

(async () => {
  const b = await chromium.launch(), s = await (await b.newContext({ locale: 'de-DE', deviceScaleFactor: 1 })).newPage(), js = []; s.on('pageerror', (e) => js.push(e.message)); s.setDefaultTimeout(20000);
  const breiten = async (wo) => {
    for (const [w, h] of [[1920, 1000], [1360, 900], [1000, 800], [850, 900], [700, 900], [390, 844]]) {
      await s.setViewportSize({ width: w, height: h }); await s.waitForTimeout(250);
      const e = await s.evaluate(pruefen); ok(!e.length, `${wo}, ${w} Pixel breit`, e); await s.screenshot({ path: `${ziel}/formatfilter-${wo}-${w}.png` });
    }
    await s.setViewportSize({ width: 1360, height: 900 });
  };
  try {
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(basis + '/wp-admin/upload.php?mode=grid'); await s.locator('.attachment').first().waitFor(); await breiten('mediathek');

    // Dieselben Fenster wie im Editor: Beitragsbild (ohne Typ-Filter) und „Dateien hinzufügen“ (mit Typ-Filter)
    await s.goto(basis + '/wp-admin/post-new.php'); await s.waitForFunction(() => window.wp?.media?.view && window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await s.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    for (const [wo, optionen] of [['beitragsbild', { frame: 'select', library: { type: 'image' } }], ['dateien', { frame: 'post', state: 'insert' }]]) {
      await s.evaluate((o) => { window.ekgTest = wp.media(o); window.ekgTest.open(); window.ekgTest.content.mode('browse'); }, optionen);
      await s.locator('.media-modal:visible .attachment').first().waitFor(); await breiten(wo);
      if (wo === 'beitragsbild') {
        await s.locator('.media-modal:visible #ekg-format-filter').selectOption('ig_quadrat'); await s.waitForTimeout(1500);
        ok(await s.evaluate(() => window.ekgTest.state().get('library').props.get('ekg_format')) === 'ig_quadrat', 'Auswahl filtert');
        await s.locator('.media-modal:visible #ekg-format-filter').selectOption('alle');
      }
      await s.evaluate(() => { window.ekgTest.close(); window.ekgTest.detach(); });
    }
    // Galerie sortieren: kein Filter
    await s.evaluate(() => { window.ekgTest = wp.media({ frame: 'post', state: 'gallery-edit', selection: new wp.media.model.Selection([], { multiple: true }) }); window.ekgTest.open(); });
    await s.locator('.media-modal:visible .attachments-browser').waitFor(); ok(!await s.locator('.media-modal:visible #ekg-format-filter').count(), 'kein Formatfilter beim Sortieren einer Galerie');
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await s.screenshot({ path: `${ziel}/formatfilter-fehler.png` }); }
  ok(!js.length, 'keine JavaScript-Fehler', js);
  await b.close(); console.log(f ? f + ' Fehler' : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})();
