// Freigabe geänderter Inhalte im Browser, vom Knopf auf der Website bis zur Übernahme.
// Aufruf: NODE_PATH=$(npm root -g) node freigabe.js [Bildordner]. Vorher freigabe.php ausführen (legt die Konten an), dazu admin/admin.
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2];
(async () => {
  const b = await chromium.launch(); let fehler = 0;
  const ok = (gut, was, ist) => { if (!gut) fehler++; console.log(gut ? 'ok' : 'FEHLER', was, gut ? '' : '| ist: ' + JSON.stringify(ist)); };
  const anmelden = async (name, passwort) => {
    const p = await (await b.newContext({ viewport: { width: 1360, height: 900 }, deviceScaleFactor: bilder ? 2 : 1 })).newPage();
    p.on('pageerror', e => ok(false, name + ': JavaScript', e.message));
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', name); await p.fill('#user_pass', passwort); await p.click('#wp-submit'); await p.waitForLoadState(); return p;
  };
  const bild = (p, name) => bilder ? p.screenshot({ path: `${bilder}/${name}.png` }) : null;
  const editor = async p => { await p.waitForFunction(() => window.ekgKern && window.wp?.data?.select('core/editor')?.getCurrentPostId?.() && document.querySelector('.editor-header__settings .is-primary')); await p.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); }); await p.waitForTimeout(1500); const sperre = p.locator('.components-modal__frame a, .components-modal__frame button', { hasText: 'Übernehmen' }); if (await sperre.count()) { await sperre.click(); await p.waitForLoadState(); await editor(p); } };
  const absenden = async p => { await p.locator('.editor-header__settings .editor-post-publish-button__button').click(); await p.locator('.editor-post-publish-panel .editor-post-publish-button').click(); };
  const feld = (p, name) => p.evaluate(n => wp.data.select('core/editor').getCurrentPostAttribute(n), name);
  const text = p => p.locator('body').innerText();

  const a = await anmelden('admin', 'admin'); await a.goto(basis + '/wp-admin/post-new.php'); await editor(a);
  const api = (path, method = 'GET', data) => a.evaluate(o => wp.apiFetch(o), { path, method, data });
  const absatz = t => `<!-- wp:paragraph --><p>${t}</p><!-- /wp:paragraph -->`;
  const kg = (await api('/wp/v2/bereich?slug=kirchengemeinde'))[0].id;
  const seite = await api('/wp/v2/pages', 'POST', { title: 'Prüfseite Chor', content: absatz('Der Chor probt montags um 19 Uhr.'), status: 'publish', bereich: [kg] });
  const termin = await api('/wp/v2/veranstaltung', 'POST', { title: 'Prüftermin', status: 'publish', bereich: [kg], meta: { ekg_beginn: '2027-03-01T10:00' } });

  // Redaktion: ändern und einreichen
  const r = await anmelden('red_kg', 'test-red_kg');
  await r.goto(seite.link); ok(await r.locator('#wp-admin-bar-edit').count() === 1, 'Knopf in der Leiste oben');
  await r.locator('.abkuerzungen a.btn').click(); await editor(r);
  const kopie = await feld(r, 'id'); ok(kopie !== seite.id && await (await text(r)).includes('Das ist eine Änderung an „Prüfseite Chor“'), 'Editor öffnet die Kopie mit Hinweis');
  await r.evaluate(t => { wp.data.dispatch('core/editor').editPost({ title: 'Prüfseite Kirchenchor' }); wp.data.dispatch('core/block-editor').resetBlocks(wp.blocks.parse(t)); }, absatz('Der Chor probt dienstags um 20 Uhr.'));
  await bild(r, '1-aendern'); await absenden(r); await r.waitForFunction(() => 'pending' === wp.data.select('core/editor').getCurrentPostAttribute('status')); ok(true, 'eingereicht');
  await r.goto(seite.link); ok((await text(r)).includes('montags um 19 Uhr'), 'alte Fassung bleibt online');
  await r.goto(`${basis}/wp-admin/post.php?post=${termin.id}&action=edit`); ok((await text(r)).includes('Änderung vorbereiten'), 'alter Link zum Bearbeiten erklärt den Weg');

  // Freigabe: Liste, Prüfseite, zurückgeben
  const f = await anmelden('frei_kg', 'test-frei_kg');
  await f.goto(basis + '/'); await f.locator('.abkuerzungen a', { hasText: /^Zur Freigabe: / }).click(); await f.waitForLoadState(); await bild(f, '2-liste');
  await f.locator('a.row-title', { hasText: 'Prüfseite Kirchenchor' }).click(); await f.waitForLoadState(); await bild(f, '3-pruefen');
  ok(await f.locator('table.diff ins').count() > 0, 'Unterschied ist markiert');
  const v = await f.context().newPage(); await v.goto(await f.locator('a', { hasText: 'Vorschau der neuen Fassung' }).getAttribute('href')); ok((await text(v)).includes('dienstags um 20 Uhr'), 'Vorschau zeigt die neue Fassung'); await v.close();
  await f.fill('#ekg-nachricht', 'Bitte noch den Raum nennen.'); await f.click('button[value="zurueck"]'); await f.waitForLoadState();
  ok((await text(f)).includes('wieder ein Entwurf') && await f.locator('a.row-title', { hasText: 'Prüfseite Kirchenchor' }).count() === 0, 'zurückgegeben');

  // Freigabe im Editor
  await f.goto(`${basis}/wp-admin/post.php?post=${kopie}&action=edit`); await editor(f);
  await absenden(f); await f.waitForURL(/page=ekg-freigabe&ekg_hinweis=freigegeben/, { timeout: 20000 }); await f.waitForLoadState(); await bild(f, '4-freigegeben');
  ok((await text(f)).includes('Freigegeben: „Prüfseite Kirchenchor“'), 'nach der Freigabe zurück zur Liste');
  await f.goto(seite.link); ok((await text(f)).includes('dienstags um 20 Uhr'), 'neue Fassung ist online');

  // Termin: Kästen, die an der Kopie nichts bewirken, fehlen. Freigabe über den Knopf der Prüfseite.
  await r.goto(`${basis}/wp-admin/post.php?post=${termin.id}&action=edit`); await r.click('a.button'); await editor(r);
  const plugins = await r.evaluate(() => wp.plugins.getPlugins().map(p => p.name).concat(wp.plugins.getPlugins('core').map(p => p.name)));
  ok(plugins.includes('ekg-termin') && !plugins.some(n => ['ekg-push', 'ekg-social', 'ekg-anmeldung'].includes(n)), 'Kästen im Editor', plugins);
  const tk = await feld(r, 'id'); await r.evaluate(() => wp.data.dispatch('core/editor').editPost({ meta: { ekg_beginn: '2027-03-02T11:30' }, status: 'pending' })); await r.evaluate(() => wp.data.dispatch('core/editor').savePost());
  await f.goto(`${basis}/wp-admin/post.php?post=${termin.id}&action=edit`); await editor(f); ok((await text(f)).includes('Änderung, die auf Freigabe wartet'), 'Hinweis am Original auf die offene Änderung'); await bild(f, '5-original');
  await f.goto(`${basis}/wp-admin/admin.php?page=ekg-freigabe&aenderung=${tk}`); await bild(f, '6-termin'); await f.click('button[value="freigeben"]'); await f.waitForLoadState();
  ok('2027-03-02T11:30' === (await api('/wp/v2/veranstaltung/' + termin.id + '?context=edit')).meta.ekg_beginn, 'Termin ist verschoben');

  await api(`/wp/v2/pages/${seite.id}?force=true`, 'DELETE'); await api(`/wp/v2/veranstaltung/${termin.id}?force=true`, 'DELETE');
  await b.close(); console.log(fehler ? fehler + ' Fehler' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
