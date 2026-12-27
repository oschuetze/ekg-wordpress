// Vorschau-Link, aufgeräumtes Profil, Infobox, Zeitleiste und Diagramm im Editor und auf der Website.
// Aufruf: NODE_PATH=$(npm root -g) node tests/vorschau.js [Bildordner]. Braucht admin/admin und wp im Pfad (oder WP=anderer Befehl). Räumt hinter sich auf.
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : i ?? ''); };
const weg = `foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 's' => 'Vorschauprobe' ) ) as $p ) { wp_delete_post( $p->ID, true ); } $u = username_exists( 'vorschau-red' ); if ( $u ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u ); }`;
(async () => {
  wp(weg + `$i = wp_insert_user( array( 'user_login' => 'vorschau-red', 'user_pass' => 'test-vorschau', 'user_email' => 'vorschau-red@example.org', 'role' => 'ekg_redaktion', 'user_url' => 'https://example.org/', 'description' => 'Bleibt erhalten', 'admin_color' => 'ocean' ) ); update_user_meta( $i, 'ekg_bereiche', array( 'kirchengemeinde' ) );`);
  const b = await chromium.launch(), opt = { viewport: { width: 1400, height: 950 }, deviceScaleFactor: bilder ? 2 : 1, permissions: ['clipboard-read', 'clipboard-write'] };
  const p = await (await b.newContext(opt)).newPage(), gast = await (await b.newContext({ ...opt, permissions: [] })).newPage();
  p.setDefaultTimeout(12000); gast.setDefaultTimeout(12000); const fehler = []; for (const s of [p, gast]) s.on('pageerror', (e) => /Transition was aborted/.test(e.message) || fehler.push(e.message));
  const bild = (s, name, o) => bilder && s.screenshot({ path: `${bilder}/${name}.png`, ...o });
  await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'vorschau-red'); await p.fill('#user_pass', 'test-vorschau'); await p.click('#wp-submit'); await p.waitForLoadState();

  /* Editor: Blöcke einfügen und ausfüllen, wie es die Redaktion täte */
  await p.goto(basis + '/wp-admin/post-new.php?post_type=page'); await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
  await p.evaluate(() => {
    wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false);
    const c = wp.blocks.createBlock, absatz = (t) => c('core/paragraph', { content: t });
    wp.data.dispatch('core/editor').editPost({ title: 'Vorschauprobe' });
    wp.data.dispatch('core/block-editor').insertBlocks([
      c('ekg/infobox', { art: 'wichtig', titel: 'Anmeldung bis Freitag' }, [absatz('Bitte Kissen mitbringen.')]),
      c('ekg/zeitleiste', {}, [c('ekg/zeitleiste-eintrag', { zeit: '1536', titel: 'Anfang' }, [absatz('Erster Eintrag.')]), c('ekg/zeitleiste-eintrag', { zeit: '2026' }, [absatz('Zweiter Eintrag.')])]),
      c('ekg/diagramm', { titel: 'Taufen und Trauungen', daten: ';2025;2026\nTaufen;24;31\nTrauungen;9;7' }),
    ]);
  });
  const rahmen = p.frameLocator('iframe[name="editor-canvas"]'), canvas = async () => (await p.locator('iframe[name="editor-canvas"]').count()) ? rahmen : p;
  const c = await canvas();
  await c.locator('.diagramm canvas').waitFor({ timeout: 15000 }); await p.waitForTimeout(1200);
  ok(await c.locator('.diagramm canvas').evaluate((x) => x.getContext('2d').getImageData(0, 0, x.width, x.height).data.some((v) => v > 0)), 'Diagramm ist im Editor gezeichnet');
  await c.locator('.infobox-titel').fill('Anmeldung bis Samstag');
  ok(await p.evaluate(() => wp.data.select('core/block-editor').getBlocks()[0].attributes.titel || wp.data.select('core/block-editor').getBlocks()[1].attributes.titel) === 'Anmeldung bis Samstag', 'Überschrift der Infobox lässt sich tippen');
  await p.evaluate(() => { const s = wp.data.select('core/block-editor').getBlocks().find((x) => x.name === 'ekg/diagramm'); wp.data.dispatch('core/block-editor').selectBlock(s.clientId); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/block'); });
  await p.getByLabel('Zahlen', { exact: true }).waitFor(); await bild(p, 'editor-bloecke');

  /* Vorschau-Link */
  ok(await p.getByRole('button', { name: 'Vorschau-Link', exact: true }).count() === 0, 'vor dem Speichern noch kein Vorschau-Link');
  await p.evaluate(() => wp.data.dispatch('core/editor').savePost()); const id = await p.evaluate(() => wp.data.select('core/editor').getCurrentPostId());
  await p.evaluate(() => { wp.data.dispatch('core/block-editor').clearSelectedBlock(); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'); });
  const kasten = p.getByRole('button', { name: 'Vorschau-Link', exact: true }); await kasten.waitFor(); if (await kasten.getAttribute('aria-expanded') === 'false') await kasten.click();
  await p.getByRole('button', { name: 'Vorschau-Link erzeugen' }).click();
  const feld = p.getByLabel('Link für Personen ohne Konto'); await feld.waitFor(); const url = await feld.inputValue();
  await p.getByRole('button', { name: 'Kopieren', exact: true }).first().click(); await p.waitForTimeout(300);
  ok(await p.evaluate(() => navigator.clipboard.readText()) === url, 'Knopf „Kopieren“'); await feld.scrollIntoViewIfNeeded(); await bild(p, 'editor-vorschau-link');

  const skripte = []; gast.on('request', (r) => /chart\.umd|diagramm\.js/.test(r.url()) && skripte.push(r.url()));
  let a = await gast.goto(url);
  ok(a.status() === 200 && await gast.locator('h1', { hasText: 'Vorschauprobe' }).count() === 1 && await gast.locator('.vorschau-hinweis').count() === 1, 'Gast liest den Entwurf', a.status());
  ok(/noindex/.test(a.headers()['x-robots-tag']) && /no-store/.test(a.headers()['cache-control']) && a.headers()['referrer-policy'] === 'same-origin' && /noindex/.test(await gast.locator('meta[name=robots]').getAttribute('content')), 'nicht für Suchmaschinen und Zwischenspeicher', a.headers());
  await gast.waitForTimeout(900);
  ok(skripte.length === 2 && await gast.locator('.diagramm canvas').evaluate((x) => x.getContext('2d').getImageData(0, 0, x.width, x.height).data.some((v) => v > 0)), 'Diagramm auf der Website gezeichnet', skripte);
  await gast.locator('.diagramm-zahlen summary').click(); ok(/24/.test(await gast.locator('.diagramm-zahlen table').innerText()), 'Zahlen als Tabelle');
  await bild(gast, 'website-vorschau', { fullPage: true });
  skripte.length = 0; await gast.goto(basis + '/kontakt/'); ok(skripte.length === 0, 'andere Seiten laden die Bibliothek nicht', skripte);
  const status = async (u) => (await gast.goto(u)).status();
  ok(await status(`${basis}/?page_id=${id}`) === 404, 'ohne Schlüssel bleibt der Entwurf verborgen');
  ok(await status(url.slice(0, -1) + (url.endsWith('x') ? 'y' : 'x')) === 404, 'falscher Schlüssel');
  const anderer = wp(`echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Vorschauprobe anderer' ) );`);
  ok(await status(url.replace(`page_id=${id}`, `page_id=${anderer}`)) === 404, 'Schlüssel gilt nicht für andere Entwürfe');
  ok(await status(url.replace(`page_id=${id}`, `page_id=${id}&p=${anderer}`)) === 404, 'auch nicht über einen zweiten Parameter');
  ok(await status(url + '&feed=rss2') === 404 && await status(url + '&embed=true') === 404, 'nicht als Feed oder Einbettung');
  wp(`wp_update_post( array( 'ID' => ${id}, 'post_password' => 'nurmit' ) );`); await gast.goto(url); ok(await gast.locator('.diagramm').count() === 0, 'ein Passwort schützt auch die Vorschau'); wp(`wp_update_post( array( 'ID' => ${id}, 'post_password' => '' ) );`);
  await p.getByRole('button', { name: 'Link ungültig machen' }).click(); await p.getByRole('button', { name: 'Vorschau-Link erzeugen' }).waitFor(); ok(await status(url) === 404, 'widerrufener Link');
  await bild(gast, 'website-link-ungueltig');
  await p.getByRole('button', { name: 'Vorschau-Link erzeugen' }).click(); await feld.waitFor(); const neu = await feld.inputValue(); wp(`wp_update_post( array( 'ID' => ${id}, 'post_status' => 'publish' ) );`);
  await gast.goto(neu); ok(!gast.url().includes('ekg_vorschau') && await gast.locator('.vorschau-hinweis').count() === 0 && /vorschauprobe/.test(gast.url()), 'nach dem Veröffentlichen führt der Link zur Seite', gast.url());

  /* Termine, Nachrichten und Personen haben eigene Vorlagen */
  for (const typ of ['post', 'veranstaltung', 'person']) {
    const u = wp(`$i = wp_insert_post( array( 'post_type' => '${typ}', 'post_status' => 'pending', 'post_title' => 'Vorschauprobe ${typ}', 'post_content' => 'Text' ) ); if ( 'veranstaltung' === '${typ}' ) { $t = current( ekg_termine_liste() ); foreach ( get_post_meta( $t['id'] ) as $k => $w ) { if ( str_starts_with( $k, 'ekg_' ) ) { add_post_meta( $i, $k, maybe_unserialize( $w[0] ) ); } } } echo ekg_vorschau_anlegen( $i )['url'];`);
    const r = await gast.goto(u); ok(r.status() === 200 && /Vorschauprobe/.test(await gast.locator('h1').innerText()), 'Vorschau: ' + typ, r.status()); await bild(gast, 'vorschau-' + typ);
  }

  /* Profil */
  await p.goto(basis + '/wp-admin/profile.php');
  const sichtbar = await p.evaluate(() => ['.user-syntax-highlighting-wrap', '.user-admin-color-wrap', '.user-comment-shortcuts-wrap', '.user-url-wrap', '.user-description-wrap', '#application-passwords-section'].filter((s) => document.querySelector(s)?.checkVisibility()));
  ok(!sichtbar.length && !/Über dich|Über Sie/.test(await p.locator('#your-profile').innerText()), 'Profil ist aufgeräumt', sichtbar);
  ok(await p.locator('.user-email-wrap').isVisible() && await p.locator('.user-pass1-wrap').count() === 1, 'E-Mail und Passwort bleiben'); await bild(p, 'profil', { fullPage: true });
  await p.click('#submit'); await p.waitForLoadState();
  ok(wp(`$u = get_user_by( 'login', 'vorschau-red' ); echo $u->user_url, '|', $u->description, '|', $u->admin_color;`) === 'https://example.org/|Bleibt erhalten|ocean', 'Speichern lässt ausgeblendete Angaben unverändert', wp(`$u = get_user_by( 'login', 'vorschau-red' ); echo $u->user_url, '|', $u->description, '|', $u->admin_color;`));
  const admin = await (await b.newContext(opt)).newPage();
  await admin.goto(basis + '/wp-login.php'); await admin.fill('#user_login', 'admin'); await admin.fill('#user_pass', 'admin'); await admin.click('#wp-submit'); await admin.waitForLoadState();
  await admin.goto(basis + '/wp-admin/user-new.php');
  ok(!await admin.locator('#url').isVisible() && !await admin.locator('label[for=url]').isVisible() && await admin.locator('#last_name').isVisible() && await admin.locator('#email').isVisible(), '„Benutzer hinzufügen“ ohne Feld „Website“'); await bild(admin, 'benutzer-hinzufuegen', { fullPage: true });
  ok(!fehler.length, 'keine JavaScript-Fehler', fehler);
  wp(weg); await b.close(); console.log(f ? f + ' Fehler' : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})().catch((e) => { console.error(e); wp(weg); process.exit(1); });
