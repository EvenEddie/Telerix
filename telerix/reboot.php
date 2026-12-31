<?php
require('lib/aktion.php');
exec('sudo shutdown now --reboot', $aus, $code);
tx_zurueck('start.php', $code === 0 ? 'Die Anlage startet neu.' : 'Die Anlage konnte nicht neu gestartet werden.', $code !== 0);
