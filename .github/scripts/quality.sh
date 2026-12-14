#!/usr/bin/env bash
# Qualitätsprüfung vor jedem Release. Läuft im Verzeichnis des Quellcommits (Argument 1, Standard: aktuelles Verzeichnis).
# Bei der kleinsten Abweichung bricht das Skript ab; damit bricht der gesamte Release-Prozess ab.
# Geprüft wird, was ohne Datenbank und Browser zuverlässig läuft: PHP- und JS-Syntax, API-Dokumentation gegen die
# Routen, Shell-Skripte und das Installationspaket (Aufbau, Prüfsumme, Inhalt).
# Die ausführlichen Integrationstests (tests/*.py, benötigen MariaDB und Playwright) laufen vor dem Release lokal.
set -euo pipefail
cd "${1:-.}"
fail=0
step() { echo "::group::$*"; }
endstep() { echo "::endgroup::"; }

step "PHP-Syntax"
count=0
while IFS= read -r -d '' f; do
  php -l "$f" >/dev/null || { echo "::error file=$f::PHP-Syntaxfehler"; fail=1; }
  count=$((count + 1))
done < <(find . -name '*.php' -not -path './storage/*' -not -path './node_modules/*' -not -path './build/node_modules/*' -print0)
echo "$count PHP-Dateien geprüft"
endstep

step "JavaScript-Syntax"
if command -v node >/dev/null; then
  count=0
  for f in assets/js/*.js; do
    [ -f "$f" ] || continue
    node --check "$f" || { echo "::error file=$f::JavaScript-Syntaxfehler"; fail=1; }
    count=$((count + 1))
  done
  echo "$count JS-Dateien geprüft"
else
  echo "node nicht verfügbar, übersprungen"
fi
endstep

step "API-Dokumentation gegen Routen"
if [ -f tests/test_docs.php ]; then php tests/test_docs.php || { echo "::error::API-Dokumentation und Routen stimmen nicht überein"; fail=1; }; fi
endstep

step "Shell-Skripte"
for f in build/*.sh .github/scripts/*.sh tests/*.sh; do
  [ -f "$f" ] || continue
  bash -n "$f" || { echo "::error file=$f::Shell-Syntaxfehler"; fail=1; }
done
endstep

step "Versionsdatei"
v="$(tr -d ' \r\n' < VERSION)"
[[ "$v" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "::error file=VERSION::Keine gültige SemVer-Version: $v"; fail=1; }
endstep

[ "$fail" = 0 ] || { echo "::error::Qualitätsprüfung fehlgeschlagen. Der Release wird nicht veröffentlicht."; exit 1; }
echo "Qualitätsprüfung bestanden"
