// Personen > Reihenfolge: ziehen, Pfeile, speichern, Wirkung auf der Website, aufheben, Rechte. Dazu die Spalten in „Alle Personen“.
// Aufruf: NODE_PATH=$(npm root -g) node tests/personenreihe.js [Bildordner]. Braucht demo.php, admin/admin und wp im Pfad (oder WP=anderer Befehl). Räumt hinter sich auf.
const { chromium } = require('playwright'); const { execFileSync } = require('child_process'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
const wp = (code) => execFileSync(process.env.WP || 'wp', ['eval', code], { encoding: 'utf8' }).trim();
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : JSON.stringify(i) ?? ''); };
const gleich = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const weg = `require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( 'pr-frei', 'pr-red' ) as $n ) { $i = username_exists( $n ); if ( $i ) { wp_delete_user( $i ); } } foreach ( get_posts( array( 'post_type' => 'person', 'title' => 'Zoe Zusatz', 'numberposts' => -1 ) ) as $q ) { wp_delete_post( $q->ID, true ); } $t = get_term_by( 'slug', 'kirchengemeinderat', 'funktion' ); delete_term_meta( $t->term_id, ekg_personen_reihe_feld( 'kirchengemeinde' ) );`;
(async () => {
  const nr = wp(weg + `foreach ( array( 'frei' => 'ekg_freigabe', 'red' => 'ekg_redaktion' ) as $n => $r ) { wp_insert_user( array( 'user_login' => 'pr-' . $n, 'user_pass' => 'test-pr-' . $n, 'user_email' => 'pr-' . $n . '@example.org', 'role' => $r ) ); } echo $t->term_id;`);
  const b = await chromium.launch();
  try {
    const anmelden = async (name, passwort) => {
      const p = await (await b.newContext({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: bilder ? 2 : 1 })).newPage(); p.on('pageerror', (e) => ok(false, name + ': JavaScript', e.message));
      await p.goto(basis + '/wp-login.php'); await p.fill('#user_login', name); await p.fill('#user_pass', passwort); await p.click('#wp-submit'); await p.waitForLoadState(); return p;
    };
    const seite = '/wp-admin/edit.php?post_type=person&page=ekg-personenreihe&gruppe=kirchengemeinde:' + nr;
    const [p, frei, red] = await Promise.all([anmelden('admin', 'admin'), anmelden('pr-frei', 'test-pr-frei'), anmelden('pr-red', 'test-pr-red')]);
    const gast = await (await b.newContext()).newPage();
    const liste = (s = p) => s.locator('#ekg-reihe-liste li strong').allInnerTexts();
    const website = async () => { await gast.goto(basis + '/ueber-uns/kirchengemeinderat/'); return gast.locator('.personen .person h3').allInnerTexts(); };
    const speichern = async (s = p) => { await s.getByRole('button', { name: 'Reihenfolge speichern' }).click(); await s.locator('.notice-success').waitFor(); };

    await p.goto(basis + seite); const a = await liste();
    ok(a.length === 3 && gleich(a, await website()), 'zeigt dieselbe Reihenfolge wie die Website', a);
    ok(await p.locator('#ekg-reihe-offen').isHidden() && await p.getByRole('button', { name: 'Sortierung von Hand aufheben' }).count() === 0, 'anfangs nichts offen und nichts aufzuheben');

    /* Ziehen: die letzte Person nach ganz oben */
    const griff = p.locator('#ekg-reihe-liste li').nth(2).locator('strong'), ziel = await p.locator('#ekg-reihe-liste li').nth(0).boundingBox(), von = await griff.boundingBox();
    await p.mouse.move(von.x + 10, von.y + 8); await p.mouse.down(); await p.mouse.move(von.x + 10, von.y - 20, { steps: 5 }); await p.mouse.move(von.x + 10, ziel.y + 4, { steps: 12 });
    if (bilder) await p.screenshot({ path: `${bilder}/ziehen.png` });
    await p.mouse.up(); await p.waitForFunction(() => !document.querySelector('.ui-sortable-helper'));
    const n = [a[2], a[0], a[1]]; ok(gleich(await liste(), n), 'mit der Maus nach oben gezogen', await liste());
    ok(await p.locator('#ekg-reihe-offen').isVisible() && gleich(await website(), a), 'Hinweis „noch nicht gespeichert“, Website noch unverändert');
    await speichern(); ok(gleich(await liste(), n) && gleich(await website(), n), 'gespeichert und auf der Website', await website());
    if (bilder) await p.screenshot({ path: `${bilder}/gespeichert.png` });

    /* Neue Person steht am Ende, Pfeile per Tastatur */
    wp(`$i = wp_insert_post( array( 'post_type' => 'person', 'post_status' => 'publish', 'post_title' => 'Zoe Zusatz', 'menu_order' => 0 ) ); wp_set_object_terms( $i, 'kirchengemeinderat', 'funktion' ); wp_set_object_terms( $i, 'kirchengemeinde', 'bereich' );`);
    await p.reload(); ok(gleich(await liste(), [...n, 'Zoe Zusatz']), 'neue Person steht am Ende', await liste());
    const hoch = p.getByRole('button', { name: 'Zoe Zusatz nach oben' }); await hoch.focus(); await p.keyboard.press('Enter'); await p.keyboard.press('Enter');
    ok(gleich(await liste(), [n[0], 'Zoe Zusatz', n[1], n[2]]) && await hoch.evaluate((e) => e === document.activeElement), 'Pfeil mit der Tastatur, der Fokus bleibt', await liste());
    await p.keyboard.press('Enter'); ok(await hoch.isDisabled() && await p.getByRole('button', { name: 'Zoe Zusatz nach unten' }).evaluate((e) => e === document.activeElement), 'ganz oben wechselt der Fokus zum anderen Pfeil');

    /* Aufheben */
    await p.getByRole('button', { name: 'Sortierung von Hand aufheben' }).click(); await p.locator('.notice-success').waitFor();
    ok(gleich((await liste()).filter((x) => x !== 'Zoe Zusatz'), a), 'aufgehoben: wieder wie vorher', await liste());

    /* Schmaler Bildschirm */
    await p.setViewportSize({ width: 375, height: 800 }); await p.reload();
    ok(await p.locator('#ekg-reihe-liste').evaluate((e) => e.getBoundingClientRect().right <= innerWidth && [...e.querySelectorAll('button')].every((k) => k.getBoundingClientRect().right <= innerWidth)), 'passt auf ein Handy');
    if (bilder) await p.screenshot({ path: `${bilder}/handy.png` });

    /* Spalten in „Alle Personen“ */
    await p.setViewportSize({ width: 1280, height: 900 }); await p.goto(basis + '/wp-admin/edit.php?post_type=person');
    const zeile = (s, name) => s.locator('#the-list tr', { hasText: name }).first();
    ok(await zeile(p, 'Erika Beispiel').locator('td.ekg_aufgabe').innerText() === 'Vorsitz' && await zeile(p, 'Erika Beispiel').locator('td.ekg_mail').innerText() === 'privat@example.org' && await zeile(p, 'Zoe Zusatz').locator('td.ekg_mail').innerText() === '–', 'Spalten „Aufgabe“ und „E-Mail“');
    const spalten = await p.locator('table.wp-list-table thead [id]').evaluateAll((l) => l.map((e) => e.id)), i = spalten.indexOf('taxonomy-funktion');
    ok(i > 0 && gleich(spalten.slice(i + 1, i + 3), ['ekg_aufgabe', 'ekg_mail']), 'sie stehen rechts von „Funktionen“', spalten);
    if (bilder) await p.screenshot({ path: `${bilder}/liste.png` });
    wp(`update_user_meta( username_exists( 'pr-red' ), 'ekg_bereiche', array( array_key_first( ekg_weitere_bereiche() ) ) );`);
    await red.goto(basis + '/wp-admin/edit.php?post_type=person&all_posts=1'); ok(await zeile(red, 'Erika Beispiel').count() === 0 || await zeile(red, 'Erika Beispiel').locator('td.ekg_mail').innerText() === '–', 'fremder Bereich sieht die Adresse nicht');

    /* Seite einer Person */
    await gast.goto(wp(`echo get_permalink( get_posts( array( 'post_type' => 'person', 'title' => 'Erika Beispiel', 'numberposts' => 1 ) )[0] );`));
    ok(await gast.locator('main, header, .kopf').getByText('Vorsitz', { exact: true }).count() === 1, 'die Aufgabe steht auf der Seite einer Person nur einmal'); if (bilder) await gast.screenshot({ path: `${bilder}/person.png` });

    /* Rechte */
    await frei.goto(basis + seite); ok((await liste(frei)).length === 4, 'Freigabe darf sortieren');
    await frei.getByRole('button', { name: 'Zoe Zusatz nach unten' }).click(); await speichern(frei); ok(gleich(await liste(frei), await website()), 'Freigabe speichert');
    ok((await red.goto(basis + seite)).status() === 403, 'Redaktion kommt nicht auf die Seite');
  } finally { await b.close(); wp(weg); }
  console.log(f ? f + ' Fehler' : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})();
