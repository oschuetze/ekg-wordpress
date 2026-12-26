// Prüft, dass neue Inhalte den Bereich schon gewählt haben, aus dem heraus sie angelegt werden.
// Aufruf: NODE_PATH=$(npm root -g) node vorauswahl.js [Bildordner]. Braucht die Seitenstruktur, die Testkonten aus abkuerzungen-konten.php und admin/admin.
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2];
(async () => {
  const b = await chromium.launch(); let fehler = 0;
  const ok = (ist, soll, was) => { const gut = ist === soll; if (!gut) fehler++; console.log(gut ? 'ok' : 'FEHLER', was, gut ? '' : `| ist: ${ist}, soll: ${soll}`); };
  const anmelden = async (name, passwort) => {
    const p = await (await b.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', name); await p.fill('#user_pass', passwort); await p.click('#wp-submit'); await p.waitForLoadState(); return p;
  };
  const offen = p => p.waitForFunction(() => window.ekgKern && window.wp?.data?.select('core/editor')?.getEditedPostAttribute('bereich'));
  const gewaehlt = p => p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('bereich').map(id => ekgKern.bereiche.find(x => x.id === id).slug).join());
  const editor = async (p, url) => { await p.goto(url); await offen(p); return gewaehlt(p); };
  const link = (p, wo, text) => p.locator(wo).filter({ hasText: new RegExp('^' + text + '$') }).first().evaluate(a => a.href);
  const speichern = p => p.evaluate(async () => { const d = wp.data.dispatch('core/editor'); d.editPost({ title: 'Test: Vorauswahl' }); await d.savePost(); const s = wp.data.select('core/editor'); const r = await wp.apiFetch({ path: `/wp/v2/${{ post: 'posts', page: 'pages' }[s.getCurrentPostType()]}/${s.getCurrentPostId()}?context=edit&_=${Date.now()}` }); return r.bereich.map(id => ekgKern.bereiche.find(x => x.id === id).slug).join(); });
  const loeschen = p => p.evaluate(() => { const s = wp.data.select('core/editor'); return wp.apiFetch({ path: `/wp/v2/${{ post: 'posts', page: 'pages' }[s.getCurrentPostType()]}/${s.getCurrentPostId()}?force=true`, method: 'DELETE' }); });

  const admin = async p => {
    for (const [seite, soll] of [['/', 'kirchengemeinde'], ['/kita-hirtenweg/', 'hirtenweg'], ['/kiga-horber-wald/', 'horber-wald']]) {
      await p.goto(basis + seite);
      const ziele = [];
      for (const t of ['Nachricht', 'Termin', 'Seite', 'Person im Team|Ansprechpartner']) ziele.push([t, await link(p, '.abk-gruppen a[href*="post-new.php"]', `(?:${t})`)]);
      ziele.push(['Leiste oben', await link(p, '#wp-admin-bar-new-content-default a', 'Beitrag')]);
      ok(/bereich=/.test(await link(p, '.abk-gruppen a[href*="post-new.php"]', 'Jahreslosung')), false, seite + ' Jahreslosung ohne Bereich');
      for (const [t, url] of ziele) { ok(await editor(p, url), soll, seite + ' ' + t); if (bilder && t === 'Seite') await p.screenshot({ path: `${bilder}/vorauswahl-${soll}.png` }); }
    }
    await p.goto(basis + '/kita-hirtenweg/'); await editor(p, await link(p, '.abk-gruppen a', 'Nachricht'));
    ok(await speichern(p), 'hirtenweg', 'gespeicherte Nachricht gehört zur Kita'); await loeschen(p);
    await p.goto(basis + '/wp-admin/edit.php?bereich=horber-wald'); ok(await editor(p, await p.locator('.page-title-action').first().evaluate(a => a.href)), 'horber-wald', 'Knopf über der gefilterten Liste');
    ok(await editor(p, basis + '/wp-admin/post-new.php'), 'kirchengemeinde', 'ohne Angabe');
    ok(await editor(p, basis + '/wp-admin/post-new.php?bereich=gibt-es-nicht'), 'kirchengemeinde', 'unbekannter Bereich');
  };
  const seiten = async p => {
    const neu = basis + '/wp-admin/post-new.php?post_type=page&bereich=kirchengemeinde';
    const unter = async slug => { await p.evaluate(async s => { const [e] = await wp.apiFetch({ path: '/wp/v2/pages?slug=' + s }); wp.data.dispatch('core/editor').editPost({ parent: e.id }); }, slug); await p.waitForTimeout(1500); };
    await editor(p, neu); await unter('kita-hirtenweg'); ok(await gewaehlt(p), 'hirtenweg', 'neue Seite folgt der übergeordneten Seite');
    await unter('kiga-horber-wald'); ok(await gewaehlt(p), 'horber-wald', 'und auch einem Wechsel'); ok(await speichern(p), 'horber-wald', 'gespeicherte Unterseite'); await loeschen(p);
    await editor(p, neu); await p.evaluate(() => wp.data.dispatch('core/editor').editPost({ bereich: [ekgKern.bereiche.find(x => x.slug === 'horber-wald').id] }));
    await unter('kita-hirtenweg'); ok(await gewaehlt(p), 'horber-wald', 'eigene Wahl bleibt');
  };
  const konten = async () => {
    const p = await anmelden('abk_kita', 'test-abk_kita');
    await p.goto(basis + '/'); ok(await editor(p, await link(p, '.abk-gruppen a', 'Nachricht')), 'hirtenweg', 'Kita-Konto auf der Startseite: eigener Bereich statt fremder');
    ok(await speichern(p), 'hirtenweg', 'Kita-Konto kann speichern');
    const q = await anmelden('abk_red', 'test-abk_red');
    await q.goto(basis + '/kita-hirtenweg/'); ok(await editor(q, await link(q, '.abk-gruppen a', 'Nachricht')), 'kirchengemeinde', 'Gemeinde-Konto auf einer Kita-Seite: eigener Bereich');
  };
  // Nur einmal als admin anmelden: Bei gleichzeitigen Anmeldungen desselben Kontos verliert WordPress eine Sitzung.
  const a = await anmelden('admin', 'admin');
  await Promise.all([admin(a), seiten(await a.context().newPage()), konten()]);
  await b.close(); console.log(fehler ? fehler + ' Fehler' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
