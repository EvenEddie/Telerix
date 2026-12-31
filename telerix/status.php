<?php
/* Liefert den Zustand für telerix.js */
session_start(['read_and_close' => true]);
header('Content-Type: application/json');
if (($_SESSION['status'] ?? '') !== 'logged in')
{
   http_response_code(403);
   exit('{}');
}
require_once('lib/telerix.php');
try { echo json_encode(tx_status(tx_laden())); }
catch (TelerixFehler $e) { http_response_code(500); echo '{}'; }
