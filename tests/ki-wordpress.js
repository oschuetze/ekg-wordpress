// KI-Hilfen im Editor als Redaktion: Titel, Auszug und Zusammenfassung mit dem WordPress-Plugin „AI“. Cloudflare ist nachgebaut (kleines mu-plugin, wird danach gelöscht).
// Vorher tests/ki-wordpress.php ausführen. Braucht admin/admin und wp im Pfad (oder WP=anderer Befehl). Aufruf: NODE_PATH=$(npm root -g) node tests/ki-wordpress.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder'; fs.mkdirSync(ziel, { recursive: true });
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (c) => execFileSync(process.env.WP || 'wp', ['eval', c], { encoding: 'utf8' }).trim();
const SATZ = 'Vom 11. bis 16. Januar sammeln wir im Gemeindezentrum gut erhaltene Kleidung und Schuhe für Bethel. ';
(async () => {
  const [datei, vorher, id] = wp(`wp_mkdir_p( WPMU_PLUGIN_DIR ); $d = WPMU_PLUGIN_DIR . '/ekg-test-ki.php';
    file_put_contents( $d, '<?php add_filter( "pre_http_request", static function ( $x, $a, $u ) { if ( ! str_contains( $u, "api.cloudflare.com" ) ) { return $x; } $v = json_decode( $a["body"], true )["messages"][0]["content"] ?? ""; $t = str_contains( $v, "60 Zeichen" ) ? "Kleider für Bethel" : ( str_contains( $v, "30 Wörter" ) ? "Kurzer Auszug zur Sammlung." : "Zusammenfassung der Sammlung." ); return array( "headers" => array(), "body" => wp_json_encode( array( "result" => array( "response" => $t ) ) ), "response" => array( "code" => 200, "message" => "" ), "cookies" => array(), "filename" => null ); }, 10, 3 );' );
    $alt = base64_encode( serialize( array( get_option( 'ekg_ki' ), get_option( 'ekg_ki_verbrauch' ) ) ) ); update_option( 'ekg_ki', array( 'konto' => str_repeat( 'a', 32 ), 'token' => EKG_Krypt::verschluesseln( 'test' ), 'warnen' => false ) );
    $u = wp_insert_user( array( 'user_login' => 'ki-redaktion', 'user_pass' => 'ki-redaktion', 'role' => 'ekg_redaktion' ) );
    $p = wp_insert_post( array( 'post_title' => 'KI-Browsertest', 'post_status' => 'draft', 'post_author' => $u, 'post_content' => '<!-- wp:paragraph --><p>' . str_repeat( '${SATZ}', 4 ) . '</p><!-- /wp:paragraph -->' ) ); wp_set_object_terms( $p, EKG_HAUPTBEREICH, 'bereich' );
    echo $d, ' ', $alt, ' ', $p;`).split(' ');
  const b = await chromium.launch(); const js = [];
  const neu = async (name) => { const s = await (await b.newContext({ viewport: { width: 1360, height: 1000 }, locale: 'de-DE' })).newPage(); s.setDefaultTimeout(12000); s.on('pageerror', (e) => js.push(e.message)); await s.goto(basis + '/wp-login.php'); await s.fill('#user_login', name); await s.fill('#user_pass', name); await s.click('#wp-submit'); await s.waitForURL(/wp-admin/); return s; };
  try {
    const s = await neu('ki-redaktion'); await s.goto(`${basis}/wp-admin/post.php?post=${id}&action=edit`); await s.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId());
    await s.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/document'); }); await s.waitForTimeout(1500);
    const lese = (k) => s.evaluate((n) => wp.data.select('core/editor').getEditedPostAttribute(n), k);
    await s.screenshot({ path: `${ziel}/editor.png` });

    await s.getByRole('button', { name: /Zusammenfassung (erstellen|generieren)/i }).click();
    await s.waitForFunction(() => wp.data.select('core/block-editor').getBlocks()[0]?.name === 'core/group'); ok(/Zusammenfassung der Sammlung/.test(await lese('content')), 'Zusammenfassung steht oben im Text');
    ok(await s.evaluate(() => wp.data.select('core/block-editor').getInserterItems('').every((i) => i.name !== 'core/group')), 'Gruppe wird zum Einfügen nicht angeboten');

    const rahmen = (await s.locator('iframe[name=editor-canvas]').count()) ? s.frameLocator('iframe[name=editor-canvas]') : s; await rahmen.locator('.editor-post-title__input').click();
    await s.waitForTimeout(500); await s.screenshot({ path: `${ziel}/titel.png` });
    const knopf = rahmen.getByRole('button', { name: /generieren|erstellen|generate/i }).or(s.locator('.ai-title-toolbar-container, .components-popover').getByRole('button', { name: /generieren|erstellen|generate/i })).first(); await knopf.click();
    await s.getByText('Kleider für Bethel').or(s.locator('textarea, input').filter({ hasText: 'Kleider' })).first().waitFor(); await s.screenshot({ path: `${ziel}/titel-vorschlag.png` });
    ok((await lese('title')) === 'KI-Browsertest', 'Titel bleibt, bis jemand den Vorschlag übernimmt'); await s.getByRole('button', { name: /auswählen|übernehmen|einfügen|select/i }).last().click(); await s.waitForFunction(() => wp.data.select('core/editor').getEditedPostAttribute('title') === 'Kleider für Bethel'); ok(true, 'Titel übernommen');

    const aus = s.getByRole('button', { name: /(textauszug|auszug).*(generieren|erstellen)|(generieren|erstellen).*auszug/i }).first(); await aus.scrollIntoViewIfNeeded(); await aus.click();
    await s.waitForFunction(() => /Kurzer Auszug/.test(wp.data.select('core/editor').getEditedPostAttribute('excerpt')) || /Kurzer Auszug/.test(document.body.innerHTML)); await s.screenshot({ path: `${ziel}/auszug.png` }); ok(true, 'Auszug vorgeschlagen');
    ok(wp(`echo get_post(${id})->post_title, get_post(${id})->post_status;`) === 'KI-Browsertestdraft', 'gespeichert wird erst von Hand');

    const a = await neu('admin'); await a.goto(`${basis}/wp-admin/options-general.php?page=ai-wp-admin`); await a.getByText('Editor-Experimente').waitFor(); await a.screenshot({ path: `${ziel}/einstellungen.png`, fullPage: true }); ok((await a.getByText(/erfordert einen gültigen KI-Konnektor/).count()) === 0, 'Einstellungen > AI: Zugang wird erkannt');
    await a.goto(`${basis}/wp-admin/edit.php`); ok((await a.locator('option[value=wpai_generate_summary]').count()) === 0, 'keine Zusammenfassung für ganze Listen');
    await a.goto(`${basis}/wp-admin/post-new.php?post_type=person`); ok((await a.locator('script[src*="experiments/title-generation"]').count()) === 1 && (await a.locator('script[src*="experiments/summarization"]').count()) === 0, 'bei Personen keine Zusammenfassung');
    ok(!js.length, 'keine Fehler im Browser', js);
  } catch (e) { f++; console.log('FEHLER', e.message.slice(0, 600)); }
  await b.close(); fs.unlinkSync(datei);
  wp(`[ $k, $v ] = unserialize( base64_decode( '${vorher}' ) ); foreach ( array( 'ekg_ki' => $k, 'ekg_ki_verbrauch' => $v ) as $o => $w ) { false === $w ? delete_option( $o ) : update_option( $o, $w, false ); } wp_delete_post( ${id}, true ); require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'login', 'ki-redaktion' )->ID );`);
  console.log(f ? `${f} Fehler` : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})();
