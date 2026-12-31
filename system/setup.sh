#!/bin/bash
# Systemteil der Warteschleifen/Rufnummern. Wird von Install.sh und Update.sh
# (als root, aus dem Repository-Ordner) eingebunden.

# Aufruf: setup_warteschleifen [STREAM SIP-ID PASSWORT REGISTRAR]
function setup_warteschleifen()
{
echo "Installiere ffmpeg"
apt install ffmpeg -y

echo "Richte Warteschleifen und Rufnummern ein"
install -m 755 -o root -g root ./system/telerix-stream /usr/local/bin/telerix-stream
install -m 755 -o root -g root ./system/telerix-ctl /usr/local/sbin/telerix-ctl

# Läuft als root und liegt deshalb außerhalb des Webverzeichnisses
install -d -m 755 /usr/local/lib/telerix
install -m 644 -o root -g root ./system/nat.php ./system/anruftest.php /usr/local/lib/telerix/
install -m 644 -o root -g root ./system/telerix-nat.service ./system/telerix-nat.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable telerix-nat.timer
systemctl restart telerix-nat.timer

# Der Webserver schreibt, Asterisk (Gruppe) liest mit
install -d -m 2750 -o www-data -g asterisk /var/lib/telerix /var/lib/telerix/streams

local rule
rule=$(mktemp)
echo "www-data ALL = (root) NOPASSWD: /usr/local/sbin/telerix-ctl" > "$rule"
if visudo -cqf "$rule"
then
   install -m 440 -o root -g root "$rule" /etc/sudoers.d/telerix
fi
rm -f "$rule"

erlaube_apache_sudo

# Übernimmt beim ersten Mal die Zugangsdaten: die bei der Installation
# eingegebenen oder die aus den alten Asterisk-Dateien. Sonst werden nur die
# Asterisk-Dateien neu erzeugt. Muss vor dem Anpassen der Dateien laufen.
local quelle=(--alt /etc/asterisk/stream.sh /etc/asterisk/sip.conf)
[ -n "$1" ] && quelle=(--neu "$@")
if ! php /var/www/html/lib/import.php "${quelle[@]}"
then
   echo "FEHLER: Einrichtung fehlgeschlagen, Asterisk-Dateien bleiben unverändert."
   return 1
fi
rm -f /var/lib/telerix/sip_register.conf
chown -R www-data:asterisk /var/lib/telerix
php /usr/local/lib/telerix/nat.php
setup_internes_telefon /etc/asterisk
patch_asterisk_files /etc/asterisk
}

# Ab Ubuntu 26.04 sperrt der Apache-Dienst den Zugriff auf /etc/sudoers und
# Teile von /proc. Das Webinterface braucht beides, um Asterisk zu steuern.
# Nur diese Sperren werden aufgehoben, alle anderen bleiben bestehen.
function erlaube_apache_sudo()
{
local unit=/usr/lib/systemd/system/apache2.service
local ziel=/etc/systemd/system/apache2.service.d/telerix.conf
grep -q '^InaccessiblePaths=.*sudoers' "$unit" 2>/dev/null || return 0

mkdir -p "${ziel%/*}"
{
   echo "# Erzeugt durch TELERIX, siehe system/setup.sh"
   echo "[Service]"
   echo "ProcSubset=all"
   echo "InaccessiblePaths="
   grep '^InaccessiblePaths=' "$unit" | grep -v sudoers
} > "$ziel.neu"
if cmp -s "$ziel.neu" "$ziel"
then
   rm "$ziel.neu"
   return 0
fi
mv "$ziel.neu" "$ziel"
echo "Erlaube dem Webinterface die Steuerung von Asterisk"
systemctl daemon-reload
systemctl restart apache2
}

# Übernimmt das interne Telefon 6001 mit seinem bisherigen Passwort aus sip.conf
function setup_internes_telefon()
{
local dir="$1" passwort weitere
if [ ! -f "$dir/pjsip_intern.conf" ]
then
   cp ./asterisk_scripts/pjsip_intern.conf "$dir/"
fi
if [ -f "$dir/sip.conf" ] && ! grep -q '^noload *=>* *chan_sip.so' "$dir/modules.conf"
then
   passwort=$(awk -F= '/^\[/ {drin = ($0 ~ /^\[6001\]/)} drin && /^secret *=/ {sub(/^[^=]*=>? */, ""); print; exit}' "$dir/sip.conf")
   if [ -n "$passwort" ]
   then
      NEU="$passwort" awk '/^password=/ {print "password=" ENVIRON["NEU"]; next} {print}' \
         "$dir/pjsip_intern.conf" > "$dir/pjsip_intern.conf.neu"
      cat "$dir/pjsip_intern.conf.neu" > "$dir/pjsip_intern.conf"
      rm "$dir/pjsip_intern.conf.neu"
   fi
   weitere=$(grep -oE '^\[[^]]+\]' "$dir/sip.conf" | grep -vxE '\[(general|authentication|6001)\]' | tr '\n' ' ')
   if [ -n "$weitere" ]
   then
      echo "HINWEIS: Eigene Einträge in sip.conf werden nicht mehr verwendet: $weitere"
      echo "         Bitte in $dir/pjsip_intern.conf neu anlegen."
   fi
fi
}

# Bindet die erzeugten Dateien ein. Eigene Einträge des Nutzers bleiben stehen.
function patch_asterisk_files()
{
local dir="$1" datei
for datei in pjsip.conf musiconhold.conf extensions.conf
do
   if ! grep -q '/var/lib/telerix/' "$dir/$datei"
   then
      cp -p "$dir/$datei" "$dir/$datei.vor-telerix"
      # Die alte Schleife [stream] kommt jetzt aus der erzeugten Datei
      if [ "$datei" == "musiconhold.conf" ]
      then
         sed -i '/^\[stream\]/,/^application=\/etc\/asterisk\/stream\.sh/d' "$dir/$datei"
      fi
      printf '\n#tryinclude /var/lib/telerix/%s\n' "$datei" >> "$dir/$datei"
      if [ "$datei" == "pjsip.conf" ]
      then
         echo '#tryinclude pjsip_intern.conf' >> "$dir/$datei"
      fi
   fi
done

# chan_sip (bis Asterisk 20) würde PJSIP den Port 5060 wegnehmen
if ! grep -q '^noload *=>* *chan_sip.so' "$dir/modules.conf"
then
   cp -p "$dir/modules.conf" "$dir/modules.conf.vor-telerix"
   sed -i -e '/^\(load\|require\|preload\).*chan_sip\.so/d' \
      -e '/^noload.*\(chan\|res\)_pjsip.*\.so/d' \
      -e '0,/^\[modules\]/s//[modules]\nnoload => chan_sip.so/' "$dir/modules.conf"
   asterisk_neustart="ja"
fi
}
