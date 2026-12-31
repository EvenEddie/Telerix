#!/bin/bash
# Systemteil der Warteschleifen/Rufnummern. Wird von Install.sh und Update.sh
# (als root, aus dem Repository-Ordner) eingebunden.

function setup_warteschleifen()
{
echo "Installiere ffmpeg"
apt install ffmpeg -y

echo "Richte Warteschleifen und Rufnummern ein"
install -m 755 -o root -g root ./system/telerix-stream /usr/local/bin/telerix-stream
install -m 755 -o root -g root ./system/telerix-ctl /usr/local/sbin/telerix-ctl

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

# Zugangsdaten einmalig in die neue Verwaltung übernehmen (muss vor dem
# Anpassen der Dateien laufen). Danach nichts mehr tun.
if [ ! -f /var/lib/telerix/config.json ]
then
   if ! php /var/www/html/lib/import.php /etc/asterisk/stream.sh /etc/asterisk/sip.conf
   then
      echo "FEHLER: Übernahme fehlgeschlagen, Asterisk-Dateien bleiben unverändert."
      return 1
   fi
   chown -R www-data:asterisk /var/lib/telerix
fi
patch_asterisk_files /etc/asterisk
}

# Bindet die erzeugten Dateien ein. Eigene Einträge des Nutzers bleiben stehen.
function patch_asterisk_files()
{
local dir="$1" datei
for datei in sip.conf musiconhold.conf extensions.conf
do
   if ! grep -q '/var/lib/telerix/' "$dir/$datei"
   then
      cp -p "$dir/$datei" "$dir/$datei.vor-telerix"
      case "$datei" in
         # Muss innerhalb von [general] stehen: ersetzt die alte Zeile 10
         sip.conf)
            if sed -n '10p' "$dir/$datei" | grep -q '^register='
            then
               sed -i '10c #tryinclude /var/lib/telerix/sip_register.conf' "$dir/$datei"
            else
               sed -i '0,/^\[general\]/s//[general]\n#tryinclude \/var\/lib\/telerix\/sip_register.conf/' "$dir/$datei"
            fi ;;
         # Die alte Schleife [stream] kommt jetzt aus der erzeugten Datei
         musiconhold.conf)
            sed -i '/^\[stream\]/,/^application=\/etc\/asterisk\/stream\.sh/d' "$dir/$datei"
            printf '\n#tryinclude /var/lib/telerix/musiconhold.conf\n' >> "$dir/$datei" ;;
         extensions.conf)
            printf '\n#tryinclude /var/lib/telerix/extensions.conf\n' >> "$dir/$datei" ;;
      esac
   fi
done
}
