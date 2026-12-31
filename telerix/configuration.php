<?php
require('checklogin.php');
require_once('lib/telerix.php');

$meldung = tx_verarbeiten('configuration.php', [
   'zugang' => function ($p) {
      include('userdata.php');
      $benutzer = trim($p['benutzer'] ?? '');
      if (!password_verify($p['passwort_alt'] ?? '', $reqpass))
      {
         throw new TelerixFehler('Das aktuelle Passwort ist falsch.');
      }
      if (!preg_match('/^[^\p{C}]{1,60}$/Du', $benutzer))
      {
         throw new TelerixFehler('Bitte einen Benutzernamen eingeben (höchstens 60 Zeichen).');
      }
      if (($p['passwort_neu'] ?? '') === '')
      {
         throw new TelerixFehler('Bitte ein neues Passwort eingeben.');
      }
      if ($p['passwort_neu'] !== ($p['passwort_neu2'] ?? ''))
      {
         throw new TelerixFehler('Die beiden neuen Passwörter stimmen nicht überein.');
      }
      $inhalt = "<?php\n\$requser=" . var_export($benutzer, true) . ";\n\$reqpass="
         . var_export(password_hash($p['passwort_neu'], PASSWORD_DEFAULT), true) . ";\n";
      if (@file_put_contents('userdata.php', $inhalt, LOCK_EX) === false)
      {
         throw new TelerixFehler('userdata.php kann nicht geschrieben werden.');
      }
      if (is_file('nopassword.php') && !@unlink('nopassword.php'))
      {
         throw new TelerixFehler('Gespeichert, aber nopassword.php lässt sich nicht löschen. Das Webinterface bleibt so lange ohne Anmeldung offen.');
      }
      return 'Zugangsdaten gespeichert. Ab jetzt ist die Anmeldung damit nötig.';
   },
]);
$alt = $meldung[2] ?? [];
include('userdata.php');
$erstes_mal = password_verify('', $reqpass); // bei der Installation ist das Passwort leer
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Konfiguration</h1>
<?php tx_meldung($meldung) ?>
<?php if (is_file('nopassword.php')): ?>
<p class="tx-meldung tx-meldung-fehler">Das Webinterface ist ohne Passwort offen. Bitte lege hier Zugangsdaten fest.</p>
<?php endif ?>
<section class="tx-karte">
   <h2>Zugangsdaten ändern</h2>
   <form method="post" data-frage="Zugangsdaten speichern? Danach ist die Anmeldung mit diesen Daten nötig."><?= tx_formular('zugang') ?>
      <label>Neuer Benutzername<input name="benutzer" required maxlength="60" autocapitalize="none" autocomplete="username" value="<?= h($alt['benutzer'] ?? '') ?>"></label>
<?php if (!$erstes_mal): ?>
      <label>Aktuelles Passwort<input type="password" name="passwort_alt" required autocomplete="current-password"></label>
<?php endif ?>
      <label>Neues Passwort<input type="password" name="passwort_neu" required autocomplete="new-password"></label>
      <label>Neues Passwort wiederholen<input type="password" name="passwort_neu2" required autocomplete="new-password"></label>
      <button class="tx-knopf tx-haupt">Speichern</button>
   </form>
</section>
</main>
<?php include('./layout/footer.php'); ?>
