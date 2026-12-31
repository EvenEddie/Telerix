#!/bin/bash
# Gibt die Adressen aller Warteschleifen aus, eine pro Zeile
cat /var/lib/telerix/streams/* 2>/dev/null
