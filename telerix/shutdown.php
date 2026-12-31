<?php
require('lib/aktion.php');
$code = 1; // Install.sh entfernt auf Wunsch die nächste Zeile
exec('sudo shutdown now -f -h -P', $aus, $code);
tx_zurueck('start.php', $code === 0 ? 'Die Anlage wird heruntergefahren.' : 'Herunterfahren ist nicht möglich oder wurde bei der Installation abgeschaltet.', $code !== 0);
