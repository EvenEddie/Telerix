<?php
require('lib/aktion.php');
$code = 0;
foreach (glob('uploads/*') as $datei)
{
   if (!@unlink($datei)) $code = 1;
}
tx_zurueck('settings.php', $code === 0 ? 'Die Nummernliste wurde gelöscht.' : 'Die Nummernliste konnte nicht vollständig gelöscht werden.', $code !== 0);
