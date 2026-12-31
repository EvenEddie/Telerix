<?php
require('lib/aktion.php');
exec('./asterisk_restart.sh', $aus, $code);
tx_zurueck('start.php', $code === 0 ? 'Asterisk startet neu. Die Rufnummern sind in etwa 30 Sekunden wieder angemeldet.' : 'Asterisk konnte nicht neu gestartet werden.', $code !== 0);
