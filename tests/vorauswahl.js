// Prüft, dass neue Inhalte den Bereich schon gewählt haben, aus dem heraus sie angelegt werden, und dass Listen gleich danach gefiltert sind.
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
      await p.goto(basis + seite);
      const listen = [];
      for (const t of ['Nachrichten', 'Termine', 'Seiten', 'Ansprechpartner', 'Besondere Veranstaltungen']) listen.push([t, await link(p, '.abk-gruppen a[href*="edit.php"]', t)]);
      for (const [t, url] of listen) {
        await p.goto(url); ok(await p.locator('.ekg-bereich-zeile a.current').evaluate(a => new URL(a.href).searchParams.get('bereich')), soll, `${seite} Liste ${t} gefiltert`);
        if (t === 'Besondere Veranstaltungen') ok(new URL(p.url()).searchParams.get('ekg_besonders'), '1', seite + ' eigener Filter bleibt');
        if (bilder && t === 'Nachrichten') await p.screenshot({ path: `${bilder}/liste-${soll}.png` });
      }
      await p.goto(basis + seite); ok((await p.locator('.abk-gruppen a[href*="post_status=future"]').evaluateAll(l => l.map(a => a.href))).some(h => /bereich=/.test(h)), false, seite + ' „Geplant“ zählt alle Bereiche und bleibt ungefiltert');
    }
    await p.goto(basis + '/kita-hirtenweg/'); await editor(p, await link(p, '.abk-gruppen a', 'Nachricht'));
    ok(await speichern(p), 'hirtenweg', 'gespeicherte Nachricht gehört zur Kita'); await loeschen(p);
    await p.goto(basis + '/wp-admin/edit.php?bereich=horber-wald'); ok(await editor(p, await p.locator('.page-title-action').first().evaluate(a => a.href)), 'horber-wald', 'Knopf über der gefilterten Liste');
    ok(await editor(p, basis + '/wp-admin/post-new.php'), 'kirchengemeinde', 'ohne Angabe');
    ok(await editor(p, basis + '/wp-admin/post-new.php?bereich=gibt-es-nicht'), 'kirchengemeinde', 'unbekannter Bereich');
  };
  // Je ein Eintrag für Gemeinde und Kita: Auf jeder Seite zählt nur der eigene Bereich, die Liste öffnet sich passend gefiltert.
  const freigaben = async p => {
    await p.goto(basis + '/wp-admin/post-new.php'); await offen(p);
    const ids = await p.evaluate(async () => { const l = []; for (const s of ['kirchengemeinde', 'hirtenweg']) l.push((await wp.apiFetch({ path: '/wp/v2/posts', method: 'POST', data: { title: 'Test: Freigabe ' + s, status: 'pending', bereich: [ekgKern.bereiche.find(x => x.slug === s).id] } })).id); return l; });
    for (const [seite, soll, fremd] of [['/', 'kirchengemeinde', 'hirtenweg'], ['/kita-hirtenweg/', 'hirtenweg', 'kirchengemeinde']]) {
      await p.goto(basis + seite); const a = p.locator('.abk-gruppen a').filter({ hasText: /^Zur Freigabe: / }); const zahl = (await a.innerText()).match(/\d+/)[0];
      await a.click(); await p.waitForLoadState();
      ok(new URL(p.url()).searchParams.get('bereich'), soll, seite + ' „Zur Freigabe“ gefiltert');
      ok(String(await p.locator('.wp-list-table tbody tr').count()), zahl, seite + ' Zahl passt zur Liste');
      ok(await p.getByText('Test: Freigabe ' + soll).count() + ' ' + await p.getByText('Test: Freigabe ' + fremd).count(), '1 0', seite + ' nur der eigene Bereich');
      if (bilder) await p.screenshot({ path: `${bilder}/freigabe-${soll}.png` });
    }
    await p.goto(basis + '/kiga-horber-wald/'); ok(await p.locator('.abk-gruppen a').filter({ hasText: /^Zur Freigabe: / }).count(), 0, 'Kita ohne offene Freigaben: keine Zeile');
    await p.goto(basis + '/wp-admin/post-new.php'); await offen(p); await p.evaluate(async l => { for (const id of l) await wp.apiFetch({ path: `/wp/v2/posts/${id}?force=true`, method: 'DELETE' }); }, ids);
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
    await p.goto(basis + '/kita-hirtenweg/'); ok(/bereich=hirtenweg/.test(await link(p, '.abk-gruppen a', 'Nachrichten')), true, 'Kita-Konto auf der eigenen Seite: Liste gefiltert');
    await p.goto(basis + '/'); ok(/bereich=/.test(await link(p, '.abk-gruppen a', 'Nachrichten')), false, 'Kita-Konto auf fremder Seite: Liste ungefiltert');
  };
  // Nur einmal als admin anmelden: Bei gleichzeitigen Anmeldungen desselben Kontos verliert WordPress eine Sitzung.
  const a = await anmelden('admin', 'admin');
  await freigaben(a);
  await Promise.all([admin(a), seiten(await a.context().newPage()), konten()]);
  await b.close(); console.log(fehler ? fehler + ' Fehler' : 'alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
