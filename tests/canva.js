// Canva im Editor, als Redaktion: verbinden, Beitragsbild und Bild im Text gestalten und zurückholen, auch wenn der erste Tab schon zu ist.
// Braucht wp im Pfad (oder WP=anderer Befehl). Canva ist nachgestellt (mock-canva.php liegt solange als mu-plugin im Test-WordPress).
// Aufruf: NODE_PATH=$(npm root -g) node tests/canva.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder';
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const mock = JSON.stringify(require('path').join(__dirname, 'mock-canva.php'));
require('fs').mkdirSync(ziel, { recursive: true });
(async () => {
  const [entwurf, online] = wp(`wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( WPMU_PLUGIN_DIR . '/ekg-mock-canva.php', '<?php require ' . ${JSON.stringify(mock)} . ';' );
    update_option( 'ekg_test_canva_vorher', get_option( 'ekg_social_settings' ) );
    update_option( 'ekg_social_settings', array( 'testmodus' => true, 'canva_client_id' => 'test-app', 'canva_client_secret' => EKG_Social_Crypt::encrypt( 'geheim' ) ) + (array) get_option( 'ekg_social_settings' ) );
    $u = username_exists( 'canva_red' ) ?: wp_insert_user( array( 'user_login' => 'canva_red', 'user_pass' => 'test-canva_red', 'user_email' => 'canva_red@example.org', 'role' => 'ekg_redaktion' ) ); update_user_meta( $u, 'ekg_bereiche', array( 'kirchengemeinde' ) );
    foreach ( array( 'draft', 'publish' ) as $s ) { $p = wp_insert_post( array( 'post_title' => 'Test: Canva ' . $s, 'post_status' => $s, 'post_author' => $u, 'post_content' => '<!-- wp:paragraph --><p>Text.</p><!-- /wp:paragraph -->' ) ); wp_set_object_terms( $p, 'kirchengemeinde', 'bereich' ); $ids[] = $p; } echo implode( ',', $ids );`).split(',').map(Number);
  const jwt = (design, kennung) => wp(`echo ekg_mock_canva_jwt( '${design}', '${kennung}' );`);
  const b = await chromium.launch(); const k = await b.newContext({ viewport: { width: 1360, height: 1000 }, locale: 'de-DE', reducedMotion: 'reduce', deviceScaleFactor: 2 });
  const js = []; k.on('page', (p) => p.on('pageerror', (e) => js.push(e.message)));
  await k.route('https://www.canva.com/**', (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Canva</title>Canva' }));
  // Playwright fängt Weiterleitungen des Servers nicht ab, deshalb antwortet hier gleich die Anmeldung bei Canva.
  await k.route(/admin-post\.php\?action=ekg_social_canva_connect/, async (r) => {
    const antwort = await r.fetch({ maxRedirects: 0 }), ort = antwort.headers().location; if (!ort) return r.fulfill({ response: antwort });
    const u = new URL(ort); return r.fulfill({ status: 302, headers: { location: `${u.searchParams.get('redirect_uri')}?code=abc&state=${u.searchParams.get('state')}` } });
  });
  const s = await k.newPage(); s.setDefaultTimeout(12000);
  const bereit = async (p) => { await p.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId?.() && document.querySelector('.editor-header__settings .is-primary')); await p.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); }); };
  const bild = (p) => p.evaluate(() => wp.data.select('core/editor').getEditedPostAttribute('featured_media'));
  const bloecke = (p) => p.evaluate(() => wp.data.select('core/block-editor').getBlocks().filter((x) => x.name === 'core/image').map((x) => x.attributes));
  const gespeichert = async (p) => { await p.evaluate(() => wp.data.dispatch('core/editor').savePost()); await p.waitForFunction(() => { const e = wp.data.select('core/editor'); return !e.isSavingPost() && !e.isEditedPostDirty(); }); };
  const zurueck = async (tab) => { const u = new URL(tab.url()); await tab.goto(`${basis}/wp-json/ekg-social/v1/canva/rueckkehr?correlation_jwt=${jwt(u.pathname.split('/')[3], u.searchParams.get('correlation_state'))}`).catch(() => {}); };
  const auswahl = async (p) => { await p.getByRole('toolbar', { name: /Block-Werkzeuge|Block tools/ }).getByRole('button', { name: 'Canva', exact: true }).click(); await p.locator('.ekg-canva-bild-auswahl .ekg-canva-bild').waitFor(); };
  const oeffnen = async (p, name) => { const [tab] = await Promise.all([k.waitForEvent('page'), p.locator('.ekg-canva-bild').getByRole('button', { name }).click()]); await tab.waitForURL(/www\.canva\.com/); return tab; };
  const meldung = (p, t) => p.getByText(t).filter({ visible: true }).first().waitFor();
  try {
    await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', 'canva_red'); await s.fill('#user_pass', 'test-canva_red'); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/);
    await s.goto(`${basis}/wp-admin/post.php?post=${entwurf}&action=edit`); await bereit(s);
    await s.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'));
    await s.locator('.ekg-canva-bild').getByRole('link', { name: 'Canva verbinden' }).click(); await s.waitForURL(/action=edit/); await bereit(s);
    ok(await s.locator('.ekg-canva-bild').getByRole('button', { name: 'In Canva gestalten' }).waitFor().then(() => true, () => false), 'Redaktion verbindet ihr Canva-Konto'); await s.screenshot({ path: `${ziel}/canva-beitragsbild.png` });

    // Beitragsbild. Ungespeicherter Text bleibt stehen.
    await s.evaluate(() => wp.data.dispatch('core/block-editor').insertBlock(wp.blocks.createBlock('core/paragraph', { content: 'Ungespeichert' })));
    await s.evaluate(() => { wp.data.dispatch('core/block-editor').clearSelectedBlock(); wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'); });
    await s.locator('.ekg-canva-bild').getByLabel('Format für Canva').selectOption('hoch');
    let tab = await oeffnen(s, 'In Canva gestalten'); await zurueck(tab); await meldung(s, 'Beitragsbild aus Canva übernommen');
    ok(tab.isClosed() || /Fertig/.test(await tab.innerText('h1')), 'Canva-Tab ist zu oder sagt, dass alles fertig ist'); if (!tab.isClosed()) { await tab.screenshot({ path: `${ziel}/canva-rueckkehr.png` }); await tab.close(); }
    const erstes = await bild(s); ok(erstes > 0 && /Ungespeichert/.test(await s.evaluate(() => wp.data.select('core/editor').getEditedPostContent())), 'Beitragsbild gesetzt, Ungespeichertes bleibt');
    ok(await s.locator('.ekg-canva-bild').getByRole('button', { name: 'In Canva weiterbearbeiten' }).isVisible(), 'danach lässt es sich weiterbearbeiten'); await gespeichert(s); await s.screenshot({ path: `${ziel}/canva-beitragsbild-fertig.png` });

    // Bild im Text: leerer Block, dann derselbe Block mit neuem Stand
    await s.evaluate(() => { const n = wp.blocks.createBlock('core/image'); wp.data.dispatch('core/block-editor').insertBlock(n); wp.data.dispatch('core/block-editor').selectBlock(n.clientId); });
    await auswahl(s);
    tab = await oeffnen(s, 'In Canva gestalten'); await zurueck(tab); await meldung(s, 'Bild aus Canva übernommen'); if (!tab.isClosed()) await tab.close();
    let a = await bloecke(s); ok(a.length === 1 && a[0].id > 0 && a[0].id !== erstes && /canva-/.test(a[0].url) && a[0].sizeSlug === 'large', 'Bild steht im leeren Block', a);
    await s.evaluate(() => { const e = wp.data.select('core/block-editor').getBlocks().find((x) => x.name === 'core/image'); wp.data.dispatch('core/block-editor').updateBlockAttributes(e.clientId, { alt: 'Mein Text' }); wp.data.dispatch('core/block-editor').selectBlock(e.clientId); });
    await auswahl(s); await s.waitForTimeout(300); await s.screenshot({ path: `${ziel}/canva-text.png` });
    tab = await oeffnen(s, 'In Canva weiterbearbeiten'); await tab.close();
    const vorher = a[0].id; await auswahl(s); await s.locator('.ekg-canva-bild').getByRole('button', { name: 'Aus Canva übernehmen' }).click(); await s.waitForFunction((v) => { const x = wp.data.select('core/block-editor').getBlocks().find((y) => y.name === 'core/image'); return x.attributes.id !== v; }, vorher);
    a = await bloecke(s); ok(a.length === 1 && a[0].alt === 'Mein Text', '„Aus Canva übernehmen“ ersetzt das Bild, der Alternativtext bleibt', a);
    await meldung(s, 'Bild aus Canva übernommen'); await gespeichert(s); ok(true, 'speichern klappt ohne Nachtrag beim Copyright');

    // Editor geschlossen: Die Rückkehr öffnet ihn wieder und ersetzt das richtige Bild.
    await auswahl(s); tab = await oeffnen(s, 'In Canva weiterbearbeiten'); const alt = a[0].id; await s.goto('about:blank'); await zurueck(tab); await tab.waitForURL(/post\.php/); await bereit(tab); await meldung(tab, 'Bild aus Canva übernommen');
    a = await bloecke(tab); ok(a.length === 1 && a[0].id !== alt && await bild(tab) === erstes && !/ekg_canva_bild/.test(tab.url()), 'ohne den ersten Tab: Bild ersetzt, Beitragsbild unverändert', a); await gespeichert(tab); await tab.close();

    // Veröffentlichtes: Redaktion arbeitet in der Kopie
    await s.goto(`${basis}/?p=${online}`); await s.locator('.abkuerzungen a.btn').first().click(); await bereit(s); const kopie = await s.evaluate(() => wp.data.select('core/editor').getCurrentPostId());
    ok(kopie !== online, 'Änderung an Veröffentlichtem ist eine Kopie'); await s.evaluate(() => wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-post/document'));
    tab = await oeffnen(s, 'In Canva gestalten'); await zurueck(tab); await meldung(s, 'Beitragsbild aus Canva übernommen'); await gespeichert(s);
    ok(await bild(s) > 0 && wp(`echo (int) get_post_thumbnail_id( ${online} );`) === '0', 'online ändert sich bis zur Freigabe nichts');
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 900)); await s.screenshot({ path: `${ziel}/canva-fehler.png` }).catch(() => {}); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close();
  wp(`$u = username_exists( 'canva_red' ); foreach ( get_posts( array( 'post_type' => array( 'post', 'attachment' ), 'post_status' => 'any', 'author' => $u, 'numberposts' => -1 ) ) as $p ) { 'attachment' === $p->post_type ? wp_delete_attachment( $p->ID, true ) : wp_delete_post( $p->ID, true ); }
    require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $u ); $v = get_option( 'ekg_test_canva_vorher' ); $v ? update_option( 'ekg_social_settings', $v ) : delete_option( 'ekg_social_settings' ); delete_option( 'ekg_test_canva_vorher' ); ekg_mock_canva_aufraeumen(); unlink( WPMU_PLUGIN_DIR . '/ekg-mock-canva.php' );`);
  console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
