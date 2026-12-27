// Bedienung im Browser: Menü, Kontaktformular, Editor, Verwaltungsseiten. Braucht demo.php und Admin admin/admin (nur Test-WordPress).
// Aufruf: NODE_PATH=$(npm root -g) node tests/browser.js [Bildordner]
const { chromium } = require('playwright');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const teil = async (name, fn) => { try { await fn(); } catch (e) { f++; console.log('FEHLER', name, e.message.split('\n').slice(0, 4).join(' ')); } };
(async () => {
  const b = await chromium.launch();
  await Promise.all([
    teil('Handymenü', async () => {
      const p = await (await b.newContext({ viewport: { width: 390, height: 844 } })).newPage();
      await p.goto(basis + '/termine/');
      const k = p.locator('.menueknopf').first(); ok(await k.getAttribute('aria-expanded') === 'false', 'Handymenü zu Beginn geschlossen');
      await k.click(); ok(await k.getAttribute('aria-expanded') === 'true', 'Handymenü öffnet');
      await p.locator('.aufklappen').first().click(); ok(await p.locator('.unter a').first().isVisible(), 'Untermenü öffnet');
      await p.screenshot({ path: ziel + '/handy-menue.png' });
      await p.keyboard.press('Escape');
    }),
    teil('Tastatur', async () => {
      const p = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
      await p.goto(basis + '/termine/'); await p.keyboard.press('Tab');
      ok(/Inhalt/.test(await p.evaluate(() => document.activeElement.innerText)), 'erster Tab: Sprunglink', await p.evaluate(() => document.activeElement.outerHTML.slice(0, 120)));
      const a = p.locator('.aufklappen').first(); await a.focus(); await p.keyboard.press('Enter');
      ok(await p.locator('.unter a').first().isVisible(), 'Untermenü mit Tastatur'); await p.screenshot({ path: ziel + '/desktop-menue.png' });
      await p.keyboard.press('Escape'); ok(await a.getAttribute('aria-expanded') === 'false', 'Escape schließt Untermenü');
    }),
    teil('Kontaktformular', async () => {
      const p = await (await b.newContext()).newPage(); await p.goto(basis + '/kontakt/');
      const fo = p.locator('form.kontaktformular').first(); await fo.locator('button').click();
      ok(await p.locator('.fehler').count() === 5, 'leeres Formular meldet fünf Fehler', await p.locator('.fehler').allInnerTexts());
      ok(await p.locator('form.kontaktformular').count() === 1 && await fo.locator('[name=ekg_an]').count() === 3 && await fo.locator('[name=ekg_an]:checked').count() === 0, 'ein Formular, drei sichtbare Empfänger, keiner vorgewählt');
      ok(/der Pfarrer erhält eine Kopie/.test(await fo.innerText()) && /geht nur an den Pfarrer/.test(await fo.innerText()) && /Fehler auf der Website/.test(await fo.innerText()), 'Erläuterung zu allen Empfängern');
      await fo.locator('[name=ekg_an]').first().focus(); await p.keyboard.press('Space'); await p.keyboard.press('ArrowDown'); ok(await fo.locator('[value=pfarrer]').isChecked(), 'Auswahl mit Tastatur');
      await fo.locator('[name=ekg_name]').fill('Eva Test'); await fo.locator('[name=ekg_mail]').fill('eva@example.org'); await fo.locator('[name=ekg_nachricht]').fill('Eine Testnachricht.'); await fo.locator('[name=ekg_einwilligung]').check();
      await fo.locator('button').click(); ok(/zu schnell/.test(await p.locator('[role=alert]').innerText()), 'zu schnelles Absenden abgefangen');
      ok(await fo.locator('[name=ekg_nachricht]').inputValue() === 'Eine Testnachricht.', 'Eingaben bleiben erhalten'); ok(await fo.locator('[value=pfarrer]').isChecked(), 'Auswahl bleibt erhalten');
      await fo.locator('[name=ekg_einwilligung]').check(); await p.waitForTimeout(4500); await fo.locator('button').click();
      ok(/Vielen Dank/.test(await p.locator('main').innerText()), 'Nachricht wird angenommen');
    }),
    teil('Kalender', async () => {
      const p = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage(); await p.goto(basis + '/termine/');
      const zeilen = () => p.locator('.terminliste > li').evaluateAll(l => l.map(e => e.innerText));
      const erste = (await zeilen()).join(); await p.getByRole('link', { name: 'Spätere Termine' }).click(); ok((await zeilen()).join() !== erste, 'Spätere Termine blättert weiter');
      await p.getByRole('link', { name: 'Spätere Termine' }).click(); const dritte = (await zeilen()).join(); await p.getByRole('link', { name: 'Spätere Termine' }).click();
      await p.getByRole('link', { name: 'Frühere Termine' }).first().click(); const zurueck = await zeilen(); ok(zurueck.length > 30 && zurueck.some(z => dritte.includes(z)), 'Frühere Termine blättert zurück', zurueck.length);
      await p.getByRole('link', { name: 'Ab heute' }).first().click(); ok((await zeilen()).join() === erste, 'Ab heute führt an den Anfang');
      await p.goto(basis + '/termine/?typ=aufwind'); await p.getByRole('navigation', { name: 'Termine nach Art' }).getByRole('link', { name: 'Gruppen' }).click();
      ok(!/typ=/.test(p.url()) && (await zeilen()).length > 0 && await p.locator('[name=typ]').count() === 0, 'unpassende Gottesdienstform fällt weg', p.url());
      await p.goto(basis + '/termine/?art=konzert'); ok(/^1 Termin\./.test(await p.locator('.stand .sr-only').textContent()) && /Auswahl: Musik & Konzerte/.test(await p.locator('.stand').innerText()), 'Filter sichtbar, Anzahl nur für Vorleseprogramme, Einzahl stimmt', await p.locator('.stand').textContent());
      await p.getByRole('link', { name: 'Filter zurücksetzen' }).click(); ok((await zeilen()).join() === erste, 'Filter zurücksetzen zeigt alles');
      const m = await (async () => { await p.goto(basis + '/termine/?ansicht=monat&monat=2027-01'); return p.locator('.monatsblatt li').count(); })(); ok(m > 15, 'Monatsblatt zeigt jeden einzelnen Termin', m);
      await p.locator('.kopfsuche input').fill('gottes'); await p.keyboard.press('Enter'); await p.waitForURL(/s=gottes/);
      ok((await p.locator('.treffer').first().innerText()).startsWith('Gottesdienst') && (await p.locator('main h3').allInnerTexts())[0] === 'Seiten', 'Suche im Kopf, Seiten zuerst', await p.locator('main h3').allInnerTexts());
    }),
    teil('Editor', async () => {
      const p = await (await b.newContext({ viewport: { width: 1440, height: 1000 } })).newPage(); const m = []; p.on('pageerror', e => m.push(e.message)); p.on('console', c => { if (c.type() === 'error') { if (!/s\.w\.org/.test(c.location().url)) m.push(c.text().slice(0, 250)); } });
      await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForURL(/wp-admin/);
      for (const s of ['ekg', 'ekg-mail', 'ekg-churchtools', 'ekg-einrichtung', 'ekg-raeume']) { const a = await p.goto(basis + '/wp-admin/admin.php?page=' + s); ok(a.status() === 200 && !/Warning:|Fatal/.test(await p.innerText('body')), 'Verwaltung ' + s, a.status()); await p.screenshot({ path: `${ziel}/admin-${s}.png`, fullPage: true }); }
      m.length = 0; await p.goto(basis + '/wp-admin/post-new.php?post_type=veranstaltung'); await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId?.());
      await p.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/edit-post').openGeneralSidebar?.('edit-post/document'); });
      await p.waitForTimeout(2500); const t = await p.locator('.interface-complementary-area, .editor-sidebar').first().innerText(); ok(/Wiederholung/.test(t) && /Raum/.test(t), 'Kästen Termin, Wiederholung, Raum im Editor', t.slice(0, 600));
      const raum = p.locator('.components-panel__body').filter({ hasText: 'Raum und Raumprüfung' }); if (!await raum.locator('input[type=checkbox]').count()) await raum.getByRole('button', { name: 'Raum und Raumprüfung' }).click();
      const haken = raum.locator('input[type=checkbox]').first(); await haken.waitFor(); await haken.check();
      const gewaehlt = await p.evaluate(() => window.wp.data.select('core/editor').getEditedPostAttribute('raum').length), kaesten = await p.locator('.components-panel__body-title').allInnerTexts();
      ok(gewaehlt === 1 && !kaesten.includes('Räume') && !kaesten.includes('Livestream'), 'Raum im Kasten der Raumprüfung wählbar, kein zweiter Kasten, kein Livestream', [gewaehlt, kaesten]);
      await raum.screenshot({ path: ziel + '/raum-und-raumpruefung.png' });
      await p.screenshot({ path: ziel + '/editor-termin.png' });
      const kopf = p.getByRole('button', { name: 'Bereich', exact: true }); if (await kopf.getAttribute('aria-expanded') !== 'true') await kopf.click(); await p.waitForTimeout(300);
      ok(await p.getByRole('button', { name: 'Bereiche', exact: true }).count() === 0, 'nur ein Kasten für den Bereich');
      await p.getByRole('combobox', { name: 'Bereich', exact: true }).selectOption({ label: 'Kindertagesstätte Hirtenweg' }); await p.getByLabel('Kirchengemeinde', { exact: true }).check(); await p.screenshot({ path: ziel + '/editor-bereich.png' });
      const gespeichert = await p.evaluate(async () => { const e = wp.data.dispatch('core/editor'); e.editPost({ title: 'Bereichstest' }); await e.savePost(); const x = wp.data.select('core/editor').getCurrentPost(); const r = [x.bereich.length, x.meta.ekg_auch_in.join()]; await wp.apiFetch({ path: '/wp/v2/veranstaltung/' + x.id + '?force=true', method: 'DELETE' }); return r.join('|'); });
      ok(gespeichert === '1|kirchengemeinde', 'Bereich und zusätzliche Anzeige gespeichert', gespeichert);
      const seite = await p.evaluate(() => wp.apiFetch({ path: '/wp/v2/pages?slug=gottesdienste' }).then(r => r[0].id));
      await p.goto(`${basis}/wp-admin/post.php?post=${seite}&action=edit`); await p.waitForTimeout(4000);
      ok(await p.evaluate(() => wp.data.select('core/block-editor').getBlocks().every(x => x.isValid !== false && x.name !== 'core/missing')), 'Seite mit eigenen Blöcken öffnet sauber'); await p.screenshot({ path: ziel + '/editor-seite.png' });
      ok(!m.length, 'keine Fehler in der Browserkonsole', [...new Set(m)]);
      await p.goto(basis + '/wp-admin/edit.php?post_type=veranstaltung'); await p.screenshot({ path: ziel + '/admin-termine.png' });
      await p.goto(basis + '/wp-admin/site-editor.php'); await p.waitForTimeout(5000); await p.screenshot({ path: ziel + '/admin-theme.png' });
    }),
  ]);
  await b.close(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
