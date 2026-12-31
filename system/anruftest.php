<?php
/*
 * Zeichnet einen Anruf auf und erklärt, wer ihn beendet und warum.
 * Aufruf: telerix-ctl test [Sekunden]
 * Die eigene öffentliche Adresse und Rufnummern werden in der Ausgabe ersetzt.
 */
function asterisk($befehl)
{
   exec('asterisk -rx ' . escapeshellarg($befehl) . ' 2>/dev/null', $zeilen, $code);
   return $code === 0 ? $zeilen : [];
}

$ordner = getenv('TELERIX_DATA') ?: '/var/lib/telerix';
$nat = (string)@file_get_contents("$ordner/pjsip_nat.conf");
$eigene = preg_match('/^external_signaling_address=(\S+)/m', $nat, $m) ? $m[1] : '-';
$port = preg_match('/^external_signaling_port=(\d+)/m', $nat, $m) ? $m[1] : '5060';

function verbergen($text)
{
   global $eigene;
   $text = preg_replace_callback('/\b\d{1,3}(?:\.\d{1,3}){3}\b/', function ($m) use ($eigene)
   {
      if ($m[0] === $eigene) return 'EIGENE-IP';
      return $m[0];
   }, $text);
   return preg_replace('/\+?\d{6,}/', 'NUMMER', $text);
}

$dauer = max(20, min(600, (int)($argv[1] ?? 90)));
$zeitgeber = trim((string)shell_exec('systemctl is-active telerix-nat.timer 2>/dev/null')) === 'active';
register_shutdown_function(function () use ($zeitgeber)
{
   asterisk('pjsip set history off');
   asterisk('pjsip set history clear');
   if ($zeitgeber) exec('systemctl start telerix-nat.timer');
});
if (function_exists('pcntl_signal'))
{
   pcntl_async_signals(true);
   pcntl_signal(SIGINT, function () { exit(130); });
}
if ($zeitgeber) exec('systemctl stop telerix-nat.timer');
if (!asterisk('pjsip set history on'))
{
   echo "Asterisk antwortet nicht. Bitte prüfen: systemctl status asterisk\n";
   exit(1);
}
asterisk('pjsip set history clear');

echo "Jetzt anrufen und dranbleiben, auch wenn es still wird (höchstens $dauer Sekunden ab dem Abheben) ...\n";
$start = time();
$ton = [];
$war = false;
$wegSeit = null;
$frist = $start + 180;
while (time() < $frist)
{
   sleep(2);
   // Kanalzeile: ... Kanal Dauer Codec Empfangen Verloren % Jitter Gesendet ...
   $aktiv = false;
   foreach (asterisk('pjsip show channelstats') as $z)
   {
      if (preg_match('/^\s*(?:\S+\s+)?\S+\s+(\d\d:\d\d:\d\d)\s+\S+\s+(\d+K?)\s+\d+K?\s+\d+\s+\S+\s+(\d+K?)/', $z, $m))
      {
         if (!$war) $frist = time() + $dauer;
         $aktiv = $war = true;
         $ton[] = "$m[1]  empfangen $m[2], gesendet $m[3]";
      }
   }
   if ($war && !$aktiv)
   {
      $wegSeit = $wegSeit ?? time();
      if (time() - $wegSeit >= 4) break;
   }
   else $wegSeit = null;
}
asterisk('pjsip set history off');

$t0 = null;
$antwort = $ack = $ende = null;
$antworten = 0;
echo "\nAblauf (<== vom Anbieter, ==> von Telerix):\n";
foreach (asterisk('pjsip show history') as $zeile)
{
   if (!preg_match('/^(\d+)\s+(\d+)\s+\*\s+(<==|==>)\s+(\S+)\s+(.*)$/', $zeile, $m)) continue;
   $e = implode("\n", array_map('rtrim', asterisk('pjsip show history entry ' . (int)$m[1])));
   if (!preg_match('/^CSeq:\s*\d+\s+(\w+)/mi', $e, $c) || in_array($c[1], ['REGISTER', 'OPTIONS'], true)) continue;
   $t0 = $t0 ?? (int)$m[2];
   $sek = (int)$m[2] - $t0;
   $kurz = preg_match('/^SIP\/2\.0 (.*)/', $m[5], $s) ? "$s[1] ($c[1])" : $c[1];
   $zusatz = [];
   $felder = ['Reason', 'Session-Expires', 'Warning'];
   if ($c[1] === 'INVITE' && (strpos($m[5], 'INVITE') === 0 || strpos($m[5], '200') !== false)) $felder = array_merge($felder, ['Contact', 'Record-Route']);
   foreach ($felder as $f)
   {
      if (preg_match_all("/^$f:\s*(.*)$/mi", $e, $x)) foreach ($x[1] as $w) $zusatz[] = "$f: $w";
   }
   if ($c[1] === 'INVITE' && preg_match('/^c=IN IP4 (\S+)/m', $e, $x) && preg_match('/^m=audio (\d+)/m', $e, $y)) $zusatz[] = "Ton an $x[1]:$y[1]";
   printf("%4d s  %s %-24s %s\n", $sek, $m[3], verbergen($m[4]), $kurz);
   foreach ($zusatz as $w) echo "              " . verbergen($w) . "\n";

   if ($m[3] === '==>' && $c[1] === 'INVITE' && strpos($m[5], 'SIP/2.0 200') === 0) { $antwort = $antwort ?? $sek; $antworten++; }
   if ($m[3] === '<==' && $c[1] === 'ACK') $ack = $ack ?? $sek;
   if (!$ende && in_array($c[1], ['BYE', 'CANCEL'], true) && strpos($m[5], 'SIP/2.0') !== 0) $ende = [$m[3], $sek];
}
if ($ton)
{
   echo "\nTonpakete:\n";
   foreach (array_unique([$ton[0], $ton[intdiv(count($ton), 2)], end($ton)]) as $z) echo "  $z\n";
}
echo "\nWarteschleifen:\n";
foreach (explode("\n", (string)shell_exec('/usr/local/sbin/telerix-ctl status')) as $z)
{
   if (preg_match('/^STREAM\t(\S+)\t(\d+)/', $z, $m)) echo "  $m[1] läuft seit $m[2] s\n";
}
echo "\nGemeldeter Port: $port" . (strpos($nat, '; Port erkannt') === false ? ' (nur angenommen, nicht erkannt)' : '') . "\n\nErgebnis: ";
if ($t0 === null) echo "Es kam kein Anruf bei Telerix an.\n";
elseif ($antwort === null) echo "Der Anruf kam an, wurde aber nicht angenommen.\n";
elseif ($ack === null) echo "Die Bestätigung (ACK) des Anbieters kommt nicht an ($antworten Mal gewartet). Der Weg von außen zu Telerix ist zu: UDP $port und 10000-20000 im Router weiterleiten.\n";
elseif (!$ende) echo "Die Verbindung bestand bis zum Schluss. Wurde es trotzdem still, liegt es am Ton oder am Stream.\n";
elseif ($ende[0] === '<==') echo "Der Anbieter oder der Anrufer hat nach " . ($ende[1] - $antwort) . " s aufgelegt.\n";
else echo "Telerix hat nach " . ($ende[1] - $antwort) . " s aufgelegt.\n";
