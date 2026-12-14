#!/usr/bin/env bash
# Startet einen Release-Workflow über die GitHub CLI, wartet auf das Ergebnis und prüft es gegen GitHub.
# Gedacht für Claude Code und für Maintainer in der Konsole. Beschreibung: docs/07-release-system.md
#
#   build/release-dispatch.sh beta   --tests-passed [--version X.Y.Z] [--dry-run]
#   build/release-dispatch.sh stable --approved-by-user [--version X.Y.Z] [--dry-run]
#   build/release-dispatch.sh bypass --approved-by-user --reason "Begründung" [--version X.Y.Z] [--dry-run]
#
# beta   : Nach einer abgeschlossenen, zusammengehörenden Aufgabe. Prüft: Branch canary, sauberer Arbeitsbaum, alles gepusht,
#          Qualitätsprüfung lokal. --tests-passed bestätigt, dass die Projekttests erfolgreich waren.
# stable : Nur auf ausdrückliche Anweisung des Nutzers (--approved-by-user).
# bypass : Nur auf ausdrückliche Anweisung des Nutzers (--approved-by-user) und mit Begründung. beta wird übersprungen.
# Erfolg wird erst gemeldet, wenn GitHub den Lauf als «success» bestätigt hat und Release, Tag und Branch geprüft sind.
set -euo pipefail

GH="${GH:-gh}"
cd "$(git rev-parse --show-toplevel)"
die() { echo "FEHLER: $*" >&2; exit 1; }

MODE="${1:-}"; shift || true
VERSION=""; DRY=false; APPROVED=false; TESTS=false; REASON=""
while [ $# -gt 0 ]; do
  case "$1" in
    --version) VERSION="${2:-}"; shift ;;
    --dry-run) DRY=true ;;
    --approved-by-user) APPROVED=true ;;
    --tests-passed) TESTS=true ;;
    --reason) REASON="${2:-}"; shift ;;
    *) die "Unbekannte Option: $1" ;;
  esac
  shift
done

case "$MODE" in
  beta)   WF=beta-release.yml;   SRC=canary ;;
  stable) WF=stable-release.yml; SRC=beta ;;
  bypass) WF=beta-bypass.yml;    SRC=canary ;;
  *) die "Aufruf: build/release-dispatch.sh beta|stable|bypass [Optionen] (siehe Kopf der Datei)" ;;
esac

# --- Freigaben (vor jeder Netzwerk- oder Git-Aktion) ---
if [ "$MODE" = beta ] && [ "$TESTS" != true ] && [ "$DRY" != true ]; then
  die "Beta-Release nur mit --tests-passed (bestätigt: Änderungen vollständig, alle erforderlichen Tests erfolgreich)."
fi
if [ "$MODE" != beta ] && [ "$APPROVED" != true ]; then
  die "Der $MODE-Release braucht die ausdrückliche Anweisung des Nutzers. Ohne Freigabe nicht ausführen. Erst dann mit --approved-by-user aufrufen."
fi
if [ "$MODE" = bypass ]; then
  [ -n "$REASON" ] || die "Beta-Bypass braucht --reason mit einer Begründung."
  cat >&2 <<'MSG'
ACHTUNG Beta-Bypass:
  - Die Beta-Stufe (branch beta) wird übersprungen.
  - Der aktuelle Stand von canary wird direkt produktiv veröffentlicht.
  - Es entsteht ein regulärer Stable-Release.
MSG
fi

command -v "$GH" >/dev/null || die "GitHub CLI (gh) nicht gefunden."
$GH auth status >/dev/null 2>&1 || die "gh ist nicht angemeldet (GH_TOKEN fehlt oder ist ungültig). Das Token braucht «Actions: write» und «Contents: read» (siehe docs/07-release-system.md)."

git fetch --quiet --tags --prune origin
HEAD_SRC="$(git rev-parse -q --verify "refs/remotes/origin/$SRC^{commit}")" || die "Branch $SRC existiert nicht im Remote."

if [ "$MODE" = beta ]; then
  [ "$(git rev-parse --abbrev-ref HEAD)" = canary ] || die "Es muss canary ausgecheckt sein."
  [ -z "$(git status --porcelain)" ] || die "Der Arbeitsbaum ist nicht sauber: unvollständige oder ungesicherte Änderungen."
  [ "$(git rev-parse HEAD)" = "$HEAD_SRC" ] || die "Lokales canary und origin/canary unterscheiden sich. Zuerst pushen bzw. aktualisieren."
  bash .github/scripts/quality.sh . || die "Lokale Qualitätsprüfung fehlgeschlagen."
fi

DEFAULT_BRANCH="$($GH repo view --json defaultBranchRef --jq .defaultBranchRef.name)"
ARGS=(workflow run "$WF" --ref "$DEFAULT_BRANCH" -f "source_sha=$HEAD_SRC" -f "dry_run=$DRY")
[ -z "$VERSION" ] || ARGS+=(-f "version=$VERSION")
if [ "$MODE" = bypass ]; then ARGS+=(-f "confirm=BETA-UEBERSPRINGEN" -f "reason=$REASON"); fi

echo "Starte $WF für $SRC @ ${HEAD_SRC:0:12}${VERSION:+ (Version $VERSION)}$([ "$DRY" = true ] && echo ' [Trockenlauf]')"
START="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
$GH "${ARGS[@]}" || die "Workflow konnte nicht gestartet werden."

# Lauf finden (neuester Lauf dieses Workflows ab Startzeit)
RUN_ID=""
for _ in $(seq 1 30); do
  sleep 3
  RUN_ID="$($GH run list --workflow "$WF" --event workflow_dispatch --limit 5 --json databaseId,createdAt \
    --jq "[.[] | select(.createdAt >= \"$START\")] | sort_by(.createdAt) | last | .databaseId // empty")" || true
  [ -z "$RUN_ID" ] || break
done
[ -n "$RUN_ID" ] || die "Der gestartete Lauf wurde nicht gefunden."
echo "Lauf $RUN_ID, warte auf Abschluss …"
$GH run watch "$RUN_ID" --exit-status >/dev/null 2>&1 || true
CONCLUSION="$($GH run view "$RUN_ID" --json conclusion --jq .conclusion)"
URL="$($GH run view "$RUN_ID" --json url --jq .url)"
[ "$CONCLUSION" = success ] || die "Der Lauf endete mit «$CONCLUSION»: $URL. Es wird KEIN Erfolg gemeldet."
if [ "$DRY" = true ]; then echo "Trockenlauf erfolgreich (nichts veröffentlicht): $URL"; exit 0; fi

# --- Ergebnis gegen GitHub prüfen ---
git fetch --quiet --tags --force origin
case "$MODE" in beta) TARGET=beta; WANT_PRE=true ;; *) TARGET=main; WANT_PRE=false ;; esac
RE='^v[0-9]+\.[0-9]+\.[0-9]+$'; [ "$MODE" != beta ] || RE='^v[0-9]+\.[0-9]+\.[0-9]+-beta\.[0-9]+$'
TAG="$(git tag --points-at "$HEAD_SRC" | grep -E "$RE" | sort -V | tail -n1 || true)"
[ -n "$TAG" ] || die "Lauf war erfolgreich, aber auf $HEAD_SRC liegt kein passender Tag."
REL="$($GH release view "$TAG" --json isDraft,isPrerelease,url --jq '[.isDraft,.isPrerelease,.url] | @tsv')" || die "Release $TAG nicht gefunden."
IFS=$'\t' read -r IS_DRAFT IS_PRE REL_URL <<<"$REL"
[ "$IS_DRAFT" = false ] || die "Release $TAG ist nur ein Entwurf."
[ "$IS_PRE" = "$WANT_PRE" ] || die "Release $TAG hat den falschen Typ (Pre-Release=$IS_PRE, erwartet $WANT_PRE)."
REMOTE_TARGET="$(git ls-remote origin "refs/heads/$TARGET" | cut -f1)"
[ "$REMOTE_TARGET" = "$HEAD_SRC" ] || die "$TARGET steht auf $REMOTE_TARGET statt auf $HEAD_SRC."
echo "Veröffentlicht: $TAG ($([ "$WANT_PRE" = true ] && echo Pre-Release || echo Stable)), $TARGET = ${HEAD_SRC:0:12}"
echo "$REL_URL"
