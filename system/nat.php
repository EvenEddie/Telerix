<?php
/*
 * Ermittelt die öffentliche Adresse des Anschlusses und trägt sie für Asterisk ein.
 *
 * Hinter einem Router nennt Asterisk dem Anbieter sonst seine private Adresse.
 * Die Bestätigung des Anrufs kommt dann nicht an, und Asterisk legt nach 32
 * Sekunden auf. Gefragt wird der eingetragene SIP-Anbieter: er schreibt in seine
 * Antwort, von welcher Adresse die Anfrage kam (received=, RFC 3581).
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

/* Liefert [eigene Adresse, vom Anbieter gesehene Adresse] oder null ohne Antwort */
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
         return [$eigene, $m[1] ?? $eigene];
      }
   }
   return null;
}

$daten = json_decode((string)@file_get_contents("$ordner/config.json"), true);
$adresse = null;
$beantwortet = false;
// Jeden Anbieter nur einmal fragen
foreach (array_column($daten['nummern'] ?? [], null, 'registrar') as $n)
{
   $ziel = aufloesen($n['registrar']);
   if (!$ziel)
   {
      echo "$n[registrar]: Name nicht auflösbar\n";
      continue;
   }
   if (!oeffentlich($ziel[0]))
   {
      echo "$n[registrar]: liegt im eigenen Netz ($ziel[0]), keine öffentliche Adresse nötig\n";
      $beantwortet = true;
      continue;
   }
   $r = fragen($ziel[0], $ziel[1], $n['benutzer'], preg_replace('/:.*/', '', $n['registrar']));
   if (!$r)
   {
      echo "$n[registrar]: keine Antwort von $ziel[0]:$ziel[1]\n";
      continue;
   }
   $beantwortet = true;
   echo "$n[registrar]: eigene Adresse $r[0], beim Anbieter sichtbar als $r[1]\n";
   if ($r[0] !== $r[1] && oeffentlich($r[1]))
   {
      $adresse = $r[1];
      break;
   }
}
if (!$beantwortet)
{
   // Bei einer Störung die letzte bekannte Adresse behalten
   exit(0);
}

$inhalt = "; Automatisch erzeugt durch TELERIX (telerix-ctl nat)\n";
if ($adresse)
{
   $inhalt .= "external_signaling_address=$adresse\nexternal_media_address=$adresse\n";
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
