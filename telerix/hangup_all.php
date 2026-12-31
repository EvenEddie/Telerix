<?php
require('lib/aktion.php');
exec('./hangup_all.sh', $aus, $code);
tx_zurueck('start.php', $code === 0 ? 'Alle Anrufer wurden aufgelegt.' : 'Die Anrufer konnten nicht aufgelegt werden.', $code !== 0);
