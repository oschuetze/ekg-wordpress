// Social Media im Browser: Beitrag vorbereiten, freigeben, einplanen, verschieben, senden, noch einmal planen.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und den Testmodus. Leert die Liste der Sendungen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/social.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const leeren = () => wp(`global $wpdb; $wpdb->query( 'DELETE FROM ' . EKG_Social_Planung::tabelle() ); foreach ( get_posts( array( 'post_type' => array( 'ekg_social_beitrag', 'post' ), 'numberposts' => -1, 'post_status' => 'any', 'title' => 'Test: Kopf hoch!' ) ) as $p ) { wp_delete_post( $p->ID, true ); }`);
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  leeren();
  const b = await chromium.launch(); const s = await (await b.newContext({ viewport: { width: 1360, height: 1100 }, locale: 'de-DE', timezoneId: 'Europe/Berlin', reducedMotion: 'reduce' })).newPage();
  const js = []; s.on('pageerror', (e) => js.push(e.message)); s.setDefaultTimeout(15000);
  const bild = (n, voll) => s.screenshot({ path: `${ziel}/social-${n}.png`, fullPage: !!voll });
  const gespeichert = async () => { await s.waitForFunction(() => { const e = wp.data.select('core/editor'); return !e.isSavingPost() && !e.isEditedPostDirty(); }); await s.waitForTimeout(500); };
  try {
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(basis + '/wp-admin/post-new.php?post_type=ekg_social_beitrag'); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await s.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    const leiste = s.locator('.ekg-social'); await leiste.waitFor(); ok(/nur auf Social Media/.test(await leiste.innerText()), 'Seitenleiste ist gleich offen');
    ok(/Bitte zuerst speichern/.test(await leiste.innerText()) && await leiste.getByRole('button', { name: /^Einplanen/ }).isDisabled(), 'ungespeichert: Planen gesperrt');
    await s.evaluate(() => { wp.data.dispatch('core/editor').editPost({ title: 'Test: Kopf hoch!' }); const e = wp.data.dispatch('core/block-editor'); e.resetBlocks([wp.blocks.createBlock('core/paragraph', { content: 'Leicht gesagt,<br>wenn alles <strong>schwer</strong> ist &amp; bleibt.' }), wp.blocks.createBlock('core/paragraph', { content: 'Was hilft dir?' })]); });
    await leiste.getByLabel('Link zum Beitrag (freiwillig)').fill('https://example.org/predigt');
    ok(await s.getByRole('button', { name: 'Freigeben', exact: true }).count() >= 1, 'Knopf heißt „Freigeben“', await s.locator('.editor-header__settings').innerText());
    await s.evaluate(() => wp.data.dispatch('core/editor').savePost()); await gespeichert();
    const id = await s.evaluate(() => wp.data.select('core/editor').getCurrentPostId());
    await leiste.getByRole('button', { name: 'Facebook', exact: true }).click();
    const imEditor = await leiste.getByLabel('Text', { exact: true }).first().inputValue(), vomServer = wp(`echo EKG_Social_Vorschlag::texte( get_post( ${id} ) )['facebook'];`);
    ok(imEditor === vomServer && imEditor.includes('Leicht gesagt,\nwenn alles schwer ist & bleibt.\n\nWas hilft dir?'), 'Editor und Server schlagen denselben Text vor', [imEditor, vomServer]);
    ok(/bis dahin freigegeben/.test(await leiste.innerText()), 'Entwurf: Hinweis auf die Freigabe'); await leiste.getByRole('button', { name: 'Facebook', exact: true }).click();
    await leiste.getByLabel('Tag und Uhrzeit', { exact: true }).fill('20.11.2027'); await leiste.getByLabel('Tag und Uhrzeit: Stunde').selectOption('18'); await leiste.getByLabel('Tag und Uhrzeit: Minute').selectOption('30'); await leiste.getByRole('button', { name: /^Einplanen/ }).click(); await leiste.locator('.ekg-social-planliste li').waitFor();
    ok(/20\. November 2027, 18:30 Uhr/.test(await leiste.locator('.ekg-social-planliste').innerText()), 'eingeplant', await leiste.locator('.ekg-social-planliste').innerText());
    await leiste.locator('.ekg-social-planen').scrollIntoViewIfNeeded(); await s.waitForTimeout(1500); await bild('editor');

    await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung'); ok(/Noch nicht freigegeben/.test(await s.innerText('.wrap')), 'Übersicht warnt vor fehlender Freigabe');
    await s.getByRole('link', { name: /^Freigabe fehlt/ }).click(); await s.waitForURL(/reiter=freigabe/); const zeile = s.locator('tbody tr', { hasText: 'Test: Kopf hoch!' }); ok(await zeile.count() === 1 && /20\. November 2027, 18:30/.test(await zeile.innerText()) && /Entwurf, noch nicht eingereicht/.test(await zeile.innerText()), 'Reiter „Freigabe fehlt“: eingeplanter Entwurf');
    wp(`wp_update_post( array( 'ID' => ${id}, 'post_status' => 'pending' ) );`); await s.reload(); ok(/Wartet auf Freigabe/.test(await zeile.innerText()), 'eingereicht: wartet auf Freigabe'); await bild('freigabe', true);
    await s.setViewportSize({ width: 390, height: 844 }); ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Freigabe passt aufs Handy'); await bild('freigabe-handy', true); await s.setViewportSize({ width: 1360, height: 1100 });
    await zeile.getByRole('link', { name: /^Prüfen und freigeben/ }).click(); await s.waitForURL(/action=edit/); ok(s.url().includes(`post=${id}&action=edit`), 'führt zum Beitrag'); await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung');
    wp(`wp_publish_post( ${id} );`); await s.reload(); ok(!/Noch nicht freigegeben/.test(await s.innerText('.wrap')), 'freigegeben'); await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung&reiter=freigabe'); ok(await zeile.count() === 0, 'nach der Freigabe nicht mehr dabei'); await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung');
    await s.getByText('Zeit ändern').click(); await s.getByLabel('Neuer Zeitpunkt', { exact: true }).fill('21.11.2027'); await s.getByLabel('Neuer Zeitpunkt: Stunde').selectOption('09'); await s.getByLabel('Neuer Zeitpunkt: Minute').selectOption('15'); await bild('geplant', true); await s.getByRole('button', { name: 'Zeit speichern' }).click();
    ok(/Die Zeit ist geändert/.test(await s.innerText('.wrap')) && /21\. November 2027, 09:15/.test(await s.innerText('table')), 'verschoben');
    wp(`global $wpdb; $wpdb->query( 'UPDATE ' . EKG_Social_Planung::tabelle() . ' SET zeit = ' . ( time() - 5 ) ); do_action( 'ekg_social_faellig' );`);
    await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag&page=ekg-social-planung&reiter=gesendet'); ok(/Test: Kopf hoch!/.test(await s.innerText('table')) && /\(Test\)/.test(await s.innerText('table')), 'steht unter „Gesendet“');
    await s.getByText('Nochmal planen').click(); await bild('gesendet', true); await s.getByRole('checkbox', { name: 'Google-Profil' }).uncheck(); await s.getByLabel('Zeitpunkt', { exact: true }).fill('01.12.2027'); await s.getByLabel('Zeitpunkt: Stunde').selectOption('17'); await s.getByLabel('Zeitpunkt: Minute').selectOption('00'); await s.getByRole('button', { name: 'Einplanen' }).click();
    ok(/noch einmal eingeplant/.test(await s.innerText('.wrap')) && /1\. Dezember 2027, 17:00/.test(await s.innerText('table')) && !/Google/.test(await s.innerText('table')), 'noch einmal geplant');
    await s.setViewportSize({ width: 390, height: 844 }); await s.reload(); ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'passt aufs Handy'); await bild('handy', true); await s.setViewportSize({ width: 1360, height: 1100 });
    await s.getByRole('button', { name: /Planung löschen/ }).click(); ok(/Planung ist gelöscht/.test(await s.innerText('.wrap')) && /noch nichts/.test(await s.innerText('.wrap')), 'gelöscht');
    await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag'); ok(await s.locator('.column-ekg_geteilt').count() > 1, 'Spalte „Social Media“'); await bild('vorrat', true);

    await s.goto(basis + '/wp-admin/admin.php?page=ekg-einrichtung'); ok(/Instagram: nicht verbunden/.test(await s.innerText('.wrap')), 'Einrichtung zeigt den Stand der Konten'); await bild('einrichtung', true);
    await s.getByRole('link', { name: 'Social-Media-Einstellungen öffnen' }).click(); await s.getByRole('heading', { name: 'Facebook und Instagram (Meta)' }).waitFor().catch(() => {}); ok(await s.getByRole('heading', { name: 'Facebook und Instagram (Meta)' }).count() === 1, 'Link führt zu den Einstellungen');
    await s.goto(basis + '/wp-admin/edit.php?post_type=ekg_social_beitrag'); await s.locator('#adminmenu .wp-has-current-submenu').getByRole('link', { name: 'Einstellungen', exact: true }).click(); await s.getByRole('heading', { name: 'Facebook und Instagram (Meta)' }).waitFor().catch(() => {}); ok(await s.getByRole('heading', { name: 'Facebook und Instagram (Meta)' }).count() === 1, 'Einstellungen im Menü „Social Media“'); await bild('einstellungen');

    // Seiten und Nachrichten behalten den Knopf „Veröffentlichen“, Planen geht dort auch.
    await s.goto(basis + '/wp-admin/post-new.php'); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await s.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    ok(await s.getByRole('button', { name: 'Veröffentlichen', exact: true }).count() >= 1, 'Nachricht: „Veröffentlichen“ bleibt');
    const einstieg = s.locator('.ekg-social-einstieg'); await einstieg.waitFor(); ok(/erbunden/.test(await einstieg.innerText()), 'Nachricht: Knopf in der rechten Spalte nennt den Stand der Konten', await einstieg.innerText()); await bild('einstieg');
    await einstieg.getByRole('button', { name: 'Auf Social Media teilen' }).click(); await s.locator('.ekg-social').waitFor(); ok(true, 'Knopf öffnet die Seitenleiste');
    await s.evaluate(() => wp.data.dispatch('core/editor').editPost({ title: 'Test: Kopf hoch!' })); await s.evaluate(() => wp.data.dispatch('core/editor').savePost()); await gespeichert();
    await s.locator('.ekg-social').getByRole('button', { name: /^Einplanen/ }).click(); await s.locator('.ekg-social-planliste li').waitFor(); ok(/17:00 Uhr/.test(await s.locator('.ekg-social-planliste').innerText()), 'Nachricht für morgen, 17 Uhr eingeplant');
    await s.locator('.ekg-social-planliste').getByRole('button').click(); await s.locator('.ekg-social-planliste li').waitFor({ state: 'detached' }); ok(true, 'in der Seitenleiste gelöscht');
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await bild('fehler'); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close(); leeren(); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
