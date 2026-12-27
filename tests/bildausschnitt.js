// Haken „Nicht beschneiden“ und Fokuspunkt auf der Website: Haken setzen und entfernen, ganze Bilder ohne Verdecktes, Ausschnitt nach dem Punkt.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/bildausschnitt.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  // Breites Bild (1200 × 260) an der neuesten Nachricht
  const [id, beitrag] = wp(`require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
    $g = imagecreatetruecolor( 1200, 260 ); imagefill( $g, 0, 0, imagecolorallocate( $g, 200, 230, 200 ) ); $t = wp_tempnam( 'breit.png' ); imagepng( $g, $t );
    $b = media_handle_sideload( array( 'name' => 'breit.png', 'tmp_name' => $t ), 0, 'Test: breites Bild' ); update_post_meta( $b, 'ekg_copyright', 'Beispielbild: Test' );
    $p = wp_insert_post( array( 'post_title' => 'Test: Bildausschnitt', 'post_excerpt' => 'Kurztext', 'post_status' => 'publish' ) ); wp_set_object_terms( $p, EKG_HAUPTBEREICH, 'bereich' ); set_post_thumbnail( $p, $b ); echo "$b,$p";`).split(',').map(Number);
  const haken = () => wp(`echo get_post_meta( ${id}, 'ekg_nicht_beschneiden', true ) ? 'ja' : 'nein';`);
  const b = await chromium.launch(); const k = await b.newContext({ viewport: { width: 1360, height: 1000 }, locale: 'de-DE', reducedMotion: 'reduce' }); const s = await k.newPage(); s.setDefaultTimeout(15000);
  const js = []; s.on('pageerror', (e) => js.push(e.message));
  const klick = (feld) => Promise.all([s.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('save-attachment-compat')), feld.click()]);
  const karte = () => s.evaluate(() => {
    const a = document.querySelector(`.glas-nachricht h3 a[href*="bildausschnitt"]`).closest('.glas-nachricht'), i = a.querySelector('.foto img'), r = (e) => { const x = e.getBoundingClientRect(); return { l: x.left, t: x.top, r: x.right, b: x.bottom }; };
    return { klasse: i.className, passt: getComputedStyle(i).objectFit, lage: getComputedStyle(i).objectPosition, bild: r(i), text: r(a.querySelector('.feld')), nachweis: r(a.querySelector('.bildnachweis')) };
  });
  const frei = (x, y) => x.b <= y.t + 1 || y.b <= x.t + 1 || x.r <= y.l + 1 || y.r <= x.l + 1;
  try {
    await s.goto(basis + '/'); let i = await karte(); ok(i.passt === 'cover' && i.lage === '50% 50%', 'ohne Angabe wie bisher zugeschnitten, Mitte', i);
    wp(`update_post_meta( ${id}, 'ekg_fokus', array( 'x' => 0.2, 'y' => 0.7 ) );`);
    await s.goto(basis + '/'); i = await karte(); ok(i.passt === 'cover' && i.lage === '20% 70%', 'Ausschnitt folgt dem Fokuspunkt', i.lage);

    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(`${basis}/wp-admin/upload.php?item=${id}`); const feld = s.getByRole('checkbox', { name: 'Nicht beschneiden' }); await feld.waitFor(); ok(!await feld.isChecked(), 'Haken ist zunächst aus');
    await klick(feld); ok(haken() === 'ja', 'Haken wird gespeichert'); await s.reload(); await feld.waitFor(); ok(await feld.isChecked(), 'Haken bleibt nach dem Neuladen'); await s.screenshot({ path: `${ziel}/bildausschnitt-mediathek.png` });
    ok(wp(`echo implode( ',', get_post_meta( ${id}, 'ekg_fokus', true ) );`) === '0.2,0.7', 'Fokuspunkt bleibt erhalten');

    for (const breite of [1360, 1000, 390]) {
      await s.setViewportSize({ width: breite, height: 900 }); await s.goto(basis + '/'); i = await karte();
      ok(i.passt === 'contain' && frei(i.bild, i.text) && frei(i.bild, i.nachweis) && i.bild.b - i.bild.t > 60, `${breite}: ganzes Bild, nichts liegt darauf`, i);
      ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${breite}: keine Überbreite`);
    }
    for (const [pfad, wahl] of [[`/?p=${beitrag}`, '.wp-block-post-featured-image img'], ['/aktuelles/', '.nachricht .foto img.nicht-beschneiden']]) {
      await s.goto(basis + pfad); const v = await s.locator(wahl).first().evaluate(async (e) => { e.loading = 'eager'; await e.decode(); return e.clientWidth / e.clientHeight; }); ok(Math.abs(v - 1200 / 260) < 0.2, `${pfad.replace(/\d+/, '…')}: Seitenverhältnis des Bildes`, v);
    }
    // Hochkantes Plakat: überall ganz, in der Kachel neben dem Text
    wp(`$d = get_attached_file( ${id} ); $g = imagecreatetruecolor( 700, 1000 ); imagefill( $g, 0, 0, imagecolorallocate( $g, 250, 220, 180 ) ); imagepng( $g, $d ); require_once ABSPATH . 'wp-admin/includes/image.php'; wp_update_attachment_metadata( ${id}, wp_generate_attachment_metadata( ${id}, $d ) ); `);
    for (const breite of [1360, 1000, 800, 390]) {
      await s.setViewportSize({ width: breite, height: 900 }); await s.goto(basis + '/'); i = await karte();
      ok(i.passt === 'contain' && i.text.l >= i.bild.r - 1 && frei(i.bild, i.nachweis) && i.bild.b - i.bild.t > 180, `${breite}: Plakat ganz, Text daneben`, i);
      ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${breite}: keine Überbreite mit Plakat`);
    }
    // Als zweite Nachricht in der kleineren Kachel: Der Kurztext steht auch dort neben dem Plakat
    await s.setViewportSize({ width: 1360, height: 900 }); await s.goto(basis + '/'); const zweite = await s.locator('.nachrichten .glas-nachricht').nth(2).locator('time').getAttribute('datetime');
    wp(`wp_update_post( array( 'ID' => ${beitrag}, 'post_date' => '${zweite} 23:59:00', 'post_date_gmt' => get_gmt_from_date( '${zweite} 23:59:00' ), 'edit_date' => true ) );`); await s.goto(basis + '/');
    const klein = await s.evaluate(() => { const a = document.querySelector('.glas-nachricht h3 a[href*="bildausschnitt"]').closest('.glas-nachricht'); return { reihe: a.parentElement.className, gross: a.classList.contains('gross'), text: a.querySelector('p').clientHeight }; });
    ok(!klein.gross && klein.text > 10, 'Kurztext in der kleineren Kachel neben dem Plakat', klein);
    await s.goto(`${basis}/?p=${beitrag}`); const p = await s.locator('.wp-block-post-featured-image img').evaluate(async (e) => { await e.decode(); return e.clientWidth / e.clientHeight; }); ok(Math.abs(p - 0.7) < 0.02, 'Plakat auf der eigenen Seite ganz', p);
    await s.setViewportSize({ width: 1360, height: 1000 }); await s.goto(`${basis}/wp-admin/upload.php?item=${id}`); await feld.waitFor(); await klick(feld); ok(haken() === 'nein', 'Haken lässt sich entfernen');
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  wp(`wp_delete_post( ${beitrag}, true ); wp_delete_attachment( ${id}, true );`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
