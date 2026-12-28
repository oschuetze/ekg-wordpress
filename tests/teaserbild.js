// Ausschnitt für Teaser: Rahmen aufziehen, verschieben, Ecken, Zahlenfelder, Abbrechen, Entfernen, Handy; Kacheln und Listen zeigen den Ausschnitt, die eigene Seite das ganze Plakat.
// Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/teaserbild.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  // Plakat 1000 × 1400 als PNG: oben ein Foto (y 40 bis 600), darunter rote „Schrift“. Haken „Nicht beschneiden“ ist gesetzt. Dazu eine Nachricht und ein Termin.
  const [id, beitrag, termin] = wp(`require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php';
    $foto = get_posts( array( 'post_type' => 'attachment', 'title' => 'Krippenspiel', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids' ) )[0]; $q = imagecreatefromjpeg( get_attached_file( $foto ) );
    $g = imagecreatetruecolor( 1000, 1400 ); imagefill( $g, 0, 0, imagecolorallocate( $g, 255, 255, 255 ) ); $h = (int) ( imagesx( $q ) * 560 / 920 ); imagecopyresampled( $g, $q, 40, 40, 0, 0, 920, 560, imagesx( $q ), min( $h, imagesy( $q ) ) );
    for ( $i = 0; $i < 6; $i++ ) { imagefilledrectangle( $g, 80, 680 + $i * 110, 920, 740 + $i * 110, imagecolorallocate( $g, 220, 0, 0 ) ); } $t = wp_tempnam( 'plakat.png' ); imagepng( $g, $t );
    $b = media_handle_sideload( array( 'name' => 'teaserplakat.png', 'tmp_name' => $t ), 0, 'Test: Teaserplakat' ); update_post_meta( $b, 'ekg_copyright', 'Beispielbild: Test' ); update_post_meta( $b, 'ekg_nicht_beschneiden', true );
    $p = wp_insert_post( array( 'post_title' => 'Test: Teaserbild', 'post_excerpt' => 'Kurztext', 'post_status' => 'publish' ) ); wp_set_object_terms( $p, EKG_HAUPTBEREICH, 'bereich' ); set_post_thumbnail( $p, $b );
    $v = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => 'Teasertermin', 'meta_input' => array( 'ekg_beginn' => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) . 'T00:01' ) ) ); wp_set_object_terms( $v, EKG_HAUPTBEREICH, 'bereich' ); wp_set_object_terms( $v, 'veranstaltung', 'terminart' ); set_post_thumbnail( $v, $b );
    echo "$b,$p,$v";`).split(',').map(Number);
  const stand = () => JSON.parse(wp(`$t = ekg_teaser( ${id} ); echo wp_json_encode( array( 'wert' => ekg_teaser_text( $t ), 'dateien' => $t['dateien'] ?? array(), 'da' => array_map( 'basename', glob( ekg_teaser_ordner()[0] . '/${id}-*' ) ?: array() ), 'original' => md5_file( get_attached_file( ${id} ) ) ) );`));
  const nah = (w, soll, t = 1.5) => { const a = w.split(',').map(Number); return a.length === 4 && soll.every((n, i) => Math.abs(n - a[i]) <= t); };
  const b = await chromium.launch(); const k = await b.newContext({ viewport: { width: 1360, height: 1000 }, deviceScaleFactor: 2, locale: 'de-DE', reducedMotion: 'reduce' }); const s = await k.newPage(); s.setDefaultTimeout(15000);
  const js = []; s.on('pageerror', (e) => js.push(e.message));
  const gespeichert = (tun, seite = s) => Promise.all([seite.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes('save-attachment-compat')), tun()]);
  const fenster = (seite = s) => seite.locator('.ekg-teaser-fenster');
  const auf = async (seite = s) => { await seite.locator('.ekg-teaser-waehlen').click(); await fenster(seite).locator('.ekg-teaser-flaeche img').evaluate((i) => i.decode()); };
  const ziehen = async (von, bis) => { const r = await fenster().locator('.ekg-teaser-flaeche').boundingBox(), p = ([x, y]) => [r.x + r.width * x / 100, r.y + r.height * y / 100]; await s.mouse.move(...p(von)); await s.mouse.down(); await s.mouse.move(...p(bis), { steps: 6 }); await s.mouse.up(); };
  const rahmen = (seite = s) => fenster(seite).locator('.ekg-teaser-rahmen').evaluate((e) => ['left', 'top', 'width', 'height'].map((n) => parseFloat(e.style[n])).join());
  const uebernehmen = () => fenster().getByRole('button', { name: 'Ausschnitt übernehmen' }).click();
  // Anteil roter Bildpunkte in der sichtbaren Fläche und Eigenschaften des Bildes
  const teaser = async (pfad, wahl) => { await s.goto(basis + pfad); const i = s.locator(wahl).first(); await i.evaluate(async (e) => { e.loading = 'eager'; await e.decode(); });
    return i.evaluate((e) => { const c = document.createElement('canvas'); c.width = e.naturalWidth; c.height = e.naturalHeight; const x = c.getContext('2d'); x.drawImage(e, 0, 0); const d = x.getImageData(0, 0, c.width, c.height).data; let rot = 0; for (let n = 0; n < d.length; n += 4) if (d[n] > 200 && d[n + 1] < 40 && d[n + 2] < 40) rot++; return { ausschnitt: e.currentSrc.includes('/ekg-teaser/'), klasse: e.className, passt: getComputedStyle(e).objectFit, rot: rot / d.length * 4, v: e.naturalWidth / e.naturalHeight }; }); };
  const nachricht = '.glas-nachricht:has(a[href*="test-teaserbild"]) .foto img', terminbild = '.naechstes li:has-text("Teasertermin") .foto img', liste = '.nachricht:has(a[href*="test-teaserbild"]) .foto img';
  try {
    const vorher = stand(); let t = await teaser('/', nachricht); ok(!t.ausschnitt && t.klasse.includes('nicht-beschneiden') && t.rot > 0.1, 'ohne Ausschnitt wie bisher das ganze Plakat', t); await s.locator('.nachrichten').first().screenshot({ path: `${ziel}/teaser-vorher.png` });

    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'admin'); await s.fill('#user_pass', 'admin'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(`${basis}/wp-admin/upload.php?item=${id}`); await auf();
    for (const hoehe of [500, 700, 1000]) { await s.setViewportSize({ width: 1360, height: hoehe }); const m = await fenster().locator('.ekg-teaser-flaeche').evaluate((e) => { const i = e.querySelector('img'); return [e.clientWidth - i.clientWidth, e.clientHeight - i.clientHeight, i.clientWidth / i.clientHeight]; }); ok(Math.abs(m[0]) <= 1 && Math.abs(m[1]) <= 1 && Math.abs(m[2] - 1000 / 1400) < 0.01, `Fensterhöhe ${hoehe}: Rahmenfläche so groß wie das Bild`, m); }
    await ziehen([5, 4], [95, 42]); ok(nah(await rahmen(), [5, 4, 90, 38]), 'Rahmen aufziehen', await rahmen());
    await ziehen([50, 20], [52, 24]); ok(nah(await rahmen(), [7, 8, 90, 38]), 'Rahmen verschieben', await rahmen()); await ziehen([50, 20], [0, 0]); ok(nah(await rahmen(), [0, 0, 90, 38]), 'bleibt am Rand stehen', await rahmen());
    await ziehen([90, 38], [80, 30]); ok(nah(await rahmen(), [0, 0, 80, 30]), 'Ecke ziehen', await rahmen()); await ziehen([80, 0.5], [70, 5]); ok(nah(await rahmen(), [0, 5, 70, 25]), 'andere Ecke, Gegenecke bleibt', await rahmen());
    const ruhig = await rahmen(); await ziehen([90, 80], [90, 80]); ok(await rahmen() === ruhig, 'bloßer Klick ändert nichts');
    for (const [n, w] of [['Von links', 5], ['Von oben', 4], ['Breite', 90], ['Höhe', 38]]) await fenster().getByLabel(n).fill(String(w)); ok(nah(await rahmen(), [5, 4, 90, 38], 0.01), 'Zahlenfelder', await rahmen());
    ok(await fenster().evaluate((e) => e.scrollWidth <= e.clientWidth), 'Fenster ohne Überbreite'); await s.screenshot({ path: `${ziel}/teaser-fenster.png` });
    await s.keyboard.press('Escape'); ok(!await fenster().count() && s.url().includes('item=') && await s.locator('.ekg-teaser').isVisible() && stand().wert === '', 'Escape schließt nur dieses Fenster, nichts gespeichert');
    await auf(); await ziehen([5, 4], [95, 42]); await gespeichert(uebernehmen); const neu = stand(); ok(nah(neu.wert, [5, 4, 90, 38]) && neu.dateien.length === 2 && neu.da.length === 2 && neu.da.every((n) => n.endsWith('.webp')), 'Ausschnitt gespeichert, zwei Größen', neu);
    ok(neu.original === vorher.original, 'Original unverändert'); await s.reload(); await s.locator('.ekg-teaser-vorschau').waitFor(); ok(await s.locator('.ekg-teaser-weg').isVisible(), 'nach dem Neuladen mit Vorschau'); await s.locator('.ekg-teaser').scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/teaser-mediathek.png` });

    for (const [name, pfad, wahl] of [['Startseite, Nachricht', '/', nachricht], ['Startseite, Termin', '/', terminbild], ['Liste Aktuelles', '/aktuelles/', liste]]) {
      t = await teaser(pfad, wahl); ok(t.ausschnitt && t.passt === 'cover' && !/nicht-beschneiden|hochkant/.test(t.klasse) && t.rot < 0.001 && t.v > 1.4, `${name}: nur das Foto`, t);
      if (name !== 'Startseite, Termin') await s.locator(wahl).first().locator('xpath=ancestor::article/..').screenshot({ path: `${ziel}/teaser-${pfad.length > 1 ? 'liste' : 'nachher'}.png` });
    }
    // Die vier Kacheln unter „Aktuelles“: Text nie auf dem Bild, Formate wie in der Vorschau
    const mehr = wp(`$a = array(); foreach ( array( 1, 2, 3 ) as $i ) { $p = wp_insert_post( array( 'post_title' => "Teaserkachel $i: Pädagogische Fachkraft gesucht", 'post_excerpt' => 'Für den dreigruppigen Kindergarten suchen wir ab sofort Verstärkung in Voll- oder Teilzeit und freuen uns auf Ihre Bewerbung.', 'post_status' => 'publish' ) ); wp_set_object_terms( $p, EKG_HAUPTBEREICH, 'bereich' ); set_post_thumbnail( $p, ${id} ); $a[] = $p; } echo implode( ',', $a );`);
    for (const breite of [1700, 1360, 1000, 800, 390]) { await s.setViewportSize({ width: breite, height: 900 }); await s.goto(basis + '/'); const a = await s.evaluate(() => [...document.querySelectorAll('.glas-nachricht:has(.ausschnitt)')].map((e) => { const x = e.querySelector('.foto').getBoundingClientRect(), y = e.querySelector('.feld').getBoundingClientRect(); return { v: +(x.width / x.height).toFixed(2), text: e.querySelector('.feld p').clientHeight, frei: y.top >= x.bottom - 1 || y.left >= x.right - 1 }; }));
      ok(a.length === 4 && a.every((x) => x.frei && x.v > 0.55 && x.v < 1.6), `${breite}: vier Kacheln, Text verdeckt nichts`, a); ok(a.every((x, i) => x.text > 20 || ([1000, 800].includes(breite) && (i === 1 || i === 2))), `${breite}: Kurztext, wo Platz ist`, a); if (breite === 1360) { ok([1.5, 1, 1.33, 1.33].every((v, i) => Math.abs(a[i].v - v) < 0.12), 'Formate wie in der Vorschau', a); await s.locator('.nachrichten').first().screenshot({ path: `${ziel}/teaser-kacheln.png` }); } }
    wp(`foreach ( array( ${mehr} ) as $p ) { wp_delete_post( $p, true ); }`);
    for (const breite of [1000, 390]) { await s.setViewportSize({ width: breite, height: 900 }); t = await teaser('/', nachricht); ok(t.ausschnitt && await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `${breite}: Ausschnitt, keine Überbreite`); } await s.setViewportSize({ width: 1360, height: 1000 });
    for (const p of [beitrag, termin]) { await s.goto(`${basis}/?p=${p}&post_type=${p === termin ? 'veranstaltung' : 'post'}`); const i = await s.locator('.wp-block-post-featured-image img').evaluate(async (e) => { e.loading = 'eager'; await e.decode(); return [e.currentSrc, e.clientWidth / e.clientHeight]; }); ok(!i[0].includes('/ekg-teaser/') && Math.abs(i[1] - 1000 / 1400) < 0.02, 'eigene Seite: ganzes Plakat', i); }

    // Inzwischen anderswo geändert: Das Copyright zu speichern darf den Ausschnitt nicht zurücksetzen.
    await s.goto(`${basis}/wp-admin/upload.php?item=${id}`); await s.locator('.ekg-teaser-vorschau').waitFor(); wp(`ekg_teaser_speichern( ${id}, ekg_teaser_pruefen( '10,10,50,20' ) );`);
    await gespeichert(async () => { await s.locator('[id$="-ekg_copyright"]').fill('Beispielbild: Test 2'); await s.keyboard.press('Tab'); }); const c = stand(); ok(c.wert === '10,10,50,20' && c.da.length === c.dateien.length, 'Copyright speichern lässt den Ausschnitt stehen, alte Dateien sind weg', c);
    // Auswahlfenster im Editor
    await s.goto(`${basis}/wp-admin/post.php?post=${beitrag}&action=edit`); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await s.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false));
    await s.evaluate((n) => { const m = wp.media({ multiple: false, library: { type: 'image' } }); m.on('open', () => m.state().get('selection').add(wp.media.attachment(n))); m.open(); }, id); const wahl = s.locator('.media-modal:visible'); await wahl.getByRole('tab', { name: 'Mediathek' }).click(); await wahl.locator(`.attachment[data-id="${id}"]`).waitFor(); if (!await wahl.locator('.ekg-teaser').count()) await wahl.locator(`.attachment[data-id="${id}"]`).click(); await wahl.locator('.ekg-teaser').waitFor();
    await auf(); await fenster().getByLabel('Breite').fill('80'); await fenster().getByLabel('Breite').press('Tab'); ok(await fenster().evaluate((e) => e.contains(document.activeElement)), 'Tastaturfokus bleibt im Fenster'); await gespeichert(uebernehmen); ok(stand().wert === '10,10,80,20' && await s.locator('.media-modal:visible .ekg-teaser').isVisible(), 'Auswahlfenster im Editor speichert', stand().wert);
    // Seite „Medien bearbeiten“: entfernen
    await s.goto(`${basis}/wp-admin/post.php?post=${id}&action=edit`); await s.locator('.ekg-teaser-weg').click(); ok(!await s.locator('.ekg-teaser-vorschau').isVisible(), 'Entfernen blendet die Vorschau aus'); await s.click('#publish'); await s.waitForURL(/message=/); ok(stand().wert === '' && !stand().da.length, '„Medien bearbeiten“ entfernt Ausschnitt und Dateien', stand());
    t = await teaser('/', nachricht); ok(!t.ausschnitt && t.klasse.includes('nicht-beschneiden'), 'danach wieder das ganze Plakat');
    // Ungültiges, bearbeitetes Bild
    ok(wp(`var_export( array( ekg_teaser_pruefen( '1,2,3' ), ekg_teaser_pruefen( 'a,b,c,d' ), ekg_teaser_text( ekg_teaser_pruefen( '90,-5,50,500' ) ) ) );`).replace(/\s/g, '') === "array(0=>NULL,1=>NULL,2=>'90,0,10,100',)", 'Ungültiges verworfen, Werte begrenzt');
    ok(wp(`ekg_teaser_speichern( ${id}, ekg_teaser_pruefen( '5,4,90,38' ) ); $a = get_post_meta( ${id}, '_wp_attached_file', true ); update_post_meta( ${id}, '_wp_attached_file', 'anders.png' ); echo ekg_teaser( ${id} ) ? 'gilt' : 'ruht'; update_post_meta( ${id}, '_wp_attached_file', $a ); echo ekg_teaser( ${id} ) ? 'gilt' : 'ruht';`) === 'ruhtgilt', 'bearbeitetes Bild: Ausschnitt ruht');
    // Handy
    const h = await b.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 2, storageState: await k.storageState() }), m = await h.newPage(); m.on('pageerror', (e) => js.push(e.message));
    await m.goto(`${basis}/wp-admin/upload.php?item=${id}`); await m.locator('.ekg-teaser').waitFor(); await auf(m); const r = await fenster(m).locator('.ekg-teaser-flaeche').boundingBox(), q = await h.newCDPSession(m), punkt = (x, y) => [{ x: r.x + r.width * x, y: r.y + r.height * y }];
    await q.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: punkt(0.95, 0.42) }); for (const n of [0.9, 0.8, 0.7]) await q.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: punkt(n, 0.42) }); await q.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    ok(nah(await rahmen(m), [5, 4, 65, 38], 2.5), 'Ecke mit dem Finger ziehen', await rahmen(m)); const g = await fenster(m).boundingBox(); ok(g.x >= 0 && g.x + g.width <= 390 && await fenster(m).evaluate((e) => e.scrollWidth <= e.clientWidth + 1), 'passt aufs Handy', g); await m.screenshot({ path: `${ziel}/teaser-handy.png` });
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await s.screenshot({ path: `${ziel}/teaser-fehler.png` }); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  ok(wp(`wp_delete_post( ${beitrag}, true ); wp_delete_post( ${termin}, true ); wp_delete_attachment( ${id}, true ); echo count( glob( ekg_teaser_ordner()[0] . '/${id}-*' ) ?: array() );`) === '0', 'mit dem Bild verschwinden die Zuschnitte');
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
