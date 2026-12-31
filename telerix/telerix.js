// Rückfrage vor dem Löschen
document.querySelectorAll('form[data-frage]').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    if (!confirm(f.dataset.frage)) e.preventDefault();
  });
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
setTimeout(aktualisieren, 2000);
