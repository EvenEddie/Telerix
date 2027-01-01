# Telerix
Ein Telefonstreaming-System auf Basis von Asterisk

**Hinweis: Auf keinen Fall die aktuelle Version auf einem öffentlich erreichbaren Server installieren! Diese Version ist nur zum Betrieb in einer virtuellen Maschine oder im privaten lokalen Netzwerk gedacht!**

## Warum Telerix?
Telerix ist eine Zusammensetzung aus dem Wort Telefon und dem Wort Asterisk, wobei letztgenanntes durch die ähnlichkeit versehentlich bereits öfters Asterix genannt wurde. Asterisk bildet die Basis dieses Systems und wird deshalb auch im Namen angedeutet.

## Wozu Telerix?
Telerix soll eine einfache Lösung bieten, IceCast-Streams z.B von einem Gottesdienst für viele Telefonzuhörer zugänglich zu machen.

## Installation

* Ubuntu Server 22.04 LTS oder neuer (Die Installation nutzt die jeweilige Standard-PHP-Version der Distribution.)

1. Software zum herunterladen und entpacken mit folgendem Befehl im Terminal installieren:
   ```sh
   sudo apt install unzip wget
   ```

2. Das Repository mit folgendem Befehl herunterladen:

   ```sh
   sudo wget https://github.com/beni1993/Telerix/archive/master.zip
   ```

3. Die heruntergeladene Zip-Datei entpacken:
   ```sh
   sudo unzip master.zip
   ```

4. Die Ausführung der Skripts in dem entpackten Ordner erlauben:
   ```sh
   sudo chmod 777 -R ./Telerix-master
   ```
5. Den entpackten Ordner öffnen:
   ```sh
   cd Telerix-master
   ```
6. Installation starten: 
   ```sh
   sudo ./Install.sh
   ```
7. Alle weitere Schritte zur Konfiguration beschreibt die Installation.

## Betrieb in einem Proxmox-LXC-Container

* Ein unprivilegierter Container mit Ubuntu 22.04, 24.04 oder 26.04 reicht aus. Unter *Optionen → Features* `nesting` einschalten, das braucht das systemd aktueller Ubuntu-Versionen.
* Die SIP-Anbindung nutzt PJSIP und läuft damit auch mit Asterisk 21 und neuer. Das frühere `chan_sip` wird bei der Einrichtung abgeschaltet.
* Hinter einem Router erkennt Telerix die öffentliche Adresse selbst (über den SIP-Anbieter, ersatzweise über STUN, z. B. `stun.sipgate.net`) und prüft sie alle 5 Minuten. Auch ein vom Router geänderter Port wird erkannt. Enden Anrufe trotzdem nach etwa 30 Sekunden, zeigt `telerix-ctl nat`, was erkannt wurde, und `telerix-ctl test` wertet einen Anruf aus.
* Kommt die Bestätigung des Anbieters laut `telerix-ctl test` nicht an, UDP 5060 und UDP 10000-20000 bis zum Container weiterleiten, bei doppeltem NAT auf beiden Stufen, am besten nur für die Adressen des Anbieters. In OPNsense zusätzlich den Port festhalten: *Firewall → NAT → Source NAT* (früher *Outbound*), Modus *Hybrid*, Regel für die Container-IP, UDP, Quellport 5060, *Static-port* an.
* Dem Container eine feste IP-Adresse geben. Bei eingeschalteter Proxmox-Firewall TCP 80 (Webinterface), UDP 5060 (SIP) und UDP 10000-20000 (RTP) nur soweit nötig freigeben.
* Vor der Installation in der Container-Konsole als root:
  ```sh
  apt update && apt install -y sudo curl wget unzip git
  ```
* "Anlage neu starten" und "Anlage herunterfahren" im Webinterface betreffen nur den Container, nicht den Proxmox-Host.

## Mehrere Rufnummern und Warteschleifen

* **Warteschleifen:** je Stream eine Schleife (MP3, AAC, Ogg usw. über http/https). "Zurücksetzen" startet nur diese eine Schleife neu. Ein Stream läuft nur, solange jemand zuhört; beim ersten Anrufer klingelt es, bis der Puffer gefüllt ist. Die Übersicht kennzeichnet Anrufer mit HD-Telefonie (G.722, 16 kHz); ob HD möglich ist, hängt von Anbieter und Telefon des Anrufers ab. Mit "Auch ohne Anrufer weiterlaufen lassen" läuft er dauerhaft. Unter "ffmpeg-Optionen" lassen sich Puffer, Lautstärke, automatische Angleichung, Telefonfilter und die Wartezeit bis zum Neuverbinden einstellen.
* **Rufnummern:** beliebig viele SIP-Konten, jedes mit eigener Warteschleife und wahlweise mit Begrüßung. Einzelne Rufnummern lassen sich deaktivieren, ohne sie zu löschen.

Die Daten liegen in `/var/lib/telerix`. `Update.sh` richtet die Funktion auf bestehenden Anlagen ein und übernimmt den bisherigen Stream und das bisherige SIP-Konto. Die alten Asterisk-Dateien bleiben als `/etc/asterisk/*.vor-telerix` erhalten. Beim ersten Update auf PJSIP startet Asterisk einmal neu, laufende Anrufe werden dabei getrennt. Interne Telefone stehen jetzt in `/etc/asterisk/pjsip_intern.conf`; Telefon 6001 wird übernommen, weitere eigene Einträge aus `sip.conf` müssen dort neu angelegt werden.

# Alternative Installationsvariante (setzt git vorraus):

1. Repository clonen
   ```sh
   git clone https://github.com/beni1993/Telerix.git
   ```

2. Repository Ordner öffnen
   ```sh
   cd Telerix
   ```

3. Installation ausführen
   ```sh
   sudo ./Install.sh
   ```

4. Alle weiteren Schritte zur Konfiguration beschreibt die Installation.
