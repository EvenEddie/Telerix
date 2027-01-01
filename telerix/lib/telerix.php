<?php
/*
 * Verwaltung mehrerer Warteschleifen und Rufnummern.
 * Gespeichert wird in config.json; daraus entstehen die Dateien, die
 * Asterisk per #tryinclude einliest.
 */

const TELERIX_VERSION = '0.1';
const TELERIX_STAND = '1. Januar 2027';
define('TELERIX_DATA', getenv('TELERIX_DATA') ?: '/var/lib/telerix');

/* ffmpeg-Optionen je Warteschleife: [Vorgabe, kleinster, größter Wert, Bezeichnung].
   Die Vorgaben stehen auch in system/telerix-stream. */
define('TELERIX_OPTIONEN', [
   'puffer' => [5, 0, 30, 'Puffer in Sekunden'],
   'lautstaerke' => [0, -20, 20, 'Lautstärke in dB'],
   'wartezeit' => [15, 5, 60, 'Neu verbinden nach Sekunden ohne Daten'],
   'angleichen' => [0, 0, 1, 'Lautstärke automatisch angleichen'],
   'telefonfilter' => [0, 0, 1, 'Telefonfilter (200–3400 Hz, nimmt den HD-Klang weg)'],
   'dauerbetrieb' => [0, 0, 1, 'Auch ohne Anrufer weiterlaufen lassen'],
]);

/* Meldung, die dem Benutzer angezeigt werden darf */
class TelerixFehler extends Exception {}

function h($text)
{
   return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

/* ---------- Speichern ---------- */

function tx_laden()
{
   $datei = TELERIX_DATA . '/config.json';
   if (!is_file($datei))
   {
      return ['naechste' => 201, 'schleifen' => [], 'nummern' => []];
   }
   $daten = json_decode((string)file_get_contents($datei), true);
   if (!is_array($daten) || !isset($daten['schleifen'], $daten['nummern'], $daten['naechste']))
   {
      throw new TelerixFehler('Die Datei config.json ist beschädigt oder nicht lesbar.');
   }
   return $daten;
}

function tx_schreiben($name, $inhalt, $rechte)
{
   $ziel = TELERIX_DATA . '/' . $name;
   $temp = $ziel . '.neu';
   @unlink($temp);
   $alt = umask(0777 & ~$rechte);
   $ok = @file_put_contents($temp, $inhalt) !== false && @rename($temp, $ziel);
   umask($alt);
   if (!$ok)
   {
      throw new TelerixFehler("$ziel kann nicht geschrieben werden. Wurde Install.sh oder Update.sh ausgeführt?");
   }
}

/* Lädt, ändert und speichert unter einer Sperre */
function tx_aendern(callable $aenderung)
{
   $sperre = @fopen(TELERIX_DATA . '/.lock', 'c');
   if (!$sperre || !flock($sperre, LOCK_EX))
   {
      throw new TelerixFehler(TELERIX_DATA . ' ist nicht beschreibbar. Wurde Install.sh oder Update.sh ausgeführt?');
   }
   try
   {
      $daten = tx_laden();
      $aenderung($daten);
      tx_erzeugen($daten);
      tx_schreiben('config.json', json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), 0600);
   }
   finally
   {
      fclose($sperre);
   }
}

/* Deaktivierte Rufnummern bleiben gespeichert, kommen aber nicht in die Asterisk-Dateien */
function tx_aktiv($nummer)
{
   return $nummer['aktiv'] ?? true;
}

/* Schreibt die Asterisk-Dateien */
function tx_erzeugen($daten)
{
   $kopf = "; Automatisch erzeugt durch TELERIX - Änderungen gehen verloren\n";

   if (!is_dir(TELERIX_DATA . '/streams') && !@mkdir(TELERIX_DATA . '/streams', 02750))
   {
      throw new TelerixFehler('Der Ordner streams kann nicht angelegt werden.');
   }
   $moh = $kopf;
   foreach ($daten['schleifen'] as $name => $s)
   {
      $stream = $s['url'] . "\n";
      foreach (tx_optionen($s) as $option => $wert)
      {
         $stream .= "$option=$wert\n";
      }
      tx_schreiben("streams/$name", $stream, 0640);
      $moh .= "\n[$name]\nmode=custom\nformat=slin16\napplication=/usr/local/bin/telerix-stream $name\n";
   }
   foreach (glob(TELERIX_DATA . '/streams/*') as $datei)
   {
      if (!isset($daten['schleifen'][basename($datei)]))
      {
         unlink($datei);
      }
   }

   // Anrufe kommen je nach Anbieter von wechselnden Adressen. Deshalb nimmt der
   // Endpunkt "anonymous" alle an; erreichbar sind dort nur die Warteschleifen.
   $sip = $kopf . "\n[global]\ntype=global\nuser_agent=TELERIX " . TELERIX_VERSION . "\n" . <<<'CONF'

[telerix-udp]
type=transport
protocol=udp
bind=0.0.0.0:5060
#tryinclude /var/lib/telerix/pjsip_nat.conf

[anonymous]
type=endpoint
context=sip-in
disallow=all
allow=g722,alaw,ulaw,gsm
codec_prefs_incoming_offer=prefer:configured,operation:intersect,keep:all,transcode:allow
direct_media=no
rtp_symmetric=yes
force_rport=yes
rewrite_contact=yes
trust_id_inbound=yes

CONF;
   // Alle 20 Sekunden eine kurze Anfrage an jeden Anbieter: hält die Verbindung
   // durch Router mit kurzen UDP-Zeiten (z. B. OPNsense) offen und den Port gleich
   $nummern = array_filter($daten['nummern'], 'tx_aktiv');
   $anbieter = array_values(array_unique(array_column($nummern, 'registrar')));
   foreach ($anbieter as $i => $registrar)
   {
      $sip .= <<<CONF

[telerix-halten-$i]
type=endpoint
transport=telerix-udp
context=gesperrt
identify_by=ip
disallow=all
allow=alaw
aors=telerix-halten-$i

[telerix-halten-$i]
type=aor
contact=sip:$registrar
qualify_frequency=20

CONF;
   }
   $ext = $kopf . "\n[sip-in]\n";
   foreach ($nummern as $id => $n)
   {
      $passwort = str_replace(';', '\;', $n['passwort']);
      // Kurze Laufzeit hält die Verbindung durch den Router offen. Nach Fehlern
      // wird unbegrenzt weiter versucht, sonst bliebe die Nummer dauerhaft stumm.
      $sip .= <<<CONF

[telerix-$id]
type=auth
auth_type=userpass
username=$n[benutzer]
password= $passwort

[telerix-$id]
type=registration
transport=telerix-udp
outbound_auth=telerix-$id
server_uri=sip:$n[registrar]
client_uri=sip:$n[benutzer]@$n[registrar]
contact_user=$id
expiration=120
retry_interval=30
forbidden_retry_interval=300
fatal_retry_interval=300
max_retries=1000000
auth_rejection_permanent=no

CONF;
      $ext .= "exten = $id,1,Ringing()\n"
         // Der Stream läuft nur für Anrufer. Beim ersten klingelt es, bis er bereit ist.
         . "same = n,Set(GROUP(telerix)=$n[schleife])\nsame = n,System(/usr/local/bin/telerix-stream warten $n[schleife])\n"
         . "same = n,Answer()\nsame = n,Wait(1)\n";
      if ($n['ansage'])
      {
         $ext .= "same = n,Playback(tx/willkommen-gottesdienst)\nsame = n,Wait(1)\n";
      }
      $ext .= "same = n,MusicOnHold($n[schleife])\nsame = n,Hangup()\n\n";
   }
   tx_schreiben('musiconhold.conf', $moh, 0640);
   tx_schreiben('pjsip.conf', $sip, 0640);
   tx_schreiben('extensions.conf', $ext, 0640);
}

/* ---------- Eingaben prüfen ---------- */

function tx_pruefe_schleifenname($name)
{
   if (!preg_match('/^[a-z0-9_-]{1,40}$/D', $name))
   {
      throw new TelerixFehler('Der Name darf nur a-z, 0-9, - und _ enthalten (höchstens 40 Zeichen).');
   }
   if (in_array($name, ['general', 'default'], true))
   {
      throw new TelerixFehler("Der Name „{$name}“ ist von Asterisk reserviert.");
   }
   return $name;
}

function tx_pruefe_url($url)
{
   $url = trim($url);
   if (!preg_match('~^https?://[^\s/?#]+[!-\~]*$~Di', $url) || strlen($url) > 1000)
   {
      throw new TelerixFehler('Bitte eine vollständige Stream-URL eingeben, die mit http:// oder https:// beginnt.');
   }
   return preg_replace_callback('~^https?~i', function ($m) { return strtolower($m[0]); }, $url);
}

/* Gespeicherte Optionen einer Warteschleife, ergänzt um die Vorgaben */
function tx_optionen($schleife)
{
   $werte = [];
   foreach (TELERIX_OPTIONEN as $option => $o)
   {
      $werte[$option] = (int)($schleife['optionen'][$option] ?? $o[0]);
   }
   return $werte;
}

function tx_pruefe_optionen($eingabe)
{
   $werte = [];
   foreach (TELERIX_OPTIONEN as $option => [$vorgabe, $von, $bis, $text])
   {
      // Nicht angehakte Kästchen schickt der Browser nicht mit
      $wert = trim($eingabe[$option] ?? ($bis === 1 ? '0' : ''));
      if (!preg_match('/^-?[0-9]{1,2}$/D', $wert) || $wert < $von || $wert > $bis)
      {
         throw new TelerixFehler("„{$text}“: Bitte eine ganze Zahl von $von bis $bis eingeben.");
      }
      $werte[$option] = (int)$wert;
   }
   return $werte;
}

/* $alt: bisheriger Eintrag beim Bearbeiten; ein leeres Passwort behält das alte */
function tx_pruefe_nummer($daten, $eingabe, $id = null)
{
   $alt = $id === null ? null : $daten['nummern'][$id];
   $n = [
      'name' => trim($eingabe['name'] ?? ''),
      'benutzer' => trim($eingabe['benutzer'] ?? ''),
      'passwort' => $eingabe['passwort'] ?? '',
      'registrar' => strtolower(trim($eingabe['registrar'] ?? '')),
      'schleife' => $eingabe['schleife'] ?? '',
      'ansage' => !empty($eingabe['ansage']),
      'aktiv' => $alt ? tx_aktiv($alt) : true,
   ];
   if ($n['passwort'] === '' && $alt)
   {
      $n['passwort'] = $alt['passwort'];
   }
   if (!preg_match('/^[^\p{C}]{1,60}$/Du', $n['name']))
   {
      throw new TelerixFehler('Bitte eine Rufnummer oder Bezeichnung eingeben (höchstens 60 Zeichen).');
   }
   if (!preg_match('/^[A-Za-z0-9.+_-]{1,80}$/D', $n['benutzer']))
   {
      throw new TelerixFehler('Die SIP-ID darf nur Buchstaben, Ziffern und . + _ - enthalten.');
   }
   if (!preg_match('/^[!-~]{1,100}$/D', $n['passwort']))
   {
      throw new TelerixFehler('Das SIP-Passwort fehlt oder enthält Leerzeichen, Umlaute oder andere Sonderbuchstaben.');
   }
   if (!preg_match('/^[a-z0-9]([a-z0-9.-]{0,250}[a-z0-9])?(:[0-9]{1,5})?$/D', $n['registrar']))
   {
      throw new TelerixFehler('Bitte einen gültigen Registrar eingeben, z. B. sipgate.de.');
   }
   if (!isset($daten['schleifen'][$n['schleife']]))
   {
      throw new TelerixFehler('Bitte eine vorhandene Warteschleife auswählen.');
   }
   foreach ($daten['nummern'] as $andere => $b)
   {
      if ((string)$andere !== (string)$id && $b['benutzer'] === $n['benutzer'] && $b['registrar'] === $n['registrar'])
      {
         throw new TelerixFehler("Diese SIP-ID ist bereits als „{$b['name']}“ eingetragen.");
      }
   }
   return $n;
}

/* Vergibt eine neue interne Durchwahl (201, 202, ...) */
function tx_neue_id(&$daten)
{
   return (string)$daten['naechste']++;
}

/* ---------- Asterisk ---------- */

/* Liefert die Ausgabezeilen oder null bei Fehler */
function tx_ctl(...$argumente)
{
   $befehl = getenv('TELERIX_CTL') ?: 'sudo -n /usr/local/sbin/telerix-ctl';
   exec($befehl . ' ' . implode(' ', array_map('escapeshellarg', $argumente)) . ' 2>/dev/null', $zeilen, $code);
   return $code === 0 ? $zeilen : null;
}

function tx_dauer($sekunden)
{
   $s = (int)$sekunden;
   if ($s < 60) return "$s s";
   if ($s < 3600) return intdiv($s, 60) . ' min';
   if ($s < 86400) return intdiv($s, 3600) . ' h ' . intdiv($s % 3600, 60) . ' min';
   return intdiv($s, 86400) . ' T ' . intdiv($s % 86400, 3600) . ' h';
}

function tx_anrufer($anzahl)
{
   return $anzahl == 1 ? '1 Zuhörer' : "$anzahl Zuhörer";
}

/* Hochgeladene Nummernliste als [[Name, Nummer], ...] */
function tx_nummernliste()
{
   $eintraege = [];
   foreach (@file('uploads/nummernsammlung.ns', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $zeile)
   {
      $nummer = preg_replace('/[^0-9]/', '', $zeile);
      $name = trim(preg_replace('/[0-9]/', '', $zeile));
      if ($nummer !== '' || $name !== '') $eintraege[] = [$name, $nummer];
   }
   return $eintraege;
}

/*
 * Laufende Anrufe als [eindeutige Kennung => Felder] oder null, wenn Asterisk
 * nicht antwortet. Felder: 0 Kanal, 2 Durchwahl, 5 Anwendung, 7 Rufnummer des Anrufers, 11 Dauer
 */
function tx_kanaele()
{
   exec("sudo asterisk -rx 'core show channels concise' 2>/dev/null", $zeilen, $code);
   if ($code !== 0) return null;
   $kanaele = [];
   foreach ($zeilen as $zeile)
   {
      $f = explode('!', $zeile);
      if (strpos($f[0], 'PJSIP/') === 0) $kanaele[end($f)] = $f;
   }
   return $kanaele;
}

/*
 * Legt einen einzelnen Anrufer auf. Die Kennung gilt nur für diesen einen Anruf,
 * eine veraltete Seite trifft also nie jemand anderen.
 */
function tx_trennen($kennung)
{
   $kanaele = tx_kanaele();
   if ($kanaele === null) throw new TelerixFehler('Asterisk antwortet nicht.');
   if (!isset($kanaele[$kennung])) throw new TelerixFehler('Dieser Anrufer hat schon aufgelegt.');
   exec('sudo asterisk -rx ' . escapeshellarg('channel request hangup ' . $kanaele[$kennung][0]) . ' 2>/dev/null', $aus, $code);
   if ($code !== 0) throw new TelerixFehler('Der Anrufer konnte nicht getrennt werden.');
   // Beim Warten auf den Stream legt Asterisk erst danach auf
   return ($kanaele[$kennung][5] ?? '') === 'System'
      ? 'Bei diesem Anrufer klingelt es noch. Er wird spätestens in 15 Sekunden getrennt.' : 'Anrufer getrennt.';
}

/*
 * Aktuelle Anrufer je Zielrufnummer:
 * [Durchwahl => ['name', 'schleife', 'anrufer' => [[Name oder Nummer, Sekunden, Kennung, HD], ...]]]
 * oder null, wenn Asterisk nicht antwortet.
 */
function tx_anrufer_gruppen()
{
   $kanaele = tx_kanaele();
   if ($kanaele === null) return null;
   $gruppen = $ruhend = [];
   foreach (tx_laden()['nummern'] as $id => $n)
   {
      $gruppe = ['name' => $n['name'], 'schleife' => $n['schleife'], 'anrufer' => []];
      // Deaktivierte nur zeigen, solange dort noch ein Anruf läuft
      if (tx_aktiv($n)) $gruppen[$id] = $gruppe;
      else $ruhend[$id] = $gruppe;
   }
   // Anrufe mit G.722 (HD-Telefonie): dort steht der Kanal ohne "PJSIP/"
   $hd = [];
   exec("sudo asterisk -rx 'pjsip show channelstats' 2>/dev/null", $zeilen);
   foreach ($zeilen as $zeile)
   {
      if (preg_match('/(\S+-[0-9a-f]{8})\s+\S+\s+g722\s/', $zeile, $t)) $hd["PJSIP/$t[1]"] = true;
   }
   $namen = [];
   foreach (tx_nummernliste() as [$name, $nummer])
   {
      if ($name !== '' && $nummer !== '') $namen += ["n$nummer" => $name];
   }
   foreach ($kanaele as $kennung => $f)
   {
      $id = $f[2] ?? '';
      if (!isset($gruppen[$id]) && isset($ruhend[$id])) $gruppen[$id] = $ruhend[$id];
      // Inzwischen gelöschte Rufnummer, deren Anruf noch läuft
      if (!isset($gruppen[$id])) $gruppen[$id = 'andere'] = $gruppen['andere'] ?? ['name' => 'Andere', 'schleife' => '', 'anrufer' => []];
      $nummer = $f[7] ?? '';
      $text = $nummer === '' || strtolower($nummer) === 'anonymous' ? 'Unterdrückte Rufnummer' : ($namen["n$nummer"] ?? $nummer);
      $gruppen[$id]['anrufer'][] = [$text, (int)($f[11] ?? 0), $kennung, isset($hd[$f[0]])];
   }
   return $gruppen;
}

/* Anzeigetexte: ['schleifen'|'nummern' => [id => [text, art, zuhoerer]]], art: ok|aus|fehler */
function tx_status($daten)
{
   $zeilen = tx_ctl('status');
   $laeuft = $gestoert = $reg = $proSchleife = $proNummer = [];
   $asterisk = false;
   foreach ($zeilen ?? [] as $zeile)
   {
      $f = explode("\t", $zeile);
      switch ($f[0])
      {
         case 'ASTERISK': $asterisk = $f[1] === 'up'; break;
         case 'STREAM': $laeuft[$f[1]] = $f[2]; break;
         case 'FEHLER': $gestoert[$f[1]] = true; break;
         case 'REG': $reg[$f[1]] = $f[2]; break;
         case 'CALL':
            $proNummer[$f[1]] = ($proNummer[$f[1]] ?? 0) + 1;
            $proSchleife[$f[2]] = ($proSchleife[$f[2]] ?? 0) + 1;
            break;
      }
   }
   $aus = ['schleifen' => [], 'nummern' => []];
   foreach ($daten['schleifen'] as $name => $s)
   {
      if ($zeilen === null) [$text, $art] = ['kein Zugriff', 'fehler'];
      elseif (!$asterisk) [$text, $art] = ['Asterisk aus', 'fehler'];
      elseif (isset($gestoert[$name])) [$text, $art] = ['Stream nicht erreichbar', 'fehler'];
      elseif (isset($laeuft[$name])) [$text, $art] = ['läuft seit ' . tx_dauer($laeuft[$name]), 'ok'];
      else [$text, $art] = ['wartet auf Anrufer', 'aus'];
      $aus['schleifen'][$name] = [
         $text, $art,
         tx_anrufer($proSchleife[$name] ?? 0)];
   }
   foreach ($daten['nummern'] as $id => $n)
   {
      $z = $reg[$id] ?? '';
      if ($zeilen === null) $text = ['kein Zugriff', 'fehler'];
      elseif (!tx_aktiv($n)) $text = ['deaktiviert', 'aus'];
      elseif (!$asterisk) $text = ['Asterisk aus', 'fehler'];
      elseif ($z === 'Registered') $text = ['angemeldet', 'ok'];
      elseif ($z === 'Rejected') $text = ['fehlgeschlagen', 'fehler'];
      else $text = ['nicht angemeldet', 'aus'];
      $aus['nummern'][$id] = [$text[0], $text[1], tx_anrufer($proNummer[$id] ?? 0)];
   }
   return $aus;
}

/* ---------- Formulare ---------- */

function tx_token()
{
   if (empty($_SESSION['token']))
   {
      $_SESSION['token'] = bin2hex(random_bytes(16));
   }
   return $_SESSION['token'];
}

function tx_formular($aktion, $id = null)
{
   return '<input type="hidden" name="token" value="' . h(tx_token()) . '">'
      . '<input type="hidden" name="aktion" value="' . h($aktion) . '">'
      . ($id === null ? '' : '<input type="hidden" name="id" value="' . h($id) . '">');
}

/*
 * Führt bei POST die passende Aktion aus und leitet danach auf die Seite
 * zurück, damit Neuladen nichts doppelt ausführt. Liefert bei GET die Meldung
 * der letzten Aktion: [text, istFehler, eingaben] oder null.
 */
function tx_verarbeiten($seite, $aktionen)
{
   if ($_SERVER['REQUEST_METHOD'] !== 'POST')
   {
      $meldung = $_SESSION['meldung'] ?? null;
      unset($_SESSION['meldung']);
      return $meldung;
   }
   $p = array_filter($_POST, 'is_string');
   try
   {
      if (!hash_equals(tx_token(), $p['token'] ?? ''))
      {
         throw new TelerixFehler('Die Sitzung ist abgelaufen. Bitte noch einmal versuchen.');
      }
      if (!isset($aktionen[$p['aktion'] ?? '']))
      {
         throw new TelerixFehler('Unbekannte Aktion.');
      }
      $_SESSION['meldung'] = [$aktionen[$p['aktion']]($p), false, []];
   }
   catch (TelerixFehler $e)
   {
      // Passwörter nie in der Sitzung ablegen
      $p = array_filter($p, function ($feld) { return $feld !== 'token' && strpos($feld, 'passwort') !== 0; }, ARRAY_FILTER_USE_KEY);
      $_SESSION['meldung'] = [$e->getMessage(), true, $p];
   }
   header("Location: $seite", true, 303);
   exit();
}

/* Hängt einen Hinweis an, wenn Asterisk die Änderung nicht übernehmen konnte */
function tx_mit_reload($text, ...$befehle)
{
   foreach ($befehle as $b)
   {
      if (tx_ctl(...(array)$b) === null)
      {
         return $text . (tx_ctl('status') === null
            ? ' Das Webinterface darf Asterisk aber nicht steuern. Bitte Update.sh ausführen.'
            : ' Asterisk konnte die Änderung aber nicht übernehmen. Läuft der Dienst?');
      }
   }
   return $text;
}

/* Zeigt die Meldung aus tx_verarbeiten() oder tx_zurueck() */
function tx_meldung($meldung)
{
   if ($meldung)
   {
      echo '<p class="tx-meldung' . ($meldung[1] ? ' tx-meldung-fehler' : '') . '" role="status">' . h($meldung[0]) . "</p>\n";
   }
}

function tx_pille($bereich, $id, $status)
{
   return '<span class="tx-pille tx-' . h($status[1]) . '" data-status="' . h("$bereich/$id") . '">' . h($status[0]) . '</span>';
}

function tx_zuhoerer($bereich, $id, $status)
{
   return '<span data-zuhoerer="' . h("$bereich/$id") . '">' . h($status[2]) . '</span>';
}
