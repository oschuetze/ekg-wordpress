// Prüft die Abkürzungen im Fuß: Besucher sehen nichts, jede Rolle nur Ziele, die sie auch öffnen darf.
// Aufruf: NODE_PATH=$(npm root -g) node abkuerzungen.js [Bildordner]. Braucht die Testkonten abk_* (Passwort „test-<Name>“) und admin/admin.
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2];
(async () => {
  const b = await chromium.launch(); let fehler = 0;
  const ok = (gut, was, ist = '') => { if (!gut) fehler++; console.log(gut ? 'ok' : 'FEHLER', was, gut ? '' : ist); };
  const gast = await b.newPage(); await gast.goto(basis + '/'); ok(await gast.locator('.abkuerzungen').count() === 0, 'Besucher sehen keine Abkürzungen');
  for (const [name, passwort] of [['abk_abo', 'test-abk_abo'], ['abk_red', 'test-abk_red'], ['abk_kita', 'test-abk_kita'], ['abk_frei', 'test-abk_frei'], ['admin', 'admin']]) {
    const p = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
    await p.goto(basis + '/'); await p.getByRole('link', { name: 'Anmelden' }).click(); await p.fill('#user_login', name); await p.fill('#user_pass', passwort); await p.click('#wp-submit'); await p.waitForLoadState();
    if (name === 'abk_abo') { ok(await p.locator('.abkuerzungen').count() === 0, 'Konto ohne Schreibrecht sieht keine Abkürzungen'); continue; }
    ok(p.url() === basis + '/' && await p.locator('.abkuerzungen').count() === 1, name + ': nach dem Anmelden auf der Startseite mit Abkürzungen', p.url());
    const links = await p.locator('.abk-gruppen a').evaluateAll(l => l.map(a => [a.innerText, a.href]));
    console.log('   ' + links.map(l => l[0]).join(' · '));
    for (const [text, url] of links) { const a = await p.goto(url); ok(a.status() === 200 && !/wp-login/.test(p.url()) && !/nicht berechtigt|keine Berechtigung|Fatal error|Warning:/.test(await p.innerText('body')), `${name}: ${text}`, a.status() + ' ' + p.url()); }
    if (ziel) for (const [art, w] of [['rechner', 1440], ['handy', 390]]) {
      await p.setViewportSize({ width: w, height: 900 }); await p.goto(basis + '/gottesdienste/'); const u = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth); ok(u <= 0, `${name}: keine Überbreite ${art}`, u);
      await p.locator('.abkuerzungen').screenshot({ path: `${ziel}/abk-${name}-${art}.png` });
    }
  }
  await b.close(); console.log(fehler ? fehler + ' Fehler' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
