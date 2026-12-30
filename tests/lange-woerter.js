// Setzt auf allen Seitentypen lange Wörter ein, die sich nicht von selbst trennen, und meldet, was auf Handy und Tablet zu breit wird.
// Erkennt auch Text, der in einem Kasten mit overflow:hidden abgeschnitten wird. Ändert nichts in WordPress.
// Aufruf: NODE_PATH=$(npm root -g) node lange-woerter.js [Pfad …]
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080';
const seiten = process.argv.slice(2).length ? process.argv.slice(2) : ['/', '/termine/', '/termine/?ansicht=monat&monat=2027-01', '/gottesdienste/', '/ueber-uns/kirchengemeinderat/', '/kontakt/', '/kita-hirtenweg/', '/kiga-horber-wald/', '/kita-hirtenweg/aktuelles/', '/jahreslosung/', '/gemeindebrief/', '/predigten/', '/aktuelles/', '/gemeindeleben/feste/kirchenjahr/', '/newsletter/', '/impressum/', '/?s=a'];
const wort = 'Jugendreferent/Jugendreferentin', breiten = [320, 390, 768];
(async () => {
  const b = await chromium.launch(); let fehler = 0;
  await Promise.all(breiten.map(async w => {
    const p = await (await b.newContext({ viewport: { width: w, height: 844 }, reducedMotion: 'reduce', isMobile: true })).newPage();
    // Jede Nachricht und jeder Termin auf der Startseite wird zusätzlich als Einzelseite geprüft
    const alle = [...seiten];
    for (let i = 0; i < alle.length; i++) {
      const s = alle[i]; await p.goto(basis + s, { waitUntil: 'load' });
      if (s === '/') alle.push(...await p.evaluate(() => [...new Set([...document.querySelectorAll('main h2 a,main h3 a')].map(a => new URL(a.href)).filter(u => u.origin === location.origin).map(u => u.pathname + u.search))].filter(x => x !== '/')));
      for (const wo of ['ohne', 'überschriften', 'texte']) {
        const x = await p.evaluate(([wo, wort]) => {
          if (wo !== 'ohne') document.querySelectorAll(wo === 'texte' ? 'main :is(p,li,dd,.artname):not(.tag,.uhr,.zahl,.hinweis)' : 'main :is(h1,h2,h3,h4)').forEach(e => {
            const t = document.createTreeWalker(e, NodeFilter.SHOW_TEXT); let n; while ((n = t.nextNode())) if (n.data.trim() && !n.parentElement.closest('.sr-only,.btn,.bildnachweis,.tag,.uhr,.zahl,.datum,time,ul.sprung,.page-numbers')) { n.data = wort + ' ' + n.data; break; }
          });
          const breite = document.documentElement.clientWidth, aus = new Set(), name = e => e.tagName.toLowerCase() + (typeof e.className === 'string' && e.className ? '.' + e.className.trim().split(/\s+/).join('.') : '');
          document.querySelectorAll('body *').forEach(e => {
            if (e.closest('.sr-only,.ekg-leer,.screen-reader-text,.skip-link,svg,.wp-block-table')) return;
            const r = e.getBoundingClientRect(); if (!r.width || !r.height) return;
            if (r.right > breite + 1 || r.left < -1) aus.add(name(e) + ' ' + Math.round(r.right));
            else if (e.matches('h1,h2,h3,h4,p,li,dd,time') && e.scrollWidth > e.clientWidth + 1 && getComputedStyle(e).display !== 'inline') aus.add('Text ragt heraus: ' + name(e.parentElement) + ' > ' + name(e));
          });
          return [...aus].slice(0, 6);
        }, [wo, wort]);
        if (x.length) { fehler++; console.log(w, s, wo, x); }
      }
    }
  }));
  await b.close(); console.log(fehler ? fehler + ' Meldungen' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
