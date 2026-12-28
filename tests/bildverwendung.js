// „Verwendet in“ in der Mediathek: Raster, Auswahlfenster, „Medien bearbeiten“, Liste mit Filter und Handy.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/bildverwendung.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const [bild, leer, seite] = wp(`require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; $ids = array();
    foreach ( array( 'benutzt', 'unbenutzt' ) as $n ) { $g = imagecreatetruecolor( 900, 600 ); imagefill( $g, 0, 0, imagecolorallocate( $g, 200, 220, 235 ) ); $t = wp_tempnam( $n . '.png' ); imagepng( $g, $t );
      $ids[] = $b = media_handle_sideload( array( 'name' => $n . '.png', 'tmp_name' => $t ), 0, 'Test: ' . $n ); update_post_meta( $b, 'ekg_copyright', 'Beispielbild: Test' ); }
    $ids[] = $p = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Test: Seite mit Bild', 'post_status' => 'publish', 'post_content' => '<!-- wp:image {"id":' . $ids[0] . '} --><figure class="wp-block-image"><img src="' . wp_get_attachment_url( $ids[0] ) . '" alt=""/></figure><!-- /wp:image -->' ) );
    for ( $i = 1; $i <= 10; $i++ ) { $n = wp_insert_post( array( 'post_title' => 'Test: Nachricht ' . $i, 'post_status' => 'draft' ) ); set_post_thumbnail( $n, $ids[0] ); update_post_meta( $n, 'ekg_test_verwendung', 1 ); } echo implode( ',', $ids );`).split(',').map(Number);
  const b = await chromium.launch(); const k = await b.newContext({ viewport: { width: 1360, height: 1000 }, locale: 'de-DE', reducedMotion: 'reduce', deviceScaleFactor: 2 }); const s = await k.newPage(); s.setDefaultTimeout(15000);
  const js = []; s.on('pageerror', (e) => js.push(e.message));
  const feld = s.locator('.compat-field-ekg_verwendung:visible');
  const pruefen = async (wo) => {
    await feld.waitFor(); const text = await feld.innerText();
    ok(/Verwendet in/.test(text) && /Test: Seite mit Bild/.test(text) && /3 weitere anzeigen/.test(text), wo + ': Fundstellen', text);
    ok((await feld.getByRole('link', { name: /Seite mit Bild/ }).getAttribute('href')).includes(`post=${seite}&action=edit`), wo + ': Link zum Bearbeiten');
    ok(await feld.evaluate((e) => e.scrollWidth <= e.clientWidth + 1), wo + ': nichts ragt heraus');
  };
  try {
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(`${basis}/wp-admin/upload.php?item=${bild}`); await pruefen('Mediathek'); await feld.scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/verwendung-mediathek.png` });
    await feld.getByText('3 weitere anzeigen').click(); ok(await feld.getByRole('link').count() === 11 && await feld.getByRole('link').last().isVisible(), 'Rest lässt sich aufklappen');
    // Speichern eines anderen Feldes lässt die Liste stehen
    await Promise.all([s.waitForResponse((r) => (r.request().postData() || '').includes('save-attachment-compat')), s.locator('.compat-field-ekg_copyright input:visible').first().evaluate((e) => { e.value = 'Beispielbild: neu'; e.dispatchEvent(new Event('change', { bubbles: true })); })]);
    await s.waitForTimeout(500); await pruefen('nach dem Speichern');
    await s.goto(`${basis}/wp-admin/upload.php?item=${leer}`); await feld.waitFor(); ok(/Keine Fundstelle/.test(await feld.innerText()), 'ohne Fundstelle steht ein Hinweis');
    await s.goto(`${basis}/wp-admin/post.php?post=${bild}&action=edit`); await pruefen('Medien bearbeiten'); await s.screenshot({ path: `${ziel}/verwendung-einzelseite.png`, fullPage: true });

    await s.goto(`${basis}/wp-admin/upload.php?mode=list`); const zeile = (id) => s.locator(`#post-${id}`);
    ok(/Seite mit Bild|Nachricht/.test(await zeile(bild).locator('.column-ekg_verwendung').innerText()) && /keine Fundstelle/.test(await zeile(leer).innerText()), 'Spalte in der Liste');
    await s.screenshot({ path: `${ziel}/verwendung-liste.png` });
    await s.getByRole('checkbox', { name: 'nur nicht verwendete' }).check(); await s.locator('#post-query-submit').click(); await s.waitForURL(/ekg_nicht_verwendet=1/);
    ok(await zeile(leer).count() === 1 && await zeile(bild).count() === 0 && await s.getByRole('checkbox', { name: 'nur nicht verwendete' }).isChecked(), 'Filter zeigt nur Medien ohne Fundstelle'); await s.screenshot({ path: `${ziel}/verwendung-filter.png` });

    await s.goto(`${basis}/wp-admin/post-new.php?post_type=page`); await s.waitForFunction(() => window.wp && wp.media && wp.data && wp.data.select('core/editor').getCurrentPostId());
    await s.evaluate((id) => { const m = wp.media({ multiple: false }); m.on('open', () => { const a = wp.media.attachment(id); a.fetch().then(() => m.state().get('selection').add(a)); }); m.open(); m.content.mode('browse'); }, bild);
    await pruefen('Auswahlfenster');
    ok(await s.locator('.media-sidebar .setting[data-setting="caption"] .name').evaluate((e) => { const r = document.createRange(); r.selectNodeContents(e); return r.getClientRects().length === 1; }), '„Bildbeschriftung“ steht in einer Zeile');
    await s.setViewportSize({ width: 390, height: 844 });
    await s.goto(`${basis}/wp-admin/upload.php?mode=grid`); await s.goto(`${basis}/wp-admin/upload.php?item=${bild}`); await pruefen('Handy'); await feld.scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/verwendung-handy.png` });
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await s.screenshot({ path: `${ziel}/verwendung-fehler.png` }); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  wp(`foreach ( get_posts( array( 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => 'ekg_test_verwendung' ) ) as $p ) { wp_delete_post( $p->ID, true ); } wp_delete_post( ${seite}, true ); foreach ( array( ${bild}, ${leer} ) as $b ) { wp_delete_attachment( $b, true ); }`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
