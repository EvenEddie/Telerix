<?php
$key = '';
@include('./nopassword.php');
if ($key === 'NO_PASSWORD_REQUIRED')
{
   if (session_status() !== PHP_SESSION_ACTIVE) session_start();
   $_SESSION['status'] = 'logged in';
   include('./start.php');
   exit;
}
include('./layout/kopf.php');
?>
<main class="tx tx-anmeldung">
<h1>TELERIX</h1>
<?php if (!empty($login_fehler)): ?>
<p class="tx-meldung tx-meldung-fehler" role="alert">Benutzername oder Passwort ist falsch.</p>
<?php endif ?>
<section class="tx-karte">
   <h2>Anmelden</h2>
   <form action="login.php" method="post">
      <label>Benutzername<input name="tuser" required autofocus autocapitalize="none" autocomplete="username"></label>
      <label>Passwort<input type="password" name="tpass" required autocomplete="current-password"></label>
      <button class="tx-knopf tx-haupt">Anmelden</button>
   </form>
</section>
</main>
<?php include('./layout/footer.php'); ?>
