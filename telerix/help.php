<?php
require('checklogin.php');
include('./layout/navbar.php');
?>
<main class="tx">
<h1>Hilfe</h1>
<details class="tx-karte">
   <summary>Wie richte ich mehrere Rufnummern und Warteschleifen ein?</summary>
   <p>Lege unter <a href="warteschleifen.php">Warteschleifen</a> für jeden Stream eine Schleife an. Trage danach unter <a href="rufnummern.php">Rufnummern</a> jedes SIP-Konto ein und wähle aus, welche Schleife die Anrufer hören.</p>
   <p>Jede SIP-ID darf nur in einer Anlage eingetragen sein. Nehmen zwei Anlagen dieselbe Nummer an, ist der Ton mal da und mal nicht.</p>
</details>
<details class="tx-karte">
   <summary>Was bedeuten die Zustände?</summary>
   <p>„fehlgeschlagen“ bei einer Rufnummer heißt, dass der Anbieter SIP-ID oder Passwort nicht akzeptiert oder unter dem eingetragenen Registrar nicht antwortet.</p>
   <p>„wartet auf Anrufer“ bei einer Warteschleife ist normal: Der Stream läuft nur, solange jemand zuhört. „Stream nicht erreichbar“ heißt, dass die Stream-URL keinen Ton liefert.</p>
</details>
<details class="tx-karte">
   <summary>Was tun, wenn der Ton aussetzt oder der Anruf abbricht?</summary>
   <p>Setzt der Ton aus, stelle bei der Warteschleife unter „ffmpeg-Optionen“ einen größeren Puffer ein.</p>
   <p>Bricht der Anruf ab, starte auf der Anlage diesen Befehl als root und ruf dann an. Er zeigt, wer den Anruf beendet und warum:</p>
   <pre class="tx-code">telerix-ctl test</pre>
</details>
<details class="tx-karte">
   <summary>Auf welchen Plattformen läuft TELERIX?</summary>
   <p>Auf Ubuntu ab 22.04 LTS, auch in einem Proxmox-LXC-Container.</p>
</details>
<details class="tx-karte">
   <summary>Wie installiere oder aktualisiere ich TELERIX?</summary>
   <p>Installation, als root:</p>
   <pre class="tx-code">apt update && apt install -y sudo curl git
git clone https://github.com/EvenEddie/Telerix.git
cd Telerix && ./Install.sh</pre>
   <p>Aktualisieren, im selben Ordner:</p>
   <pre class="tx-code">git pull && ./Update.sh</pre>
</details>
<details class="tx-karte">
   <summary>Wie kann ich zur Weiterentwicklung beitragen?</summary>
   <p>Wenn du C, PHP oder Bash programmierst oder dich mit Asterisk, HTML oder CSS auskennst, kannst du dich im öffentlichen Repository beteiligen: <a href="https://github.com/EvenEddie/Telerix" target="_blank" rel="noopener">github.com/EvenEddie/Telerix</a>. Das ursprüngliche Projekt stammt von <a href="https://github.com/beni1993" target="_blank" rel="noopener">github.com/beni1993</a>.</p>
</details>
</main>
<?php include('./layout/footer.php'); ?>
