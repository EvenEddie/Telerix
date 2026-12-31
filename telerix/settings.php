<?php
require('checklogin.php');
require_once('lib/telerix.php');
$meldung = $_SESSION['meldung'] ?? null;
unset($_SESSION['meldung']);

$eintraege = [];
foreach (@file('uploads/nummernsammlung.ns', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $zeile)
{
   $nummer = preg_replace('/[^0-9]/', '', $zeile);
   $name = trim(preg_replace('/[0-9]/', '', $zeile));
   if ($nummer !== '' || $name !== '') $eintraege[] = [$name, $nummer];
}
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Nummernliste</h1>
<?php tx_meldung($meldung) ?>
<section class="tx-karte">
   <div class="tx-kopf"><h2>Eingetragene Nummern</h2><span class="tx-pille tx-aus"><?= count($eintraege) ?></span></div>
   <p class="tx-klein">Steht die Nummer eines Anrufers hier, zeigt die Übersicht seinen Namen an.</p>
<?php if ($eintraege): ?>
   <div class="tx-tabelle">
   <table>
      <thead><tr><th>Name</th><th>Nummer</th></tr></thead>
      <tbody>
<?php foreach ($eintraege as [$name, $nummer]): ?>
         <tr><td><?= h($name) ?></td><td><?= h($nummer) ?></td></tr>
<?php endforeach ?>
      </tbody>
   </table>
   </div>
<?php else: ?>
   <p>Noch keine Nummern eingetragen.</p>
<?php endif ?>
   <div class="tx-knoepfe">
      <a class="tx-knopf tx-haupt" href="listupload.php">Liste hochladen</a>
<?php if ($eintraege): ?>
      <form method="post" action="deletelist.php" data-frage="Die aktuelle Liste unwiderruflich löschen?"><input type="hidden" name="token" value="<?= h(tx_token()) ?>"><button class="tx-knopf tx-rot">Liste löschen</button></form>
<?php endif ?>
   </div>
</section>
</main>
<?php include('./layout/footer.php'); ?>
