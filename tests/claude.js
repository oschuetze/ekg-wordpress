// EKG Claude im Browser: verbinden wie Claude es tut, Vorschlag einreichen, im Editor öffnen, freigeben, trennen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/claude.js [Bildordner]. Braucht admin/admin, Beispieldaten aus demo.php und wp im Pfad (oder WP=anderer Befehl).
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const crypto = require('crypto'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : i ?? ''); };
const weg = `require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( 'cb-frei', 'cb-red' ) as $n ) { $i = username_exists( $n ); if ( $i ) { wp_delete_user( $i ); } } foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'any', 's' => 'Klangprobe', 'numberposts' => 20 ) ) as $p ) { wp_delete_post( $p->ID, true ); } delete_option( 'ekg_rechte' );`;
(async () => {
  wp(weg + `foreach ( array( 'cb-frei' => 'ekg_freigabe', 'cb-red' => 'ekg_redaktion' ) as $n => $r ) { wp_insert_user( array( 'user_login' => $n, 'user_pass' => 'test-' . $n, 'user_email' => $n . '@example.org', 'display_name' => 'Kim Beispiel', 'role' => $r ) ); }`);
  const seite = +wp(`echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Klangprobe', 'post_content' => '<!-- wp:paragraph --><p>Alter Text am Montag.</p><!-- /wp:paragraph -->' ) );`);
  const b = await chromium.launch({ args: ['--host-resolver-rules=MAP claude.ai ~NOTFOUND'] });   // Der Test erreicht das echte Claude nicht.
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: bilder ? 2 : 1, locale: 'de-DE' })).newPage();
  const druecken = async (name) => { const [r] = await Promise.all([p.waitForRequest('https://claude.ai/**'), p.getByRole('button', { name, exact: true }).click()]); return new URL(r.url()); };

  // So findet Claude die Anmeldung
  const adresse = wp('echo ekg_claude_adresse();');
  const erst = await fetch(adresse, { method: 'POST', headers: { 'content-type': 'application/json' }, body: '{}' });
  const dienst = await (await fetch(erst.headers.get('www-authenticate').match(/resource_metadata="([^"]+)"/)[1])).json();
  ok(erst.status === 401 && dienst.resource === adresse, '401 führt zur Beschreibung', dienst);
  const as = await (await fetch(dienst.authorization_servers[0] + '/.well-known/oauth-authorization-server')).json();
  ok(as.issuer === dienst.authorization_servers[0] && as.code_challenge_methods_supported.includes('S256'), 'Beschreibung der Anmeldung', as);
  ok((await (await fetch(basis + '/.well-known/oauth-protected-resource/wp-json/ekg-claude/v1/mcp')).json()).resource === adresse, 'auch unter der festen Adresse');

  const zurueck = 'https://claude.ai/api/mcp/auth_callback', geheim = crypto.randomBytes(32).toString('base64url');
  const frage = (mehr = {}) => as.authorization_endpoint + '?' + new URLSearchParams({ response_type: 'code', client_id: 'https://claude.ai/oauth/mcp-oauth-client-metadata', redirect_uri: zurueck, code_challenge: crypto.createHash('sha256').update(geheim).digest('base64url'), code_challenge_method: 'S256', state: 'z&ä=1', resource: adresse, ...mehr });
  const anmelden = async (name) => { await p.context().clearCookies(); await p.goto(frage()); await p.fill('#user_login', name); await p.fill('#user_pass', 'test-' + name); await p.click('#wp-submit'); await p.waitForLoadState(); };
  ok((await p.goto(frage({ redirect_uri: 'https://example.org/' }))).status() === 400, 'fremde Rückadresse: keine Weiterleitung');
  await anmelden('cb-red');
  ok(await p.getByText('nicht freigeschaltet').count() === 1, 'Redaktion ist in der Vorgabe nicht freigeschaltet');
  await anmelden('cb-frei');
  ok(await p.getByRole('heading', { name: 'Claude mit der Website verbinden?' }).count() === 1 && await p.getByText('Kim Beispiel').count() === 1, 'nach dem Anmelden folgt die Zustimmung');
  if (bilder) await p.screenshot({ path: bilder + '/verbinden.png' });
  let rueck = await druecken('Abbrechen');
  ok(rueck.searchParams.get('error') === 'access_denied' && rueck.searchParams.get('state') === 'z&ä=1', 'Abbrechen', rueck.href);
  await p.goto(frage()); rueck = await druecken('Verbinden');
  ok(rueck.searchParams.get('state') === 'z&ä=1' && rueck.searchParams.get('iss') === as.issuer, 'zurück zu Claude', rueck.href);
  const s = await (await fetch(as.token_endpoint, { method: 'POST', body: new URLSearchParams({ grant_type: 'authorization_code', client_id: 'https://claude.ai/oauth/mcp-oauth-client-metadata', redirect_uri: zurueck, code: rueck.searchParams.get('code'), code_verifier: geheim, resource: adresse }) })).json();
  ok(!!s.access_token && !!s.refresh_token, 'Schlüssel', s);

  let nr = 0; const mcp = async (method, params = {}) => (await (await fetch(adresse, { method: 'POST', headers: { authorization: 'Bearer ' + s.access_token, 'content-type': 'application/json', accept: 'application/json, text/event-stream' }, body: JSON.stringify({ jsonrpc: '2.0', id: ++nr, method, params }) })).json()).result;
  const ruf = async (name, args = {}) => { const e = await mcp('tools/call', { name, arguments: args }); return { gut: !e.isError, text: e.content[0].text }; };
  ok((await mcp('initialize', { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 't', version: '1' } })).serverInfo.name === 'ekg-claude', 'initialize');
  const ueber = await ruf('website_ueberblick'); ok(ueber.gut && ueber.text.includes(`[${seite}] Klangprobe`), 'Überblick'); console.log('   Überblick:', ueber.text.length, 'Zeichen');
  const stand = (await ruf('inhalt_lesen', { id: seite })).text.match(/^stand: (\w+)$/m)[1];
  const html = '<h2>Proben</h2><p>Neuer Text am <strong>Dienstag</strong>, mit <a href="/kontakt/">Kontakt</a>.<br>Zweite Zeile.</p><h3>Mitbringen</h3><ul><li>Noten<ul><li>eigene</li><li>geliehene</li></ul></li><li>Stift</li></ul><ol><li>Kommen</li><li>Singen</li></ol><blockquote><p>Singt dem Herrn ein neues Lied.</p></blockquote><table><thead><tr><th>Tag</th><th>Zeit</th></tr></thead><tbody><tr><td>Di</td><td>19.30 Uhr</td></tr></tbody></table><hr><p>Ende</p>';
  const a = await ruf('aenderung_vorschlagen', { id: seite, stand, inhalt: html, notiz: 'Probentag geändert, bitte Uhrzeit prüfen.' }); ok(a.gut, 'Änderung eingereicht', a.text);
  const n = await ruf('inhalt_anlegen', { art: 'nachricht', titel: 'Klangprobe lädt ein', inhalt: html, auszug: 'Singen am Dienstag.', gehoert_zu_seiten: [seite], notiz: 'Neue Einladung.' }); ok(n.gut, 'Nachricht eingereicht', n.text);
  ok((await (await fetch(basis + '/klangprobe/')).text()).includes('Alter Text am Montag'), 'online steht noch der alte Text');

  // Freigabe und Editor
  await p.goto(basis + '/wp-admin/admin.php?page=ekg-freigabe');
  ok(await p.getByText('Mit Claude verfasst: Probentag geändert').count() === 1 && await p.getByText('Mit Claude verfasst: Neue Einladung').count() === 1, 'beide stehen unter „Zur Freigabe“');
  if (bilder) await p.screenshot({ path: bilder + '/zur-freigabe.png' });
  for (const id of [+n.text.match(/als \[(\d+)\]/)[1], +wp(`echo ekg_offene_aenderung( ${seite} )->ID;`)]) {
    await p.goto(basis + '/wp-admin/post.php?action=edit&post=' + id);
    await p.waitForFunction(() => window.wp?.data?.select('core/block-editor')?.getBlocks().length > 5, null, { timeout: 60000 });
    const kaputt = await p.evaluate(() => { const l = []; const geh = (bs) => bs.forEach((x) => { if (!x.isValid || x.name === 'core/freeform' || x.name === 'core/missing') l.push(x.name + ': ' + x.originalContent); geh(x.innerBlocks); }); geh(wp.data.select('core/block-editor').getBlocks()); return l; });
    ok(kaputt.length === 0, 'der Editor öffnet alle Blöcke ohne Meldung', kaputt);
  }
  await p.goto(a.text.match(/freigeben: (\S+)/)[1]);
  if (bilder) await p.screenshot({ path: bilder + '/was-ist-neu.png', fullPage: true });
  await p.getByRole('button', { name: 'Freigeben und veröffentlichen' }).click(); await p.waitForLoadState();
  ok((await (await fetch(basis + '/klangprobe/')).text()).includes('Neuer Text am <strong>Dienstag'), 'nach der Freigabe online');

  // Angaben am Bild, Anmeldung, Push: eigene Prüfseite, eingeschaltet wird nichts
  const bild = +wp(`require_once ABSPATH . 'wp-admin/includes/image.php'; $d = wp_upload_bits( 'klangprobe.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) ); $i = wp_insert_attachment( array( 'post_title' => 'Klangprobe Plakat', 'post_mime_type' => 'image/png' ), $d['file'] ); update_post_meta( $i, 'ekg_copyright', 'Bild: canva' ); echo $i;`);
  const c = await ruf('bilder_aendern', { bilder: [{ id: bild, copyright: 'Canva' }], notiz: 'Einheitliche Angabe.' }); ok(c.gut, 'Bildangabe eingereicht', c.text);
  const u = await ruf('push_vorbereiten', { id: seite, titel: 'Klangprobe am Dienstag', text: 'Kommt vorbei!', notiz: 'Kurz gehalten.' }); ok(u.gut, 'Push vorbereitet', u.text);
  await p.goto(basis + '/wp-admin/admin.php?page=ekg-freigabe');
  ok(await p.getByText('Mit Claude verfasst: Einheitliche Angabe.').count() === 1, 'steht unter „Zur Freigabe“');
  if (bilder) await p.screenshot({ path: bilder + '/zur-freigabe-2.png', fullPage: true });
  await p.getByRole('link', { name: 'Klangprobe Plakat' }).click(); await p.waitForLoadState();
  ok(await p.getByRole('cell', { name: 'Bild: canva' }).count() === 1 && (await p.title()).startsWith('Vorschlag prüfen'), 'Prüfseite zeigt die bisherige Angabe', await p.title());
  if (bilder) await p.screenshot({ path: bilder + '/bildangaben.png', fullPage: true });
  await p.setViewportSize({ width: 390, height: 844 }); ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Prüfseite am Handy nicht zu breit'); await p.setViewportSize({ width: 1280, height: 900 });
  await p.getByRole('button', { name: 'Freigeben und übernehmen' }).click(); await p.waitForLoadState();
  ok(await p.getByText('Die Angaben sind übernommen.').count() === 1 && wp(`echo get_post_meta( ${bild}, 'ekg_copyright', true );`) === 'Canva', 'Freigeben ändert das Copyright');
  await p.goto(u.text.match(/freigeben: (\S+)/)[1]); if (bilder) await p.screenshot({ path: bilder + '/push.png', fullPage: true });
  await p.getByRole('button', { name: 'Verwerfen' }).click(); await p.waitForLoadState();
  ok(await p.getByText('Es bleibt alles, wie es war.').count() === 1 && wp(`echo ekg_push_angaben( get_post_meta( ${seite}, 'ekg_push', true ) )['titel'];`) === '', 'Verwerfen ändert nichts');
  wp(`wp_delete_attachment( ${bild}, true );`);

  // Verwaltung
  await p.goto(basis + '/wp-admin/admin.php?page=ekg-claude');
  ok(await p.getByText('Die Website ist bereit für Claude.').count() === 1, 'Prüfung des Servers', await p.locator('.notice').allInnerTexts());
  ok(await p.inputValue('#ekg-claude-adresse') === adresse, 'Adresse zum Kopieren');
  if (bilder) await p.screenshot({ path: bilder + '/verwaltung.png', fullPage: true });
  await p.setViewportSize({ width: 390, height: 844 }); ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'am Handy nicht zu breit'); await p.setViewportSize({ width: 1280, height: 900 });
  await p.getByRole('button', { name: 'Trennen' }).click(); await p.waitForLoadState();
  ok(await p.getByText('Zurzeit ist nichts verbunden.').count() === 1 && (await fetch(adresse, { method: 'POST', headers: { authorization: 'Bearer ' + s.access_token }, body: '{}' })).status === 401, 'Trennen beendet den Zugriff');
  await b.close(); wp(weg); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
