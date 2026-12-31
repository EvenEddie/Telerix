<?php
include('userdata.php');
$benutzer = $_POST['tuser'] ?? '';
$passwort = $_POST['tpass'] ?? '';

if (is_string($benutzer) && is_string($passwort) && $benutzer === $requser && password_verify($passwort, $reqpass))
{
   session_start();
   session_regenerate_id(true);
   $_SESSION['status'] = 'logged in';
   header('Location: start.php', true, 303);
   exit;
}
$login_fehler = $_SERVER['REQUEST_METHOD'] === 'POST';
include('index.php');
