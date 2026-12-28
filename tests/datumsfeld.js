// Datums- und Zeitfelder der Verwaltung mit englischem Browser: TT.MM.JJJJ, 24 Stunden, deutscher Kalender, Werte bleiben unverändert.
// Aufruf: NODE_PATH=$(npm root -g) node tests/datumsfeld.js [Bildordner]. Braucht demo.php, admin/admin und wp im Pfad (oder WP=anderer Befehl). Räumt hinter sich auf.
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : JSON.stringify(i) ?? ''); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
(async () => {
  const id = +wp(`echo wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'draft', 'post_title' => 'Test: Datumsfeld', 'meta_input' => array( 'ekg_beginn' => '2031-02-01T18:07' ) ) );`);
  const zeiten = wp(`echo wp_json_encode( array( ekg_zeiten( EKG_HAUPTBEREICH ), ekg_ausnahmen( EKG_HAUPTBEREICH ) ) );`);
  const b = await chromium.launch(), p = await (await b.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'en-US', timezoneId: 'Europe/Berlin', deviceScaleFactor: bilder ? 2 : 1 })).newPage();
  p.setDefaultTimeout(15000); p.on('pageerror', (e) => ok(false, 'JavaScript', e.message));
  const bild = (n) => bilder && p.screenshot({ path: `${bilder}/${n}.png` });
  const offen = () => p.locator('input[type=date],input[type=time],input[type=datetime-local],input[type=month]').filter({ visible: true }).count();
  const meta = (n) => p.evaluate((x) => wp.data.select('core/editor').getEditedPostAttribute('meta')[x], n);
  try {
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/);

    /* Editor: Termin */
    await p.goto(`${basis}/wp-admin/post.php?action=edit&post=${id}`); await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getEditedPostAttribute('meta'));
    await p.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'); });
    const kasten = p.locator('.components-panel__body-toggle', { hasText: /^Termin$/ }); await kasten.waitFor(); if ('true' !== await kasten.getAttribute('aria-expanded')) await kasten.click();
    const tag = p.getByLabel('Beginn', { exact: true }), stunde = p.getByLabel('Beginn: Stunde'), minute = p.getByLabel('Beginn: Minute'); await tag.waitFor();
    ok([await tag.inputValue(), await stunde.inputValue(), await minute.inputValue()].join() === '01.02.2031,18,07', 'vorhandener Beginn steht deutsch da, krumme Minute bleibt', await tag.inputValue());
    ok(!await p.evaluate(() => wp.data.select('core/editor').isEditedPostDirty()), 'bloßes Öffnen ändert nichts'); ok(await offen() === 0, 'kein Feld des Browsers mehr sichtbar');
    await tag.fill('3.4.31'); await tag.press('Tab'); await stunde.selectOption('20'); ok(await meta('ekg_beginn') === '2031-04-03T20:07' && await tag.inputValue() === '03.04.2031', 'Eintippen kommt im Editor an', await meta('ekg_beginn'));
    await tag.fill('31.02.2031'); await tag.press('Tab'); ok(await p.getByText('Bitte als TT.MM.JJJJ').isVisible() && await meta('ekg_beginn') === '2031-04-03T20:07', 'ungültiges Datum: Hinweis, Wert bleibt'); await tag.fill('03.04.2031');
    await p.getByLabel('Beginn: Kalender öffnen').click(); const kal = p.locator('.ekg-datum-kalender:popover-open'); ok(/April 2031/.test(await kal.innerText()) && /^Mo\s*Di\s*Mi/m.test(await kal.innerText()), 'Kalender ist deutsch', await kal.innerText()); await bild('termin-kalender');
    ok(await kal.evaluate((k) => { const r = k.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight; }), 'Kalender passt auf den Bildschirm');
    await p.keyboard.press('ArrowRight'); await p.keyboard.press('Enter'); ok(await meta('ekg_beginn') === '2031-04-04T20:07' && await kal.count() === 0, 'Kalender mit Tastatur', await meta('ekg_beginn'));
    await p.getByLabel('Beginn: Kalender öffnen').click(); await kal.getByLabel('Nächster Monat').click(); await kal.getByLabel('Montag, 5. Mai 2031').click(); ok(await meta('ekg_beginn') === '2031-05-05T20:07', 'Kalender mit Maus', await meta('ekg_beginn'));
    await p.getByLabel('Beginn: Kalender öffnen').click(); await p.getByLabel('Beginn: Kalender öffnen').click(); ok(await kal.count() === 0, 'zweiter Klick schließt'); await p.getByLabel('Beginn: Kalender öffnen').click(); await p.keyboard.press('Escape'); ok(await kal.count() === 0, 'Escape schließt');
    await p.evaluate(() => wp.data.dispatch('core/editor').editPost({ meta: { ekg_beginn: '2031-06-07T09:30' } })); await p.waitForTimeout(200); ok([await tag.inputValue(), await stunde.inputValue(), await minute.inputValue()].join() === '07.06.2031,09,30', 'Änderung aus dem Editor erscheint im Feld');
    const ende = p.getByLabel('Ende (optional)', { exact: true }); await ende.fill('07.06.2031'); await ende.press('Tab'); ok(await p.getByText('Bitte noch die Uhrzeit wählen').isVisible() && !await meta('ekg_ende'), 'Tag ohne Uhrzeit: Hinweis'); await p.getByLabel('Ende (optional): Stunde').selectOption('11'); ok(await meta('ekg_ende') === '2031-06-07T11:00', 'Stunde allein ergibt volle Stunde', await meta('ekg_ende'));
    await ende.fill(''); await ende.press('Tab'); ok(!await meta('ekg_ende'), 'Leeren'); await bild('termin');
    await p.evaluate(() => wp.data.dispatch('core/editor').savePost()); await p.waitForFunction(() => !wp.data.select('core/editor').isSavingPost()); ok(wp(`echo get_post_meta( ${id}, 'ekg_beginn', true );`) === '2031-06-07T09:30', 'gespeichert wie bisher');

    /* Formular: Öffnungszeiten */
    await p.goto(basis + '/wp-admin/admin.php?page=ekg'); ok(await offen() === 0, 'Öffnungszeiten ohne Feld des Browsers'); await bild('oeffnungszeiten');
    const werte = () => p.evaluate(() => [...new FormData(document.querySelector('#ekg-zeiten').closest('form'))].filter(([n]) => /^(zeiten|aus)\[/.test(n)).map((x) => x.join('=')).join('&'));
    const vorher = await p.evaluate(() => [...document.querySelectorAll('#ekg-zeiten input, #ekg-ausnahmen input')].every((i) => !i.name || i.value === (i.getAttribute('value') || ''))); ok(vorher, 'Werte unverändert übernommen');
    await p.locator('#ekg-ausnahme-neu').click(); const zeile = p.locator('#ekg-ausnahmen tbody tr').last(); await zeile.getByRole('textbox', { name: 'von', exact: true }).fill('24.12.2031'); ok(await zeile.getByRole('textbox', { name: 'von', exact: true }).evaluate((e) => e === document.activeElement) && /\[von\]=2031-12-24/.test(await werte()), 'neue Zeile', await werte()); await zeile.getByRole('textbox', { name: 'von', exact: true }).fill('');
    const di = p.locator('#ekg-zeiten tr[data-tag="2"]'), mo = p.locator('#ekg-zeiten tr[data-tag="1"]'); await mo.locator('select').nth(0).selectOption('08'); await mo.locator('select').nth(2).selectOption('17'); await mo.locator('select').nth(3).selectOption('30');
    await di.locator('[data-tun=wie]').click(); ok((await di.locator('select').evaluateAll((s) => s.slice(0, 4).map((x) => x.value).join())) === '08,00,17,30', '„Wie Montag“ übernimmt die Zeiten');
    await p.goto(basis + '/wp-admin/admin.php?page=ekg'); await p.locator('#ekg-zeiten').evaluate((t) => t.closest('form').requestSubmit()); await p.waitForURL(/ekg_hinweis/); ok(wp(`echo wp_json_encode( array( ekg_zeiten( EKG_HAUPTBEREICH ), ekg_ausnahmen( EKG_HAUPTBEREICH ) ) );`) === zeiten, 'Speichern ohne Änderung lässt alles gleich');
    for (const [name, seite] of [['Startseiten-Box', 'post-new.php?post_type=ekg_startbox'], ['Nachricht', 'post-new.php'], ['Gemeindebrief', 'post-new.php?post_type=gemeindebrief'], ['Social Media', 'post-new.php?post_type=ekg_social_beitrag']]) {
      await p.goto(basis + '/wp-admin/' + seite); await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await p.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false)); await p.waitForTimeout(1500);
      await p.evaluate(() => document.querySelectorAll('.interface-complementary-area .components-panel__body-toggle[aria-expanded=false]').forEach((k) => k.click())); await p.waitForTimeout(500);
      ok(await offen() === 0 && await p.locator('.ekg-datum').filter({ visible: true }).count() > 0, name + ': deutsche Felder', [await offen(), await p.locator('.ekg-datum').count()]);
      ok(await p.locator('.ekg-datum').evaluateAll((a) => a.every((e) => !e.offsetWidth || e.getBoundingClientRect().right <= (e.closest('.interface-complementary-area')?.getBoundingClientRect().right ?? innerWidth))), name + ': nichts ragt aus der Seitenleiste'); await p.locator('.ekg-datum').filter({ visible: true }).first().scrollIntoViewIfNeeded().catch(() => {}); await bild(name.toLowerCase().replace(/\W+/g, '-'));
    }
  } catch (e) { ok(false, e.message.slice(0, 900)); if (bilder) await bild('fehler'); }
  await b.close(); wp(`wp_delete_post( ${id}, true );`); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
