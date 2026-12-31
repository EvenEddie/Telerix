<?php
/*
 * Übernimmt den bisherigen einzelnen Stream und das bisherige SIP-Konto.
 * Aufruf nur über die Kommandozeile: php import.php stream.sh sip.conf
 */
if (PHP_SAPI !== 'cli')
{
   http_response_code(404);
   exit();
}
require __DIR__ . '/telerix.php';

try
{
   $stream = (string)@file_get_contents($argv[1]);
   $sip = (string)@file_get_contents($argv[2]);
   tx_aendern(function (&$daten) use ($stream, $sip)
   {
      // Was sich nicht übernehmen lässt, wird gemeldet; das alte Konto steht
      // danach weiter in sip.conf.vor-telerix
      if (preg_match('/^streamurl="?([^"\n]+)"?/m', $stream, $m))
      {
         $url = trim($m[1]);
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
      if (preg_match('~^register=([^:\n]+):([^\n]+)@([^@/\n]+)/200~m', $sip, $m)
         && [$m[1], $m[2], $m[3]] !== ['user', 'passwort', 'registrar'])
      {
         try
         {
            $n = tx_pruefe_nummer($daten, ['name' => $m[1], 'benutzer' => $m[1], 'passwort' => $m[2],
               'registrar' => $m[3], 'schleife' => 'stream', 'ansage' => '1']);
            $daten['nummern'][tx_neue_id($daten)] = $n;
            echo "SIP-Konto $m[1] als Rufnummer übernommen.\n";
         }
         catch (TelerixFehler $e)
         {
            echo "HINWEIS: SIP-Konto $m[1] nicht übernommen, bitte im Webinterface anlegen. {$e->getMessage()}\n";
         }
      }
   });
}
catch (TelerixFehler $e)
{
   fwrite(STDERR, $e->getMessage() . "\n");
   exit(1);
}
