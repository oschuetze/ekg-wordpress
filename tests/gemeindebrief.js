// Gemeindebrief im Editor: PDF wählen, Titelbild und Einleitung erzeugen, veröffentlichen. Braucht admin/admin und in der Mediathek eine Datei „gemeindebrief-test.pdf“ mit Text auf Seite 3.
// Aufruf: NODE_PATH=$(npm root -g) node tests/gemeindebrief.js [Bildordner]
const { chromium } = require('playwright');
const { ekgPdfText: t } = require('../wp-content/plugins/ekg-gemeindebrief/assets/text.js');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
ok(t.bereinigen('Die Gemein-\nde trifft sich im Baden-\nWürttemberg-Haus. Kinder-\nund Jugendarbeit , H o f f n u n g macht Mut.') === 'Die Gemeinde trifft sich im Baden-Württemberg-Haus. Kinder- und Jugendarbeit, Hoffnung macht Mut.', 'Text bereinigt');
(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'de-DE' }); const p = await c.newPage();
  const konsole = []; p.on('pageerror', (e) => konsole.push(e.message));
  try {
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/);
    await p.goto(basis + '/wp-admin/post-new.php?post_type=gemeindebrief');
    await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await p.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    const zu = p.locator('.components-modal__header button'); if (await zu.count()) await zu.first().click();
    if (!await p.locator('input[type=month]').count()) await p.getByRole('button', { name: 'Gemeindebrief', exact: true }).click();
    await p.fill('input[type=month]', '2026-12');
    ok(await p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('title')) === 'Gemeindebrief Dezember 2026', 'Titel vorgeschlagen');
    await p.getByRole('button', { name: 'PDF hochladen oder wählen' }).click();
    const reiter = p.locator('#menu-item-browse:visible'); if (await reiter.count()) await reiter.click();
    await p.locator('.media-modal li.attachment[aria-label*="gemeindebrief-test"]').first().click();
    await p.getByRole('button', { name: 'Dieses PDF verwenden' }).click();
    await p.waitForSelector('#ekg-gb-text', { timeout: 40000 });
    const text = await p.inputValue('#ekg-gb-text'); console.log(text);
    ok(/Gemeindemitglieder/.test(text) && /HOFFNUNG/.test(text), 'Text der Seite 3 gelesen');
    ok(await p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('featured_media')) > 0, 'Titelbild gesetzt');
    await p.getByRole('button', { name: 'Markierten Text übernehmen' }).click(); ok(await p.locator('.components-notice', { hasText: 'zuerst im Textfeld' }).count() === 1, 'ohne Markierung Hinweis');
    await p.evaluate(() => { const x = document.querySelector('#ekg-gb-text'); const a = x.value.indexOf('Liebe'); x.focus(); x.setSelectionRange(a, x.value.length); });
    await p.getByRole('button', { name: 'Markierten Text übernehmen' }).click();
    ok(await p.evaluate(() => wp.data.select('core/block-editor').getBlocks().filter((x) => x.name === 'core/paragraph' && x.attributes.content.length > 20).length) === 2, 'zwei Absätze übernommen');
    await p.screenshot({ path: ziel + '/gemeindebrief-editor.png' });
    const r = await p.evaluate(async () => { const d = wp.data.dispatch('core/editor'); d.editPost({ status: 'publish' }); await d.savePost(); return { ok: wp.data.select('core/editor').didPostSaveRequestSucceed(), id: wp.data.select('core/editor').getCurrentPostId() }; });
    ok(r.ok, 'veröffentlicht', r);
    const a = await p.goto(basis + '/gemeindebrief/2026-12/'); ok(a.status() === 200 && /Alle Ausgaben/.test(await p.innerText('main')), 'Adresse nach Ausgabe', a.status());
    const pdf = await p.locator('main a.btn').first().getAttribute('href'); ok((await p.request.get(pdf)).ok(), 'PDF abrufbar');
    for (const [n, w, h] of [['desktop', 1440, 1000], ['handy', 390, 844]]) {
      await p.setViewportSize({ width: w, height: h });
      for (const [s, u] of [['einzeln', '/gemeindebrief/2026-12/'], ['archiv', '/gemeindebrief/'], ['start', '/']]) { await p.goto(basis + u); ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `kein Querlauf ${s} ${n}`); await p.screenshot({ path: `${ziel}/gb-${s}-${n}.png`, fullPage: true }); }
    }
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 600)); await p.screenshot({ path: ziel + '/gemeindebrief-fehler.png' }); }
  ok(!konsole.length, 'keine JavaScript-Fehler', konsole);
  await b.close(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
