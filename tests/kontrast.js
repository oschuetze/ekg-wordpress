// Rechnet auf den wichtigsten Seiten alle Textkontraste nach WCAG 2.1 AA nach (Text auf Fotos wird gemeldet, nicht gerechnet).
// Aufruf: NODE_PATH=$(npm root -g) node tests/kontrast.js
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080';
const seiten = ['/', '/termine/', '/termine/?ansicht=monat&monat=2027-01', '/gottesdienste/', '/kontakt/', '/kita-hirtenweg/', '/kita-hirtenweg/kontakt/', '/kiga-horber-wald/', '/kiga-horber-wald/aktuelles/', '/jahreslosung/', '/gemeindebrief/', '/gemeindebrief/2026-12/', '/predigten/', '/spenden/', '/termine/kinderbibeltag-probe/', '/aktuelles/', '/gemeindeleben/feste/kirchenjahr/', '/a-z/', '/?s=konzert', '/lebensfeste/', '/ueber-uns/kirchengemeinderat/', '/termine/beispielkonzert-am-dreikoenigstag/', '/aktuelles/2026/krippenspiel-wer-spielt-mit/'];
(async () => {
  const b = await chromium.launch(), funde = new Set(); let texte = 0;
  for (const breite of [1440, 390]) {
    const p = await (await b.newContext({ viewport: { width: breite, height: 900 }, reducedMotion: 'reduce' })).newPage();
    for (const s of seiten) {
      await p.goto(basis + s);
      const r = await p.evaluate(() => {
        const zahl = f => (f.match(/[\d.]+/g) || []).map(Number), rgba = f => { const z = zahl(f); if (f.startsWith('color(srgb')) return [z[0] * 255, z[1] * 255, z[2] * 255, z[3] ?? 1]; return [z[0], z[1], z[2], z[3] ?? 1]; };
        const misch = (o, u) => [0, 1, 2].map(i => o[i] * o[3] + u[i] * (1 - o[3])).concat(1);
        const hell = c => { const [r, g, b] = c.map(v => (v /= 255) <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b; };
        const funde = []; let n = 0;
        const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        while (w.nextNode()) {
          const e = w.currentNode.parentElement; if (!w.currentNode.data.trim() || !e.checkVisibility({ visibilityProperty: true, opacityProperty: true }) || e.closest('script,style,noscript,.screen-reader-text,.sr-only,.skip-link')) continue;
          const c = getComputedStyle(e), schichten = []; let foto = false;
          for (let k = e; k; k = k.parentElement) { const x = getComputedStyle(k), f = rgba(x.backgroundColor); if (x.backgroundImage.includes('url(')) foto = true; if (f[3] > 0) schichten.push(f); if (f[3] === 1) break; }
          let grund = [255, 255, 255, 1]; schichten.reverse().forEach(f => grund = misch(f, grund));
          const text = misch(rgba(c.color), grund), a = hell(text.slice(0, 3)), h = hell(grund.slice(0, 3)), k = (Math.max(a, h) + .05) / (Math.min(a, h) + .05);
          const px = parseFloat(c.fontSize), gross = px >= 24 || (px >= 18.66 && c.fontWeight >= 700); n++;
          if (k < (gross ? 3 : 4.5)) funde.push(`${k.toFixed(2)} ${e.tagName}.${e.className} „${w.currentNode.data.trim().slice(0, 30)}“ ${c.color} auf ${grund.slice(0, 3).map(Math.round)}`);
        }
        return { funde, n };
      });
      texte += r.n; r.funde.forEach(f => funde.add(`${s} ${f}`));
    }
  }
  await b.close(); funde.forEach(f => console.log(f)); console.log(`${texte} Texte geprüft, ${funde.size} unter dem Grenzwert`); process.exit(funde.size ? 1 : 0);
})();
