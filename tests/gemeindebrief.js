// Gemeindebrief im Editor: PDF wählen, Titelbild und Einleitung erzeugen, veröffentlichen. Braucht admin/admin. Die Test-PDFs (Heft und Faltblatt mit erfundenem Text) entstehen im Test.
// Aufruf: NODE_PATH=$(npm root -g) node tests/gemeindebrief.js [Bildordner]
const { chromium } = require('playwright');
const { ekgPdfText: t } = require('../wp-content/plugins/ekg-gemeindebrief/assets/text.js');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
ok(t.bereinigen('Die Gemein-\nde trifft sich im Baden-\nWürttemberg-Haus. Kinder-\nund Jugendarbeit , H o f f n u n g macht Mut.') === 'Die Gemeinde trifft sich im Baden-Württemberg-Haus. Kinder- und Jugendarbeit, Hoffnung macht Mut.', 'Text bereinigt');

// Abschnitte und Spalten, ohne WordPress. Zeile: [Text, x, y, Breite, Schrift]
const st = (z) => z.map(([str, x, y, b, schrift = 'normal']) => ({ str, x, y, b, h: 10, schrift }));
const streifen = (n, hoehe) => ({ breite: 600, hoehe: n * hoehe, texte: Array.from({ length: n * 28 }, (_, i) => ({ str: 'Zeile', x: 50, y: Math.floor(i / 28) * hoehe + 20 + (i % 28) * 12, b: 90, h: 10 })) });
ok(t.teileSchaetzen([streifen(7, 370), streifen(7, 370)]) === 7, 'Faltblatt: 7 Teile erkannt');
ok(t.teileSchaetzen([{ breite: 595, hoehe: 842, texte: [] }]) === 1, 'Heft: nicht geteilt');
const quer = t.abschnitte([{ breite: 420, hoehe: 595 }, { breite: 840, hoehe: 595 }, { breite: 840, hoehe: 595 }], 2);
ok(quer.length === 5 && quer[0].b === 420 && quer[2].x === 420 && quer[2].seite === 2, 'Doppelseiten geteilt, Umschlag bleibt ganz', quer);
const spalten = t.absaetze(st([
  ['3', 5, 12, 6], ['ANDACHT', 30, 12, 60],
  ['dem Weg zum Ziel gut', 220, 40, 150], ['und voller Freude.', 220, 52, 90], ['Neuer Absatz hier unten', 232, 64, 138], ['mit einer zweiten Zeile.', 220, 76, 120],
  ['Ein Titel', 50, 40, 60, 'fett'], ['Hier beginnt der erste', 62, 52, 138], ['Absatz über den Gemein-', 50, 64, 150], ['desaal. Wir sind auf', 50, 76, 150],
]), { seite: 1, x: 0, y: 0, b: 400, h: 370 });
ok(JSON.stringify(spalten.map((p) => p.text)) === JSON.stringify(['Ein Titel', 'Hier beginnt der erste Absatz über den Gemeindesaal. Wir sind auf dem Weg zum Ziel gut und voller Freude.', 'Neuer Absatz hier unten mit einer zweiten Zeile.']) && spalten[0].titel && !spalten[1].titel, 'Spalten in Lesereihenfolge, ohne Seitenzahl', spalten);

// Name unter einem Foto links neben der ersten Spalte: gehört nicht in den Satz daneben.
const foto = t.absaetze(st([
  ['Pfarrerin', 15, 88, 40, 'kursiv'], ['Erika Beispiel', 5, 100, 50, 'kursiv'],
  ['Ein erster Absatz mit zwei', 82, 28, 118], ['kurzen Zeilen.', 70, 40, 60], ['Hier beginnt der zweite Ab-', 82, 52, 118], ['satz mit einer Frage viel-', 70, 64, 130], ['leicht als Antwort erwar-', 70, 76, 130], ['ten. Und noch eine Zeile', 70, 88, 130], ['bis zum Rand der Spalte', 70, 100, 130],
  ['und weiter nebenan bis', 220, 40, 130], ['zum Ende.', 220, 52, 50], ['Dritter Absatz mit mehr', 232, 64, 118], ['Text in dieser Spalte.', 220, 76, 110],
]), { seite: 1, x: 0, y: 0, b: 400, h: 370 }).map((p) => p.text);
ok(JSON.stringify(foto) === JSON.stringify(['Ein erster Absatz mit zwei kurzen Zeilen.', 'Hier beginnt der zweite Absatz mit einer Frage vielleicht als Antwort erwarten. Und noch eine Zeile bis zum Rand der Spalte und weiter nebenan bis zum Ende.', 'Dritter Absatz mit mehr Text in dieser Spalte.', 'Pfarrerin Erika Beispiel']), 'Bildunterschrift neben dem Text steht am Ende', foto);

const satz = 'Liebe Gemeindemitglieder, in diesen Wochen freuen wir uns auf viele Begegnungen im Gemeindehaus und in der Kirche. ';
const heft = '<style>@page{size:148mm 210mm;margin:0}body{margin:0}section{height:209mm;padding:15mm;box-sizing:border-box;break-after:page;font:12pt sans-serif}</style><section><h1>Titel</h1></section><section>Seite zwei</section><section><h2>H O F F N U N G</h2><p>' + satz.repeat(2) + '</p><p>' + satz + '</p></section><section>Ende</section>';
const faltblatt = '<style>@page{size:210mm 910mm;margin:0}body{margin:0;font:10pt/13pt sans-serif}section{height:130mm;overflow:hidden;padding:4mm 10mm;box-sizing:border-box}article{columns:3;column-gap:6mm;margin-top:8mm;text-align:justify}p{margin:0;text-indent:4mm}h2{font-size:10pt;margin:0}</style>'
  + Array.from({ length: 14 }, (_, i) => '<section style="background:' + (i === 1 ? '#113355' : '#fff') + '">' + (i + 1) + '<article><h2>ABSCHNITT NUMMER ' + (i + 1) + '</h2><p>' + satz.repeat(6) + '</p><p>Ende ' + (i + 1) + '. ' + satz.repeat(3) + '</p></article></section>').join('');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'de-DE' }); const p = await c.newPage();
  const konsole = []; p.on('pageerror', (e) => konsole.push(e.message));
  try {
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/);
    const pdfs = {};
    for (const [name, html] of [['gemeindebrief-test', heft], ['faltblatt-test', faltblatt]]) {
      const s = await c.newPage(); await s.setContent(html); pdfs[name] = (await s.pdf({ preferCSSPageSize: true, printBackground: true })).toString('base64'); await s.close();
    }
    await p.goto(basis + '/wp-admin/post-new.php?post_type=gemeindebrief');
    await p.waitForFunction(() => window.wp?.apiFetch);
    const ids = await p.evaluate(async (pdfs) => { const r = {}; for (const [name, b64] of Object.entries(pdfs)) { const d = new FormData(); d.append('file', new Blob([Uint8Array.from(atob(b64), (z) => z.charCodeAt(0))], { type: 'application/pdf' }), name + '.pdf'); r[name] = (await wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body: d })).id; } return r; }, pdfs);
    // Fester Ausgangspunkt, egal welche Ausgaben es schon gibt.
    await p.evaluate(() => { ekgGemeindebrief.auswahl = '0-1-3'; });
    await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await p.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    const zu = p.locator('.components-modal__header button'); if (await zu.count()) await zu.first().click();
    if (!await p.locator('input[type=month]').count()) await p.getByRole('button', { name: 'Gemeindebrief', exact: true }).click();
    ok(await p.locator('.editor-sidebar .components-panel__body-toggle').count() > 0 && !await p.locator('.editor-sidebar .components-panel__body-toggle', { hasText: /^Bereiche$/ }).count(), 'Feld „Bereiche“ fehlt');
    await p.getByLabel('1. Ausgabe (Jahr und Monat): Monat').selectOption('12'); await p.getByLabel('1. Ausgabe (Jahr und Monat): Jahr').fill('2026');
    ok(await p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('title')) === 'Gemeindebrief Dezember 2026', 'Titel vorgeschlagen');
    await p.getByLabel('1. Ausgabe (Jahr und Monat): Monat').selectOption('11'); await p.getByLabel('1. Ausgabe (Jahr und Monat): Jahr').fill('0002'); await p.getByLabel('1. Ausgabe (Jahr und Monat): Monat').selectOption('12'); await p.getByLabel('1. Ausgabe (Jahr und Monat): Jahr').fill('2026');
    ok(await p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('title')) === 'Gemeindebrief Dezember 2026', 'Titel stimmt nach getippter Jahreszahl');
    await p.getByLabel('Heftnummer (freiwillig)').fill('Heft eins'); ok(await p.getByText('Sonst wird die Heftnummer nicht gespeichert.').count() === 1, 'falsche Heftnummer: Hinweis');
    await p.getByLabel('Heftnummer (freiwillig)').fill('1/27'); await p.getByLabel('Monate (freiwillig)').fill('Dezember bis Februar');
    await p.getByRole('button', { name: 'PDF hochladen oder wählen' }).click();
    const reiter = p.locator('#menu-item-browse:visible'); if (await reiter.count()) await reiter.click();
    await p.locator('.media-modal li.attachment[aria-label*="gemeindebrief-test"]').first().click();
    await p.getByRole('button', { name: 'Dieses PDF verwenden' }).click();
    await p.waitForSelector('#ekg-gb-text', { timeout: 40000 });
    const text = await p.inputValue('#ekg-gb-text'); console.log(text);
    ok(/Gemeindemitglieder/.test(text) && /HOFFNUNG/.test(text), 'Text der Seite 3 gelesen');
    ok(await p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('featured_media')) > 0, 'Titelbild gesetzt');
    await p.evaluate(() => { const x = document.querySelector('#ekg-gb-text'); const a = x.value.indexOf('Liebe'); x.focus(); x.setSelectionRange(a, x.value.length); });
    await p.getByRole('button', { name: 'Text übernehmen' }).click();
    ok(await p.evaluate(() => wp.data.select('core/block-editor').getBlocks().filter((x) => x.name === 'core/paragraph' && x.attributes.content.length > 20).length) === 2, 'zwei Absätze übernommen');
    await p.screenshot({ path: ziel + '/gemeindebrief-editor.png' });
    const r = await p.evaluate(async () => { const d = wp.data.dispatch('core/editor'); d.editPost({ status: 'publish' }); await d.savePost(); return { ok: wp.data.select('core/editor').didPostSaveRequestSucceed(), id: wp.data.select('core/editor').getCurrentPostId() }; });
    ok(r.ok, 'veröffentlicht', r);
    const a = await p.goto(basis + '/gemeindebrief/2026-12/'); ok(a.status() === 200 && /Alle Ausgaben/.test(await p.innerText('main')), 'Adresse nach Ausgabe', a.status());
    ok(/Gemeindebrief, Heft 1\/2027, Dezember bis Februar/.test(await p.innerText('body')), 'Heftnummer und Monate auf der Seite');
    const pdf = await p.locator('main a.btn').first().getAttribute('href'); ok((await p.request.get(pdf)).ok(), 'PDF abrufbar');
    for (const [n, w, h] of [['desktop', 1440, 1000], ['handy', 390, 844]]) {
      await p.setViewportSize({ width: w, height: h });
      for (const [s, u] of [['einzeln', '/gemeindebrief/2026-12/'], ['archiv', '/gemeindebrief/'], ['start', '/']]) { await p.goto(basis + u); ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `kein Querlauf ${s} ${n}`); await p.screenshot({ path: `${ziel}/gb-${s}-${n}.png`, fullPage: true }); }
    }

    // Faltblatt: lange PDF-Seiten mit je 7 Abschnitten
    const p2 = await c.newPage(); p2.on('pageerror', (e) => konsole.push(e.message));
    await p2.goto(basis + '/wp-admin/post-new.php?post_type=gemeindebrief'); await p2.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await p2.evaluate((id) => { ekgGemeindebrief.auswahl = '0-1-3'; wp.data.dispatch('core/editor').editPost({ meta: { ekg_ausgabe: '2026-11', ekg_pdf: id } }); }, ids['faltblatt-test']);
    if (!await p2.locator('input[type=month]').count()) await p2.getByRole('button', { name: 'Gemeindebrief', exact: true }).click();
    await p2.getByText('Faltblatt mit 14 Abschnitten.').waitFor({ timeout: 40000 }); ok(true, 'Faltblatt erkannt');
    await p2.getByRole('button', { name: 'Ansehen und auswählen' }).click();
    await p2.waitForFunction(() => document.querySelectorAll('.ekg-gb-abschnitte img').length === 14, null, { timeout: 40000 }); ok(true, '14 Vorschaubilder');
    await p2.getByRole('button', { name: 'Abschnitt 2 als Titelbild' }).click();
    await p2.waitForFunction(() => wp.data.select('core/editor').getEditedPostAttribute('featured_media') > 0, null, { timeout: 40000 });
    const bild = await p2.evaluate(async () => { const m = await wp.apiFetch({ path: '/wp/v2/media/' + wp.data.select('core/editor').getEditedPostAttribute('featured_media') }); const i = new Image(); i.src = m.source_url; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return [i.width, i.height, ...g.getImageData(600, 5, 1, 1).data, ...g.getImageData(600, i.height - 5, 1, 1).data]; });
    ok(bild[0] === 1200 && Math.abs(bild[1] - 743) < 3 && bild[2] < 40 && bild[6] < 40, 'Titelbild ist genau Abschnitt 2', bild);
    await p2.getByRole('button', { name: 'Abschnitt 10 als Einleitung' }).click();
    await p2.waitForFunction(() => /NUMMER 10/.test(document.querySelector('#ekg-gb-text')?.value), null, { timeout: 40000 });
    await p2.screenshot({ path: ziel + '/gemeindebrief-auswahl.png' });
    ok(await p2.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('meta').ekg_pdf_auswahl) === '0-2-10', 'Auswahl gemerkt');
    await p2.getByRole('button', { name: 'Fertig' }).click(); await p2.getByRole('button', { name: 'Text übernehmen' }).click();
    const bl = await p2.evaluate(() => wp.data.select('core/block-editor').getBlocks().filter((x) => String(x.attributes.content || '')).map((x) => [x.name, String(x.attributes.content)]));
    ok(bl.length === 3 && bl[0][0] === 'core/heading' && bl[0][1] === 'ABSCHNITT NUMMER 10' && bl[1][1].split('Liebe').length === 7 && bl[2][1].startsWith('Ende 10. Liebe') && !/\s-|- /.test(bl[1][1]), 'ganzer Text mit Überschrift über alle Spalten', bl);
    // Liste der Ausgaben: Titelbilder, die den ganzen Druckbogen zeigen, neu erzeugen. Ein PDF ohne erkennbare Teile übernimmt die Teilung der anderen.
    const ohneFalz = await c.newPage(); await ohneFalz.setContent(faltblatt.replace('</style>', 'section{position:relative}i{position:absolute;left:10mm;top:-1.5mm;font:10pt sans-serif}</style>').replace(/overflow:hidden;/, '').replace(/<\/article><\/section>/g, '</article><i>Diese Zeile liegt auf dem Falz</i></section>'));
    const schief = (await ohneFalz.pdf({ preferCSSPageSize: true, printBackground: true })).toString('base64'); await ohneFalz.close();
    const boegen = await p2.evaluate(async ([b64, gut]) => {
      const k = document.createElement('canvas'); k.width = 200; k.height = 860; k.getContext('2d').fillRect(0, 0, 200, 860);
      const hoch = async (blob, name) => { const d = new FormData(); d.append('file', blob, name); d.append('meta[ekg_copyright]', 'Test'); return (await wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body: d })).id; };
      const bild = await hoch(await new Promise((r) => k.toBlob(r, 'image/jpeg')), 'bogen.jpg'), pdf = await hoch(new Blob([Uint8Array.from(atob(b64), (z) => z.charCodeAt(0))], { type: 'application/pdf' }), 'schief-test.pdf');
      const r = []; for (const [aus, datei] of [['2097-03', pdf], ['2097-01', gut]]) r.push((await wp.apiFetch({ path: '/wp/v2/gemeindebrief', method: 'POST', data: { title: 'Bogen ' + aus, status: 'publish', featured_media: bild, meta: { ekg_ausgabe: aus, ekg_pdf: datei } } })).id);
      return { bild, pdf, r };
    }, [schief, ids['faltblatt-test']]);
    const p4 = await c.newPage(); p4.on('pageerror', (e) => konsole.push(e.message));
    await p4.goto(basis + '/wp-admin/edit.php?post_type=gemeindebrief');
    await p4.evaluate((nr) => { ekgTitelbilder.splice(0, 99, ...ekgTitelbilder.filter((x) => nr.includes(x.id))); }, boegen.r);
    await p4.evaluate(() => { document.querySelector('#ekg-titelbilder button').click(); });
    await p4.getByText(/sind neu/).waitFor({ timeout: 60000 });
    const neu = await p4.evaluate(async ({ r }) => { const a = []; for (const id of r) { const x = await wp.apiFetch({ path: '/wp/v2/gemeindebrief/' + id }), m = await wp.apiFetch({ path: '/wp/v2/media/' + x.featured_media }); a.push([x.meta.ekg_pdf_auswahl.split('-')[0], m.media_details.width, m.media_details.height, m.id]); } return a; }, boegen);
    ok(neu.every((x) => x[1] === 1200 && x[2] < 800) && neu.map((x) => x[0]).sort().join() === '0,7', 'Titelbilder aus der Liste neu erzeugt, auch ohne erkennbare Teile', [neu, await p4.innerText('#ekg-titelbilder')]);
    await p4.reload(); ok(!(await p4.locator('#ekg-titelbilder').count()) || !(await p4.evaluate((nr) => ekgTitelbilder.some((x) => nr.includes(x.id)), boegen.r)), 'danach kein Hinweis mehr');
    await p4.close();
    await p2.evaluate(async ({ bild, pdf, r, neu }) => { for (const w of [...r.map((i) => '/wp/v2/gemeindebrief/' + i), ...[bild, pdf, ...neu].map((i) => '/wp/v2/media/' + i)]) await wp.apiFetch({ path: w + '?force=true', method: 'DELETE' }); }, { ...boegen, neu: neu.map((x) => x[3]) });
    // Startseite: Der Block ist dort schmal, Text und querformatiges Titelbild brauchen trotzdem Platz.
    await p2.evaluate(async () => { const d = wp.data.dispatch('core/editor'); d.editPost({ status: 'publish', meta: { ekg_ausgabe: '2098-11' } }); await d.savePost(); });
    const nr = await p2.evaluate(() => wp.data.select('core/editor').getCurrentPostId());
    for (const breite of [1440, 1024, 390]) {
      const p3 = await c.newPage(); await p3.setViewportSize({ width: breite, height: 900 }); await p3.goto(basis + '/');
      const m = await p3.locator('.gemeindebrief-aktuell .gemeindebrief').evaluate((x) => { const [b, t] = [...x.children].map((k) => k.getBoundingClientRect().width); return { quer: x.classList.contains('quer'), bild: b, text: t, raus: [...x.querySelectorAll('h3, p')].some((k) => k.scrollWidth > k.clientWidth + 1) }; });
      ok(m.quer && m.bild >= 250 && m.text >= 250 && !m.raus, 'Startseite ' + breite + ': Titelbild und Text haben Platz', m)
      const h = await p3.evaluate(() => ['.neuestes-video .flaeche', '.gemeindebrief-aktuell .titelbild img'].map((w) => document.querySelector(w)?.getBoundingClientRect()).map((r) => r && [Math.round(r.top), Math.round(r.left), Math.round(r.width)]));
      if (h[0] && h[0][1] !== h[1][1] && await p3.locator('.neuestes-video .leiste-kopf a').count())   // braucht ein Video und die Seite „Predigten“
         ok(Math.abs(h[0][0] - h[1][0]) <= 1, 'Startseite ' + breite + ': Video und Titelbild auf gleicher Höhe', h);
      await p3.close();
    }
    await p2.evaluate((id) => wp.apiFetch({ path: '/wp/v2/gemeindebrief/' + id + '?force=true', method: 'DELETE' }), nr);
    await p2.close();
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 600)); await p.screenshot({ path: ziel + '/gemeindebrief-fehler.png' }); }
  ok(!konsole.length, 'keine JavaScript-Fehler', konsole);
  await b.close(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
