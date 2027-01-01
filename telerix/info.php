<?php
require('checklogin.php');
require_once('lib/telerix.php');
$system = @parse_ini_file('/etc/os-release')['PRETTY_NAME'] ?? 'unbekannt';
$asterisk = preg_match('/^[^~]+/', (string)exec('asterisk -V 2>/dev/null'), $m) ? $m[0] : 'unbekannt';
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Informationen</h1>
<p class="tx-meldung">Diese Version ist nur für den Betrieb im lokalen Netzwerk gedacht.</p>
<section class="tx-karte">
   <h2>Version</h2>
   <div class="tx-tabelle">
   <table>
      <tr><th>Telerix</th><td><?= TELERIX_VERSION ?></td></tr>
      <tr><th>Asterisk</th><td><?= h($asterisk) ?></td></tr>
      <tr><th>Betriebssystem</th><td><?= h($system) ?></td></tr>
      <tr><th>Datum</th><td><?= TELERIX_STAND ?></td></tr>
      <tr><th>Grundlage</th><td>Telerix 0.02 von Benjamin Hedert, 15. April 2020</td></tr>
      <tr><th>Webinterface-Lizenz</th><td>zlib</td></tr>
   </table>
   </div>
</section>
<section class="tx-karte">
   <h2>Dank</h2>
   <p>Dankeschön für die Unterstützung an Edgar W, Martin G, Eduard D, Alex J, Daniel L und Viktor B.</p>
</section>
<section class="tx-karte" lang="en">
   <h2>Copyright (c) 2020 Benjamin Hedert</h2>
   <p>This software is provided 'as-is', without any express or implied warranty. In no event will the authors be held liable for any damages arising from the use of this software.</p>
   <p>Permission is granted to anyone to use this software for any purpose, including commercial applications, and to alter it and redistribute it freely, subject to the following restrictions:</p>
   <p>1) The origin of this software must not be misrepresented; you must not claim that you wrote the original software. If you use this software in a product, an acknowledgment in the product documentation would be appreciated but is not required.</p>
   <p>2) Altered source versions must be plainly marked as such, and must not be misrepresented as being the original software.</p>
   <p>3) This notice may not be removed or altered from any source distribution.</p>
</section>
</main>
<?php include('./layout/footer.php'); ?>
