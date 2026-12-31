#!/bin/bash
# Zeigt die Zuhörerzahlen aller Icecast-Server, von denen Warteschleifen kommen

#Listenkopf erstellen
echo " <table class=\"w3-table w3-striped w3-light-blue\" style=\"border-radius:5px\">"
echo "   <thead>"
echo "      <tr class=\"w3-dark-gray\">"
echo "        <th>Stream</th>"
echo "        <th>Zuh&ouml;rer</th>"
echo "        <th>max. Zuh&ouml;rer</th>"
echo "      </tr>"
echo "    </thead>"

# Jeden Server nur einmal abfragen; source ist je nach Anzahl Objekt oder Liste
zeilen=$(./get_stream.sh | sed -nE 's~^(https?://[^/?#]+).*~\1~p' | sort -u | while read -r server
do
   curl -s --max-time 3 "$server/status-json.xsl" | jq -r '
      .icestats.source | if type == "array" then .[] else . end
      | select(.listenurl != null)
      | @html "<tr><td><a href=\"\(.listenurl)\" target=\"_blank\">\(.listenurl | split("/") | last)</a></td><td>\(.listeners)</td><td>\(.listener_peak)</td></tr>"
   ' 2>/dev/null
done)

echo "${zeilen:-<tr><td>Kein Stream aktiv</td><td></td><td></td></tr>}"

# Beende die Tabelle
echo " </table>"
