<?php
/*
 * Ermittelt die öffentliche Adresse des Anschlusses und trägt sie für Asterisk ein.
 *
 * Hinter einem Router nennt Asterisk dem Anbieter sonst seine private Adresse.
 * Die Bestätigung des Anrufs kommt dann nicht an, und Asterisk legt nach 32
 * Sekunden auf. Gefragt wird der eingetragene SIP-Anbieter: er schreibt in seine
 * Antwort, von welcher Adresse die Anfrage kam (received=, RFC 3581).
 * Fehlt die Angabe, hilft ein STUN-Server, möglichst der des Anbieters.
 *
 * Rückgabewert: 0 = unverändert, 10 = geändert, 1 = Fehler
 */
$ordner = getenv('TELERIX_DATA') ?: '/var/lib/telerix';
$datei = "$ordner/pjsip_nat.conf";

function oeffentlich($ip)
{
   return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
      && (ip2long($ip) & 0xFFC00000) !== ip2long('100.64.0.0');
}

/* Liefert [ip, port] des Registrars oder null */
function aufloesen($registrar)
{
   [$host, $port] = array_pad(explode(':', $registrar), 2, null);
   if ($port === null)
   {
      $port = 5060;
      $srv = @dns_get_record("_sip._udp.$host", DNS_SRV) ?: [];
      if ($srv)
      {
         usort($srv, function ($a, $b) { return $a['pri'] <=> $b['pri']; });
         [$host, $port] = [$srv[0]['target'], $srv[0]['port']];
      }
   }
   $ip = gethostbyname($host);
   return filter_var($ip, FILTER_VALIDATE_IP) ? [$ip, (int)$port] : null;
}

/* Liefert [eigene Adresse, vom Anbieter gesehene Adresse oder null] oder null ohne Antwort */
function fragen($ip, $port, $benutzer, $host)
{
   $s = @stream_socket_client("udp://$ip:$port", $nr, $text, 2);
   if (!$s) return null;
   stream_set_timeout($s, 2);
   $lokal = stream_socket_get_name($s, false);
   $eigene = substr($lokal, 0, strrpos($lokal, ':'));
   // Manche Anbieter ignorieren OPTIONS; auf REGISTER antworten sie immer
   foreach (['OPTIONS', 'REGISTER'] as $art)
   {
      $zufall = bin2hex(random_bytes(8));
      fwrite($s, implode("\r\n", [
         "$art sip:$host SIP/2.0",
         "Via: SIP/2.0/UDP $lokal;branch=z9hG4bK$zufall;rport",
         'Max-Forwards: 70',
         "From: <sip:$benutzer@$host>;tag=$zufall",
         "To: <sip:$benutzer@$host>",
         "Call-ID: $zufall",
         "CSeq: 1 $art",
         'User-Agent: TELERIX',
         'Content-Length: 0', '', '']));
      $antwort = (string)@fread($s, 4000);
      if (preg_match('/^SIP\/2\.0 /', $antwort))
      {
         preg_match('/^(?:Via|v)\s*:[^\r\n]*?;\s*received=([0-9.]+)/mi', $antwort, $m);
         return [$eigene, $m[1] ?? null];
      }
   }
   return null;
}

/* Fragt einen STUN-Server (RFC 5389) nach der öffentlichen Adresse */
function stun($anbieter)
{
   $server = [];
   foreach (@dns_get_record("_stun._udp.$anbieter", DNS_SRV) ?: [] as $srv)
   {
      $server[] = [$srv['target'], $srv['port']];
   }
   $server[] = ["stun.$anbieter", 3478];
   $server[] = ['stun.sipgate.net', 3478];
   $server[] = ['stun.sipgate.net', 10000];
   foreach ($server as [$host, $port])
   {
      $ip = gethostbyname($host);
      if (!filter_var($ip, FILTER_VALIDATE_IP) || !($s = @stream_socket_client("udp://$ip:$port", $nr, $text, 2))) continue;
      stream_set_timeout($s, 2);
      $kopf = pack('N', 0x2112A442) . random_bytes(12);
      fwrite($s, pack('nn', 1, 0) . $kopf);
      $a = (string)@fread($s, 2000);
      if (strlen($a) < 20 || substr($a, 0, 2) !== "\x01\x01" || substr($a, 4, 16) !== $kopf) continue;
      for ($i = 20; $i + 12 <= strlen($a); $i += 4 + (($laenge + 3) & ~3))
      {
         ['typ' => $typ, 'laenge' => $laenge] = unpack('ntyp/nlaenge', $a, $i);
         // Familie 1 = IPv4; 0x0020 ist mit dem festen Wert verschlüsselt, 0x0001 nicht
         if (($typ === 0x0020 || $typ === 0x0001) && ord($a[$i + 5]) === 1)
         {
            $wert = substr($a, $i + 8, 4);
            return [inet_ntop($typ === 0x0020 ? $wert ^ substr($kopf, 0, 4) : $wert), $host];
         }
      }
   }
   return null;
}

function asterisk($befehl)
{
   exec('asterisk -rx ' . escapeshellarg($befehl) . ' 2>/dev/null', $zeilen, $code);
   return $code === 0 ? $zeilen : [];
}

/*
 * Router können auch den Port ändern. Welcher Port zu Asterisk gehört, zeigen
 * nur Antworten auf Anfragen, die Asterisk selbst geschickt hat (rport=).
 * Liefert [Adresse oder null, Port] oder null.
 */
function asterisk_sicht($daten, $registrar)
{
   $host = preg_replace('/:.*/', '', $registrar);
   $anbieter = array_values(array_unique(array_column($daten['nummern'], 'registrar')));
   $versuche = ['pjsip qualify telerix-halten-' . array_search($registrar, $anbieter, true)];
   if (!preg_grep('/^PJSIP\//', asterisk('core show channels concise'))
      && strpos((string)@file_get_contents($GLOBALS['datei']), '; Port erkannt') === false)
   {
      // Manche Anbieter beantworten OPTIONS nicht. Eine neue Anmeldung
      // stört kurz, deshalb nur, solange noch kein Port bekannt ist.
      $versuche[] = 'pjsip send register telerix-' . array_search($registrar, array_map(function ($n) { return $n['registrar']; }, $daten['nummern']), true);
   }
   $fund = null;
   asterisk('pjsip set history clear');
   asterisk('pjsip set history on');
   foreach ($versuche as $befehl)
   {
      asterisk($befehl);
      for ($i = 0; $i < 6 && !$fund; $i++)
      {
         usleep(500000);
         foreach (asterisk('pjsip show history') as $zeile)
         {
            if (!preg_match('/^(\d+)\s.*<==\s+\S+\s+SIP\/2\.0 /', $zeile, $m)) continue;
            $text = implode("\n", asterisk('pjsip show history entry ' . (int)$m[1]));
            // Am Namen erkennen, nicht an der Adresse: große Anbieter haben mehrere Server
            if (!preg_match('/^(?:To|t)\s*:[^\r\n]*[@:]' . preg_quote($host, '/') . '[:;>]/mi', $text)) continue;
            if (preg_match('/^(?:Via|v)\s*:([^\r\n]*)/mi', $text, $via) && preg_match('/;\s*rport=(\d+)/i', $via[1], $p))
            {
               $fund = [preg_match('/;\s*received=([0-9.]+)/i', $via[1], $r) ? $r[1] : null, (int)$p[1]];
            }
         }
      }
      if ($fund) break;
   }
   asterisk('pjsip set history off');
   asterisk('pjsip set history clear');
   return $fund;
}

$daten = json_decode((string)@file_get_contents("$ordner/config.json"), true);
// Wie in lib/telerix.php: deaktivierte Rufnummern sind Asterisk nicht bekannt
$daten['nummern'] = array_filter($daten['nummern'] ?? [], function ($n) { return $n['aktiv'] ?? true; });
$adresse = null;
$port = 5060;
$erkannt = false;
$unklar = false;
// Jeden Anbieter nur einmal fragen
foreach (array_column($daten['nummern'] ?? [], null, 'registrar') as $n)
{
   $ziel = aufloesen($n['registrar']);
   if (!$ziel)
   {
      echo "$n[registrar]: Name nicht auflösbar\n";
      $unklar = true;
      continue;
   }
   if (!oeffentlich($ziel[0]))
   {
      echo "$n[registrar]: liegt im eigenen Netz ($ziel[0]), keine öffentliche Adresse nötig\n";
      continue;
   }
   $r = fragen($ziel[0], $ziel[1], $n['benutzer'], preg_replace('/:.*/', '', $n['registrar']));
   [$eigene, $gesehen] = $r ?? ['unbekannt', null];
   $quelle = 'beim Anbieter';
   if ($gesehen === null && !oeffentlich($eigene))
   {
      // Der Anbieter gibt keine Auskunft
      if (!$st = stun(preg_replace('/:.*/', '', $n['registrar'])))
      {
         echo "$n[registrar]: Anbieter nennt keine öffentliche Adresse, und kein STUN-Server antwortet\n";
         $unklar = true;
         continue;
      }
      [$gesehen, $quelle] = [$st[0], "laut $st[1]"];
   }
   $gesehen = $gesehen ?? $eigene;
   echo "$n[registrar]: eigene Adresse $eigene, $quelle sichtbar als $gesehen\n";
   if ($eigene !== $gesehen && oeffentlich($gesehen))
   {
      $adresse = $gesehen;
      $sicht = asterisk_sicht($daten, $n['registrar']);
      if ($sicht)
      {
         $adresse = $sicht[0] !== null && oeffentlich($sicht[0]) ? $sicht[0] : $adresse;
         $port = $sicht[1];
         $erkannt = true;
         echo "$n[registrar]: Port 5060 ist außen sichtbar als $port" . ($port === 5060 ? '' : ' (vom Router geändert)') . "\n";
      }
      else
      {
         // Bekannten Port behalten, solange die Adresse gleich ist
         $alt = (string)@file_get_contents($datei);
         if (strpos($alt, "external_signaling_address=$adresse\n") !== false
            && preg_match('/^external_signaling_port=(\d+)/m', $alt, $m))
         {
            $port = (int)$m[1];
            $erkannt = strpos($alt, "; Port erkannt") !== false;
         }
         echo "$n[registrar]: äußerer Port nicht erkennbar, verwende $port\n";
      }
      break;
   }
}
if (!$adresse && $unklar)
{
   // Bei einer Störung die letzte bekannte Adresse behalten
   exit(0);
}

$inhalt = "; Automatisch erzeugt durch TELERIX (telerix-ctl nat)\n";
if ($adresse)
{
   $inhalt .= "external_signaling_address=$adresse\nexternal_signaling_port=$port\nexternal_media_address=$adresse\n" . ($erkannt ? "; Port erkannt\n" : '');
   foreach (['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '127.0.0.0/8'] as $netz)
   {
      $inhalt .= "local_net=$netz\n";
   }
}
if ((string)@file_get_contents($datei) === $inhalt)
{
   exit(0);
}
if (@file_put_contents("$datei.neu", $inhalt) === false || !chmod("$datei.neu", 0644) || !rename("$datei.neu", $datei))
{
   fwrite(STDERR, "$datei kann nicht geschrieben werden\n");
   exit(1);
}
exit(10);
