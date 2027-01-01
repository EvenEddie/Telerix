// Menü auf schmalen Bildschirmen
document.querySelectorAll('.tx-menue').forEach(function (knopf) {
  knopf.addEventListener('click', function () {
    const offen = document.getElementById('tx-nav').classList.toggle('tx-offen');
    knopf.setAttribute('aria-expanded', offen);
  });
});

// Rückfrage vor heiklen Aktionen, auch bei nachgeladenen Formularen
document.addEventListener('submit', function (e) {
  const frage = e.target.dataset.frage;
  if (frage && !confirm(frage)) e.preventDefault();
});

// Status alle 5 Sekunden auffrischen, ohne offene Formulare zu stören
async function aktualisieren() {
  try {
    const antwort = await fetch('status.php');
    if (antwort.ok) {
      const daten = await antwort.json();
      const finde = function (pfad) {
        const i = pfad.indexOf('/');
        return (daten[pfad.slice(0, i)] || {})[pfad.slice(i + 1)];
      };
      document.querySelectorAll('[data-status]').forEach(function (el) {
        const s = finde(el.dataset.status);
        if (s) { el.textContent = s[0]; el.className = 'tx-pille tx-' + s[1]; }
      });
      document.querySelectorAll('[data-zuhoerer]').forEach(function (el) {
        const s = finde(el.dataset.zuhoerer);
        if (s) el.textContent = s[2];
      });
    }
  } catch (e) { /* nächster Versuch folgt */ }
  setTimeout(aktualisieren, 5000);
}
if (document.querySelector('[data-status]')) setTimeout(aktualisieren, 2000);

// Anruferliste der Übersicht alle 5 Sekunden nachladen
document.querySelectorAll('[data-nachladen]').forEach(function (el) {
  const laden = async function () {
    try {
      const antwort = await fetch(el.dataset.nachladen);
      if (antwort.ok) el.innerHTML = await antwort.text();
    } catch (e) { /* nächster Versuch folgt */ }
    setTimeout(laden, 5000);
  };
  setTimeout(laden, 5000);
});
