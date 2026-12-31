// Bilder einer Galerie: groß öffnen, durchklicken, wischen, mit Tastatur bedienen und schließen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/galerie.js [Bildordner]. Braucht wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
const { chromium } = require('playwright'), fs = require('fs'), { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let fehler = 0; const ok = (gut, text) => { console.log((gut ? 'ok      ' : 'FEHLER  ') + text); if (!gut) fehler++; };
(async () => {
  const id = wp(`
    $ids = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit', 'numberposts' => 3, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $e = wp_get_image_editor( get_attached_file( $ids[2] ) ); $g = $e->get_size(); $h = $g['height']; $e->crop( 0, 0, (int) ( $h * .75 ), $h ); $d = $e->save( wp_upload_dir()['path'] . '/galerie-hochformat.jpg' );
    $ids[2] = wp_insert_attachment( array( 'post_title' => 'Hochformat', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $d['path'] );
    wp_update_attachment_metadata( $ids[2], wp_generate_attachment_metadata( $ids[2], $d['path'] ) ); update_post_meta( $ids[2], 'ekg_copyright', 'Foto: Hochformat' );
    $bild = static fn( int $id, string $mehr = '', string $vor = '', string $nach = '' ): string => '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large"' . $mehr . '} --><figure class="wp-block-image size-large">' . $vor . '<img src="' . wp_get_attachment_image_url( $id, 'large' ) . '" alt="Bild ' . $id . '" class="wp-image-' . $id . '"/>' . $nach . '</figure><!-- /wp:image -->';
    $galerie = '<!-- wp:gallery {"linkTo":"none"} --><figure class="wp-block-gallery has-nested-images columns-default is-cropped">' . implode( '', array_map( $bild, $ids ) ) . $bild( $ids[0], ',"linkDestination":"custom"', '<a href="https://example.org/">', '</a>' ) . '</figure><!-- /wp:gallery -->';
    echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Galerie-Test', 'post_content' => $galerie . $bild( $ids[0] ) ) );`);
  const b = await chromium.launch();
  try {
    for (const breite of [390, 1280]) {
      const handy = breite < 600, k = await b.newContext({ viewport: { width: breite, height: handy ? 690 : 800 }, deviceScaleFactor: 2, hasTouch: handy, isMobile: handy });
      const p = await k.newPage(); p.setDefaultTimeout(5000); const meldungen = []; p.on('pageerror', e => meldungen.push(e.message)); p.on('console', m => m.type() === 'error' && meldungen.push(m.text()));
      await p.goto(`${basis}/?page_id=${id}`, { waitUntil: 'networkidle' });
      const inGalerie = p.locator('.wp-block-gallery img'), dialog = p.getByRole('dialog'), gross = dialog.locator('.lightbox-image-container').last().locator('img');
      const zeigt = async (nr) => p.waitForFunction(([alt]) => [...document.querySelectorAll('.wp-lightbox-overlay.active .lightbox-image-container img')].pop()?.alt === alt, [await inGalerie.nth(nr).getAttribute('alt')], { timeout: 3000 }).then(() => true, () => false);
      ok(await p.locator('.wp-lightbox-container').count() === 3, `${breite}: nur die drei Bilder der Galerie ohne eigenen Link öffnen sich`);
      for (const nr of [0, 3]) { const f = p.locator('.wp-block-gallery figure.wp-block-image').nth(nr), i = await f.locator('img').boundingBox(), c = await f.locator('figcaption').boundingBox(); ok(c.y >= i.y + i.height, `${breite}: Copyright steht auf der Seite unter Bild ${nr + 1}`); }
      await inGalerie.nth(0).scrollIntoViewIfNeeded(); await (handy ? inGalerie.nth(0).tap() : inGalerie.nth(0).click());
      ok(await zeigt(0), `${breite}: Bild öffnet sich groß`); await p.waitForTimeout(600);
      const k1 = await gross.boundingBox(); ok(k1.x >= 0 && k1.y >= 0 && k1.x + k1.width <= breite + 1 && k1.width > breite * .55, `${breite}: großes Bild passt ganz auf den Bildschirm`);
      const nat = await gross.evaluate(async e => { await e.decode(); return e.naturalWidth / e.naturalHeight; }); ok(Math.abs(nat - k1.width / k1.height) < .02, `${breite}: großes Bild ist nicht beschnitten`);
      const unter = p.locator('.galerie-unterschrift'), nachweis = nr => p.locator('.wp-block-gallery figure.wp-block-image').nth(nr).locator('.bildnachweis').innerText();
      const u1 = await unter.boundingBox(); ok(await unter.innerText() === await nachweis(0) && u1.y >= k1.y + k1.height && u1.y + u1.height <= p.viewportSize().height, `${breite}: Copyright steht unter dem großen Bild`);
      if (bilder) await p.screenshot({ path: `${bilder}/gross-${breite}.png` });
      const weiter = dialog.getByRole('button', { name: 'Nächstes' }), zurueck = dialog.getByRole('button', { name: 'Vorheriges' }), zu = dialog.getByRole('button', { name: 'Schließen' });
      for (const [n, knopf] of [['Weiter', weiter], ['Zurück', zurueck], ['Schließen', zu]]) { const r = await knopf.boundingBox(); ok(r && r.width >= 40 && r.height >= 40 && r.x >= 0 && r.x + r.width <= breite, `${breite}: Knopf „${n}“ ist sichtbar und groß genug (${r && Math.round(r.width)}×${r && Math.round(r.height)})`); }
      await weiter.click(); ok(await zeigt(1), `${breite}: „Weiter“ zeigt das nächste Bild`); ok(await unter.innerText() === await nachweis(1), `${breite}: Copyright wechselt mit`);
      await zurueck.click(); await zurueck.click(); ok(await zeigt(2), `${breite}: „Zurück“ vor dem ersten springt zum letzten`); await p.waitForTimeout(300);
      const h = await gross.boundingBox(), hu = await unter.boundingBox(), hw = await weiter.boundingBox(), sicht = p.viewportSize().height;
      ok(h.height > h.width && Math.abs(h.y + h.height / 2 - sicht / 2) < 2, `${breite}: Hochformat sitzt in der Mitte`);
      ok(hu.y >= h.y + h.height - 1 && hu.y + hu.height <= sicht && (hu.x + hu.width <= hw.x || hu.y + hu.height <= hw.y), `${breite}: Copyright unter dem Hochformat ist ganz zu sehen und frei von den Pfeilen`);
      if (bilder) await p.screenshot({ path: `${bilder}/hoch-${breite}.png` });
      if (handy) {
        const cdp = await k.newCDPSession(p), wisch = async (von, bis) => { await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: von, y: 340 }] }); for (let i = 1; i <= 5; i++) await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: von + (bis - von) * i / 5, y: 340 }] }); await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); };
        await wisch(320, 60); ok(await zeigt(0), `${breite}: Wischen nach links zeigt das nächste Bild`); await p.waitForTimeout(600);
        await wisch(60, 320); ok(await zeigt(2), `${breite}: Wischen nach rechts zeigt das vorige Bild`); await p.waitForTimeout(600);
        await zu.tap();
      } else {
        await p.keyboard.press('ArrowRight'); ok(await zeigt(0), `${breite}: Pfeiltaste blättert`); await p.keyboard.press('Escape');
      }
      await p.waitForTimeout(700); ok(await dialog.count() === 0, `${breite}: Großansicht lässt sich schließen`);
      ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${breite}: nichts ragt über den Rand`);
      if (bilder) await p.screenshot({ path: `${bilder}/seite-${breite}.png` });
      ok(!meldungen.length, `${breite}: keine Fehlermeldung im Browser ${meldungen.join(' | ')}`);
    }
  } finally { wp(`wp_delete_post( ${id}, true ); foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Hochformat' ) ) as $a ) { wp_delete_attachment( $a->ID, true ); }`); await b.close(); }
  console.log(fehler ? `${fehler} Fehler` : 'Alles in Ordnung'); process.exit(fehler ? 1 : 0);
})();
