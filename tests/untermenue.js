// Prüft: Das Untermenü rechts im Kopf der Unterseiten beginnt links auf derselben Linie wie der Text im Kasten der Seitenleiste darunter, und kein Menüpunkt ragt heraus.
// Seiten ohne Untermenü: Die Überschrift nutzt die ganze Breite des Kopfes.
// Beim Durchklicken bleibt das Untermenü gleich: Jeder Punkt behält auf allen Seiten des Menüs Platz und Größe, auch der hervorgehobene.
// Aufruf: NODE_PATH=$(npm root -g) node untermenue.js   (braucht die Beispieldaten aus demo.php)
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080';
const mitLeiste = ['/aktuelles/2026/krippenspiel-wer-spielt-mit/'];   // dazu kommt der erste Termin aus dem Kalender
const ohneLeiste = ['/gottesdienste/', '/gemeindeleben/musik/', '/lebensfeste/', '/ueber-uns/kirchengemeinderat/', '/jahreslosung/', '/gemeindebrief/'];   // dazu kommt die erste Ausgabe des Gemeindebriefs
const ohneMenue = ['/kita-hirtenweg/', '/impressum/'];
(async () => {
  const b = await chromium.launch(), p = await b.newPage(); let fehler = 0;
  const melde = (gut, text) => { if (!gut) fehler++; console.log(gut ? 'ok  ' : 'FEHLER', text); };
  await p.goto(basis + '/termine/', { waitUntil: 'load' });
  const termin = await p.evaluate(() => [...document.querySelectorAll('main a')].map(a => new URL(a.href).pathname).find(x => /^\/termine\/[^/]+\/$/.test(x)));
  termin ? mitLeiste.push(termin) : melde(false, 'kein Termin im Kalender');
  await p.goto(basis + '/gemeindebrief/', { waitUntil: 'load' });
  const ausgabe = await p.evaluate(() => [...document.querySelectorAll('main a')].map(a => new URL(a.href).pathname).find(x => /^\/gemeindebrief\/[^/]+\/$/.test(x)));
  ausgabe ? ohneLeiste.push(ausgabe) : console.log('übersprungen: keine Ausgabe des Gemeindebriefs vorhanden (legt gemeindebrief.js an)');
  for (const breite of [901, 1024, 1081, 1280, 1440, 1920]) {
    await p.setViewportSize({ width: breite, height: 900 });
    for (const s of [...mitLeiste, ...ohneLeiste]) {
      await p.goto(basis + s, { waitUntil: 'load' });
      const m = await p.evaluate(() => {
        const nav = document.querySelector('.titelscheibe .bereich'), leiste = document.querySelector('main .seitenleiste .kasten h2, main .seitenleiste .kasten dl');
        return { nav: nav && nav.getBoundingClientRect().left, leiste: leiste && leiste.getBoundingClientRect().left,
          zuBreit: nav ? [...nav.querySelectorAll('a')].filter(a => a.scrollWidth > a.clientWidth + 1 || a.getBoundingClientRect().right > nav.getBoundingClientRect().right + 1).map(a => a.textContent) : [] };
      });
      if (m.nav === null) { melde(false, `${breite} ${s} hat kein Untermenü`); continue; }
      if (mitLeiste.includes(s)) melde(m.leiste > breite / 2 && Math.abs(m.nav - m.leiste) < 1, `${breite} ${s} Untermenü ${m.nav}, Text im Kasten ${m.leiste}`);
      melde(!m.zuBreit.length, `${breite} ${s} Menüpunkte passen ${m.zuBreit}`);
    }
    for (const s of ohneMenue) {
      await p.goto(basis + s, { waitUntil: 'load' });
      const m = await p.evaluate(() => {
        const kopf = document.querySelector('.titelscheibe'), stil = getComputedStyle(kopf);
        return { nav: !!kopf.querySelector('.bereich'), h1: kopf.querySelector('h1').clientWidth, platz: kopf.clientWidth - parseFloat(stil.paddingLeft) - parseFloat(stil.paddingRight) };
      });
      melde(!m.nav && Math.abs(m.h1 - m.platz) < 2, `${breite} ${s} Überschrift ${m.h1} von ${m.platz}`);
    }
  }
  for (const breite of [901, 1081, 1280, 1440, 1920]) {
    await p.setViewportSize({ width: breite, height: 900 });
    for (const start of ['/ueber-uns/kirchengemeinderat/', '/gemeindeleben/musik/', '/lebensfeste/']) {
      await p.goto(basis + start, { waitUntil: 'load' });
      const seiten = await p.evaluate(() => [...document.querySelectorAll('.titelscheibe .bereich a')].map(a => a.href));
      const bilder = {};
      for (const s of seiten) {
        await p.goto(s, { waitUntil: 'load' });
        const m = await p.evaluate(() => {
          const nav = document.querySelector('.titelscheibe .bereich'); if (!nav) return null;
          const n = nav.getBoundingClientRect(), r = x => Math.round(x * 10) / 10;
          return { aktiv: nav.querySelectorAll('a[aria-current]').length, lage: JSON.stringify([...nav.querySelectorAll('a')].map(a => { const k = a.getBoundingClientRect(); return [r(k.left - n.left), r(k.top - n.top), r(k.width), r(k.height)]; })) };
        });
        if (!m || m.aktiv !== 1) { melde(false, `${breite} ${s} hebt ${m ? m.aktiv : 'ohne Untermenü 0'} Menüpunkte hervor statt einen`); continue; }
        (bilder[m.lage] ||= []).push(new URL(s).pathname);
      }
      melde(seiten.length > 1 && Object.keys(bilder).length === 1, `${breite} ${start} Menü auf ${seiten.length} Seiten gleich` + (Object.keys(bilder).length > 1 ? ', abweichend: ' + Object.values(bilder).slice(1).flat() : ''));
    }
  }
  await b.close(); console.log(fehler ? fehler + ' Fehler' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
