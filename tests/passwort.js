// Passwortabfrage geschützter Seiten: Aussehen des Knopfs, falsches und richtiges Passwort, mit Maus und Tastatur.
// Aufruf: NODE_PATH=$(npm root -g) node tests/passwort.js [Bildordner]. Braucht wp im Pfad (oder WP=anderer Befehl).
const { chromium } = require('playwright'), fs = require('fs'), { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let fehler = 0; const ok = (gut, text) => { console.log((gut ? 'ok      ' : 'FEHLER  ') + text); if (!gut) fehler++; };
(async () => {
  const id = wp("echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Passwort-Test', 'post_password' => 'geheim', 'post_content' => 'Nur für den Kreis.' ) );");
  const b = await chromium.launch();
  try {
    for (const breite of [390, 1280]) {
      const p = await (await b.newContext({ viewport: { width: breite, height: 900 }, deviceScaleFactor: 2 })).newPage();
      const bild = async (name) => { if (bilder) await p.screenshot({ path: `${bilder}/${name}-${breite}.png` }); };
      await p.goto(`${basis}/?page_id=${id}`);
      const feld = p.getByLabel('Passwort'), knopf = p.getByRole('button', { name: 'Inhalt anzeigen' });
      const farbe = (l) => l.evaluate(e => getComputedStyle(e).backgroundColor);
      ok(await farbe(knopf) !== await farbe(feld), `${breite}: Knopf ist farbig, nicht wie das Eingabefeld`);
      ok(await p.getByText('Nur für den Kreis.').count() === 0, `${breite}: Inhalt ist verborgen`);
      ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${breite}: nichts ragt über den Rand`); await bild('abfrage');
      await feld.fill('falsch'); await knopf.click(); await p.waitForLoadState();
      ok(await p.getByRole('alert').innerText() === 'Das Passwort stimmt nicht. Bitte versuchen Sie es noch einmal.' && await feld.getAttribute('aria-invalid') === 'true', `${breite}: falsches Passwort wird am Feld gemeldet`); await bild('falsch');
      await feld.fill('geheim'); await feld.press('Enter'); await p.waitForLoadState();
      ok(await p.getByText('Nur für den Kreis.').count() === 1 && await feld.count() === 0, `${breite}: richtiges Passwort zeigt den Inhalt`);
    }
  } finally { wp(`wp_delete_post( ${id}, true );`); await b.close(); }
  console.log(fehler ? `${fehler} Fehler` : 'Alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
