// Startseite: Knopf „Video ansehen“ unter dem Bild, YouTube erst nach dem Klick. Braucht mindestens ein abgerufenes Video (Gemeinde > YouTube) und die Seite „Predigten“.
// Aufruf: NODE_PATH=$(npm root -g) node tests/youtube.js
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'de-DE' });
  const google = []; c.on('request', (r) => /youtube|ytimg|google/.test(new URL(r.url()).hostname) && google.push(r.url()));
  await c.route(/youtube-nocookie\.com/, (r) => r.fulfill({ contentType: 'text/html', body: '' }));
  for (const breite of [1440, 390]) for (const wahl of ['.abspielen-knopf', '.abspielen-bild']) {
    const p = await c.newPage(); await p.setViewportSize({ width: breite, height: 900 }); await p.goto(basis + '/'); google.length = 0;
    const v = p.locator('.neuestes-video .ekg-video'); await v.scrollIntoViewIfNeeded();
    const m = await v.evaluate((x) => ({ bild: x.querySelector('.flaeche').getBoundingClientRect().bottom, knopf: x.querySelector('.abspielen-knopf').getBoundingClientRect().top, alt: !!x.querySelector('.abspielen') }));
    ok(m.knopf > m.bild && !m.alt, breite + ': Knopf unter dem Bild', m); ok(!google.length, breite + ': vor dem Klick keine Verbindung zu Google', google);
    await v.locator(wahl).click(); await v.locator('iframe').waitFor();
    ok(await v.locator('iframe').count() === 1 && !await v.locator('.abspielen-knopf').count() && /nocookie.*autoplay=1/.test(await v.locator('iframe').getAttribute('src')), breite + ': Video startet über ' + wahl); await p.close();
  }
  const p = await c.newPage(); await p.goto(basis + '/'); await p.locator('.neuestes-video .abspielen-knopf').focus(); await p.keyboard.press('Enter');
  await p.locator('.neuestes-video iframe').waitFor(); ok(true, 'Start mit der Tastatur');
  await p.goto(basis + '/predigten/'); const alt = p.locator('.ekg-videos .ekg-video').first();
  if (await alt.count()) { await alt.locator('.flaeche .abspielen').click(); await alt.locator('iframe').waitFor(); ok(true, 'Seite „Predigten“: Knopf im Bild startet das Video'); } else ok(false, 'Seite „Predigten“ zeigt keine Videos');
  await b.close(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
