// Mitlaufende Menüleiste und Anmeldeseite.
// Aufruf: NODE_PATH=$(npm root -g) node tests/kopf.js [Bildordner]. Braucht admin/admin.
const { chromium } = require('playwright'); const fs = require('fs');
const basis = process.env.EKG_URL || 'http://localhost:8080', bilder = process.argv[2]; if (bilder) fs.mkdirSync(bilder, { recursive: true });
let f = 0; const ok = (g, w, i) => { if (!g) f++; console.log(g ? 'ok' : 'FEHLER', w, g ? '' : JSON.stringify(i) ?? ''); };
(async () => {
  const b = await chromium.launch();
  const lage = (p) => p.evaluate(() => { const r = document.querySelector('.menueleiste').getBoundingClientRect(), l = document.getElementById('wpadminbar')?.getBoundingClientRect(); return { oben: Math.round(r.top), hoehe: Math.round(r.height), klebt: document.querySelector('.menueleiste').classList.contains('klebt'), adminbar: l ? Math.round(l.bottom) : 0 }; });
  const runter = async (p, y = 700) => { await p.evaluate((v) => scrollTo({ top: v, behavior: 'instant' }), y); await p.waitForTimeout(200); };
  for (const [name, width, height] of [['breit', 1440, 900], ['tablet', 800, 1100], ['handy', 390, 740], ['klein', 320, 568]]) {
    const p = await (await b.newContext({ viewport: { width, height }, deviceScaleFactor: bilder ? 2 : 1, reducedMotion: 'reduce' })).newPage();
    p.on('pageerror', (e) => ok(false, name + ': JavaScript', e.message));
    for (const s of ['/', '/kontakt/', '/kita-hirtenweg/', '/termine/']) {
      await p.goto(basis + s); let l = await lage(p); ok(l.oben > 40 && !l.klebt, `${name} ${s}: oben steht zuerst das Logo`, l);
      await runter(p); l = await lage(p); ok(l.oben === 0 && l.klebt && l.hoehe < 70, `${name} ${s}: Leiste läuft mit`, l);
      ok(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name} ${s}: nichts zu breit`);
      if (bilder) await p.screenshot({ path: `${bilder}/${name}${s.replaceAll('/', '_')}.png` });
    }
    // Sprungziele und angesprungene Felder dürfen nicht unter der Leiste liegen.
    await p.goto(basis + '/kontakt/'); await runter(p);
    await p.evaluate(() => { const h = [...document.querySelectorAll('main h2')].at(-1); h.id = 'probe-ziel'; location.hash = 'probe-ziel'; }); await p.waitForTimeout(250);
    ok(await p.evaluate(() => document.getElementById('probe-ziel').getBoundingClientRect().top >= document.querySelector('.menueleiste').getBoundingClientRect().bottom), `${name}: Sprungziel bleibt sichtbar`);
    if (width < 1080) {
      await p.click('.menueknopf'); for (const k of await p.locator('.aufklappen').all()) { await k.click(); }
      await p.locator('.aufklappen').first().click();
      const letzter = p.locator('.hauptnav > li').last().locator('a').first(); await letzter.scrollIntoViewIfNeeded(); await p.waitForTimeout(150);
      const r = await letzter.evaluate((e) => { const x = e.getBoundingClientRect(); return [Math.round(x.bottom), innerHeight, document.elementFromPoint(x.left + 5, x.top + 5) === e]; });
      ok(r[0] <= r[1] && r[2], `${name}: der letzte Menüpunkt ist erreichbar`, r); ok((await lage(p)).oben === 0, `${name}: offenes Menü bleibt oben`);
      if (bilder) await p.screenshot({ path: `${bilder}/${name}-menue.png` });
    } else {
      await p.locator('.aufklappen').nth(1).click(); const u = await p.locator('.unter:visible').evaluate((e) => { const x = e.getBoundingClientRect(); return document.elementFromPoint(x.left + 20, x.top + 20).closest('.unter') === e; });
      ok(u, 'breit: Untermenü liegt über dem Inhalt'); if (bilder) await p.screenshot({ path: `${bilder}/${name}-untermenue.png` });
    }
    /* Anmeldeseite */
    for (const [seite, was] of [['', 'anmelden'], ['?action=lostpassword', 'passwort'], ['?interim-login=1', 'zwischendurch']]) {
      const fremd = []; const merke = (q) => q.url().startsWith(basis) || q.url().startsWith('data:') || fremd.push(q.url()); p.on('request', merke);
      await p.goto(basis + '/wp-login.php' + seite); p.off('request', merke);
      const d = await p.evaluate(async () => { await document.fonts.ready; return { schrift: document.fonts.check('16px Sarabun') && [...document.fonts].some((s) => /Sarabun/.test(s.family) && s.status === 'loaded'), breit: document.documentElement.scrollWidth <= innerWidth, knopf: getComputedStyle(document.querySelector('#wp-submit')).backgroundColor, ziel: document.querySelector('.login h1 a')?.href }; });
      ok(d.schrift && d.breit && d.knopf === 'rgb(141, 25, 124)' && !fremd.length, `${name} Anmeldeseite (${was})`, { ...d, fremd });
      if (!seite) ok(d.ziel === basis + '/', name + ': Logo führt zur Startseite', d.ziel);
      if (bilder) await p.screenshot({ path: `${bilder}/${name}-${was}.png` });
    }
    await p.goto(basis + '/wp-login.php?redirect_to=' + encodeURIComponent(basis + '/kontakt/')); await p.fill('#user_login', 'admin'); await p.fill('#user_pass', 'falsch'); await p.click('#wp-submit');
    await p.locator('#login_error').waitFor(); if (bilder) { await p.waitForTimeout(600); await p.screenshot({ path: `${bilder}/${name}-fehler.png` }); }
    await p.fill('#user_pass', 'admin'); await p.click('#wp-submit'); await p.waitForURL('**/kontakt/');
    ok(true, name + ': nach dem Anmelden geht es zur gewünschten Seite');
    await runter(p); const l = await lage(p); ok(l.oben === Math.max(0, l.adminbar), name + ': Leiste steht unter der Werkzeugleiste', l);
    await p.context().close();
  }
  const quer = await (await b.newContext({ viewport: { width: 740, height: 360 } })).newPage(); await quer.goto(basis + '/kontakt/'); await runter(quer); ok((await lage(quer)).oben < 0, 'quer gehaltenes Handy: Leiste läuft nicht mit');
  await b.close(); console.log(f ? f + ' Fehler' : 'Alles in Ordnung'); process.exit(f ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
