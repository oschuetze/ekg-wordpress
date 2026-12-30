/* Seite „Kirchenjahr“: Klick auf eine Scheibe, auf einen Tag in der Liste oder auf Davor und Danach zeigt die passende Tafel. */
document.querySelectorAll('.kirchenjahr').forEach((seite) => {
  const tafeln = [...seite.querySelectorAll('[data-kj-tag]')], rand = seite.querySelector('.kj-fenster .wahl'), scheiben = seite.querySelectorAll('.kj-fenster path[data-kj]');
  const zurueck = seite.querySelector('[data-kj-weg="-1"]'), vor = seite.querySelector('[data-kj-weg="1"]'), jetzt = seite.querySelector('[data-kj-jetzt]');
  let wahl = tafeln.findIndex((t) => !t.hidden);
  const zeigen = (i, merken) => {
    wahl = Math.max(0, Math.min(tafeln.length - 1, i));
    tafeln.forEach((t, n) => { t.hidden = n !== wahl; });
    rand.setAttribute('d', scheiben[wahl].getAttribute('d'));
    // aria-disabled statt disabled, damit der Tastaturfokus am Anfang und Ende nicht verloren geht
    zurueck.setAttribute('aria-disabled', wahl === 0); vor.setAttribute('aria-disabled', wahl === tafeln.length - 1);
    if (merken) { const u = new URL(location.href); u.searchParams.set('kj', tafeln[wahl].dataset.datum); history.replaceState(history.state, '', u); }
  };
  seite.addEventListener('click', (e) => {
    const z = e.target.closest('[data-kj],[data-kj-weg],[data-kj-jetzt]');
    if (!z || e.ctrlKey || e.metaKey || e.shiftKey) return;
    if (z.dataset.kjWeg) return zeigen(wahl + Number(z.dataset.kjWeg), true);
    if (z === jetzt) return zeigen(Number(z.dataset.kjJetzt), true);
    zeigen(Number(z.dataset.kj), true);
    if (z.matches('a')) {
      e.preventDefault();
      const titel = tafeln[wahl].querySelector('h2');
      titel.focus({ preventScroll: true }); titel.scrollIntoView({ block: 'center' });
    }
  });
  zeigen(wahl, false);
  seite.classList.add('bereit');
});
