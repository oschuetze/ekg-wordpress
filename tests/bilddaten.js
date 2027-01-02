// Bilddaten im Editor: Knopf beim Beitragsbild am Handy und am Rechner, Auswahl eines Bildes ohne Copyright, fehlende Rechte.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/bilddaten.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const [mit, ohne, beitrag, autor] = wp(`foreach ( array( 'image', 'file', 'media' ) as $d ) { require_once ABSPATH . "wp-admin/includes/$d.php"; }
    $neu = static function ( $name ) { $g = imagecreatetruecolor( 900, 600 ); imagefill( $g, 0, 0, imagecolorallocate( $g, 120, 170, 200 ) ); $t = wp_tempnam( 'b.png' ); imagepng( $g, $t ); return media_handle_sideload( array( 'name' => 'bilddaten.png', 'tmp_name' => $t ), 0, $name ); };
    $m = $neu( 'Test: mit Angabe' ); update_post_meta( $m, 'ekg_copyright', 'Alte Angabe' ); update_post_meta( $m, 'ekg_copyright_url', 'https://example.org/lizenz' ); $o = $neu( 'Test: ohne Angabe' );
    $p = wp_insert_post( array( 'post_title' => 'Test: Bilddaten', 'post_status' => 'draft' ) ); set_post_thumbnail( $p, $m );
    $a = wp_insert_user( array( 'user_login' => 'bilddaten-redaktion', 'user_pass' => 'autor', 'user_email' => 'bilddaten@example.org', 'role' => 'ekg_redaktion' ) ); echo "$m,$o,$p,$a";`).split(',').map(Number);
  const meta = (id, n) => wp(`echo get_post_meta( ${id}, '${n}', true );`);
  const b = await chromium.launch(), js = []; let t;
  const anmelden = async (wer, pass, kontext) => { const k = await b.newContext({ locale: 'de-DE', reducedMotion: 'reduce', deviceScaleFactor: 2, ...kontext }); const s = await k.newPage(); s.setDefaultTimeout(15000); s.on('pageerror', (e) => js.push(e.message)); await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', wer); await s.fill('#user_pass', pass); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/); return s; };
  const editor = async (s, id) => { await s.goto(`${basis}/wp-admin/post.php?post=${id}&action=edit`); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.__unstableIsEditorReady()); await s.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'); }); await s.locator('.media-edit__picker-button').first().waitFor(); };
  const knopf = (s) => s.getByRole('button', { name: 'Bilddaten bearbeiten' }), fenster = (s) => s.getByRole('dialog', { name: 'Bilddaten bearbeiten' });
  const auswaehlen = async (s, id) => { const m = s.locator('.media-modal:visible'); await m.getByRole('tab', { name: 'Mediathek' }).click(); const a = m.locator(`.attachment[data-id="${id}"]`); await a.waitFor(); if ((await a.getAttribute('aria-checked')) !== 'true') await a.click(); return m; };
  try {
    // Handy: Angaben des vorhandenen Beitragsbildes ändern
    t = await anmelden('admin', 'admin', { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
    await editor(t, beitrag); await knopf(t).scrollIntoViewIfNeeded(); await t.screenshot({ path: `${ziel}/bilddaten-knopf-handy.png` }); await knopf(t).tap();
    const d = fenster(t), c = d.getByLabel('Copyright (Pflicht)'); await c.waitFor(); ok(await c.inputValue() === 'Alte Angabe', 'Fenster zeigt die gespeicherte Angabe');
    const r = await d.boundingBox(); ok(r.x >= 0 && r.x + r.width <= 390 && await d.evaluate((e) => e.scrollWidth <= e.clientWidth + 1), 'passt aufs Handy', r); await t.screenshot({ path: `${ziel}/bilddaten-handy.png` });
    await c.fill('Neue Angabe'); await d.getByLabel('Alternativtext').fill('Eine blaue Fläche'); await d.getByRole('button', { name: 'Speichern' }).tap(); await d.waitFor({ state: 'hidden' });
    ok(meta(mit, 'ekg_copyright') === 'Neue Angabe' && meta(mit, '_wp_attachment_image_alt') === 'Eine blaue Fläche', 'Copyright und Alternativtext gespeichert'); ok(meta(mit, 'ekg_copyright_url') === 'https://example.org/lizenz', 'nicht geänderter Link bleibt');
    // Handy: ein Bild ohne Copyright auswählen
    await t.locator('.media-edit__picker-button').tap(); let m = await auswaehlen(t, ohne);
    await t.screenshot({ path: `${ziel}/bilddaten-auswahl-handy.png` });
    await m.getByRole('button', { name: 'Beitragsbild festlegen' }).tap(); await c.waitFor();
    const los = d.getByRole('button', { name: 'Speichern und einsetzen' }); ok(await los.isDisabled(), 'ohne Copyright kein Einsetzen'); await t.screenshot({ path: `${ziel}/bilddaten-fehlt-handy.png` });
    const aktuell = () => t.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('featured_media')); ok(await aktuell() === mit, 'bis dahin bleibt das alte Bild');
    await c.fill('Kirchengemeinde'); await los.tap(); await d.waitFor({ state: 'hidden' }); ok(await aktuell() === ohne && meta(ohne, 'ekg_copyright') === 'Kirchengemeinde', 'danach ist das neue Bild eingesetzt');
    // Rechner: Auswahlfenster zeigt den Stand aus dem Fenster
    const s = await anmelden('admin', 'admin', { viewport: { width: 1360, height: 900 } }); await editor(s, beitrag);
    await knopf(s).click(); await fenster(s).getByLabel('Copyright (Pflicht)').fill('Dritte Angabe'); await s.keyboard.press('Enter'); await fenster(s).waitFor({ state: 'hidden' }); ok(meta(mit, 'ekg_copyright') === 'Dritte Angabe', 'Eingabetaste speichert');
    await s.locator('.media-edit__picker-button').click(); m = await auswaehlen(s, mit); const imFenster = m.locator('[id$="-ekg_copyright"]'); await imFenster.waitFor(); ok(await m.locator('.media-sidebar').evaluate((l) => l.querySelector('.compat-item').getBoundingClientRect().top < l.querySelector('.attachment-details').getBoundingClientRect().top) && await imFenster.inputValue() === 'Dritte Angabe', 'am Rechner stehen die Felder rechts oben im Auswahlfenster', await imFenster.inputValue()); await s.screenshot({ path: `${ziel}/bilddaten-auswahl-rechner.png` });
    // Fremdes Bild: kein Knopf für Konten, die es nicht ändern dürfen
    const eigener = +wp(`$p = wp_insert_post( array( 'post_title' => 'Test: Bilddaten Autor', 'post_status' => 'draft', 'post_author' => ${autor} ) ); set_post_thumbnail( $p, ${mit} ); echo $p;`);
    const a = await anmelden('bilddaten-redaktion', 'autor', { viewport: { width: 1360, height: 900 } }); const darf = wp(`echo user_can( ${autor}, 'edit_post', ${mit} ) ? 1 : 0;`) === '1';
    await editor(a, eigener); await a.waitForFunction((id) => wp.data.select('core').hasFinishedResolution('canUser', ['update', { kind: 'postType', name: 'attachment', id }]), mit); ok((await knopf(a).count() === 1) === darf, `Knopf folgt dem Recht am Bild (${darf ? 'darf' : 'darf nicht'})`); wp(`wp_delete_post( ${eigener}, true );`);
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); if (t) await t.screenshot({ path: `${ziel}/bilddaten-fehler.png` }); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  wp(`require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_post( ${beitrag}, true ); wp_delete_attachment( ${mit}, true ); wp_delete_attachment( ${ohne}, true ); wp_delete_user( ${autor} );`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
