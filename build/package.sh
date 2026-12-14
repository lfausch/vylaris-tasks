#!/usr/bin/env bash
# Baut das Installationspaket: Dateien direkt im Wurzelverzeichnis des ZIP (kein Unterordner).
# Aufruf: build/package.sh <ausgabeverzeichnis>
# Version stammt aus der Datei VERSION. Mit der Umgebungsvariable PACKAGE_VERSION (X.Y.Z oder X.Y.Z-beta.N) wird sie
# nur im Paket überschrieben (Release-Workflows: Die Version steht im Git-Tag, der Quellcommit bleibt unverändert).
# Erzeugt vylaris-tasks-<version>.zip und .zip.sha256.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:?Ausgabeverzeichnis fehlt}"; mkdir -p "$OUT"; OUT="$(cd "$OUT" && pwd)"
VERSION="${PACKAGE_VERSION:-$(tr -d ' \r\n' < "$ROOT/VERSION")}"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-beta\.[0-9]+)?$ ]] || { echo "Ungültige Version: $VERSION" >&2; exit 1; }
STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT

# Programmcode kopieren; Entwicklungsdateien und Laufzeitdaten bleiben draussen
( cd "$ROOT" && tar \
  --exclude='./.git' --exclude='./.github' --exclude='./.claude' --exclude='./CLAUDE.md' --exclude='./.gitignore' --exclude='./build' --exclude='./tests' \
  --exclude='./node_modules' --exclude='./storage' --exclude='*.log' --exclude='.DS_Store' \
  -cf - . ) | tar -xf - -C "$STAGE"

# Leeres storage-Gerüst (Konfiguration und Daten entstehen erst bei der Installation)
mkdir -p "$STAGE/storage"
cp "$ROOT/storage/.htaccess" "$STAGE/storage/.htaccess"
for d in cache tmp backups uploads logs sessions; do mkdir -p "$STAGE/storage/$d"; : > "$STAGE/storage/$d/.gitkeep"; done

# Version im Paket festschreiben (ohne die Quelldatei zu verändern)
printf '%s\n' "$VERSION" > "$STAGE/VERSION"

# Plausibilitätsprüfungen
for f in index.php setup.php VERSION .htaccess app/bootstrap.php app/routes.php database/migrations/001_init.sql assets/css/app.css assets/js/core.js; do
  [ -e "$STAGE/$f" ] || { echo "Im Paket fehlt: $f" >&2; exit 1; }
done
[ ! -e "$STAGE/storage/config.php" ] || { echo "storage/config.php darf nicht im Paket sein" >&2; exit 1; }
if command -v php >/dev/null; then
  while IFS= read -r -d '' f; do php -l "$f" >/dev/null || { echo "Syntaxfehler: $f" >&2; exit 1; }; done < <(find "$STAGE" -name '*.php' -print0)
fi
[ "$(tr -d ' \r\n' < "$STAGE/VERSION")" = "$VERSION" ] || { echo "VERSION im Paket weicht ab" >&2; exit 1; }

ZIP="$OUT/vylaris-tasks-$VERSION.zip"
rm -f "$ZIP" "$ZIP.sha256"
( cd "$STAGE" && zip -qr -X "$ZIP" . )
( cd "$OUT" && sha256sum "vylaris-tasks-$VERSION.zip" > "vylaris-tasks-$VERSION.zip.sha256" )
echo "$ZIP"
