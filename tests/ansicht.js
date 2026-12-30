// Ruft alle Seitentypen in Desktop- und Handybreite auf und meldet Fehler, Überbreite, doppelte IDs, Bilder ohne Alt-Attribut und fremde Server.
// Aufruf: NODE_PATH=$(npm root -g) node ansicht.js <Zielordner> [Pfad …]
const { chromium } = require('playwright');
const ziel = process.argv[2] || '/tmp/bilder', basis = process.env.EKG_URL || 'http://localhost:8080';
const seiten = process.argv.slice(3).length ? process.argv.slice(3) : ['/', '/termine/', '/termine/?ansicht=monat&monat=2027-01', '/gottesdienste/', '/ueber-uns/kirchengemeinderat/', '/kontakt/', '/kita-hirtenweg/', '/kiga-horber-wald/', '/kita-hirtenweg/aktuelles/', '/jahreslosung/', '/gemeindebrief/', '/gemeindebrief/2026-12/', '/predigten/', '/spenden/', '/termine/kinderbibeltag-probe/', '/aktuelles/', '/gemeindeleben/feste/kirchenjahr/', '/?s=konzert', '/?s=', '/a-z/', '/gemeindeleben/musik/', '/lebensfeste/', '/ueber-uns/stellenangebote/', '/termine/beispielkonzert-am-dreikoenigstag/', '/aktuelles/2026/krippenspiel-wer-spielt-mit/', '/gibtsnichtt/'];
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const b = await chromium.launch(); let fehler = 0;
  await Promise.all([['desktop', 1440, 900], ['handy', 390, 844]].map(async ([art, w, h]) => {
    const p = await (await b.newContext({ viewport: { width: w, height: h }, reducedMotion: 'reduce' })).newPage();
    let m = [];
    p.on('pageerror', e => m.push('JS ' + e.message));
    p.on('request', r => { if (!r.url().startsWith(basis) && !r.url().startsWith('data:')) m.push('fremd ' + r.url()); });
    p.on('response', r => { if (r.status() >= 400 && r.url() !== p.url() && !r.url().includes('gibtsnicht')) m.push(r.status() + ' ' + r.url()); });
    for (const s of seiten) {
      m = []; const a = await p.goto(basis + s, { waitUntil: 'load' });
      m.push(...await p.evaluate(() => {
        const x = [], d = document.documentElement;
        if (d.scrollWidth > innerWidth + 1) x.push('Überbreite ' + d.scrollWidth + ' ' + [...document.querySelectorAll('body *')].filter(e => e.getBoundingClientRect().right > innerWidth + 1).slice(0, 3).map(e => e.tagName + '.' + e.className).join(','));
        const ids = [...document.querySelectorAll('[id]')].map(e => e.id), dop = [...new Set(ids.filter((i, n) => ids.indexOf(i) !== n))];
        if (dop.length) x.push('doppelte ID ' + dop);
        if (document.querySelectorAll('h1').length !== 1) x.push('h1: ' + document.querySelectorAll('h1').length);
        document.querySelectorAll('img:not([alt])').forEach(i => x.push('ohne alt ' + i.src));
        document.querySelectorAll('img').forEach(i => { if (i.complete && !i.naturalWidth && i.loading !== 'lazy') x.push('Bild kaputt ' + i.src); });
        document.querySelectorAll('a,button').forEach(e => { if (!(e.innerText || e.getAttribute('aria-label') || e.title || e.textContent.trim() || e.querySelector('img[alt]:not([alt=""])'))) x.push('ohne Namen ' + e.outerHTML.slice(0, 100)); });
        if (/Warning:|Notice:|Deprecated:|Fatal error/.test(document.body.innerText)) x.push('PHP-Meldung sichtbar');
        return x;
      }));
      if (a.status() !== (s.includes('gibtsnicht') ? 404 : 200)) m.push('Status ' + a.status());
      await p.screenshot({ path: `${ziel}/${art}-${s.replace(/[^a-z0-9]+/gi, '_').replace(/^_|_$/g, '') || 'start'}.png`, fullPage: true });
      if (m.length) { fehler++; console.log(art, s, [...new Set(m)]); }
    }
  }));
  await b.close(); console.log(fehler ? fehler + ' Seiten mit Meldungen' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
