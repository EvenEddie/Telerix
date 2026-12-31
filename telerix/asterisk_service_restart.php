<?php
require('lib/aktion.php');
exec('./asterisk_service_restart.sh', $aus, $code);
tx_zurueck('start.php', $code === 0 ? 'Der Asterisk-Dienst wurde neu gestartet. Die Rufnummern sind in etwa 30 Sekunden wieder angemeldet.' : 'Der Asterisk-Dienst konnte nicht neu gestartet werden.', $code !== 0);
