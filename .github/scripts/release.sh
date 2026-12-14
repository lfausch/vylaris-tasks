#!/usr/bin/env bash
# Gemeinsame Release-Logik der drei Workflows (beta-release, stable-release, beta-bypass).
#
#   release.sh plan    <beta|stable|bypass>   Quelle, Ziel, Version und Tag ermitteln und alle Vorbedingungen prüfen
#   release.sh notes   <beta|stable|bypass>   Release-Notes nach notes.md schreiben
#   release.sh publish <beta|stable|bypass>   Entwurf anlegen, Branch und Tag atomar pushen, Release veröffentlichen
#
# Die Werte kommen ausschliesslich über Umgebungsvariablen (nie über Shell-Interpolation von Workflow-Eingaben).
# Ausgaben von "plan" gehen nach $GITHUB_OUTPUT (ohne GitHub nach stdout).
#
# Regeln, die dieses Skript durchsetzt:
#   * Branches werden nur per Fast-Forward bewegt (kein Merge-Commit, kein Force-Push); das Ziel zeigt danach exakt auf
#     den freigegebenen Quellcommit.
#   * Es werden keine Release-Commits erzeugt. Die Version steht im Tag; das Paket erhält sie beim Bauen.
#   * Tags und Releases werden nie überschrieben. Ein bereits veröffentlichtes Release bricht den Lauf ab.
#   * Ein unvollständiger früherer Lauf (Tag oder Entwurf vorhanden, Release nicht veröffentlicht) wird fortgesetzt.
set -euo pipefail

GH="${GH:-gh}"
REMOTE="${RELEASE_REMOTE:-origin}"
CONFIRM_PHRASE="BETA-UEBERSPRINGEN"
RE_STABLE='^v[0-9]+\.[0-9]+\.[0-9]+$'
RE_BETA='^v[0-9]+\.[0-9]+\.[0-9]+-beta\.[0-9]+$'

die() { echo "::error::$*" >&2; exit 1; }
note() { echo "::notice::$*" >&2; }
warn() { echo "::warning::$*" >&2; }
out() { printf '%s=%s\n' "$1" "$2" >> "${GITHUB_OUTPUT:-/dev/stdout}"; }
summary() { [ -n "${GITHUB_STEP_SUMMARY:-}" ] && printf '%s\n' "$*" >> "$GITHUB_STEP_SUMMARY" || true; }

# ---------- Hilfsfunktionen ----------
valid_base() { [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; }
# semver_gt A B: A ist grösser als B
semver_gt() { [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -n1)" = "$1" ]; }
semver_max() { printf '%s\n' "$@" | sort -V | tail -n1; }
next_patch() { IFS=. read -r a b c <<<"$1"; echo "$a.$b.$((c + 1))"; }

stable_tags() { git tag -l 'v*' | grep -E "$RE_STABLE" | sort -V || true; }
beta_tags() { git tag -l 'v*' | grep -E "$RE_BETA" | sort -V || true; }
latest_stable() { local t; t="$(stable_tags | tail -n1)"; echo "${t#v}"; }
latest_stable_or_zero() { local v; v="$(latest_stable)"; echo "${v:-0.0.0}"; }

# Basisversion der höchsten Beta-Linie, für die es noch keine Stable-Version gibt
open_beta_base() {
  local t b best=""
  while IFS= read -r t; do
    [ -n "$t" ] || continue
    b="${t#v}"; b="${b%-beta.*}"
    git rev-parse -q --verify "refs/tags/v$b" >/dev/null && continue
    best="$(semver_max ${best:+"$best"} "$b")"
  done < <(beta_tags)
  echo "$best"
}

branch_sha() { git rev-parse -q --verify "refs/remotes/$REMOTE/$1^{commit}" 2>/dev/null || true; }
tag_commit() { git rev-parse -q --verify "refs/tags/$1^{commit}" 2>/dev/null || true; }
is_ancestor() { git merge-base --is-ancestor "$1" "$2"; }

# release_state TAG -> none | draft | published
release_state() {
  local j
  if ! j="$($GH release view "$1" --json isDraft 2>/dev/null)"; then echo none; return; fi
  if grep -q '"isDraft":[[:space:]]*true' <<<"$j"; then echo draft; else echo published; fi
}

version_file_at() { git show "$1:VERSION" 2>/dev/null | tr -d ' \r\n' || true; }

project_name() {
  [ -n "${RELEASE_PROJECT:-}" ] && { echo "$RELEASE_PROJECT"; return; }
  local n
  n="$(sed -n 's/^# \(.*\)$/\1/p' README.md 2>/dev/null | head -n1 | tr -d '\r')"
  echo "${n:-${GITHUB_REPOSITORY##*/}}"
}

fetch_all() {
  git fetch --quiet --prune "$REMOTE" "+refs/heads/*:refs/remotes/$REMOTE/*"
  git fetch --quiet --tags --force "$REMOTE" 2>/dev/null || git fetch --quiet --tags "$REMOTE"
  if [ "$(git rev-parse --is-shallow-repository)" = "true" ]; then git fetch --quiet --unshallow "$REMOTE"; fi
}

# ---------- plan ----------
cmd_plan() {
  local mode="$1" src_branch dst_branch release_type prerelease=false
  local input_version="${INPUT_VERSION:-}" pin="${INPUT_SOURCE_SHA:-}"
  case "$mode" in
    beta)   src_branch=canary; dst_branch=beta; release_type="Beta (Pre-Release)"; prerelease=true ;;
    stable) src_branch=beta;   dst_branch=main; release_type="Stable" ;;
    bypass) src_branch=canary; dst_branch=main; release_type="Stable (Beta-Bypass)" ;;
    *) die "Unbekannter Modus: $mode" ;;
  esac
  fetch_all

  [ -z "$input_version" ] || valid_base "$input_version" || die "Ungültige Version «$input_version». Erwartet X.Y.Z ohne «v» und ohne Beta-Zusatz."

  if [ "$mode" = bypass ]; then
    [ "${INPUT_CONFIRM:-}" = "$CONFIRM_PHRASE" ] || die "Beta-Bypass nicht bestätigt. Im Feld «confirm» muss exakt $CONFIRM_PHRASE stehen."
    [ -n "$(tr -d '[:space:]' <<<"${INPUT_REASON:-}")" ] || die "Beta-Bypass braucht eine Begründung (Feld «reason»)."
  fi

  local src dst main_sha
  src="$(branch_sha "$src_branch")"; [ -n "$src" ] || die "Quellbranch $src_branch existiert nicht im Remote."
  if [ -n "$pin" ]; then
    [[ "$pin" =~ ^[0-9a-fA-F]{7,40}$ ]] || die "source_sha ist keine gültige Commit-ID."
    local pinned; pinned="$(git rev-parse -q --verify "$pin^{commit}" 2>/dev/null || true)"
    [ -n "$pinned" ] || die "Der Commit $pin ist nicht verfügbar."
    [ "$pinned" = "$src" ] || die "source_sha ($pinned) ist nicht mehr der Stand von $src_branch ($src). Der Branch hat sich verändert; Lauf bewusst abgebrochen."
  fi
  git cat-file -e "$src^{commit}" || die "Quellcommit $src ist nicht verfügbar."
  dst="$(branch_sha "$dst_branch")"
  main_sha="$(branch_sha main)"
  [ -n "$main_sha" ] || die "Branch main existiert nicht im Remote."

  local tag base="" n resume=none
  local ls; ls="$(latest_stable_or_zero)"

  case "$mode" in
    beta)
      if [ -n "$dst" ]; then
        is_ancestor "$dst" "$src" || die "$dst_branch ($dst) ist kein Vorfahre von $src_branch ($src). Das wäre kein Fast-Forward; $dst_branch enthält Commits, die $src_branch nicht hat. Es wird nicht erzwungen: Abweichung manuell klären."
      fi
      is_ancestor "$main_sha" "$src" || die "main enthält Commits, die $src_branch nicht hat. Zuerst main in $src_branch zurückführen, sonst gingen sie beim nächsten Stable-Release verloren."
      # Bereits mit einer Beta-Version versehen?
      local existing; existing="$(git tag --points-at "$src" | grep -E "$RE_BETA" | sort -V | tail -n1 || true)"
      if [ -n "$existing" ]; then
        local st; st="$(release_state "$existing")"
        [ "$st" != published ] || die "Dieser Stand ist bereits als $existing veröffentlicht. Kein neuer Commit auf $src_branch seit dem letzten Beta-Release."
        tag="$existing"; base="${tag#v}"; base="${base%-beta.*}"; resume=tag
        note "Unvollständiger Lauf erkannt: $tag existiert, das Release ist nicht veröffentlicht. Es wird fortgesetzt."
      else
        if [ -n "$input_version" ]; then base="$input_version"
        else
          local vf; vf="$(version_file_at "$src")"
          local cands=("$(next_patch "$ls")")
          valid_base "$vf" && semver_gt "$vf" "$ls" && cands+=("$vf")
          local ob; ob="$(open_beta_base)"; [ -n "$ob" ] && cands+=("$ob")
          base="$(semver_max "${cands[@]}")"
        fi
        semver_gt "$base" "$ls" || die "Version $base ist nicht grösser als die letzte Stable-Version $ls."
        n=1
        while git rev-parse -q --verify "refs/tags/v$base-beta.$n" >/dev/null; do n=$((n + 1)); done
        tag="v$base-beta.$n"
      fi
      ;;
    stable)
      [ -n "$dst" ] || die "Zielbranch $dst_branch existiert nicht im Remote."
      local btag; btag="$(git tag --points-at "$src" | grep -E "$RE_BETA" | sort -V | tail -n1 || true)"
      [ -n "$btag" ] || die "$src_branch ($src) ist kein veröffentlichter Beta-Stand: Auf diesem Commit liegt kein Beta-Tag. Zuerst den Workflow «Beta-Release» ausführen."
      local bst; bst="$(release_state "$btag")"
      [ "$bst" = published ] || die "Zum Tag $btag existiert kein veröffentlichtes Beta-Release (Status: $bst)."
      base="${btag#v}"; base="${base%-beta.*}"
      if [ -n "$input_version" ] && [ "$input_version" != "$base" ]; then
        die "Beta und Stable passen nicht zusammen: $src_branch steht auf $btag (Basis $base), eingegeben wurde $input_version."
      fi
      is_ancestor "$dst" "$src" || die "$dst_branch ($dst) ist kein Vorfahre von $src_branch ($src). Das wäre kein Fast-Forward (z. B. wurde zwischenzeitlich ein Beta-Bypass veröffentlicht, der neuer ist als beta). Zuerst Beta-Release aus dem aktuellen canary ausführen."
      tag="v$base"
      ;;
    bypass)
      is_ancestor "$main_sha" "$src" || die "main ($main_sha) ist kein Vorfahre von $src_branch ($src). Das wäre kein Fast-Forward; es wird nicht erzwungen."
      dst="$main_sha"
      local existing; existing="$(git tag --points-at "$src" | grep -E "$RE_STABLE" | sort -V | tail -n1 || true)"
      if [ -n "$existing" ]; then
        local st; st="$(release_state "$existing")"
        [ "$st" != published ] || die "Dieser Stand ist bereits als $existing veröffentlicht."
        tag="$existing"; base="${tag#v}"; resume=tag
        note "Unvollständiger Lauf erkannt: $tag existiert, das Release ist nicht veröffentlicht. Es wird fortgesetzt."
      else
        if [ -n "$input_version" ]; then base="$input_version"
        else
          local vf; vf="$(version_file_at "$src")"
          local cands=("$(next_patch "$ls")")
          valid_base "$vf" && semver_gt "$vf" "$ls" && cands+=("$vf")
          local ob; ob="$(open_beta_base)"; [ -n "$ob" ] && cands+=("$ob")
          base="$(semver_max "${cands[@]}")"
        fi
        tag="v$base"
      fi
      ;;
  esac

  # Gemeinsame Prüfungen für Stable-Tags
  if [ "$mode" != beta ] && [ "$resume" = none ]; then
    local existing_tag_commit; existing_tag_commit="$(tag_commit "$tag")"
    if [ -n "$existing_tag_commit" ]; then
      if [ "$existing_tag_commit" = "$src" ]; then
        local st; st="$(release_state "$tag")"
        [ "$st" != published ] || die "Die Version $base wurde bereits als $tag veröffentlicht. Es wird nichts erneut veröffentlicht."
        resume=tag; note "Unvollständiger Lauf erkannt: $tag existiert, das Release ist nicht veröffentlicht. Es wird fortgesetzt."
      else
        die "Der Tag $tag existiert bereits und zeigt auf einen anderen Commit ($existing_tag_commit). Tags werden nie überschrieben."
      fi
    fi
    if [ "$resume" = none ]; then
      [ "$(release_state "$tag")" = none ] || die "Zum Tag $tag existiert bereits ein Release. Es wird nicht ersetzt."
      semver_gt "$base" "$ls" || die "Version $base ist nicht grösser als die letzte Stable-Version $ls."
    fi
  fi
  if [ "$mode" = beta ] && [ "$resume" = none ]; then
    [ "$(release_state "$tag")" = none ] || die "Zum Tag $tag existiert bereits ein Release."
  fi

  # Vorheriger Release für die Release-Notes
  local prev=""
  if [ "$mode" = beta ]; then
    prev="$(git describe --tags --abbrev=0 --match 'v[0-9]*' "$src^" 2>/dev/null || true)"
  else
    prev="$(git describe --tags --abbrev=0 --match 'v[0-9]*' --exclude '*-beta.*' "$src^" 2>/dev/null || true)"
    [ "$prev" != "$tag" ] || prev=""
  fi

  local version="${tag#v}"
  local vfile; vfile="$(version_file_at "$src")"
  [ "$vfile" = "$base" ] || warn "Die Datei VERSION im Quellcommit enthält «$vfile», veröffentlicht wird $base. Das Paket erhält $version; zur Übereinstimmung VERSION auf $base setzen, sobald die nächste Version in $src_branch beginnt."
  local project; project="$(project_name)"
  local title
  if [ "$prerelease" = true ]; then title="$project v${base} Beta ${tag##*-beta.}"; else title="$project v$version"; fi

  out mode "$mode"
  out source_branch "$src_branch"
  out target_branch "$dst_branch"
  out source_sha "$src"
  out target_sha_before "${dst:-}"
  out base_version "$base"
  out version "$version"
  out tag "$tag"
  out title "$title"
  out prerelease "$prerelease"
  out release_type "$release_type"
  out previous_ref "$prev"
  out resume "$resume"

  summary "### Plan: $title"
  summary "| | |"; summary "|---|---|"
  summary "| Typ | $release_type |"; summary "| Quelle | \`$src_branch\` @ \`${src:0:12}\` |"
  summary "| Ziel | \`$dst_branch\` |"; summary "| Tag | \`$tag\` |"
  summary "| Fortsetzung | $resume |"
  echo "Plan: $title | $src_branch ${src:0:12} -> $dst_branch | Tag $tag | Fortsetzung: $resume" >&2
}

# ---------- notes ----------
cmd_notes() {
  local mode="$1" repo="${GITHUB_REPOSITORY:-}" range
  local tag="${TAG:?}" version="${VERSION:?}" sha="${SOURCE_SHA:?}" sb="${SOURCE_BRANCH:?}" tb="${TARGET_BRANCH:?}"
  local prev="${PREVIOUS_REF:-}" rtype="${RELEASE_TYPE:?}" base="${BASE_VERSION:?}"
  local out_file="${NOTES_FILE:-notes.md}"
  if [ -n "$prev" ] && git rev-parse -q --verify "refs/tags/$prev" >/dev/null; then range="$prev..$sha"; else range="$sha"; fi

  local breaking="" feat="" fix="" improve="" other="" line subj hash
  while IFS=$'\t' read -r hash subj; do
    [ -n "$hash" ] || continue
    [[ "$subj" =~ ^Release\ v[0-9] ]] && continue
    line="- $subj (\`$hash\`)"
    if [[ "$subj" =~ ^[A-Za-z]+(\([^\)]*\))?!: ]] || git show -s --format=%B "$hash" | grep -q '^BREAKING CHANGE'; then breaking+="$line"$'\n'
    elif [[ "$subj" =~ ^(feat|feature)(\([^\)]*\))?: ]] || [[ "$subj" =~ ^(Neu|Neue|Neues|Feature)(:|\ ) ]]; then feat+="$line"$'\n'
    elif [[ "$subj" =~ ^(fix|bugfix)(\([^\)]*\))?: ]] || [[ "$subj" =~ ^(Fix|Behebe|Behoben|Korrigiere|Fehler)(:|\ ) ]]; then fix+="$line"$'\n'
    elif [[ "$subj" =~ ^(perf|refactor|style|improve)(\([^\)]*\))?: ]] || [[ "$subj" =~ ^(Verbessere|Verbessert|Optimiere|Überarbeite)(:|\ ) ]]; then improve+="$line"$'\n'
    else other+="$line"$'\n'; fi
  done < <(git log --no-merges --pretty=$'%h\t%s' "$range" | head -n 300)

  {
    echo "| | |"; echo "|---|---|"
    echo "| Version | $version |"
    echo "| Release-Typ | $rtype |"
    echo "| Quellbranch | \`$sb\` |"
    echo "| Zielbranch | \`$tb\` |"
    echo "| Quellcommit | \`$sha\` |"
    echo "| Release-Tag | \`$tag\` |"
    echo
    if [ "$mode" = bypass ]; then
      local reason; reason="$(tr '\r\n' '  ' <<<"${INPUT_REASON:-}" | sed 's/  */ /g; s/^ //; s/ $//')"
      echo "> **Beta-Bypass:** Dieser Release stammt direkt aus \`canary\`. Die Beta-Stufe wurde übersprungen, \`beta\` blieb unverändert."
      echo ">"
      echo "> Begründung: ${reason:0:500}"
      echo
    fi
    if [ "$mode" = beta ]; then
      echo "> Vorabversion zum Testen. Sie wird vom Updater bestehender Installationen nicht angeboten."
      echo
    fi
    if [ -f CHANGELOG.md ] && grep -q "^## \[$base\]" CHANGELOG.md; then
      echo "## Versionshinweise"; echo
      awk -v v="$base" '$0 ~ "^## \\["v"\\]" {f=1; next} /^## \[/ {f=0} f' CHANGELOG.md | sed -e :a -e '/^\n*$/{$d;N;ba' -e '}'
      echo
    fi
    [ -z "$breaking" ] || { echo "## Breaking Changes"; echo; printf '%s' "$breaking"; echo; }
    [ -z "$feat" ] || { echo "## Neue Funktionen"; echo; printf '%s' "$feat"; echo; }
    [ -z "$fix" ] || { echo "## Fehlerbehebungen"; echo; printf '%s' "$fix"; echo; }
    [ -z "$improve" ] || { echo "## Verbesserungen"; echo; printf '%s' "$improve"; echo; }
    [ -z "$other" ] || { echo "## Weitere Änderungen"; echo; printf '%s' "$other"; echo; }
    if [ -z "$breaking$feat$fix$improve$other" ]; then echo "Keine neuen Commits seit ${prev:-dem Anfang}."; echo; fi
    if [ -n "$prev" ] && [ -n "$repo" ]; then echo "**Alle Änderungen:** https://github.com/$repo/compare/$prev...$tag"; echo; fi
    if [ "$mode" != beta ]; then
      echo "Installation: ZIP entpacken (die Dateien liegen direkt im Wurzelverzeichnis), in das Document-Root hochladen und \`setup.php\` im Browser öffnen. Bestehende Installationen aktualisieren sich in den Einstellungen unter «Updates»."
    else
      echo "Installation nur zu Testzwecken: ZIP entpacken, in das Document-Root hochladen und \`setup.php\` im Browser öffnen."
    fi
  } > "$out_file"
  echo "Release-Notes: $out_file" >&2
}

# ---------- publish ----------
cmd_publish() {
  local mode="$1"
  local tag="${TAG:?}" version="${VERSION:?}" sha="${SOURCE_SHA:?}" tb="${TARGET_BRANCH:?}" title="${TITLE:?}"
  local prerelease="${PRERELEASE:?}" dry="${DRY_RUN:-false}" notes="${NOTES_FILE:-notes.md}" assets_dir="${ASSETS_DIR:-dist}"
  local assets=()
  while IFS= read -r f; do assets+=("$f"); done < <(find "$assets_dir" -maxdepth 1 -type f \( -name '*.zip' -o -name '*.sha256' \) | sort)
  [ ${#assets[@]} -eq 2 ] || die "Erwartet werden genau zwei Dateien (ZIP und sha256) in $assets_dir, gefunden: ${#assets[@]}."
  [ -s "$notes" ] || die "Release-Notes fehlen ($notes)."

  git cat-file -e "$sha^{commit}" || die "Quellcommit $sha ist nicht verfügbar."
  fetch_all
  # Zustand direkt vor der Veröffentlichung noch einmal prüfen (Wettlauf mit anderen Pushes)
  local cur_src; cur_src="$(branch_sha "${SOURCE_BRANCH:?}")"
  [ "$cur_src" = "$sha" ] || die "${SOURCE_BRANCH} hat sich seit der Planung verändert ($sha -> $cur_src). Abbruch ohne Änderungen."
  local dst; dst="$(branch_sha "$tb")"
  if [ -n "$dst" ] && [ "$dst" != "$sha" ]; then is_ancestor "$dst" "$sha" || die "$tb ($dst) ist kein Vorfahre von $sha. Kein Fast-Forward, Abbruch ohne Änderungen."; fi
  local tc; tc="$(tag_commit "$tag")"
  [ -z "$tc" ] || [ "$tc" = "$sha" ] || die "Der Tag $tag zeigt auf einen anderen Commit. Tags werden nie überschrieben."
  local st; st="$(release_state "$tag")"
  [ "$st" != published ] || die "Das Release $tag ist bereits veröffentlicht."

  local push_branch=true push_tag=true
  [ "$dst" != "$sha" ] || push_branch=false
  if [ -n "$tc" ] && git ls-remote --exit-code --tags "$REMOTE" "refs/tags/$tag" >/dev/null 2>&1; then push_tag=false; fi

  echo "Veröffentlichung: $title"
  echo "  Quellcommit : $sha"
  echo "  Zielbranch  : $tb (${dst:-neu}) -> $sha  [Push: $push_branch]"
  echo "  Tag         : $tag  [Push: $push_tag]"
  echo "  Release     : Pre-Release=$prerelease, Entwurf vorhanden: $([ "$st" = draft ] && echo ja || echo nein)"
  if [ "$dry" = true ]; then
    summary "### Trockenlauf: nichts wurde verändert"
    summary "Würde \`$tb\` auf \`${sha:0:12}\` setzen und \`$tag\` veröffentlichen."
    echo "Trockenlauf: keine Änderung an Branches, Tags oder Releases."
    return 0
  fi

  git config user.name "github-actions[bot]"
  git config user.email "41898282+github-actions[bot]@users.noreply.github.com"

  # 1. Entwurf mit Dateien und Notes anlegen (noch nicht öffentlich, noch kein Tag)
  local created_draft=false
  if [ "$st" = none ]; then
    local args=(release create "$tag" --draft --target "$sha" --title "$title" --notes-file "$notes")
    [ "$prerelease" != true ] || args+=(--prerelease)
    $GH "${args[@]}" "${assets[@]}" || die "Entwurf konnte nicht angelegt werden. Es wurde nichts verändert."
    created_draft=true
  else
    $GH release edit "$tag" --title "$title" --notes-file "$notes" >/dev/null
    $GH release upload "$tag" "${assets[@]}" --clobber >/dev/null
  fi

  # 2. Tag lokal anlegen, dann Branch und Tag in EINEM atomaren Push (ohne Force)
  if [ -z "$tc" ]; then git tag -a "$tag" "$sha" -m "$title"; fi
  local refspecs=()
  [ "$push_branch" != true ] || refspecs+=("$sha:refs/heads/$tb")
  [ "$push_tag" != true ] || refspecs+=("refs/tags/$tag")
  if [ ${#refspecs[@]} -gt 0 ]; then
    if ! git push --atomic "$REMOTE" "${refspecs[@]}"; then
      [ "$created_draft" != true ] || $GH release delete "$tag" --yes >/dev/null 2>&1 || true
      git tag -d "$tag" >/dev/null 2>&1 || true
      die "Push abgelehnt (Branch-Schutz, Berechtigung oder Wettlauf). Es wurde nichts veröffentlicht. Hinweise: docs/07-release-system.md, Abschnitt Branch-Schutz."
    fi
  fi

  # 3. Veröffentlichen
  local pub=(release edit "$tag" --draft=false --prerelease="$prerelease")
  if [ "$prerelease" = true ]; then pub+=(--latest=false); else pub+=(--latest); fi
  if ! $GH "${pub[@]}" >/dev/null; then
    die "Branch und Tag sind gesetzt, aber das Release $tag konnte nicht veröffentlicht werden. Den Workflow erneut ausführen: er setzt den unvollständigen Lauf fort."
  fi

  # 4. Ergebnis gegenprüfen
  local remote_head; remote_head="$(git ls-remote "$REMOTE" "refs/heads/$tb" | cut -f1)"
  [ "$remote_head" = "$sha" ] || die "Nachprüfung fehlgeschlagen: $tb steht auf $remote_head statt $sha."
  [ "$(release_state "$tag")" = published ] || die "Nachprüfung fehlgeschlagen: $tag ist nicht veröffentlicht."
  echo "Fertig: $title ($tag) veröffentlicht, $tb steht auf $sha."
  summary "### Veröffentlicht: $title"
  summary "\`$tb\` = \`$sha\`, Tag \`$tag\`"
}

main() {
  local cmd="${1:-}" mode="${2:-}"
  case "$cmd" in
    plan) cmd_plan "$mode" ;;
    notes) cmd_notes "$mode" ;;
    publish) cmd_publish "$mode" ;;
    *) echo "Aufruf: release.sh plan|notes|publish beta|stable|bypass" >&2; exit 2 ;;
  esac
}
main "$@"
