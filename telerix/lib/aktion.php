<?php
/*
 * Für die Knöpfe der Übersicht: jede Datei führt genau einen Befehl aus.
 * Nur per Formular mit gültigem Token, damit weder ein Link noch erneutes
 * Laden der Seite die Anlage neu startet.
 */
require(__DIR__ . '/../checklogin.php');
require_once(__DIR__ . '/telerix.php');

function tx_zurueck($seite, $text, $fehler = false)
{
   $_SESSION['meldung'] = [$text, $fehler, []];
   header("Location: $seite", true, 303);
   exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(tx_token(), (string)($_POST['token'] ?? '')))
{
   tx_zurueck('start.php', 'Bitte den Knopf auf dieser Seite benutzen.', true);
}
