<?php
/* Aktuelle Anrufer nach Zielrufnummer. Teil der Übersicht, wird von telerix.js nachgeladen. */
if (session_status() !== PHP_SESSION_ACTIVE) session_start(['read_and_close' => true]);
if (($_SESSION['status'] ?? '') !== 'logged in')
{
   http_response_code(403);
   exit;
}
require_once('lib/telerix.php');
try { $gruppen = tx_anrufer_gruppen(); }
catch (TelerixFehler $e) { $gruppen = null; }
?>
<div class="tx-kopf"><h2>Aktuelle Zuhörer</h2><?php if ($gruppen !== null): $summe = array_sum(array_map('count', array_column($gruppen, 'anrufer'))) ?><span class="tx-pille tx-<?= $summe ? 'ok' : 'aus' ?>"><?= $summe ?></span><?php endif ?></div>
<?php if ($gruppen === null): ?>
<p class="tx-klein">Die Anrufer können gerade nicht abgefragt werden. Läuft Asterisk?</p>
<?php elseif (!$gruppen): ?>
<p class="tx-klein">Noch keine Rufnummer eingerichtet.</p>
<?php else: foreach ($gruppen as $g): ?>
<div class="tx-gruppe">
   <div class="tx-kopf"><h3><?= h($g['name']) ?></h3><span class="tx-pille tx-<?= $g['anrufer'] ? 'ok' : 'aus' ?>"><?= count($g['anrufer']) ?></span></div>
<?php if ($g['schleife'] !== ''): ?>
   <p class="tx-klein">Warteschleife: <?= h($g['schleife']) ?></p>
<?php endif; if ($g['anrufer']): ?>
   <ul class="tx-liste">
<?php foreach ($g['anrufer'] as [$anrufer, $sekunden, $kennung, $hd]): ?>
      <li><span><?= h($anrufer) ?></span><span class="tx-klein"><?= $hd ? 'HD · ' : '' ?>seit <?= tx_dauer($sekunden) ?></span>
         <form method="post" action="start.php" data-frage="<?= h("$anrufer trennen?") ?>"><?= tx_formular('trennen', $kennung) ?><button class="tx-knopf tx-klein-knopf" aria-label="<?= h("$anrufer trennen") ?>">Trennen</button></form></li>
<?php endforeach ?>
   </ul>
<?php endif ?>
</div>
<?php endforeach; endif ?>
