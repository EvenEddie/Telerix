<?php
require('checklogin.php');
require_once('lib/telerix.php');

function schleife_vorhanden($daten, $name)
{
   if (!isset($daten['schleifen'][$name]))
   {
      throw new TelerixFehler('Diese Warteschleife gibt es nicht mehr.');
   }
}

$meldung = tx_verarbeiten('warteschleifen.php', [
   'anlegen' => function ($p) {
      $name = tx_pruefe_schleifenname(trim($p['name'] ?? ''));
      $url = tx_pruefe_url($p['url'] ?? '');
      tx_aendern(function (&$d) use ($name, $url) {
         if (isset($d['schleifen'][$name])) throw new TelerixFehler("„{$name}“ gibt es bereits.");
         $d['schleifen'][$name] = ['url' => $url];
      });
      return tx_mit_reload("„{$name}“ angelegt.", 'reload-moh');
   },
   'url' => function ($p) {
      $name = $p['id'] ?? '';
      $url = tx_pruefe_url($p['url'] ?? '');
      tx_aendern(function (&$d) use ($name, $url) {
         schleife_vorhanden($d, $name);
         $d['schleifen'][$name]['url'] = $url;
      });
      return tx_mit_reload("URL von „{$name}“ geändert.", ['reset', $name]);
   },
   'optionen' => function ($p) {
      $name = $p['id'] ?? '';
      $optionen = isset($p['vorgaben']) ? [] : tx_pruefe_optionen($p);
      tx_aendern(function (&$d) use ($name, $optionen) {
         schleife_vorhanden($d, $name);
         $d['schleifen'][$name]['optionen'] = $optionen;
      });
      return tx_mit_reload("ffmpeg-Optionen von „{$name}“ gespeichert.", ['reset', $name]);
   },
   'reset' => function ($p) {
      $name = $p['id'] ?? '';
      schleife_vorhanden(tx_laden(), $name);
      return tx_mit_reload("„{$name}“ zurückgesetzt.", ['reset', $name]);
   },
   'loeschen' => function ($p) {
      $name = $p['id'] ?? '';
      tx_aendern(function (&$d) use ($name) {
         schleife_vorhanden($d, $name);
         foreach ($d['nummern'] as $n)
         {
            if ($n['schleife'] === $name)
            {
               throw new TelerixFehler("„{$name}“ wird noch von der Rufnummer „{$n['name']}“ verwendet.");
            }
         }
         unset($d['schleifen'][$name]);
      });
      return tx_mit_reload("„{$name}“ gelöscht.", 'reload-moh');
   },
   'neuladen' => function () {
      tx_aendern(function (&$d) {});
      return tx_mit_reload('Asterisk-Konfiguration neu geladen.', 'reload-moh', 'reload-sip');
   },
]);

$daten = ['schleifen' => [], 'nummern' => []];
try { $daten = tx_laden(); }
catch (TelerixFehler $e) { $meldung = [$e->getMessage(), true, []]; }
$status = tx_status($daten);
$alt = $meldung[2] ?? [];
$neu = ($alt['aktion'] ?? '') === 'anlegen' ? $alt : [];

include('./layout/navbar.php');
?>
<link rel="stylesheet" href="telerix.css">
<main class="tx">
<h1>Radio-Warteschleifen</h1>
<?php if ($meldung): ?>
<p class="tx-meldung<?= $meldung[1] ? ' tx-meldung-fehler' : '' ?>" role="status"><?= h($meldung[0]) ?></p>
<?php endif ?>

<?php foreach ($daten['schleifen'] as $name => $s):
   $name = (string)$name;
   $offen = ($alt['aktion'] ?? '') === 'url' && ($alt['id'] ?? '') === $name;
   $nummern = array_column(array_filter($daten['nummern'], function ($n) use ($name) { return $n['schleife'] === $name; }), 'name');
?>
<section class="tx-karte">
   <div class="tx-kopf"><h2><?= h($name) ?></h2><?= tx_pille('schleifen', $name, $status['schleifen'][$name]) ?></div>
   <p class="tx-klein"><?= h($s['url']) ?></p>
   <div class="tx-knoepfe">
      <form method="post"><?= tx_formular('reset', $name) ?><button class="tx-knopf tx-haupt">Zurücksetzen</button></form>
      <form method="post" data-frage="Warteschleife „<?= h($name) ?>“ löschen?"><?= tx_formular('loeschen', $name) ?><button class="tx-knopf tx-rot">Löschen</button></form>
   </div>
   <details<?= $offen ? ' open' : '' ?>>
      <summary>URL ändern</summary>
      <form method="post"><?= tx_formular('url', $name) ?>
         <label>Stream-URL<input type="url" name="url" required value="<?= h($offen ? $alt['url'] ?? '' : $s['url']) ?>"></label>
         <button class="tx-knopf tx-haupt">Speichern</button>
      </form>
   </details>
<?php
   $fehlerhaft = ($alt['aktion'] ?? '') === 'optionen' && ($alt['id'] ?? '') === $name;
   $werte = $fehlerhaft ? $alt : tx_optionen($s);
?>
   <details<?= $fehlerhaft ? ' open' : '' ?>>
      <summary>ffmpeg-Optionen</summary>
      <form method="post"><?= tx_formular('optionen', $name) ?>
<?php foreach (TELERIX_OPTIONEN as $option => [$vorgabe, $von, $bis, $text]): if ($bis === 1): ?>
         <label class="tx-haken"><input type="checkbox" name="<?= $option ?>" value="1"<?= !empty($werte[$option]) ? ' checked' : '' ?>> <?= h($text) ?></label>
<?php else: ?>
         <label><?= h("$text ($von bis $bis, Vorgabe $vorgabe)") ?><input type="number" name="<?= $option ?>" required min="<?= $von ?>" max="<?= $bis ?>" value="<?= h($werte[$option] ?? '') ?>"></label>
<?php endif; endforeach ?>
         <p class="tx-klein">Setzt der Ton aus, hilft ein größerer Puffer. Der Ton kommt dann um diese Zeit verzögert, und nach dem Speichern ist es so lange still.</p>
         <div class="tx-knoepfe"><button class="tx-knopf tx-haupt">Speichern</button><button class="tx-knopf" name="vorgaben" value="1" formnovalidate>Vorgaben</button></div>
      </form>
   </details>
   <p class="tx-klein"><?= tx_zuhoerer('schleifen', $name, $status['schleifen'][$name]) ?> · <?= $nummern ? 'Rufnummern: ' . h(implode(', ', $nummern)) : 'keiner Rufnummer zugeordnet' ?></p>
</section>
<?php endforeach ?>

<section class="tx-karte">
   <h2>Neue Warteschleife</h2>
   <form method="post"><?= tx_formular('anlegen') ?>
      <label>Name (a-z, 0-9, -, _)<input name="name" required maxlength="40" pattern="[a-z0-9_\-]+" autocapitalize="none" autocomplete="off" placeholder="radio-rock" value="<?= h($neu['name'] ?? '') ?>"></label>
      <label>Stream-URL<input type="url" name="url" required placeholder="https://…" value="<?= h($neu['url'] ?? '') ?>"></label>
      <button class="tx-knopf tx-haupt">Anlegen</button>
   </form>
</section>

<form method="post"><?= tx_formular('neuladen') ?><button class="tx-knopf">Asterisk-Konfiguration neu laden</button></form>
<p class="tx-klein">Zurücksetzen beendet nur den ffmpeg-Prozess dieser Schleife; Asterisk startet ihn neu. Beim Anlegen und Löschen starten alle Schleifen kurz neu. Bleibt eine Schleife „inaktiv“, ist ihre URL nicht erreichbar.</p>
</main>
<script src="telerix.js"></script>
<?php include('./layout/footer.php'); ?>
