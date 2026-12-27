// „Nachrichten pro Seite“ und „Videos pro Seite“: Auswahl, Weiterblättern, Tastatur, ohne JavaScript, Handy.
// Braucht mehr als 100 Nachrichten (wp post generate --count=130) und mehr als 12 Videos (wp post generate --count=30 --post_type=ekg_video).
// Aufruf: NODE_PATH=$(npm root -g) node tests/anzahl.js
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 390, height: 844 }, locale: 'de-DE' }); const p = await c.newPage();
  const n = () => p.locator('.nachrichtenliste > li').count(); const feld = p.locator('#anzahl');
  await p.goto(basis + '/aktuelles/'); const ueblich = await n();
  ok(await feld.inputValue() === String(ueblich), 'Feld zeigt die übliche Zahl', ueblich); ok(!await p.locator('.anzahlwahl .btn').isVisible(), 'Knopf mit JavaScript ausgeblendet');
  ok(!await p.locator('meta[name=robots][content*=noindex]').count(), 'Normale Liste bleibt für Google sichtbar');
  ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Handy: nichts ragt heraus');
  ok(await feld.evaluate((x) => x.getBoundingClientRect().height >= 44), 'Feld groß genug zum Antippen');
  if (process.env.EKG_BILD) { await feld.scrollIntoViewIfNeeded(); await p.screenshot({ path: process.env.EKG_BILD }); }
  await p.goto(basis + '/aktuelles/page/3/'); await Promise.all([p.waitForURL(/anzahl=50/), feld.selectOption('50')]);
  ok(await n() === 50 && await feld.inputValue() === '50' && !/page\/3/.test(p.url()), 'Auswahl 50 gilt sofort, ab Seite 1', p.url());
  ok(await p.locator('meta[name=robots][content*=noindex]').count() === 1, 'Gewählte Länge nicht für Google');
  await p.locator('.seitenzahlen .next').click(); await p.waitForURL(/page\/2/); ok(await n() === 50 && await feld.inputValue() === '50', 'Weiterblättern behält die Auswahl', p.url());
  await p.goBack(); await p.goBack(); ok(await feld.inputValue() === String(ueblich), '„Zurück“ im Browser: Feld passt zur Liste', await feld.inputValue());
  for (const x of ['99999', '-1', '0', 'abc', '7']) { await p.goto(basis + '/aktuelles/?anzahl=' + x); ok(await n() === ueblich, 'Ungültig ' + x + ': übliche Zahl'); }
  await p.goto(basis + '/aktuelles/?anzahl[]=50'); ok(await n() === ueblich, 'Liste als Wert: übliche Zahl');
  await p.goto(basis + '/aktuelles/'); await feld.focus(); await p.keyboard.press('ArrowDown'); await p.waitForTimeout(300);
  ok(!/anzahl=/.test(p.url()) && await p.locator('.anzahlwahl .btn').isVisible(), 'Tastatur: Seite wechselt nicht von selbst, Knopf erscheint');
  if (await feld.evaluate((x) => x.selectedIndex) === 0) { await p.keyboard.press('Escape'); await feld.evaluate((x) => { x.selectedIndex = 1; }); }
  await p.locator('.anzahlwahl .btn').press('Enter'); await p.waitForURL(/anzahl=20/); ok(await n() === 20, 'Tastatur: „Anzeigen“ übernimmt die Auswahl');
  await p.goto(basis + '/predigten/'); const v = () => p.locator('.ekg-videos .ekg-video').count(); const vorher = await v();
  await Promise.all([p.waitForURL(/anzahl=24/), feld.selectOption('24')]); ok(vorher === 12 && await v() === 24, 'Videos: 24 statt 12', [vorher, await v()]);
  await p.locator('.seitenzahlen .next').click(); await p.waitForURL(/videoseite=2/); ok(/anzahl=24/.test(p.url()), 'Videos: Weiterblättern behält die Auswahl', p.url());
  await p.goto(basis + '/predigten/?video=e'); if (await feld.count()) { await Promise.all([p.waitForURL(/anzahl=24/), feld.selectOption('24')]); ok(/video=e/.test(p.url()), 'Videos: Suche bleibt erhalten', p.url()); } else ok(false, 'Suche nach „e“ liefert zu wenige Videos');
  for (const [breite, seite] of [[1280, '/aktuelles/'], [1280, '/predigten/'], [390, '/aktuelles/'], [390, '/predigten/']]) {
    await p.setViewportSize({ width: breite, height: 844 }); await p.goto(basis + seite);
    const m = await p.evaluate(() => { const r = (x) => { const k = x.getBoundingClientRect(); return [Math.round(k.top), Math.round(k.height)]; }; return { zahlen: [...document.querySelectorAll('.seitenzahlen .page-numbers:not(ul)')].map(r), feld: r(document.querySelector('#anzahl')), breit: document.documentElement.scrollWidth <= innerWidth }; });
    const oben = m.zahlen[0][0];
    if (breite > 1000) ok(m.zahlen.every((z) => z[0] === oben) && m.feld[0] === oben && m.feld[1] === m.zahlen[0][1], seite + ' am Rechner: Seitenzahlen und Auswahl in einer Zeile, gleich hoch', m);
    else ok(m.breit && m.feld[0] > oben && m.zahlen.filter((z, i) => i < 3).every((z) => z[0] === oben), seite + ' am Handy: Auswahl darunter, Kästchen auf einer Höhe', m);
  }
  const o = await b.newContext({ javaScriptEnabled: false }); const q = await o.newPage(); await q.goto(basis + '/aktuelles/'); await q.locator('#anzahl').selectOption('20'); await q.locator('.anzahlwahl .btn').click();
  ok(await q.locator('.nachrichtenliste > li').count() === 20, 'Ohne JavaScript mit Knopf');
  await b.close(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
