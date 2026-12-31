<?php
require('checklogin.php');
require_once('lib/telerix.php');

function nummer_vorhanden($daten, $id)
{
   if (!isset($daten['nummern'][$id]))
   {
      throw new TelerixFehler('Diese Rufnummer gibt es nicht mehr.');
   }
}

$meldung = tx_verarbeiten('rufnummern.php', [
   'anlegen' => function ($p) {
      tx_aendern(function (&$d) use ($p) {
         $n = tx_pruefe_nummer($d, $p);
         $d['nummern'][tx_neue_id($d)] = $n;
      });
      return tx_mit_reload('„' . trim($p['name']) . '“ angelegt.', 'reload-sip');
   },
   'aendern' => function ($p) {
      $id = $p['id'] ?? '';
      tx_aendern(function (&$d) use ($p, $id) {
         nummer_vorhanden($d, $id);
         $d['nummern'][$id] = tx_pruefe_nummer($d, $p, $id);
      });
      return tx_mit_reload('„' . trim($p['name']) . '“ gespeichert.', 'reload-sip');
   },
   'schleife' => function ($p) {
      $id = $p['id'] ?? '';
      $schleife = $p['schleife'] ?? '';
      $name = '';
      tx_aendern(function (&$d) use ($id, $schleife, &$name) {
         nummer_vorhanden($d, $id);
         if (!isset($d['schleifen'][$schleife])) throw new TelerixFehler('Diese Warteschleife gibt es nicht mehr.');
         $d['nummern'][$id]['schleife'] = $schleife;
         $name = $d['nummern'][$id]['name'];
      });
      return tx_mit_reload("„{$name}“ spielt jetzt „{$schleife}“. Das gilt für neue Anrufe.", 'reload-sip');
   },
   'schalten' => function ($p) {
      $id = $p['id'] ?? '';
      $an = ($p['an'] ?? '') === '1';
      $name = '';
      tx_aendern(function (&$d) use ($id, $an, &$name) {
         nummer_vorhanden($d, $id);
         $d['nummern'][$id]['aktiv'] = $an;
         $name = $d['nummern'][$id]['name'];
      });
      return tx_mit_reload($an ? "„{$name}“ aktiviert." : "„{$name}“ deaktiviert. Laufende Anrufe bleiben bestehen.", 'reload-sip');
   },
   'loeschen' => function ($p) {
      $id = $p['id'] ?? '';
      $name = '';
      tx_aendern(function (&$d) use ($id, &$name) {
         nummer_vorhanden($d, $id);
         $name = $d['nummern'][$id]['name'];
         unset($d['nummern'][$id]);
      });
      return tx_mit_reload("„{$name}“ gelöscht.", 'reload-sip');
   },
]);

$daten = ['schleifen' => [], 'nummern' => []];
try { $daten = tx_laden(); }
catch (TelerixFehler $e) { $meldung = [$e->getMessage(), true, []]; }
$status = tx_status($daten);
$alt = $meldung[2] ?? [];

function schleifen_auswahl($daten, $gewaehlt)
{
   $aus = '<select name="schleife" required>';
   foreach ($daten['schleifen'] as $name => $s)
   {
      $aus .= '<option' . ((string)$name === (string)$gewaehlt ? ' selected' : '') . '>' . h($name) . '</option>';
   }
   return $aus . '</select>';
}

function nummer_felder($daten, $n, $neu)
{ ?>
      <label>Rufnummer oder Bezeichnung<input name="name" required maxlength="60" placeholder="0231 123456" value="<?= h($n['name'] ?? '') ?>"></label>
      <label>SIP-ID<input name="benutzer" required autocapitalize="none" autocomplete="off" value="<?= h($n['benutzer'] ?? '') ?>"></label>
      <label>SIP-Passwort<input type="password" name="passwort" autocomplete="new-password" <?= $neu ? 'required' : 'placeholder="unverändert"' ?>></label>
      <label>Registrar<input name="registrar" required autocapitalize="none" placeholder="sipgate.de" value="<?= h($n['registrar'] ?? '') ?>"></label>
      <label>Warteschleife<?= schleifen_auswahl($daten, $n['schleife'] ?? '') ?></label>
      <label class="tx-haken"><input type="checkbox" name="ansage" value="1"<?= !empty($n['ansage']) ? ' checked' : '' ?>> Begrüßung vor der Schleife abspielen</label>
<?php }

include('./layout/navbar.php');
?>
<main class="tx">
<h1>Rufnummern</h1>
<?php tx_meldung($meldung) ?>

<?php foreach ($daten['nummern'] as $id => $n):
   $offen = ($alt['aktion'] ?? '') === 'aendern' && ($alt['id'] ?? '') === (string)$id;
?>
<section class="tx-karte">
   <div class="tx-kopf"><h2><?= h($n['name']) ?></h2><?= tx_pille('nummern', $id, $status['nummern'][$id]) ?></div>
   <p class="tx-klein"><?= h($n['benutzer'] . '@' . $n['registrar']) ?> · <?= tx_zuhoerer('nummern', $id, $status['nummern'][$id]) ?></p>
   <form method="post"><?= tx_formular('schleife', $id) ?>
      <label>Warteschleife</label>
      <div class="tx-zeile"><?= str_replace('<select', '<select aria-label="Warteschleife"', schleifen_auswahl($daten, $n['schleife'])) ?><button class="tx-knopf tx-haupt">Übernehmen</button></div>
   </form>
   <form method="post"><?= tx_formular('schalten', $id) ?><input type="hidden" name="an" value="<?= tx_aktiv($n) ? '0' : '1' ?>"><button class="tx-knopf"><?= tx_aktiv($n) ? 'Deaktivieren' : 'Aktivieren' ?></button></form>
   <details<?= $offen ? ' open' : '' ?>>
      <summary>Bearbeiten</summary>
      <form method="post"><?= tx_formular('aendern', $id) ?>
<?php nummer_felder($daten, $offen ? $alt : $n, false) ?>
      <button class="tx-knopf tx-haupt">Speichern</button>
      </form>
      <form method="post" data-frage="Rufnummer „<?= h($n['name']) ?>“ löschen?"><?= tx_formular('loeschen', $id) ?><button class="tx-knopf tx-rot">Löschen</button></form>
   </details>
</section>
<?php endforeach ?>

<section class="tx-karte">
   <h2>Neue Rufnummer</h2>
<?php if ($daten['schleifen']): ?>
   <form method="post"><?= tx_formular('anlegen') ?>
<?php nummer_felder($daten, ($alt['aktion'] ?? '') === 'anlegen' ? $alt : [], true) ?>
      <button class="tx-knopf tx-haupt">Anlegen</button>
   </form>
<?php else: ?>
   <p>Lege zuerst eine <a href="warteschleifen.php">Warteschleife</a> an.</p>
<?php endif ?>
</section>
<p class="tx-klein">Eine deaktivierte Rufnummer ist beim Anbieter abgemeldet und nimmt keine Anrufe an, bleibt aber gespeichert. Mehrere Rufnummern können dieselbe Warteschleife nutzen. Nach dem Speichern dauert die Anmeldung beim Anbieter meist unter 10, manchmal bis zu 30 Sekunden.</p>
</main>
<?php include('./layout/footer.php'); ?>
