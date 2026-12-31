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

// Mitschnitt an der Netzwerkkarte: zeigt, was ankommt, bevor Firewall und Asterisk es sehen
$mitschnitt = null;
// AppArmor erlaubt tcpdump unter Ubuntu nur Dateien mit der Endung .pcap
$datei = '/run/telerix-' . bin2hex(random_bytes(6)) . '.pcap';
$meldung = str_replace(".pcap", "-meldung.pcap", $datei);
$protokoll = '/var/log/asterisk/messages' . (is_file('/var/log/asterisk/messages.log') ? '.log' : '');
$protokollStand = (int)@filesize($protokoll);
if (trim((string)shell_exec('command -v tcpdump')) !== '')
{
   $mitschnitt = proc_open(['tcpdump', '-i', 'any', '-n', '-s', '0', '-U', '-Z', 'root', '-w', $datei, 'udp port 5060 or udp portrange 10000-20000 or (ip[6:2] & 0x1fff != 0)'],
      [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', $meldung, 'w']], $rohre);
   sleep(1);
}
register_shutdown_function(function () use (&$mitschnitt, $datei, $meldung)
{
   if (is_resource($mitschnitt)) proc_terminate($mitschnitt);
   @unlink($datei);
   @unlink($meldung);
});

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
if ($mitschnitt)
{
   proc_terminate($mitschnitt, 2);
   proc_close($mitschnitt);
   $mitschnitt = null;
}

$t0 = null;
$antwort = $ack = $ende = null;
$antworten = 0;
$abbruch = null;
$tonPort = null;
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
   if ($c[1] === 'INVITE' && preg_match('/^c=IN IP4 (\S+)/m', $e, $x) && preg_match('/^m=audio (\d+)/m', $e, $y)) { $zusatz[] = "Ton an $x[1]:$y[1]"; if ($m[3] === '==>') $tonPort = $y[1]; }
   printf("%4d s  %s %-24s %s\n", $sek, $m[3], verbergen($m[4]), $kurz);
   foreach ($zusatz as $w) echo "              " . verbergen($w) . "\n";

   if ($m[3] === '==>' && $c[1] === 'INVITE' && strpos($m[5], 'SIP/2.0 200') === 0) { $antwort = $antwort ?? $sek; $antworten++; }
   if ($m[3] === '<==' && $c[1] === 'ACK') $ack = $ack ?? $sek;
   if ($m[3] === '<==' && strpos($m[5], 'CANCEL') === 0) $abbruch = $abbruch ?? $sek;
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
// ACK an der Netzwerkkarte mit dem vergleichen, was Asterisk gesehen hat
$ackNetz = 0;
$ackDefekt = false;
$normal = false;
$ackText = '';
$pakete = preg_split('/^(?=\d{10}\.\d+ )/m', (string)shell_exec('tcpdump -n -tt -vv -r ' . escapeshellarg($datei) . ' 2>/dev/null'), -1, PREG_SPLIT_NO_EMPTY);
$netz = [];
$netzAntworten = 0;
$netzStart = null;
$tonNetz = ['gesendet' => [], 'empfangen' => []];
foreach ($pakete as $p)
{
   $zeit = (float)$p;
   if (preg_match('/^\s*((?:SIP\/2\.0 \d+ .*)|(?:[A-Z]+) sip:)/m', $p, $k) && preg_match('/^\s*CSeq:\s*\d+\s+(\w+)/mi', $p, $c)
      && !in_array($c[1], ['REGISTER', 'OPTIONS'], true))
   {
      $netzStart = $netzStart ?? $zeit;
      $netz[] = sprintf('%6.2f s  %s', $zeit - $netzStart, trim(str_replace(' sip:', '', str_replace('SIP/2.0 ', '', $k[1]))) . " ($c[1])");
      if (strpos($k[1], 'SIP/2.0 200') === 0 && $c[1] === 'INVITE') $netzAntworten++;
   }
   elseif ($tonPort && preg_match('/\.(\d+) > [\d.]+\.(\d+): /', $p, $k))
   {
      if ($k[1] === $tonPort) $tonNetz['gesendet'][] = $zeit;
      if ($k[2] === $tonPort) $tonNetz['empfangen'][] = $zeit;
   }
   if (!preg_match('/^\s*ACK sip:/m', $p))
   {
      // Virtuelle Netzwerkkarten rechnen die Prüfsumme oft nicht aus. Kam ein
      // solches INVITE trotzdem an, sagt sie auch beim ACK nichts aus.
      if (preg_match('/^\s*INVITE sip:/m', $p) && strpos($p, 'bad udp cksum') !== false) $normal = true;
      continue;
   }
   $ackNetz++;
   if (strpos($p, 'bad udp cksum') !== false) $ackDefekt = true;
   $ackText = $ackText ?: $p;
}
if ($normal) $ackDefekt = false;
if ((int)@filesize($datei) > 0)
{
   echo "\nNetzwerkkarte: $ackNetz ACK angekommen, $netzAntworten Mal 200 OK gesendet" . ($ackDefekt ? ', Prüfsumme FALSCH' : '') . "\n";
   foreach (array_slice($netz, 0, 40) as $z) echo "  $z\n";
   foreach ($tonNetz as $richtung => $zeiten)
   {
      if (!$zeiten) { echo "  Ton $richtung: nichts\n"; continue; }
      $luecke = 0;
      foreach ($zeiten as $i => $z) if ($i) $luecke = max($luecke, $z - $zeiten[$i - 1]);
      printf("  Ton %s: %d Pakete, von %.1f bis %.1f s, längste Lücke %.1f s\n", $richtung, count($zeiten), $zeiten[0] - $netzStart, end($zeiten) - $netzStart, $luecke);
   }
   if ($ackNetz && $ack === null && $netzAntworten !== 1) echo preg_replace('/^/m', '  ', verbergen(rtrim($ackText))) . "\n";
}
elseif (!is_file($meldung)) echo "\nNetzwerkkarte: nicht geprüft, tcpdump fehlt. Bitte: apt update && apt install tcpdump\n";
else echo "\nNetzwerkkarte: nicht geprüft, tcpdump meldet: " . trim((string)file_get_contents($meldung)) . "\n";
$fehler = [];
foreach (explode("\n", (string)@file_get_contents($protokoll, false, null, min($protokollStand, (int)@filesize($protokoll)))) as $z)
{
   if (preg_match('/ERROR|WARNING/', $z) && !preg_match('/res_musiconhold|netsock2|acl\.c/', $z)) $fehler[] = substr(verbergen($z), 0, 300);
}
if ($fehler) echo "\nMeldungen von Asterisk:\n  " . implode("\n  ", array_slice(array_unique($fehler), 0, 8)) . "\n";
$angenommen = $ack !== null || ($ackNetz && $netzAntworten === 1);
if ($ackNetz && !$angenommen)
{
   echo "\nFirewall im Container:\n";
   $regeln = trim((string)shell_exec('(nft list ruleset || iptables -S) 2>/dev/null'));
   echo $regeln === '' ? "  keine Regeln\n" : preg_replace('/^/m', '  ', verbergen(substr($regeln, 0, 4000))) . "\n";
}
echo "\nGemeldeter Port: $port" . (strpos($nat, '; Port erkannt') === false ? ' (nur angenommen, nicht erkannt)' : '') . "\n\nErgebnis: ";
if ($t0 === null) echo "Es kam kein Anruf bei Telerix an.\n";
elseif ($abbruch !== null && $antwort !== null && $abbruch - $antwort <= 2) echo "Ein anderes Gerät hat dieselbe Rufnummer schneller angenommen (CANCEL). Bitte dort die SIP-Zugangsdaten entfernen.\n";
elseif ($antwort === null) echo "Der Anruf kam an, wurde aber nicht angenommen.\n";
elseif (!$angenommen && $ackNetz) echo "Die Bestätigung (ACK) kommt im Container an, aber nicht bei Asterisk" . ($ackDefekt ? ': Die Prüfsumme ist falsch, Linux verwirft das Paket.' : '.') . "\n";
elseif (!$angenommen && !$pakete) echo "Die Bestätigung (ACK) kommt nicht bei Asterisk an ($antworten Mal gewartet). Wo sie verloren geht, ist ohne Mitschnitt offen.\n";
elseif (!$angenommen) echo "Die Bestätigung (ACK) des Anbieters kommt nicht an ($antworten Mal gewartet). Der Weg von außen zu Telerix ist zu: UDP $port und 10000-20000 im Router weiterleiten.\n";
elseif (!$ende) echo "Die Verbindung bestand bis zum Schluss. Wurde es trotzdem still, liegt es am Ton oder am Stream.\n";
elseif ($ende[0] === '<==') echo "Der Anbieter oder der Anrufer hat nach " . ($ende[1] - $antwort) . " s aufgelegt.\n";
else echo "Telerix hat nach " . ($ende[1] - $antwort) . " s aufgelegt.\n";
