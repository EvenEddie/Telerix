<?php
require('checklogin.php');
require_once('lib/telerix.php');

$meldung = tx_verarbeiten('listupload.php', [
   'hochladen' => function () {
      $d = $_FILES['uploaddatei'] ?? null;
      if (!$d || !is_string($d['name']) || $d['error'] !== UPLOAD_ERR_OK)
      {
         throw new TelerixFehler('Es wurde keine Datei hochgeladen, oder sie ist zu groß.');
      }
      // basename() verhindert, dass über Pfadangaben wie "../" aus dem Upload-Ordner ausgebrochen wird
      $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($d['name']));
      if (!preg_match('/^[^.].*\.(txt|csv)$/i', $name))
      {
         throw new TelerixFehler('Bitte eine Datei mit der Endung .txt oder .csv auswählen.');
      }
      // createlist.sh sucht nach kleingeschriebenen Endungen
      $name = substr($name, 0, -4) . strtolower(substr($name, -4));
      if (!@move_uploaded_file($d['tmp_name'], "uploads/$name"))
      {
         throw new TelerixFehler('Die Datei konnte nicht gespeichert werden.');
      }
      exec('./createlist.sh 2>/dev/null');
      return "„{$name}“ hochgeladen. Du kannst weitere Listen hinzufügen.";
   },
]);
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Nummernliste hochladen</h1>
<?php tx_meldung($meldung) ?>
<section class="tx-karte">
   <h2>Datei auswählen</h2>
   <p>Textdatei (.txt oder .csv) mit einem Eintrag je Zeile, zum Beispiel:</p>
   <pre class="tx-code">Max Mustermann 06011123
Erika Muster 0123112323
John Doe 0232142312</pre>
   <form method="post" enctype="multipart/form-data"><?= tx_formular('hochladen') ?>
      <label>Datei<input type="file" name="uploaddatei" required accept=".txt,.csv"></label>
      <div class="tx-knoepfe"><button class="tx-knopf tx-haupt">Hochladen</button><a class="tx-knopf" href="settings.php">Fertig</a></div>
   </form>
   <p class="tx-klein">Mehrere Listen sind nacheinander möglich, neue werden angehängt. Eine Datei mit gleichem Namen ersetzt die alte.</p>
</section>
</main>
<?php include('./layout/footer.php'); ?>
