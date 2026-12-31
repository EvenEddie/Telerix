#!/bin/bash
# Listet die Rufnummern aller aktuellen Anrufer als <li>-Einträge auf
sicher() { sed 's/&/\&amp;/g; s/</\&lt;/g; s/>/\&gt;/g'; }

# Felder: 1 = Kanal, 8 = Rufnummer des Anrufers
sudo asterisk -rx 'core show channels concise' | awk -F'!' '
   $1 ~ /^PJSIP\// { print ($8 == "" || tolower($8) == "anonymous") ? "-" : $8; n++ }
   END { if (!n) print "keiner" }' | while read -r nummer
do
   case "$nummer" in
      keiner) echo "<li>Aktuell kein Anrufer</li>" ;;
      -) echo "<li>Unterdr&uuml;ckte Rufnummer</li>" ;;
      *)
         # Name aus der hochgeladenen Liste, falls die Nummer dort steht
         name=$(NR_GESUCHT="$nummer" awk '{ n = $0; gsub(/[^0-9]/, "", n); t = $0; gsub(/[0-9]/, "", t)
            if (n != "" && n == ENVIRON["NR_GESUCHT"]) { print t; exit } }' ./uploads/nummernsammlung.ns 2>/dev/null | sed 's/^[[:space:]]*//; s/[[:space:]]*$//')
         echo "<li>$(echo "${name:-$nummer}" | sicher)</li>" ;;
   esac
done
