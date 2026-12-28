// Rollen & Rechte im Browser: festlegen, Menü und direkte Adressen der Rollen, alte WordPress-Rollen.
// Aufruf: NODE_PATH=$(npm root -g) node tests/rechte.js [Bildordner]. Braucht admin/admin und wp im Pfad (oder WP=anderer Befehl). Setzt die Festlegung zurück.
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : i ?? ''); };
const ekgRollen = ['administrator', 'ekg_freigabe', 'ekg_redaktion'];
const konten = { 'rb-frei': 'ekg_freigabe', 'rb-red': 'ekg_redaktion', 'rb-alt': 'editor' };
const weg = `require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( 'rb-frei', 'rb-red', 'rb-alt', 'rb-neu' ) as $n ) { $i = username_exists( $n ); if ( $i ) { wp_delete_user( $i ); } } delete_option( 'ekg_rechte' );`;
(async () => {
  wp(weg + `if ( ! get_role( 'editor' ) ) { add_role( 'editor', 'Editor', array( 'read' => true, 'edit_posts' => true, 'publish_posts' => true ) ); }` + Object.entries(konten).map(([n, r]) => `wp_insert_user( array( 'user_login' => '${n}', 'user_pass' => 'test-${n}', 'user_email' => '${n}@example.org', 'display_name' => 'Rita Altrolle', 'role' => '${r}' ) );`).join(''));
  const b = await chromium.launch();
  const anmelden = async (name, passwort) => {
    const p = await (await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: bilder ? 2 : 1 })).newPage();
    p.on('pageerror', (e) => /Transition was aborted|reading 'serialize'/.test(e.message) || ok(false, name + ': JavaScript', e.message));
    await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', name); await p.fill('#user_pass', passwort); await p.click('#wp-submit'); await p.waitForLoadState(); return p;
  };
  const menue = async (p) => { await p.goto(basis + '/wp-admin/profile.php'); return p.locator('#toplevel_page_ekg .wp-submenu a').allInnerTexts(); };
  const claude = wp(`echo (int) defined( 'EKG_CLAUDE_VERSION' );`) === '1'; // ekg-claude gibt der Freigabe in der Vorgabe einen weiteren Menüpunkt
  const status = async (p, seite) => (await p.goto(basis + '/wp-admin/admin.php?page=' + seite)).status();
  const admin = await anmelden('admin', 'admin'), frei = await anmelden('rb-frei', 'test-rb-frei'), red = await anmelden('rb-red', 'test-rb-red');

  let m = await menue(frei); ok((claude ? m.length === 2 && m.includes('Claude') : m.length === 0) && await frei.locator('#toplevel_page_ekg > a[href="admin.php?page=ekg"]').count() === 1, 'Freigabe sieht in der Vorgabe nur die Öffnungszeiten' + (claude ? ' und Claude' : ', ohne Untermenü'), m);
  m = await menue(red); ok(m.length === 0 && await red.locator('#toplevel_page_ekg').count() === 0, 'Redaktion hat kein Menü „Gemeinde“', m);
  const zu = ['ekg-youtube', 'ekg-losungen', 'ekg-raeume', 'ekg-push', 'ekg-spenden', 'ekg-bloecke', 'ekg-rechte', 'ekg-mail', 'ekg-einrichtung', 'ekg-newsletter-listen', 'ekg-anmeldung-absender'];
  for (const s of zu) ok(await status(frei, s) === 403, 'Freigabe: direkte Adresse zu ' + s);
  ok(await status(frei, 'ekg') === 200, 'Freigabe öffnet die Öffnungszeiten');

  await status(admin, 'ekg-rechte');
  ok(await admin.locator('.notice-warning.inline a', { hasText: 'Rita Altrolle' }).count() === 1, 'Konto mit alter WordPress-Rolle wird genannt');
  if (bilder) await admin.screenshot({ path: bilder + '/rechte.png', fullPage: true });
  const kreuz = (k, r) => admin.locator(`input[name="rechte[${k}][]"][value="${r}"]`);
  await kreuz('zeiten', 'ekg_freigabe').uncheck(); await kreuz('youtube', 'ekg_freigabe').check(); await kreuz('losungen', 'ekg_redaktion').check(); await kreuz('newsletter', 'ekg_freigabe').check(); await kreuz('bloecke', 'ekg_freigabe').check();
  await admin.click('#speichern'); await admin.waitForLoadState();
  ok(await kreuz('youtube', 'ekg_freigabe').isChecked() && !await kreuz('zeiten', 'ekg_freigabe').isChecked(), 'Auswahl ist gespeichert');
  m = await menue(frei); ok(m.includes('YouTube') && m.includes('Blöcke im Editor') && m.length === (claude ? 3 : 2), 'Menü der Freigabe folgt der Auswahl', m);
  await frei.locator('#toplevel_page_ekg > a').click(); await frei.waitForLoadState();
  ok(await frei.locator('h1', { hasText: /YouTube|Blöcke/ }).count() === 1, 'Klick auf „Gemeinde“ öffnet den ersten erlaubten Abschnitt', frei.url());
  ok(await status(frei, 'ekg-youtube') === 200 && await status(frei, 'ekg-newsletter-listen') === 200 && await status(frei, 'ekg-bloecke') === 200, 'erlaubte Abschnitte öffnen sich');
  await frei.click('#speichern'); await frei.waitForLoadState(); ok(await frei.locator('.notice-success').count() === 1, 'Freigabe kann dort auch speichern', frei.url());
  ok(await status(frei, 'ekg') === 403 && await status(red, 'ekg-losungen') === 200 && await status(red, 'ekg-youtube') === 403, 'der Rest bleibt zu');
  m = await menue(red); ok(m.join() === 'Losungen', 'Redaktion sieht nur die Losungen', m);

  await status(admin, 'ekg-rechte'); await admin.locator('.notice-warning.inline a', { hasText: 'Rita Altrolle' }).click(); await admin.waitForLoadState();
  await admin.selectOption('#role', 'ekg_redaktion'); await admin.click('#submit'); await admin.waitForLoadState();
  await admin.goto(basis + '/wp-admin/user-new.php');
  const rollen = await admin.locator('#role option').evaluateAll((o) => o.map((x) => x.value));
  const andere = wp("echo implode( ',', array_unique( array_merge( ...array_values( array_map( fn( $u ) => $u->roles, get_users() ) ) ) ) );").split(',').filter((r) => ekgRollen.indexOf(r) < 0); // etwa aus abkuerzungen-konten.php
  ok(rollen.filter((r) => !andere.includes(r)).sort().join() === ekgRollen.join() && (andere.includes('subscriber') || await admin.locator('#role').inputValue() === 'ekg_redaktion'), 'unbenutzte WordPress-Rollen stehen nicht mehr zur Auswahl, Redaktion ist vorgewählt', rollen);

  // Neues Konto: Bereiche gleich beim Anlegen, auch nach einer Ablehnung durch WordPress.
  const feld = admin.locator('input[name="ekg_bereiche[]"]'), gewaehlt = () => feld.evaluateAll((e) => e.filter((x) => x.checked).map((x) => x.value).join());
  ok(await feld.count() > 1 && await gewaehlt() === '', '„Zuständig für“ steht beim Anlegen, nichts ist vorgewählt');
  const bereich = await feld.nth(1).inputValue(), gespeichert = () => wp(`$u = get_user_by( 'login', 'rb-neu' ); echo $u ? implode( ',', (array) get_user_meta( $u->ID, 'ekg_bereiche', true ) ) : 'kein Konto';`);
  await admin.fill('#user_login', 'rb-neu'); await admin.fill('#email', 'rb-red@example.org'); await admin.selectOption('#role', 'ekg_redaktion'); await admin.uncheck('#send_user_notification'); await feld.nth(1).check();
  if (bilder) await admin.screenshot({ path: bilder + '/benutzer-neu.png', fullPage: true });
  await admin.click('#createusersub'); await admin.waitForLoadState();
  ok(gespeichert() === 'kein Konto' && await gewaehlt() === bereich, 'doppelte Mailadresse: die Auswahl bleibt stehen', await gewaehlt());
  await admin.fill('#email', 'rb-neu@example.org'); await admin.click('#createusersub'); await admin.waitForURL(/users\.php/);
  ok(gespeichert() === bereich, 'Bereich ist am neuen Konto gespeichert', gespeichert());
  await admin.goto(basis + '/wp-admin/user-edit.php?user_id=' + wp(`echo get_user_by( 'login', 'rb-neu' )->ID;`));
  ok(await gewaehlt() === bereich, 'das Profil zeigt denselben Bereich');
  await feld.nth(1).uncheck(); await feld.nth(0).check(); const anderer = await feld.nth(0).inputValue(); await admin.click('#submit'); await admin.waitForLoadState();
  ok(gespeichert() === anderer, 'im Profil lässt er sich weiter ändern', gespeichert());

  await status(admin, 'ekg-rechte'); ok(await admin.locator('.notice-warning.inline a', { hasText: 'Rita Altrolle' }).count() === 0, 'Hinweis ist weg');
  await admin.click('#zuruecksetzen'); await admin.waitForLoadState();
  ok(await kreuz('zeiten', 'ekg_freigabe').isChecked() && !await kreuz('youtube', 'ekg_freigabe').isChecked(), 'Voreinstellung wiederhergestellt');
  if (bilder) await admin.screenshot({ path: bilder + '/rechte-nachher.png', fullPage: true });
  await b.close(); wp(weg); console.log(f ? f + ' Fehler' : 'alles in Ordnung'); process.exit(f ? 1 : 0);
})();
