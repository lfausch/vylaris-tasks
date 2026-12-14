#!/usr/bin/env bash
# shellcheck disable=SC2034
# Prüft die Release-Logik (.github/scripts/release.sh) gegen ein lokales Testrepo mit simuliertem «gh».
# Es wird nichts bei GitHub veröffentlicht. Aufruf: bash tests/test_release.sh
set -uo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"
SCRIPT="$HERE/.github/scripts/release.sh"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
PASS=0; FAIL=0
ok() { PASS=$((PASS + 1)); echo "  ok   $1"; }
bad() { FAIL=$((FAIL + 1)); echo "  FAIL $1"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; fi; }

export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=push.negotiate GIT_CONFIG_VALUE_0=false
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t
export GH_STATE="$T/ghstate"; mkdir -p "$GH_STATE"
# ---- gh-Simulation ----
cat > "$T/gh" <<'GHEOF'
#!/usr/bin/env bash
S="$GH_STATE"; a="$1 $2"; shift 2
case "$a" in
  "release view") tag="$1"; [ -f "$S/$tag" ] || exit 1
    if [[ " $* " == *isPrerelease* ]]; then printf '%s\t%s\t%s\n' "$(sed -n 's/^draft=//p' "$S/$tag")" "$(sed -n 's/^prerelease=//p' "$S/$tag")" "https://example.test/$tag"
    else echo "{\"isDraft\":$(grep -q '^draft=true' "$S/$tag" && echo true || echo false)}"; fi ;;
  "auth status") ;;
  "repo view") echo main ;;
  "workflow run") bash "$GH_SIM" "$@" ;;
  "run list") echo 42 ;;
  "run watch") ;;
  "run view") if [[ " $* " == *conclusion* ]]; then cat "$GH_STATE/conclusion" 2>/dev/null || echo success; else echo https://example.test/run/42; fi ;;
  "release create") tag="$1"; shift; [ ! -f "$S/$tag" ] || { echo "exists" >&2; exit 1; }
    d=false; p=false; title=""; while [ $# -gt 0 ]; do case "$1" in --draft) d=true;; --prerelease) p=true;; --target) shift;; --title) title="$2"; shift;; --notes-file) cp "$2" "$S/$tag.notes"; shift;; esac; shift; done
    printf 'draft=%s\nprerelease=%s\ntitle=%s\n' "$d" "$p" "$title" > "$S/$tag" ;;
  "release edit") tag="$1"; shift; if [ -n "${GH_FAIL_PUBLISH:-}" ] && [[ " $* " == *" --draft=false "* ]]; then exit 1; fi
    while [ $# -gt 0 ]; do case "$1" in --draft=false) sed -i 's/^draft=.*/draft=false/' "$S/$tag";; --prerelease=*) sed -i "s/^prerelease=.*/prerelease=${1#*=}/" "$S/$tag";; --notes-file) cp "$2" "$S/$tag.notes"; shift;; --title) shift;; esac; shift; done
 ;;
  "release upload") ;;
  "release delete") rm -f "$S/$1" "$S/$1.notes" ;;
  *) echo "gh stub: $a" >&2; exit 2 ;;
esac
GHEOF
chmod +x "$T/gh"; export GH="$T/gh"
# Simulation des Workflow-Laufs: führt plan, notes und publish in einem frischen Klon aus (wie der Runner)
cat > "$T/sim.sh" <<'SIMEOF'
#!/usr/bin/env bash
set -e
wf="$1"; shift
declare -A in; while [ $# -gt 0 ]; do [ "$1" = -f ] && { in["${2%%=*}"]="${2#*=}"; shift; }; shift; done
case "$wf" in beta-release.yml) m=beta;; stable-release.yml) m=stable;; beta-bypass.yml) m=bypass;; esac
cd "$SIM_T"; rm -rf runner; git clone -q "$SIM_T/origin.git" runner 2>/dev/null; cd runner
O="$SIM_T/simout"; : > "$O"
GITHUB_OUTPUT="$O" INPUT_VERSION="${in[version]:-}" INPUT_SOURCE_SHA="${in[source_sha]:-}" INPUT_CONFIRM="${in[confirm]:-}" INPUT_REASON="${in[reason]:-}" bash "$SIM_SCRIPT" plan "$m" || { echo failure > "$GH_STATE/conclusion"; exit 0; }
g() { grep "^$1=" "$O" | cut -d= -f2-; }
[ "${in[dry_run]:-false}" = true ] && { echo success > "$GH_STATE/conclusion"; exit 0; }
mkdir -p dist; echo zip > dist/p.zip; echo sha > dist/p.zip.sha256
TAG="$(g tag)" VERSION="$(g version)" BASE_VERSION="$(g base_version)" SOURCE_SHA="$(g source_sha)" SOURCE_BRANCH="$(g source_branch)" TARGET_BRANCH="$(g target_branch)" \
  TITLE="$(g title)" PRERELEASE="$(g prerelease)" RELEASE_TYPE="$(g release_type)" PREVIOUS_REF="$(g previous_ref)" INPUT_REASON="${in[reason]:-}" \
  bash -c "bash '$SIM_SCRIPT' notes $m && bash '$SIM_SCRIPT' publish $m" >/dev/null 2>&1 && echo success > "$GH_STATE/conclusion" || echo failure > "$GH_STATE/conclusion"
SIMEOF
export GH_SIM="$T/sim.sh" SIM_T="$T" SIM_SCRIPT="$SCRIPT"

# ---- Testrepository ----
mkorigin() {
  rm -rf "$T/origin.git" "$T/work" "$GH_STATE"; mkdir -p "$GH_STATE"
  git init -q --bare -b main "$T/origin.git"
  git clone -q "$T/origin.git" "$T/work" 2>/dev/null; cd "$T/work" || exit 1
  git checkout -q -b main
  printf '# TestProjekt\n' > README.md; echo 1.0.11 > VERSION; mkdir -p .github/scripts; printf '#!/usr/bin/env bash\nexit 0\n' > .github/scripts/quality.sh
  git add .; git commit -q -m "Start"; git tag -a v1.0.10 -m x; echo a > a; git add .; git commit -q -m "Release v1.0.11"; git tag -a v1.0.11 -m x
  git branch canary; git branch beta
  git push -q origin main canary beta --tags
  git checkout -q canary
}
commit_canary() { cd "$T/work" || exit 1; git fetch -q; git checkout -q -B canary origin/canary; echo "$RANDOM" >> a; git add .; git commit -q -m "$1"; git push -q origin canary; }
runner() { cd "$T" || return 1; rm -rf "$T/runner"; git clone -q "$T/origin.git" "$T/runner" 2>/dev/null; cd "$T/runner" || return 1; }
plan() { # plan MODE [VAR=WERT ...]; Ergebnis in $T/out
  local m="$1"; shift; runner; : > "$T/out"
  env GITHUB_OUTPUT="$T/out" "$@" bash "$SCRIPT" plan "$m" > "$T/log" 2>&1; RC=$?; return $RC
}
g() { grep "^$1=" "$T/out" | cut -d= -f2-; }
publish() { # publish MODE [VAR=WERT ...] nach erfolgreichem plan
  local m="$1"; shift
  mkdir -p dist; echo zip > dist/p.zip; echo sha > dist/p.zip.sha256
  env TAG="$(g tag)" VERSION="$(g version)" BASE_VERSION="$(g base_version)" SOURCE_SHA="$(g source_sha)" SOURCE_BRANCH="$(g source_branch)" \
      TARGET_BRANCH="$(g target_branch)" TITLE="$(g title)" PRERELEASE="$(g prerelease)" RELEASE_TYPE="$(g release_type)" PREVIOUS_REF="$(g previous_ref)" \
      "$@" bash -c "bash '$SCRIPT' notes $m && bash '$SCRIPT' publish $m" > "$T/plog" 2>&1; RC=$?; return $RC
}
rsha() { git --git-dir="$T/origin.git" rev-parse "$1" 2>/dev/null; }

echo "== Beta-Release =="
mkorigin; commit_canary "feat: Neues Modul"; commit_canary "fix: Fehler beheben"; commit_canary "Assistent: neuer Prompt"
plan beta; check "Beta: Plan gelingt" '[ $RC -eq 0 ] && [ "$(g tag)" = v1.0.12-beta.1 ]'
check "Beta: Titel aus README-Projektname" '[ "$(g title)" = "TestProjekt v1.0.12 Beta 1" ]'
check "Beta: Pre-Release markiert" '[ "$(g prerelease)" = true ]'
publish beta; check "Beta: Veröffentlichung gelingt" '[ $RC -eq 0 ]'
check "Beta: beta steht exakt auf canary" '[ "$(rsha beta)" = "$(rsha canary)" ]'
check "Beta: main unverändert" '[ "$(rsha main)" = "$(rsha v1.0.11^{commit})" ]'
check "Beta: Tag zeigt auf Quellcommit" '[ "$(rsha v1.0.12-beta.1^{commit})" = "$(rsha canary)" ]'
check "Beta: Release ist Pre-Release, nicht Entwurf" 'grep -q "^prerelease=true" "$GH_STATE/v1.0.12-beta.1" && grep -q "^draft=false" "$GH_STATE/v1.0.12-beta.1"'
check "Beta: keine Release-Commits (Verlauf unverändert)" '[ "$(git --git-dir="$T/origin.git" rev-list --count canary)" = 5 ]'
N="$GH_STATE/v1.0.12-beta.1.notes"
check "Notes: Tabelle mit Quellcommit und Tag" 'grep -q "Quellcommit" "$N" && grep -q "v1.0.12-beta.1" "$N" && grep -q "\`canary\`" "$N"'
check "Notes: Funktionen/Fehlerbehebungen/Weitere" 'grep -q "## Neue Funktionen" "$N" && grep -q "## Fehlerbehebungen" "$N" && grep -q "## Weitere Änderungen" "$N"'

plan beta; check "Beta: ohne neuen Commit bricht ab" '[ $RC -ne 0 ] && grep -q "bereits als v1.0.12-beta.1" "$T/log"'
commit_canary "Verbessere die Suche"
plan beta; check "Beta: zweiter Lauf erhöht Nummer" '[ "$(g tag)" = v1.0.12-beta.2 ]'
publish beta
check "Beta: erneute Planung nach Veröffentlichung gleich" '! plan beta'
commit_canary "feat: x"
plan beta INPUT_VERSION=1.1.0; check "Beta: Versionseingabe 1.1.0 -> beta.1" '[ "$(g tag)" = v1.1.0-beta.1 ]'
plan beta INPUT_VERSION=1.0.5; check "Beta: Version unter letzter Stable abgelehnt" '[ $RC -ne 0 ]'
plan beta INPUT_VERSION=v1.1.0; check "Beta: ungültiges Format abgelehnt" '[ $RC -ne 0 ]'
plan beta INPUT_SOURCE_SHA=deadbeef; check "Beta: unbekannter source_sha abgelehnt" '[ $RC -ne 0 ]'
OLD="$(rsha canary~1)"; plan beta INPUT_SOURCE_SHA="$OLD"; check "Beta: veralteter source_sha abgelehnt" '[ $RC -ne 0 ] && grep -q "nicht mehr der Stand" "$T/log"'
plan beta INPUT_SOURCE_SHA="$(rsha canary)"; check "Beta: passender source_sha akzeptiert" '[ $RC -eq 0 ]'
publish beta DRY_RUN=true; check "Beta: Trockenlauf verändert nichts" '[ $RC -eq 0 ] && [ "$(rsha beta)" != "$(rsha canary)" ] && ! git --git-dir="$T/origin.git" rev-parse -q --verify refs/tags/v1.0.12-beta.3 >/dev/null'

echo "== Nicht-Fast-Forward =="
cd "$T/work" || exit 1; git fetch -q; git checkout -q -B beta origin/beta; echo z > z; git add .; git commit -q -m "Direktcommit auf beta"; git push -q origin beta; git checkout -q canary
plan beta; check "Beta: abweichendes beta wird abgelehnt (kein Force)" '[ $RC -ne 0 ] && grep -q "kein Fast-Forward" "$T/log"'
BEFORE="$(rsha beta)"; check "Beta: beta danach unverändert" '[ "$(rsha beta)" = "$BEFORE" ]'

echo "== Stable-Release =="
mkorigin; commit_canary "feat: A"; plan beta INPUT_VERSION=1.1.0; publish beta
plan stable; check "Stable: Plan aus beta-Tag" '[ $RC -eq 0 ] && [ "$(g tag)" = v1.1.0 ] && [ "$(g prerelease)" = false ]'
plan stable INPUT_VERSION=1.2.0; check "Stable: abweichende Version abgelehnt" '[ $RC -ne 0 ] && grep -q "passen nicht zusammen" "$T/log"'
plan stable INPUT_VERSION=1.1.0; check "Stable: passende Eingabe akzeptiert" '[ $RC -eq 0 ]'
publish stable; check "Stable: Veröffentlichung gelingt" '[ $RC -eq 0 ]'
check "Stable: main steht exakt auf beta" '[ "$(rsha main)" = "$(rsha beta)" ] && [ "$(rsha main)" = "$(rsha canary)" ]'
check "Stable: regulärer Release (kein Pre-Release)" 'grep -q "^prerelease=false" "$GH_STATE/v1.1.0" && grep -q "^draft=false" "$GH_STATE/v1.1.0"'
check "Stable: Titel ohne Beta" 'grep -q "title=TestProjekt v1.1.0$" "$GH_STATE/v1.1.0"'
plan stable; check "Stable: zweiter Aufruf erzeugt kein Duplikat" '[ $RC -ne 0 ] && grep -q "bereits als v1.1.0" "$T/log"'
commit_canary "fix: B"; cd "$T/work" || exit 1; git fetch -q; git checkout -q -B beta origin/beta; git merge -q --ff-only canary; git push -q origin beta; git checkout -q canary
plan stable; check "Stable: beta ohne Beta-Tag abgelehnt" '[ $RC -ne 0 ] && grep -q "kein veröffentlichter Beta-Stand" "$T/log"'

echo "== Beta-Bypass =="
mkorigin; commit_canary "fix: dringend"
BETA0="$(rsha beta)"
plan bypass; check "Bypass: ohne Bestätigung abgelehnt" '[ $RC -ne 0 ]'
plan bypass INPUT_CONFIRM=BETA-UEBERSPRINGEN; check "Bypass: ohne Begründung abgelehnt" '[ $RC -ne 0 ]'
plan bypass INPUT_CONFIRM=ja INPUT_REASON=Notfall; check "Bypass: falsche Bestätigung abgelehnt" '[ $RC -ne 0 ]'
plan bypass INPUT_CONFIRM=BETA-UEBERSPRINGEN INPUT_REASON="Sicherheitslücke
behoben"; check "Bypass: Plan gelingt" '[ $RC -eq 0 ] && [ "$(g tag)" = v1.0.12 ] && [ "$(g prerelease)" = false ] && [ "$(g target_branch)" = main ]'
publish bypass INPUT_REASON="Sicherheitslücke
behoben"; check "Bypass: Veröffentlichung gelingt" '[ $RC -eq 0 ]'
check "Bypass: main steht exakt auf canary" '[ "$(rsha main)" = "$(rsha canary)" ]'
check "Bypass: beta unverändert" '[ "$(rsha beta)" = "$BETA0" ]'
check "Bypass: regulärer Release" 'grep -q "^prerelease=false" "$GH_STATE/v1.0.12" && grep -q "^draft=false" "$GH_STATE/v1.0.12"'
check "Bypass: Notes weisen Überspringen aus" 'grep -q "Beta-Stufe wurde übersprungen" "$GH_STATE/v1.0.12.notes" && grep -q "Sicherheitslücke behoben" "$GH_STATE/v1.0.12.notes"'
plan bypass INPUT_CONFIRM=BETA-UEBERSPRINGEN INPUT_REASON=nochmal; check "Bypass: zweiter Aufruf ohne neuen Commit abgelehnt" '[ $RC -ne 0 ]'
commit_canary "feat: nach Bypass"
plan stable; check "Stable: ohne Beta-Tag weiter nicht möglich" '[ $RC -ne 0 ]'
plan beta; check "Beta nach Bypass: Fast-Forward möglich (beta ist Vorfahre)" '[ $RC -eq 0 ] && [ "$(g tag)" = v1.0.13-beta.1 ]'
publish beta; plan stable
check "Stable nach Bypass+Beta möglich" '[ $RC -eq 0 ] && [ "$(g tag)" = v1.0.13 ]'

echo "== Tag-Schutz, Wettlauf, Wiederaufnahme =="
mkorigin; commit_canary "feat: A"
cd "$T/work" || exit 1; git tag -a v1.5.0 -m fremd "$(git rev-parse main)"; git push -q origin v1.5.0
plan bypass INPUT_VERSION=1.5.0 INPUT_CONFIRM=BETA-UEBERSPRINGEN INPUT_REASON=x; check "Tag: vorhandener Tag auf anderem Commit wird nie überschrieben" '[ $RC -ne 0 ] && grep -q "nie überschrieben" "$T/log"'
plan beta; publish beta
# Race: canary rückt vor, nachdem geplant wurde
commit_canary "feat: Z"; plan beta INPUT_VERSION=1.6.0; commit_canary "feat: Wettlauf"
publish beta; check "Wettlauf: veränderter Quellbranch -> Abbruch ohne Änderung" '[ $RC -ne 0 ] && grep -q "hat sich seit der Planung verändert" "$T/plog" && [ "$(rsha beta)" != "$(rsha canary)" ]'
# Branch-Schutz simuliert: pre-receive lehnt Pushes auf beta ab
mkorigin; commit_canary "feat: B"
printf '#!/bin/sh\nwhile read o n r; do [ "$r" = refs/heads/beta ] && { echo "geschuetzt" >&2; exit 1; }; done\nexit 0\n' > "$T/origin.git/hooks/pre-receive"; chmod +x "$T/origin.git/hooks/pre-receive"
plan beta; publish beta
check "Branch-Schutz: Push abgelehnt, nichts veröffentlicht" '[ $RC -ne 0 ] && [ ! -f "$GH_STATE/v1.0.12-beta.1" ] && ! git --git-dir="$T/origin.git" rev-parse -q --verify refs/tags/v1.0.12-beta.1 >/dev/null && grep -q "Push abgelehnt" "$T/plog"'
# Wiederaufnahme: Publizieren scheitert nach Push
mkorigin; commit_canary "feat: C"
plan beta; publish beta GH_FAIL_PUBLISH=1
check "Wiederaufnahme: Fehler beim Veröffentlichen meldet Fortsetzbarkeit" '[ $RC -ne 0 ] && grep -q "erneut ausführen" "$T/plog" && grep -q "^draft=true" "$GH_STATE/v1.0.12-beta.1"'
plan beta; check "Wiederaufnahme: Plan erkennt unvollständigen Lauf" '[ $RC -eq 0 ] && [ "$(g resume)" = tag ] && [ "$(g tag)" = v1.0.12-beta.1 ]'
publish beta; check "Wiederaufnahme: zweiter Lauf schliesst ab, kein Duplikat" '[ $RC -eq 0 ] && grep -q "^draft=false" "$GH_STATE/v1.0.12-beta.1" && [ "$(ls "$GH_STATE" | grep -vc notes)" = 1 ]'

echo "== Claude-Dispatch (build/release-dispatch.sh) =="
D="$HERE/build/release-dispatch.sh"
mkorigin; commit_canary "feat: Dispatch"; cd "$T/work" || exit 1
git -C "$T/work" fetch -q; git -C "$T/work" checkout -q -B canary origin/canary
export GH_STATE
disp() { (cd "$T/work" && bash "$D" "$@" > "$T/dlog" 2>&1); RC=$?; return $RC; }
disp stable; check "Dispatch: Stable ohne Freigabe abgelehnt" '[ $RC -ne 0 ] && grep -q "ausdrückliche Anweisung" "$T/dlog"'
disp bypass --approved-by-user; check "Dispatch: Bypass ohne Begründung abgelehnt" '[ $RC -ne 0 ] && grep -q "Begründung" "$T/dlog"'
disp bypass; check "Dispatch: Bypass ohne Freigabe abgelehnt" '[ $RC -ne 0 ]'
disp beta; check "Dispatch: Beta ohne --tests-passed abgelehnt" '[ $RC -ne 0 ] && grep -q "tests-passed" "$T/dlog"'
echo x > "$T/work/dirty"; disp beta --tests-passed; check "Dispatch: unsauberer Arbeitsbaum abgelehnt" '[ $RC -ne 0 ] && grep -q "nicht sauber" "$T/dlog"'; rm "$T/work/dirty"
echo "$RANDOM" >> "$T/work/a"; git -C "$T/work" -c user.name=t -c user.email=t@t commit -q -am "lokal, nicht gepusht"
disp beta --tests-passed; check "Dispatch: ungepushter Commit abgelehnt" '[ $RC -ne 0 ] && grep -q "unterscheiden sich" "$T/dlog"'
git -C "$T/work" reset -q --hard origin/canary
disp beta --tests-passed --dry-run; check "Dispatch: Trockenlauf meldet Erfolg, ändert nichts" '[ $RC -eq 0 ] && grep -q "Trockenlauf erfolgreich" "$T/dlog" && [ "$(rsha beta)" != "$(rsha canary)" ]'
disp beta --tests-passed; check "Dispatch: Beta veröffentlicht und gegengeprüft" '[ $RC -eq 0 ] && grep -q "Veröffentlicht: v1.0.12-beta.1" "$T/dlog" && [ "$(rsha beta)" = "$(rsha canary)" ]'
echo failure > "$GH_STATE/conclusion"; disp beta --tests-passed --dry-run; check "Dispatch: fehlgeschlagener Lauf wird nicht als Erfolg gemeldet" '[ $RC -ne 0 ] && ! grep -q "erfolgreich" "$T/dlog"'; rm -f "$GH_STATE/conclusion"
disp stable --approved-by-user; check "Dispatch: Stable mit Freigabe" '[ $RC -eq 0 ] && grep -q "Veröffentlicht: v1.0.12 (Stable)" "$T/dlog" && [ "$(rsha main)" = "$(rsha beta)" ]'
commit_canary "fix: noch einer"; git -C "$T/work" checkout -q canary
disp bypass --approved-by-user --reason "Notfall"; check "Dispatch: Bypass mit Freigabe und Begründung" '[ $RC -eq 0 ] && grep -q "Beta-Stufe" "$T/dlog" && [ "$(rsha main)" = "$(rsha canary)" ]'

echo "== Workflow-Dateien =="
python3 - "$HERE" <<'PY' && ok "Workflows: nur workflow_dispatch, Rechte minimal, Nebenläufigkeit" || bad "Workflows: Struktur"
import sys, yaml, glob
root = sys.argv[1]
files = sorted(glob.glob(root + '/.github/workflows/*.yml'))
names = [f.split('/')[-1] for f in files]
assert names == ['beta-bypass.yml', 'beta-release.yml', 'stable-release.yml'], names
for f in files:
    d = yaml.safe_load(open(f))
    on = d.get(True, d.get('on'))
    assert list(on.keys()) == ['workflow_dispatch'], (f, on)
    assert d['permissions'] == {}, f
    assert d['concurrency'] == {'group': 'vylaris-release', 'cancel-in-progress': False}, f
    for name, job in d['jobs'].items():
        assert 'permissions' in job, (f, name)
        want = 'write' if name == 'publish' else 'read'
        assert job['permissions'] == {'contents': want}, (f, name, job['permissions'])
    txt = open(f).read()
    assert '--force' not in txt and 'push -f' not in txt, f
    assert 'pull_request_target' not in txt
    assert '${{ inputs.' not in ''.join(l for l in txt.splitlines() if l.strip().startswith('run:')), f
by = {f.split('/')[-1]: open(f).read() for f in files}
assert 'MODE: beta' in by['beta-release.yml'] and 'MODE: stable' in by['stable-release.yml'] and 'MODE: bypass' in by['beta-bypass.yml']
assert 'BETA-UEBERSPRINGEN' in by['beta-bypass.yml']
PY

echo
echo "$PASS bestanden, $FAIL fehlgeschlagen"
[ "$FAIL" = 0 ]
