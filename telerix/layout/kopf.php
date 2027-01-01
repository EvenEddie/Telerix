<!DOCTYPE html>
<html lang="de">
<head>
<title>TELERIX</title>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
// Vor dem Zeichnen, sonst blitzt die Seite hell auf. Ohne eigene Auswahl gilt das Gerät.
(function () {
  const geraet = matchMedia('(prefers-color-scheme: dark)');
  window.txFarbe = function (wechseln) {
    const html = document.documentElement;
    const standard = geraet.matches ? 'dunkel' : 'hell';
    let farbe = null;
    try { farbe = localStorage.getItem('farbe'); } catch (e) { /* gesperrt */ }
    if (farbe !== 'hell' && farbe !== 'dunkel') farbe = standard;
    if (wechseln) {
      farbe = html.dataset.farbe === 'dunkel' ? 'hell' : 'dunkel';
      try {
        if (farbe === standard) localStorage.removeItem('farbe');
        else localStorage.setItem('farbe', farbe);
      } catch (e) { /* gilt dann nur für diese Seite */ }
    }
    html.dataset.farbe = farbe;
  };
  txFarbe();
  if (geraet.addEventListener) geraet.addEventListener('change', function () { txFarbe(); });
})();
</script>
<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Lato:400,700">
<link rel="stylesheet" href="telerix.css?v=<?= filemtime(__DIR__ . '/../telerix.css') ?>">
<link rel="icon" href="/favicon.ico" type="image/x-icon">
</head>
<body>
