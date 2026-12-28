// Startseiten-Box im Editor anlegen, vorab ansehen, veröffentlichen, kopieren und den Platz einstellen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/startbox.js [Bildordner]. Braucht demo.php und admin/admin. Räumt hinter sich auf.
const { chromium } = require('playwright'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : JSON.stringify(i) ?? ''); };
const tag = (t) => new Date(Date.now() + t * 864e5).toLocaleDateString('sv-SE', { timeZone: 'Europe/Berlin' });
const deutsch = (t) => t.split('-').reverse().join('.');
(async () => {
  const b = await chromium.launch(), p = await (await b.newContext({ viewport: { width: 1440, height: 1100 }, deviceScaleFactor: bilder ? 2 : 1 })).newPage(), gast = await (await b.newContext({ reducedMotion: 'reduce', deviceScaleFactor: bilder ? 2 : 1 })).newPage();
  p.on('pageerror', (e) => ok(false, 'JavaScript', e.message)); gast.on('pageerror', (e) => ok(false, 'JavaScript Website', e.message));
  await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForLoadState();
  const weg = [], bereit = async () => { await p.waitForFunction(() => window.ekgKern && wp.data.select('core/editor')?.getCurrentPostId() && wp.data.select('core/editor').getEditedPostAttribute('meta')); await p.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/preferences').set('core/edit-post', 'fullscreenMode', false); }); await p.waitForTimeout(500); };
  const sichern = (daten = {}) => p.evaluate(async (d) => { const e = wp.data.dispatch('core/editor'), s = wp.data.select('core/editor'); e.editPost(d); await e.savePost(); return { id: s.getCurrentPostId(), gut: s.didPostSaveRequestSucceed(), status: s.getCurrentPostAttribute('status'), meta: s.getCurrentPostAttribute('meta'), hinweis: wp.data.select('core/notices').getNotices().map((n) => `${n.content} ${n.details || ''}`).join(' | ') }; }, daten);
  const auf = async (name) => { const k = p.getByRole('button', { name, exact: true }); await k.waitFor(); if ('true' !== await k.getAttribute('aria-expanded')) await k.click(); };

  /* Anlegen */
  await p.goto(basis + '/wp-admin/post-new.php?post_type=ekg_startbox'); await bereit();
  await p.evaluate(() => { wp.data.dispatch('core/editor').editPost({ title: 'Kinderferienspiele 2031' }); wp.data.dispatch('core/block-editor').insertBlocks(wp.blocks.createBlock('core/paragraph', { content: 'Für Kinder von 7 bis 12 Jahren. Die Anmeldung ist geöffnet.' })); });
  let r = await sichern({ status: 'publish' }); if (r.id) weg.push(r.id); ok(!r.gut && /Zeigen bis/.test(r.hinweis), 'ohne „Zeigen bis“ kommt eine klare Meldung', r);
  await p.evaluate(() => wp.data.dispatch('core/editor').editPost({ status: 'draft' }));
  if (!await p.getByRole('button', { name: 'Zeigen auf der Startseite', exact: true }).count()) await p.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'));
  await auf('Zeigen auf der Startseite'); await p.getByLabel('Zeigen von', { exact: true }).fill(deutsch(tag(2))); await p.getByLabel('Zeigen bis', { exact: true }).fill(deutsch(tag(9)));
  await auf('Knopf'); await p.getByLabel('Text des Knopfs').fill('Zur Anmeldung'); await p.getByLabel('Ziel des Knopfs').fill('gebet');
  const vorschlag = p.locator('.block-editor-url-input__suggestion').first(); await vorschlag.waitFor({ timeout: 15000 }).then(() => vorschlag.click(), () => ok(false, 'Vorschläge für das Ziel'));
  await auf('Gottesdienste aus dem Kalender'); await p.getByLabel('Erster Tag', { exact: true }).fill(deutsch(tag(0))); await p.getByLabel('Letzter Tag', { exact: true }).fill(deutsch(tag(21)));
  ok(await p.locator('.ekg-box-ziel').first().evaluate((e) => { const l = e.closest('.interface-complementary-area'); return l.scrollWidth <= l.clientWidth && e.getBoundingClientRect().width > 150; }), 'das Zielfeld passt in die Seitenleiste');
  if (bilder) await p.screenshot({ path: `${bilder}/editor.png` });
  r = await sichern(); ok(r.gut && 'draft' === r.status && r.meta.ekg_box_bis === tag(9) && /^http/.test(r.meta.ekg_box_ziel), 'Entwurf gespeichert, Ziel aus der Suche', r); if (!weg.includes(r.id)) weg.push(r.id);

  const sichtbar = (text) => p.getByText(text).filter({ visible: true }).first();
  await p.setViewportSize({ width: 390, height: 844 }); await p.goto(`${basis}/wp-admin/post.php?action=edit&post=${r.id}`); await bereit(); await sichtbar('Die Gottesdienste kommen auf der Startseite').waitFor({ timeout: 15000 }).catch(() => {});
  ok(await sichtbar('Die Gottesdienste kommen auf der Startseite').isVisible() && await sichtbar('Auf der Startseite ansehen').isVisible(), 'Hinweis auf die Gottesdienste auch auf dem Handy'); if (bilder) await p.screenshot({ path: `${bilder}/hinweis-handy.png` });
  await p.setViewportSize({ width: 1440, height: 1100 }); await p.goto(`${basis}/wp-admin/post.php?action=edit&post=${r.id}`); await bereit(); await p.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document')); await auf('Zeigen auf der Startseite');

  /* Vorab ansehen */
  const link = await p.getByRole('link', { name: /^Auf der Startseite ansehen/ }).first().getAttribute('href');
  const probe = await p.context().newPage(); await probe.goto(link); ok(await probe.locator('.startbox h2').innerText() === 'Kinderferienspiele 2031', 'Entwurf vorab auf der Startseite'); await probe.close();
  await gast.goto(link); ok(!await gast.locator('.startbox').count(), 'Gäste sehen den Entwurf nicht');

  /* Veröffentlichen */
  r = await sichern({ status: 'publish', meta: { ekg_box_von: '' } }); ok(r.gut && 'publish' === r.status, 'veröffentlicht', r);
  const platz = async (name) => { await p.goto(basis + '/wp-admin/admin.php?page=ekg-einrichtung'); await p.getByLabel(name, { exact: true }).check(); if (bilder) await p.locator('#startbox').scrollIntoViewIfNeeded().then(() => p.screenshot({ path: `${bilder}/einstellung.png` })); await p.getByRole('button', { name: 'Platz speichern' }).click(); await p.waitForLoadState(); };
  for (const [name, kurz] of [['Unter dem Kirchenfenster', 'unten'], ['Ganz oben', 'oben']]) {
    await platz(name);
    for (const [w, h] of [[1280, 1000], [800, 1000], [390, 844], [320, 600]]) {
      await gast.setViewportSize({ width: w, height: h }); await gast.goto(basis + '/');
      const l = await gast.evaluate(() => { const x = document.querySelector('.startbox').getBoundingClientRect(), y = document.querySelector('.fenster').getBoundingClientRect(); return { oben: x.bottom <= y.top, unten: x.top >= y.bottom, breite: document.documentElement.scrollWidth <= innerWidth, buendig: Math.abs(x.left - y.left) < 1 && Math.abs(x.right - y.right) < 1, tage: document.querySelectorAll('.startbox-tage li').length, text: [...document.querySelectorAll('.startbox-text p')].every((e) => Math.abs(e.getBoundingClientRect().width - e.parentElement.getBoundingClientRect().width) < 1) }; });
      ok(l[kurz] && l.breite && l.buendig && l.text && l.tage > 0, `${kurz}, ${w} Pixel`, l);
      if (bilder) await gast.screenshot({ path: `${bilder}/${kurz}-${w}.png` });
    }
  }

  /* Kopieren */
  await p.goto(basis + '/wp-admin/edit.php?post_type=ekg_startbox'); if (bilder) await p.screenshot({ path: `${bilder}/liste.png` });
  await p.locator(`#post-${weg.at(-1)}`).hover(); await p.locator(`#post-${weg.at(-1)} .ekg_kopieren a`).click(); await bereit();
  r = await p.evaluate(() => { const s = wp.data.select('core/editor'); return { id: s.getCurrentPostId(), status: s.getCurrentPostAttribute('status'), text: s.getEditedPostContent(), meta: s.getCurrentPostAttribute('meta') }; }); weg.push(r.id);
  ok('draft' === r.status && /7 bis 12/.test(r.text) && 'Zur Anmeldung' === r.meta.ekg_box_knopf && !r.meta.ekg_box_bis && !r.meta.ekg_box_ziel, 'Kopie mit Text, ohne alte Tage und Ziel', r);
  for (const id of new Set(weg)) await p.evaluate((i) => wp.apiFetch({ path: `/wp/v2/ekg_startbox/${i}?force=true`, method: 'DELETE' }), id).catch((e) => ok(false, 'aufräumen', e.message));
  await b.close(); console.log(f ? `${f} Fehler` : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
