// Newsletter im Browser: Liste anlegen, bestellen mit und ohne JavaScript, bestätigen, Ausgabe schreiben, verschicken, abbestellen.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und sendmail_path=/bin/true. Löscht alle Listen und Ausgaben.
// Aufruf: NODE_PATH=$(npm root -g) node tests/newsletter.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const leeren = () => wp(`global $wpdb; foreach ( get_posts( array( 'post_type' => 'ekg_ausgabe', 'numberposts' => -1, 'post_status' => array( 'private', 'trash' ) ) ) as $p ) { wp_delete_post( $p->ID, true ); } $wpdb->query( 'DELETE FROM ' . ekg_nl_tabelle() ); delete_option( EKG_NL_LISTEN ); $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%ekg_nl_%'" ); wp_cache_flush();`);
const token = (mail, liste) => wp(`echo ekg_nl_abo_nach_mail( '${liste}', '${mail}' )->d['token'] ?? '';`);
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  leeren();
  const b = await chromium.launch(); const a = await (await b.newContext({ viewport: { width: 1280, height: 1000 }, reducedMotion: 'reduce', locale: 'de-DE' })).newPage(); const js = []; a.on('pageerror', (e) => js.push(e.message)); let fragen = 0; a.on('dialog', (d) => { fragen++; d.accept(); });
  const g = await (await b.newContext({ viewport: { width: 390, height: 844 }, javaScriptEnabled: false, reducedMotion: 'reduce', locale: 'de-DE' })).newPage();
  a.setDefaultTimeout(12000); g.setDefaultTimeout(12000);
  const bild = (s, n) => s.screenshot({ path: `${ziel}/nl-${n}.png`, fullPage: true });
  try {
    await a.goto(basis + '/wp-login.php'); await a.fill('#user_login', 'admin'); await a.fill('#user_pass', 'admin'); await a.click('#wp-submit'); await a.waitForURL(/wp-admin/);
    await a.goto(basis + '/wp-admin/admin.php?page=ekg-newsletter'); await a.getByRole('link', { name: 'Erste Liste anlegen' }).click();
    await a.fill('#nl-neu-name', 'Neues aus der Jugend'); await a.fill('#nl-neu-text', 'Berichte und Termine, etwa viermal im Jahr.'); await a.check('input[name="l[aktiv]"]'); await a.getByRole('button', { name: 'Liste anlegen' }).click();
    ok(/mindestens eine Person/.test(await a.innerText('.wrap')) && /ausgeschaltet/.test(await a.innerText('.wrap')), 'ohne zuständige Person bleibt die Liste aus');
    const kasten = a.locator('details').first(); await kasten.getByLabel('admin', { exact: true }).check(); await kasten.locator('input[name="l[aktiv]"]').check(); await kasten.getByRole('button', { name: 'Speichern' }).click(); ok(/eingeschaltet/.test(await a.locator('details').first().innerText()), 'Liste eingeschaltet'); await bild(a, 'listen');

    const seite = await g.goto(basis + '/newsletter/'); ok(seite.status() === 200 && await g.locator('form.kontaktformular').count() === 1, 'Seite „Newsletter“ ist entstanden'); await bild(g, 'formular-handy');
    ok((await g.content()).includes('href="' + basis + '/newsletter/"'), 'Menüpunkt ist da');
    await g.click('form.kontaktformular button'); ok(await g.locator('.fehler').count() === 2 && await g.locator('.hinweis li a').count() === 2, 'leeres Formular: zwei Fehler', await g.locator('.kasten').innerText());
    for (const h of await g.locator('.hinweis li a').evaluateAll((x) => x.map((y) => y.getAttribute('href')))) ok(await g.locator(h).count() === 1, 'Sprunglink trifft ' + h);
    const absenden = async (mail) => { await g.goto(basis + '/newsletter/'); await g.fill('input[type=email]', mail); await g.check('input[name=ekg_nl_einwilligung]'); await g.waitForTimeout(2200); await g.click('form.kontaktformular button'); return g.locator('.kasten').innerText(); };
    const eins = await absenden('eva@example.org'); ok(/sehen Sie in Ihr Postfach/.test(eins), 'bestellt', eins); await bild(g, 'bestellt-handy'); const liste = 'neues-aus-der-jugend';
    const t = token('eva@example.org', liste); ok(t.length === 40, 'Eintrag wartet auf Bestätigung');
    const r = await g.goto(basis + '/?newsletter-bestaetigen=' + t); ok(r.status() === 200 && r.headers()['referrer-policy'] === 'no-referrer' && /noindex/.test(r.headers()['x-robots-tag'] || ''), 'Seite zum Bestätigen ist nicht öffentlich auffindbar'); ok(await g.locator('h1').innerText() === 'Newsletter bestätigen' && await g.locator('h1').count() === 1, 'eigene Überschrift'); ok((await g.innerText('main')).includes('Möchten Sie den Newsletter „Neues aus der Jugend“ per E-Mail bekommen?'), 'Frage nennt den Newsletter'); await bild(g, 'bestaetigen-handy');
    await g.getByRole('button', { name: 'Ja, Newsletter bestellen' }).click(); ok(/hat geklappt/.test(await g.innerText('main')), 'bestätigt');
    ok(await absenden('eva@example.org') === eins, 'schon angemeldet: gleiche Antwort, verrät nichts');

    await a.goto(basis + '/wp-admin/admin.php?page=ekg-newsletter-abos'); await a.fill('#nl-adressen', 'Anna <anna@example.org>\nbernd@example.org; eva@example.org'); await a.check('input[name=zustimmung]'); await a.getByRole('button', { name: 'Adressen übernehmen' }).click(); ok(/2 neue Adressen, 1 standen schon/.test(await a.innerText('.wrap')), 'Abonnenten übernommen'); await bild(a, 'abonnenten');
    const [datei] = await Promise.all([a.waitForEvent('download'), a.getByRole('button', { name: /CSV/ }).click()]); ok(/anna@example.org/.test(require('fs').readFileSync(await datei.path(), 'utf8')), 'CSV-Datei');

    await a.goto(basis + '/wp-admin/admin.php?page=ekg-newsletter'); await a.getByRole('button', { name: 'Neue Ausgabe schreiben' }).click(); await a.waitForURL(/post=\d+/);
    await a.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await a.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    await a.evaluate(() => { const { createBlock: c } = wp.blocks; wp.data.dispatch('core/editor').editPost({ title: 'Sommerfest & Freizeit' }); wp.data.dispatch('core/block-editor').insertBlocks([c('core/heading', { content: 'Hallo zusammen' }), c('core/paragraph', { content: 'der Sommer war voll. <a href="/termine/">Alle Termine</a>' }), c('core/list', {}, [c('core/list-item', { content: 'Zeltlager' }), c('core/list-item', { content: 'Jugendgottesdienst' })]), c('core/buttons', {}, [c('core/button', { text: 'Zum Kalender', url: '/termine/' })])]); });
    const knopf = a.locator('.editor-header__settings, .edit-post-header__settings').getByRole('button', { name: /^(Speichern|Save)$/ }); ok(await knopf.count() === 1, 'Editor zeigt „Speichern“', await a.locator('.editor-header__settings').innerText().catch(() => '')); ok(/Vorschau und Versand/.test(await a.locator('#ekg-nl-versand').innerText()), 'Kasten „Versand“ im Editor'); await knopf.click(); await a.waitForFunction(() => !wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()); await a.waitForTimeout(800); await a.screenshot({ path: ziel + '/nl-editor.png' });
    await a.getByRole('link', { name: 'Vorschau und Versand' }).first().click(); await a.waitForURL(/ausgabe=\d+/); ok(/3 Personen verschicken/.test(await a.innerText('.wrap')) && /Sommerfest & Freizeit/.test(await a.innerText('h1')), 'bereit zum Versand', await a.innerText('.wrap')); ok(/Hallo zusammen/.test(await a.frameLocator('iframe').first().locator('body').innerText()), 'Vorschau'); await bild(a, 'versand');
    await a.getByRole('button', { name: 'Testmail senden' }).click(); ok(/Testmail ist verschickt/.test(await a.innerText('.wrap')), 'Testmail');
    ok((await a.locator('#nl-stunde option').allInnerTexts()).join() === [...Array(24).keys()].map((n) => String(n).padStart(2, '0')).join() && await a.locator('input[type=time], input[type=datetime-local]').count() === 0, 'Uhrzeit im 24-Stunden-Format'); await a.fill('#nl-tag', '2030-01-01'); await a.selectOption('#nl-stunde', '18'); await a.selectOption('#nl-minute', '30'); await a.getByRole('button', { name: 'Versand planen' }).click(); ok(/Geplant für 1\. Janua\S+ 2030, 18\.30/.test(await a.innerText('.wrap')), 'geplant'); ok([await a.inputValue('#nl-tag'), await a.inputValue('#nl-stunde'), await a.inputValue('#nl-minute')].join() === '2030-01-01,18,30', 'geplante Zeit steht wieder im Feld'); await bild(a, 'geplant'); await a.getByRole('button', { name: 'Planung aufheben' }).click(); ok(/aufgehoben/.test(await a.innerText('.wrap')), 'Planung aufgehoben');
    await a.getByRole('button', { name: 'Jetzt an 3 Personen verschicken' }).click(); await a.waitForFunction(() => /Verschickt am/.test(document.body?.innerText)); ok(fragen === 1 && /an 3 Personen/.test(await a.innerText('.wrap')), 'nach Rückfrage verschickt'); await a.goto(basis + '/wp-admin/admin.php?page=ekg-newsletter'); await bild(a, 'uebersicht');
    await a.getByRole('button', { name: 'Als Vorlage nehmen' }).click(); await a.waitForURL(/post=\d+/); ok(/\(Kopie\)/.test(await a.evaluate(() => new Promise((r) => { const i = setInterval(() => { const x = window.wp?.data?.select('core/editor')?.getEditedPostAttribute('title'); if (x) { clearInterval(i); r(x); } }, 200); }))), 'als Vorlage genommen');

    const ein = await g.request.post(basis + '/?newsletter-abmelden=' + token('anna@example.org', liste), { form: { 'List-Unsubscribe': 'One-Click' } }); ok(ein.status() === 200 && token('anna@example.org', liste) === '', 'Abbestellen-Knopf des Mailprogramms');
    await g.goto(basis + '/?newsletter-abmelden=' + t); await g.getByRole('button', { name: 'Jetzt abbestellen' }).click(); ok(/Adresse ist gelöscht/.test(await g.innerText('main')) && token('eva@example.org', liste) === '', 'abbestellt und gelöscht'); await bild(g, 'abbestellt-handy');
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await a.screenshot({ path: ziel + '/nl-fehler-a.png' }); await g.screenshot({ path: ziel + '/nl-fehler-g.png' }); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close(); leeren(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
