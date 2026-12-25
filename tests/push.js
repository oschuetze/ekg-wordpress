// Push im Browser: einschalten, ausschalten, Editor, Benachrichtigung anzeigen. Braucht admin/admin, wp im Pfad (oder WP=anderer Befehl), tests/mock-push.php
// und im Test-WordPress ein mu-plugin: add_filter( 'ekg_push_adresse_erlaubt', fn( $e, $u ) => $e || str_starts_with( $u, 'http://localhost:9200/' ), 10, 2 );
// Der echte Dienst des Browsers ist nicht erreichbar, deshalb ist nur die Anmeldung dort nachgebaut. Entschlüsselung und Anzeige sind echt.
// Nötig ist das vollständige Chromium (channel), die verkürzte Fassung ohne Fenster lehnt Benachrichtigungen immer ab.
// Aufruf: NODE_PATH=$(npm root -g) node tests/push.js [Bildordner]
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs'), os = require('os'), krypto = require('crypto');
const basis = process.env.EKG_URL || 'http://localhost:8080', ziel = process.argv[2] || '/tmp/bilder'; fs.mkdirSync(ziel, { recursive: true });
let f = 0; const ok = (g, w, i) => { if (!g) { f++; console.log('FEHLER', w, i ?? ''); } else console.log('ok', w); };
const wp = (...a) => execFileSync(process.env.WP || 'wp', a, { encoding: 'utf8' }).trim();
const ablage = os.tmpdir() + '/ekg-push.jsonl'; const post = () => fs.existsSync(ablage) ? fs.readFileSync(ablage, 'utf8').trim().split('\n').filter(Boolean).map((z) => JSON.parse(z)) : [];
wp('eval', `global $wpdb; foreach ( array( 'abos', 'nachrichten' ) as $t ) { $wpdb->query( 'DELETE FROM ' . ekg_push_tabelle( $t ) ); } $wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%ekg_push_%'" );`);
if (fs.existsSync(ablage)) fs.unlinkSync(ablage);
const geraet = krypto.createECDH('prime256v1'); geraet.generateKeys(); const auth = krypto.randomBytes(16), b64 = (b) => b.toString('base64url');
const lesen = (roh) => { const salz = roh.subarray(0, 16), pub = roh.subarray(21, 86), rest = roh.subarray(86), h = (k, s, i, l) => Buffer.from(krypto.hkdfSync('sha256', k, s, Buffer.concat(i.map((x) => Buffer.from(x))), l));
  const ikm = h(geraet.computeSecret(pub), auth, ['WebPush: info\0', geraet.getPublicKey(), pub], 32), d = krypto.createDecipheriv('aes-128-gcm', h(ikm, salz, ['Content-Encoding: aes128gcm\0'], 16), h(ikm, salz, ['Content-Encoding: nonce\0'], 12)); d.setAuthTag(rest.subarray(-16));
  const t = Buffer.concat([d.update(rest.subarray(0, -16)), d.final()]); return JSON.parse(t.subarray(0, t.lastIndexOf(2)).toString()); };
const nachbau = ({ p, a }) => { const b = (t) => Uint8Array.from(atob(t.replace(/-/g, '+').replace(/_/g, '/')), (z) => z.charCodeAt(0)).buffer;
  const bau = () => { const d = JSON.parse(localStorage.getItem('abo') || 'null'); return d && { endpoint: d.e, options: { applicationServerKey: b(d.k) }, getKey: (n) => b(n === 'auth' ? a : p), unsubscribe: async () => { localStorage.removeItem('abo'); return true; } }; };
  PushManager.prototype.getSubscription = async () => bau(); PushManager.prototype.subscribe = async (o) => { localStorage.setItem('abo', JSON.stringify({ e: 'http://localhost:9200/ok/browser', k: btoa(String.fromCharCode(...new Uint8Array(o.applicationServerKey))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '') })); return bau(); }; };
(async () => {
  const b = await chromium.launch({ channel: 'chromium' }); const k = await b.newContext({ viewport: { width: 390, height: 844 }, locale: 'de-DE', deviceScaleFactor: 2 }); await k.grantPermissions(['notifications'], { origin: basis }); await k.addInitScript(nachbau, { p: b64(geraet.getPublicKey()), a: b64(auth) });
  const g = await k.newPage(); const js = []; g.on('pageerror', (e) => js.push(e.message)); g.setDefaultTimeout(9000);
  const c = await b.newContext({ viewport: { width: 1440, height: 1100 }, locale: 'de-DE' }); const a = await c.newPage(); a.on('pageerror', (e) => js.push(e.message)); a.setDefaultTimeout(20000);
  try {
    const seite = basis + '/push-nachrichten/'; await g.goto(seite); const ein = g.locator('[data-ein]'), aus = g.locator('[data-aus]'), meldung = g.locator('[data-meldung]');
    await ein.waitFor(); ok(await g.locator('[name=bereich]').first().isChecked() && await aus.isHidden(), 'vor dem Einschalten: Kirchengemeinde vorgewählt'); await g.screenshot({ path: ziel + '/push-seite.png', fullPage: true });
    ok(await g.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'passt aufs Handy');
    await g.locator('[name=bereich]').first().uncheck(); await ein.click(); ok(/mindestens einen/.test(await meldung.innerText()), 'ohne Bereich ein Hinweis'); await g.locator('[name=bereich]').first().check();
    await ein.click(); await aus.waitFor(); ok(/Geschafft/.test(await meldung.innerText()), 'eingeschaltet', await meldung.innerText()); let p = post(); ok(p.length === 1 && lesen(Buffer.from(p[0].inhalt, 'base64')).titel === 'Benachrichtigungen sind eingeschaltet', 'Gerät kann die Begrüßung entschlüsseln');
    await g.screenshot({ path: ziel + '/push-an.png', fullPage: true }); await g.reload(); await aus.waitFor(); ok(await g.locator('[data-an]').isVisible(), 'nach dem Neuladen noch an');

    await a.goto(basis + '/wp-login.php'); await a.fill('#user_login', 'admin'); await a.fill('#user_pass', 'admin'); await a.click('#wp-submit'); await a.waitForURL(/wp-admin/);
    const id = wp('eval', `$i = wp_insert_post( array( 'post_status' => 'draft', 'post_title' => 'Push-Probe Gemeindefest', 'post_content' => '<!-- wp:paragraph --><p>Am Sonntag feiern wir &amp; alle sind eingeladen.</p><!-- /wp:paragraph -->' ) ); wp_set_object_terms( $i, 'kirchengemeinde', 'bereich' ); $b = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg', 'numberposts' => 1, 'meta_key' => 'ekg_copyright' ) ); $b && set_post_thumbnail( $i, $b[0]->ID ); echo $i;`);
    await a.goto(basis + '/wp-admin/post.php?post=' + id + '&action=edit'); await a.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId()); await a.evaluate(() => { wp.data.dispatch('core/preferences').set('core/edit-post', 'welcomeGuide', false); });
    await a.evaluate(() => wp.data.dispatch('core/edit-post').openGeneralSidebar('edit-post/document')); await a.locator('.editor-post-publish-panel__toggle').click(); const vor = a.locator('.editor-post-publish-panel .ekg-push-kasten'); await vor.waitFor();
    ok(!(await vor.locator('input[type=checkbox]').isChecked()) && /1 Gerät/.test(await vor.innerText()), 'vor dem Veröffentlichen: aus, nennt die Zahl der Geräte', await vor.innerText()); await vor.locator('input[type=checkbox]').check();
    ok(/Push-Probe Gemeindefest/.test(await vor.innerText()) && /Am Sonntag feiern wir & alle/.test(await vor.innerText()), 'Vorschau mit Titel und Textanfang', await vor.innerText()); await vor.locator('textarea').fill('Kommt alle zum Fest!'); await vor.locator('.ekg-push-vorschau img').waitFor(); await a.waitForTimeout(400); await a.screenshot({ path: ziel + '/push-editor.png' });
    wp('eval', `set_transient( 'doing_cron', sprintf( '%.22F', microtime( true ) ) );`); await a.evaluate(() => { const p = wp.data.dispatch('core/editor'), offen = wp.data.select('core/editor').isEditorPanelOpened('ekg-push/ekg-push'); if (offen) p.toggleEditorPanelOpened('ekg-push/ekg-push'); }); // schwierigster Fall: WordPress-Cron gesperrt, Kasten zugeklappt
    const vorher = post().length; await a.locator('.editor-post-publish-panel__header-publish-button button, .editor-post-publish-button').first().click();
    await a.waitForFunction(() => 'publish' === wp.data.select('core/editor').getCurrentPost().status); for (let i = 0; i < 40 && post().length === vorher; i++) await a.waitForTimeout(250);
    p = post(); ok(p.length === vorher + 1, 'veröffentlicht: genau eine Nachricht', p.length); const n = lesen(Buffer.from(p.at(-1).inhalt, 'base64')); ok(n.titel === 'Push-Probe Gemeindefest' && n.text === 'Kommt alle zum Fest!' && /\.jpe?g$/.test(n.bild) && n.url === wp('eval', `echo get_permalink(${id});`), 'Titel, Text, Bild und Adresse richtig', n);
    await a.locator('.editor-post-publish-panel button[aria-label]').first().click().catch(() => {}); const kasten = a.locator('.editor-sidebar .ekg-push-kasten'); if (!(await kasten.isVisible())) await a.getByRole('button', { name: 'Push-Nachricht', exact: true }).click(); await a.waitForFunction(() => /an 1 Gerät verschickt/.test(document.querySelector('.ekg-push-kasten')?.innerText || '')); ok(true, 'Editor zeigt den Stand'); await a.screenshot({ path: ziel + '/push-editor-danach.png' });
    await kasten.getByRole('button', { name: 'Weitere Nachricht senden' }).click(); await kasten.getByRole('button', { name: /Jetzt an 1 Gerät senden/ }).click(); for (let i = 0; i < 40 && post().length < p.length + 1; i++) await a.waitForTimeout(250); ok(post().length === p.length + 1, 'weitere Nachricht auf Knopfdruck');

    // Anzeige: echter Service Worker, Nachricht wie vom Push-Dienst zugestellt.
    const cdp = await k.newCDPSession(g); let reg; cdp.on('ServiceWorker.workerRegistrationUpdated', (e) => { reg = e.registrations.find((r) => /ekg-push/.test(r.scopeURL)) || reg; }); await cdp.send('ServiceWorker.enable'); await g.waitForTimeout(500);
    await cdp.send('ServiceWorker.deliverPushMessage', { origin: basis, registrationId: reg.registrationId, data: JSON.stringify(n) }); await g.waitForTimeout(800);
    const liste = () => g.evaluate(async () => (await (await navigator.serviceWorker.getRegistration(document.querySelector('.ekg-push').dataset.dienst)).getNotifications()).map((x) => ({ t: x.title, b: x.body, u: x.data.url, i: x.icon, g: x.image })));
    let z = await liste(); ok(z.length === 1 && z[0].t === n.titel && z[0].b === n.text && z[0].u === n.url, 'Benachrichtigung erscheint', z);
    const sw = k.serviceWorkers().find((s) => /sw\.js/.test(s.url())); const neu = k.waitForEvent('page', { timeout: 5000 }).catch(() => null);
    const auf = await sw.evaluate(async () => { let ziel = ''; const alt = self.clients.openWindow; Object.defineProperty(self.clients, 'openWindow', { value: async (u) => { ziel = u; }, configurable: true }); const x = (await self.registration.getNotifications())[0]; const e = new NotificationEvent('notificationclick', { notification: x }); self.dispatchEvent(e); await new Promise((r) => setTimeout(r, 300)); return { ziel, rest: (await self.registration.getNotifications()).length }; }); ok(auf.ziel === n.url && auf.rest === 0, 'Antippen öffnet den Beitrag', auf);

    await g.bringToFront(); await aus.click(); await g.waitForFunction(() => /Ausgeschaltet/.test(document.querySelector('[data-meldung]').textContent)); ok(wp('eval', 'echo ekg_push_anzahl();') === '0', 'ausgeschaltet und gelöscht');
    await a.goto(basis + '/wp-admin/admin.php?page=ekg-push'); ok(/Push-Probe Gemeindefest/.test(await a.innerText('.wrap')), 'Übersicht in der Verwaltung'); await a.screenshot({ path: ziel + '/push-verwaltung.png', fullPage: true });

    // Link im Fuß und Hinweis im Kalender, je einmal sichtbar, nicht bei Nachrichten.
    const kita = wp('eval', `$k = array_key_first( ekg_weitere_bereiche() ); echo $k ? home_url( ekg_bereich_daten( $k )['startseite'] ) : '';`);
    for (const [art, breite] of [['handy', 390], ['rechner', 1440]]) { const s = await (await b.newContext({ viewport: { width: breite, height: 900 } })).newPage(); s.on('pageerror', (e) => js.push(e.message));
      await s.goto(basis + '/termine/'); const h = s.locator('.push-hinweis:visible'); ok(await h.count() === 1 && await h.locator('a').getAttribute('href') === seite, art + ': ein Hinweis im Kalender', await h.count());
      const y = async (w) => (await s.locator(w).first().boundingBox()).y; ok((await h.boundingBox()).y < await y(art === 'handy' ? '.stand' : '.wp-block-ekg-kalender-abo'), art + ': Hinweis steht vor der Liste oder dem Abo'); await s.screenshot({ path: `${ziel}/push-kalender-${art}.png`, fullPage: false });
      await h.scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/push-hinweis-${art}.png` }); ok(await s.evaluate(() => document.documentElement.scrollWidth <= innerWidth), art + ': Kalender passt');
      await s.goto(basis + '/'); ok(await s.locator('.fuss .kanaele a[href$="/push-nachrichten/"]').count() === 1, art + ': Link im Fuß'); await s.locator('.fuss').screenshot({ path: `${ziel}/push-fuss-${art}.png` });
      if (kita) { await s.goto(kita); ok(await s.locator('.fuss a[href$="/push-nachrichten/"]').count() === 1, art + ': Link im Fuß einer Kita'); await s.locator('.fuss').screenshot({ path: `${ziel}/push-fuss-kita-${art}.png` });
        await s.goto(kita + 'aktuelles/'); ok(await s.locator('.push-hinweis:visible').count() === 1, art + ': ein Hinweis im Kalender der Kita', await s.locator('.push-hinweis:visible').count()); await s.locator('.push-hinweis:visible').scrollIntoViewIfNeeded(); await s.screenshot({ path: `${ziel}/push-kita-kalender-${art}.png` }); }
      await s.goto(wp('eval', `echo get_permalink( get_posts( array( 'numberposts' => 1 ) )[0] );`)); ok(await s.locator('.push-hinweis').count() === 0, art + ': kein Hinweis bei Nachrichten'); }

    const i = await (await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) AppleWebKit/605.1.15 Version/26.0 Mobile/15E148 Safari/604.1' })).newPage(); await i.addInitScript(() => { delete window.PushManager; }); await i.goto(seite); ok(await i.locator('[data-zeigen=iphone]').isVisible(), 'iPhone im Browser: Anleitung'); await i.screenshot({ path: ziel + '/push-iphone.png', fullPage: true });
    wp('post', 'delete', id, '--force');
  } catch (e) { f++; console.log('FEHLER Abbruch', e.message); await a.screenshot({ path: ziel + '/push-abbruch.png' }).catch(() => {}); }
  ok(!js.length, 'keine JavaScript-Fehler', js); await b.close(); console.log(f ? `\n${f} FEHLER` : '\nAlles in Ordnung.'); process.exit(f ? 1 : 0);
})();
