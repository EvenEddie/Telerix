<?php
require_once(__DIR__ . '/../checklogin.php');
include(__DIR__ . '/kopf.php');
$punkte = [
   'start.php' => 'Übersicht',
   'warteschleifen.php' => 'Warteschleifen',
   'rufnummern.php' => 'Rufnummern',
   'settings.php' => 'Nummernliste',
   'configuration.php' => 'Konfiguration',
   'help.php' => 'Hilfe',
   'info.php' => 'Info',
   'logout.php' => 'Abmelden',
];
$hier = ['index.php' => 'start.php', 'login.php' => 'start.php', 'listupload.php' => 'settings.php'];
$hier = $hier[basename($_SERVER['SCRIPT_NAME'])] ?? basename($_SERVER['SCRIPT_NAME']);
?>
<header class="tx-leiste">
   <div class="tx-leiste-innen">
      <a class="tx-marke" href="start.php">TELERIX</a>
      <button class="tx-knopf tx-menue" type="button" aria-expanded="false" aria-controls="tx-nav">Menü</button>
      <nav id="tx-nav" class="tx-nav">
<?php foreach ($punkte as $ziel => $text): ?>
         <a href="<?= $ziel ?>"<?= $ziel === $hier ? ' aria-current="page"' : '' ?>><?= $text ?></a>
<?php endforeach ?>
      </nav>
   </div>
</header>
