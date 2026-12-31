<?php
/*
 * Übernimmt bei der ersten Einrichtung einen Stream und ein SIP-Konto und
 * erzeugt die Asterisk-Dateien. Aufruf nur über die Kommandozeile:
 *   php import.php --neu STREAM SIP-ID PASSWORT REGISTRAR
 *   php import.php --alt stream.sh sip.conf    (bisherige Einzelkonfiguration)
 */
if (PHP_SAPI !== 'cli')
{
   http_response_code(404);
   exit();
}
require __DIR__ . '/telerix.php';

try
{
   $url = $konto = null;
   if ($argv[1] === '--neu')
   {
      $url = trim($argv[2]);
      if ($argv[3] !== '') $konto = [$argv[3], $argv[4], $argv[5]];
   }
   else
   {
      if (preg_match('/^streamurl="?([^"\n]+)"?/m', (string)@file_get_contents($argv[2]), $m))
      {
         $url = trim($m[1]);
      }
      if (preg_match('~^register=([^:\n]+):([^\n]+)@([^@/\n]+)/200~m', (string)@file_get_contents($argv[3]), $m)
         && [$m[1], $m[2], $m[3]] !== ['user', 'passwort', 'registrar'])
      {
         $konto = [$m[1], $m[2], $m[3]];
      }
   }
   $vorhanden = is_file(TELERIX_DATA . '/config.json');
   tx_aendern(function (&$daten) use ($url, $konto, $vorhanden)
   {
      if ($vorhanden)
      {
         echo "Vorhandene Warteschleifen und Rufnummern bleiben unverändert.\n";
         return;
      }
      // Was sich nicht übernehmen lässt, wird gemeldet
      if ($url)
      {
         // Bisher wurden auch Adressen ohne http:// akzeptiert
         if (strpos($url, '://') === false) $url = "http://$url";
         try
         {
            $daten['schleifen']['stream'] = ['url' => tx_pruefe_url($url)];
            echo "Stream als Warteschleife \"stream\" übernommen.\n";
         }
         catch (TelerixFehler $e)
         {
            echo "HINWEIS: Stream nicht übernommen, bitte im Webinterface anlegen. {$e->getMessage()}\n";
         }
      }
      if ($konto)
      {
         try
         {
            $n = tx_pruefe_nummer($daten, ['name' => $konto[0], 'benutzer' => $konto[0], 'passwort' => $konto[1],
               'registrar' => $konto[2], 'schleife' => 'stream', 'ansage' => '1']);
            $daten['nummern'][tx_neue_id($daten)] = $n;
            echo "SIP-Konto $konto[0] als Rufnummer übernommen.\n";
         }
         catch (TelerixFehler $e)
         {
            echo "HINWEIS: SIP-Konto $konto[0] nicht übernommen, bitte im Webinterface anlegen. {$e->getMessage()}\n";
         }
      }
   });
}
catch (TelerixFehler $e)
{
   fwrite(STDERR, $e->getMessage() . "\n");
   exit(1);
}
