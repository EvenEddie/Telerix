<?php
require('checklogin.php');
require_once('lib/telerix.php');
$meldung = $_SESSION['meldung'] ?? null;
unset($_SESSION['meldung']);

/* Ein Knopf je Aktion: [Datei, Beschriftung, Rückfrage, rot] */
$aktionen = [
   ['hangup_all.php', 'Alle Anrufer auflegen', 'Alle Anrufer auflegen?', false],
   ['asterisk_restart.php', 'Asterisk neu starten', 'Asterisk neu starten? Alle bestehenden Verbindungen werden damit unterbrochen.', false],
   ['asterisk_service_restart.php', 'Asterisk-Dienst neu starten', 'Asterisk-Dienst neu starten? Alle bestehenden Verbindungen werden damit unterbrochen.', false],
   ['reboot.php', 'Anlage neu starten', 'Die ganze Anlage neu starten?', true],
   ['shutdown.php', 'Anlage herunterfahren', 'Die Anlage herunterfahren? Sie lässt sich danach nicht über das Webinterface einschalten.', true],
];
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Übersicht</h1>
<?php tx_meldung($meldung) ?>
<section class="tx-karte">
   <div class="tx-kopf"><h2>Aktuelle Zuhörer</h2><span class="tx-pille tx-ok"><?= (int)exec('./show_how_much_callers.sh') ?></span></div>
   <ul class="tx-liste">
<?php passthru('./show_caller_numbers.sh') ?>
   </ul>
</section>

<section class="tx-karte">
   <h2>Internetradiostreams</h2>
   <div class="tx-tabelle">
   <table>
      <thead><tr><th>Stream</th><th>Zuhörer</th><th>max. Zuhörer</th></tr></thead>
      <tbody>
<?php passthru('./show_internetstreams.sh') ?>
      </tbody>
   </table>
   </div>
</section>

<section class="tx-karte">
   <h2>Steuerung</h2>
   <div class="tx-knoepfe">
<?php foreach ($aktionen as [$datei, $text, $frage, $rot]): ?>
      <form method="post" action="<?= $datei ?>" data-frage="<?= h($frage) ?>"><input type="hidden" name="token" value="<?= h(tx_token()) ?>"><button class="tx-knopf<?= $rot ? ' tx-rot' : '' ?>"><?= h($text) ?></button></form>
<?php endforeach ?>
   </div>
</section>
</main>
<?php include('./layout/footer.php'); ?>
