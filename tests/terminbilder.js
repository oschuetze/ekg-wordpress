// Fotos unter „Was als Nächstes kommt“: Querformat nie als hoher Streifen, Hochformat neben dem Text, „Nicht beschneiden“ ganz, Datum immer sichtbar.
// Braucht wp im Pfad (oder WP=anderer Befehl) und die Beispieldaten aus demo.php.
// Aufruf: NODE_PATH=$(npm root -g) node tests/terminbilder.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  // Vier Bilder: quer, hoch, breit mit Haken, Plakat mit Haken
  const bilder = JSON.parse(wp(`require_once ABSPATH . 'wp-admin/includes/image.php'; require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; $aus = array();
    foreach ( array( 'quer' => array( 1200, 800, 0 ), 'hoch' => array( 800, 1200, 0 ), 'breit' => array( 1200, 320, 1 ), 'plakat' => array( 700, 1000, 1 ) ) as $n => $m ) {
      $g = imagecreatetruecolor( $m[0], $m[1] ); imagefill( $g, 0, 0, imagecolorallocate( $g, 90, 140, 180 ) ); $t = wp_tempnam( "$n.png" ); imagepng( $g, $t );
      $aus[ $n ] = media_handle_sideload( array( 'name' => "terminbild-$n.png", 'tmp_name' => $t ), 0, "Test: $n" ); update_post_meta( $aus[ $n ], 'ekg_copyright', 'Beispielbild: Test' ); if ( $m[2] ) { update_post_meta( $aus[ $n ], 'ekg_nicht_beschneiden', true ); }
    } echo wp_json_encode( $aus );`));
  let termine = [];
  const weg = () => { if (termine.length) wp(`foreach ( array( ${termine} ) as $i ) { wp_delete_post( $i, true ); }`); termine = []; };
  const anlegen = (folge) => { weg(); termine = JSON.parse(wp(`$aus = array(); foreach ( array( ${folge.map((n) => bilder[n] || 0)} ) as $n => $b ) {
      $i = wp_insert_post( array( 'post_type' => 'veranstaltung', 'post_status' => 'publish', 'post_title' => "Terminbild $n: Sammlung für den Adventsmarkt im Gemeindezentrum", 'meta_input' => array( 'ekg_beginn' => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) . 'T00:0' . $n ) ) );
      wp_set_object_terms( $i, EKG_HAUPTBEREICH, 'bereich' ); wp_set_object_terms( $i, 'veranstaltung', 'terminart' ); if ( $b ) { set_post_thumbnail( $i, $b ); } $aus[] = $i; } echo wp_json_encode( $aus );`)); };
  const b = await chromium.launch(); const s = await b.newPage({ viewport: { width: 1360, height: 900 }, locale: 'de-DE', reducedMotion: 'reduce' });
  try {
    for (const folge of [['quer', '', ''], ['', 'quer', ''], ['', '', 'quer'], ['quer', 'hoch', 'quer', 'breit', 'plakat', 'quer'], ['breit', '', '', 'quer', 'quer']]) {
      anlegen(folge);
      for (const breite of [1360, 1000, 800, 600, 390, 320]) {
        await s.setViewportSize({ width: breite, height: 900 }); await s.goto(basis + '/');
        const k = await s.evaluate(async () => { const aus = []; const r = (e) => { const x = e.getBoundingClientRect(); return { l: x.left, t: x.top + scrollY, r: x.right, b: x.bottom + scrollY, w: x.width, h: x.height }; };
          for (const li of document.querySelectorAll('.naechstes .glas > li')) { const i = li.querySelector('.foto img'), b = li.querySelector('.tag b'); li.scrollIntoView({ block: 'center' }); if (i) { i.loading = 'eager'; await i.decode(); }
            const z = b.getBoundingClientRect(), oben = document.elementsFromPoint(z.left + z.width / 2, z.top + z.height / 2);
            aus.push({ art: i && (i.src.match(/terminbild-([a-z]+)/) || [])[1], eigen: li.textContent.includes('Terminbild'), kachel: r(li), foto: i && r(li.querySelector('.foto')), bild: i && r(i), was: r(li.querySelector('.was')), tag: r(li.querySelector('.tag')), passt: i && getComputedStyle(i).objectFit, zahl: oben.indexOf(b) >= 0 && (!i || oben.indexOf(i) < 0 || oben.indexOf(b) < oben.indexOf(i)), klasse: li.className }); }
          return { aus, ueber: document.documentElement.scrollWidth - innerWidth }; });
        const name = `${folge.map((x) => x || '–').join(' ')}, ${breite}`, m = (a) => k.aus.filter((x) => x.art === a);
        ok(k.aus.filter((x) => x.eigen).length >= Math.min(folge.length, 5) && k.ueber <= 1, `${name}: alle da, keine Überbreite`, [k.aus.length, k.ueber]);
        ok(k.aus.every((x) => x.zahl), `${name}: Datum liegt vor dem Foto`, k.aus.filter((x) => !x.zahl));
        ok(m('quer').every((x) => x.foto.w / x.foto.h > 0.8), `${name}: Querformat ist kein hoher Streifen`, m('quer').map((x) => [x.klasse, x.foto.w, x.foto.h]));
        ok(m('hoch').concat(m('plakat')).every((x) => x.was.r <= x.foto.l + 1), `${name}: Hochformat neben dem Text`);
        ok(m('breit').concat(m('plakat')).every((x) => x.passt === 'contain') && m('breit').every((x) => x.tag.t >= x.bild.b - 1 || x.tag.r <= x.bild.l + 1), `${name}: „Nicht beschneiden“ bleibt ganz und frei`);
        // Keine Kachel überdeckt eine andere
        ok(k.aus.every((x, i) => k.aus.every((y, j) => j <= i || x.kachel.r <= y.kachel.l + 1 || y.kachel.r <= x.kachel.l + 1 || x.kachel.b <= y.kachel.t + 1 || y.kachel.b <= x.kachel.t + 1)), `${name}: Kacheln überdecken sich nicht`);
        if (folge.length > 5) await s.locator('.naechstes').screenshot({ path: `${ziel}/terminbilder-${breite}.png` });
      }
    }
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); }
  await b.close(); weg(); wp(`foreach ( array( ${Object.values(bilder)} ) as $i ) { wp_delete_attachment( $i, true ); }`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
