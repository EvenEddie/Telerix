#!/bin/bash
# Gibt Tabellenzeilen aus: die Zuhörerzahlen aller Icecast-Server, von denen Warteschleifen kommen

# Jeden Server nur einmal abfragen; source ist je nach Anzahl Objekt oder Liste
zeilen=$(./get_stream.sh | sed -nE 's~^(https?://[^/?#]+).*~\1~p' | sort -u | while read -r server
do
   curl -s --max-time 3 "$server/status-json.xsl" | jq -r '
      .icestats.source | if type == "array" then .[] else . end
      | select((.listenurl // "") | test("^https?://"))
      | @html "<tr><td><a href=\"\(.listenurl)\" target=\"_blank\" rel=\"noopener\">\(.listenurl | split("/") | last)</a></td><td>\(.listeners)</td><td>\(.listener_peak)</td></tr>"
   ' 2>/dev/null
done)

echo "${zeilen:-<tr><td colspan=\"3\">Kein Stream meldet Zuhörerzahlen</td></tr>}"
