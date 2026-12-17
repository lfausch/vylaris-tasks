# Release-System

Dieses Dokument beschreibt, was im Repository tatsächlich umgesetzt ist: drei manuell gestartete GitHub-Workflows, ein gemeinsames Skript, ein Starter-Skript für die Konsole bzw. Claude Code und einen Test.

## Branches

| Branch | Zweck | Wer bewegt ihn |
|---|---|---|
| `canary` | Aktive Entwicklung, neue Funktionen und Fehlerbehebungen | Entwicklerinnen, Entwickler und Claude per Push |
| `beta` | Bewusst veröffentlichte Beta-Stände | nur der Workflow **Beta-Release** |
| `main` | Freigegebene Stable-Stände | nur **Stable-Release** und **Beta-Bypass** |

Wege: `canary → beta → main` (regulär) und `canary → main` (Beta-Bypass). Kein Push löst irgendetwas aus: Die drei Workflows haben ausschliesslich den Trigger `workflow_dispatch`, es gibt keine weiteren Workflows im Repository.

Die Übernahme ist ein **Fast-Forward**: Das Ziel zeigt danach auf genau denselben Commit wie die Quelle. Es entstehen keine Merge- und keine Release-Commits, und es wird nie mit Force gepusht. Ist ein Fast-Forward nicht möglich (das Ziel enthält Commits, die die Quelle nicht hat), bricht der Lauf mit einer Erklärung ab.

## Workflows

Start: GitHub, **Actions**, Workflow wählen, **Run workflow**. Für echte Releases muss der Workflow aus dem Standardbranch (`main`) gestartet werden; der Trockenlauf geht von jedem Branch.

| Workflow | Quelle → Ziel | Ergebnis |
|---|---|---|
| Beta-Release (`beta-release.yml`) | `canary` → `beta` | Tag `vX.Y.Z-beta.N`, GitHub Pre-Release |
| Stable-Release (`stable-release.yml`) | `beta` → `main` | Tag `vX.Y.Z`, reguläres Release |
| Beta-Bypass (`beta-bypass.yml`) | `canary` → `main` | Tag `vX.Y.Z`, reguläres Release, `beta` unverändert |

### Eingaben

| Eingabe | Workflow | Bedeutung |
|---|---|---|
| `version` | alle | Optional, `X.Y.Z` ohne `v`. Leer = automatische Ermittlung (siehe Versionierung). Bei Stable muss sie zur Beta-Basis passen |
| `source_sha` | alle | Optional, Quellcommit festnageln. Steht der Quellbranch nicht mehr genau darauf, bricht der Lauf ab |
| `dry_run` | alle | Alles prüfen und das Paket bauen, aber keinen Branch, Tag oder Release verändern (Paket als Artefakt, 7 Tage) |
| `confirm` | Beta-Bypass | Muss exakt `BETA-UEBERSPRINGEN` lauten |
| `reason` | Beta-Bypass | Begründung, erscheint in den Release-Notes |

### Ablauf (jeder Workflow, drei Jobs)

1. **Planen und prüfen** (`contents: read`): Quellbranch und Quellcommit ermitteln und festhalten, Fast-Forward-Fähigkeit, Version, Tag und vorhandene Releases prüfen.
2. **Prüfen und Paket bauen** (`contents: read`): den festgehaltenen Quellcommit auschecken, `.github/scripts/quality.sh` ausführen (PHP- und JS-Syntax, API-Dokumentation gegen Routen, Shell-Skripte, Versionsdatei), das Installationspaket bauen und prüfen (Prüfsumme, Inhalt, Version). Schlägt etwas fehl, endet der Lauf, bevor irgendetwas verändert wurde.
3. **Veröffentlichen** (`contents: write`): Release-Notes erzeugen, Zustand erneut prüfen, einen **Entwurf** mit Dateien anlegen, Branch und Tag in **einem atomaren Push** (ohne Force) setzen, den Entwurf veröffentlichen und das Ergebnis gegenprüfen (Zielbranch steht auf dem Quellcommit, Release ist veröffentlicht).

Alle drei Workflows teilen die Concurrency-Gruppe `vylaris-release` (ohne Abbruch laufender Läufe): Es läuft immer nur ein Release; GitHub hält höchstens einen weiteren wartend.

### Release-Konvention

| | Beta | Stable / Bypass |
|---|---|---|
| Tag | `v1.67.0-beta.1` | `v1.67.0` |
| Titel | `<Projekt> v1.67.0 Beta 1` | `<Projekt> v1.67.0` |
| Pre-Release | ja | nein, als «Latest» markiert |

Der Projektname stammt aus der ersten Überschrift der `README.md` (hier `VylarisTasks`). Das Paket heisst `vylaris-tasks-<Version>.zip` mit `.sha256`.

### Release-Notes

Jeder Release enthält eine Tabelle mit Version, Release-Typ, Quellbranch, Zielbranch, Quellcommit und Tag. Darunter: der passende Abschnitt aus `CHANGELOG.md` (wenn `## [X.Y.Z]` existiert) und die Commits seit dem letzten Release, einsortiert nach Commit-Präfix: `feat:` oder «Neu …» (Neue Funktionen), `fix:` oder «Fix/Behebe …» (Fehlerbehebungen), `perf:`, `refactor:`, «Verbessere …» (Verbesserungen), `!:` oder `BREAKING CHANGE` (Breaking Changes), alles andere unter «Weitere Änderungen». Die Einordnung beruht nur auf dem Anfang der Commit-Meldung; Commits ohne diese Präfixe landen unter «Weitere Änderungen». Beim Beta-Bypass steht oben ein Hinweis, dass die Beta-Stufe übersprungen wurde, samt Begründung. Der Vergleichsbereich beginnt beim vorherigen Release (Beta: letzter Tag, Stable: letzter Stable-Tag).

## Versionierung

SemVer, die Version steht im **Git-Tag**. Die Workflows erzeugen keine Commits, damit das Ziel exakt dem Quellcommit entspricht. Das Paket erhält die Version beim Bauen (`PACKAGE_VERSION` in `build/package.sh`, die Datei `VERSION` im ZIP enthält z. B. `1.67.0` oder `1.67.0-beta.1`). Die Datei `VERSION` im Repository wird von den Workflows nicht verändert.

**Automatische Ermittlung** (wenn `version` leer ist), für Beta und Bypass: das Maximum aus
1. letzter Stable-Version + 1 in der letzten Stelle,
2. dem Inhalt von `VERSION` im Quellcommit, falls grösser als die letzte Stable-Version,
3. der Basis einer offenen Beta-Linie (Beta-Tag ohne zugehörigen Stable-Tag).

Beta-Nummer: höchste vorhandene `-beta.N` dieser Basis plus 1. Stable: die Basis des Beta-Tags, der auf dem Stand von `beta` liegt. Weicht `VERSION` im Quellcommit von der Release-Version ab, gibt der Lauf eine Warnung aus; empfohlen ist, `VERSION` auf `canary` zu Beginn der nächsten Version zu erhöhen.

**Schutz vor Überschreiben und Duplikaten**
- Tags werden nie überschrieben; zeigt ein Tag auf einen anderen Commit, bricht der Lauf ab.
- Ein veröffentlichtes Release wird nie ersetzt. Ein zweiter Aufruf für denselben Stand bricht mit «bereits veröffentlicht» ab.
- Ein Stable-Release ist nur aus einem Stand möglich, auf dem ein veröffentlichter Beta-Tag liegt, und die Version muss zur Beta-Basis passen. Wurde die Beta-Version schon als Stable veröffentlicht, wird das erkannt.
- Die Version muss grösser als die letzte Stable-Version sein.
- Unvollständiger Lauf (z. B. Netzwerkfehler nach dem Push): Tag und Branch sind gesetzt, das Release ist noch ein Entwurf. Erneut ausführen setzt den Lauf fort und veröffentlicht, ohne Duplikat. Scheitert der Push selbst, wird der angelegte Entwurf wieder gelöscht und nichts bleibt zurück.

**Updater und Kanäle:** Auf der Update-Seite (Einstellungen, Updates) wählen Administratoren den Kanal. «Stable» (Standard) liest `releases/latest`; GitHub schliesst Pre-Releases und Entwürfe dort aus. «Beta» liest die letzten 30 Releases und nimmt die neueste Version, auch eine Vorabversion `vX.Y.Z-beta.N` (eine Stable-Version ist neuer als ihre Betas). Entwürfe werden nie angeboten. Ein Wechsel von Beta zurück auf Stable installiert nichts Älteres: Ein Update erscheint erst, wenn es eine neuere Stable-Version gibt. Der Kanal steht in der Einstellung `update_channel`; `canary` ist kein Update-Kanal, weil dafür keine Releases entstehen.

## Erforderliche GitHub-Einstellungen

- **Actions-Rechte** (Settings, Actions, General, Workflow permissions): *Read and write permissions* oder mindestens, dass die Workflows ihre `permissions` selbst anfordern dürfen.
- **Branches** `canary`, `beta`, `main` müssen im Remote existieren (`beta` wird beim ersten Beta-Release sonst angelegt).
- **Branch-Schutz / Rulesets:** `beta` und `main` sollen keine direkten Pushes von Personen erlauben, ausser dem Release-Mechanismus. Der Fast-Forward-Push der Workflows ist ein direkter Push. Ist er durch Schutzregeln blockiert, gibt es zwei Wege:
  1. Im Ruleset den Bypass für «GitHub Actions» bzw. für die verwendete App erlauben, oder
  2. das Secret `RELEASE_TOKEN` setzen (siehe unten), dessen Inhaber den Bypass hat.

  Nicht verwendbar sind Regeln, die Pull Requests oder «Require linear history mit Merge-Commit» erzwingen und keine Bypass-Ausnahme haben: Ein PR-Merge würde einen neuen Commit erzeugen und die geforderte Commit-Identität brechen. Eine automatische PR-Lösung ist nicht implementiert.
- **Tag-Schutz:** Ein Ruleset für `v*` kann Löschen und Verschieben verbieten (Erstellen für den Release-Mechanismus erlauben).
- `canary` kann frei gepusht werden.

## Authentifizierung

- Die Workflows nutzen standardmässig `GITHUB_TOKEN` mit `contents: write` nur im Job «Veröffentlichen». Es sind keine Secrets nötig.
- `GITHUB_TOKEN` löst keine weiteren Workflows aus. Das ist hier gewollt: Die drei Workflows sollen sich nicht gegenseitig starten.
- **Optional `RELEASE_TOKEN`** (Repository-Secret): ein feingranulares Token (oder ein GitHub-App-Token) nur für dieses Repository mit *Contents: Read and write*. Es wird ausschliesslich für den Git-Push verwendet und nur nötig, wenn Branch-Schutz Pushes mit `GITHUB_TOKEN` verhindert. Das Release selbst legt weiterhin `GITHUB_TOKEN` an.
- **Für Claude Code und die Konsole** (`build/release-dispatch.sh`): `gh` muss angemeldet sein (`gh auth login` oder `GH_TOKEN`). Das Token braucht *Actions: Read and write* (Workflow starten, Lauf lesen), *Contents: Read* und *Metadata: Read*. Es gehört nie ins Repository.

## Claude Code

Die Regeln stehen in `CLAUDE.md`, zusätzlich verlangt `.claude/settings.json` eine Bestätigung bei Stable und Bypass und verbietet Force-Pushes.

- **Beta-Release:** nach einer abgeschlossenen Aufgabe, Tests grün, alles auf `canary` gepusht: `build/release-dispatch.sh beta --tests-passed`. Das Skript prüft Branch, sauberen Arbeitsbaum, gepushten Stand und die lokale Qualitätsprüfung, startet den Workflow mit festgenageltem Quellcommit, wartet, und prüft Lauf, Pre-Release, Tag und Zielbranch gegen GitHub. Nur dann wird Erfolg gemeldet, mit Version und Tag. Kein Release bei jedem Push oder kleinen Fix.
- **Stable-Release:** Freigabe durch den Nutzer. Claude startet ihn nie von selbst, auch nicht nach einem Beta-Release. Auf ausdrückliche Anweisung: `build/release-dispatch.sh stable --approved-by-user`.
- **Beta-Bypass:** nur auf ausdrückliche Anweisung bzw. eindeutige Freigabe. Claude sagt vorher, dass `beta` übersprungen wird, `canary` direkt produktiv geht und ein regulärer Stable-Release entsteht. Dann `build/release-dispatch.sh bypass --approved-by-user --reason "…"`. Im Workflow selbst schützt zusätzlich das Pflichtfeld `confirm`.

Jedes Skript kann auch von Hand genutzt werden; `--dry-run` startet den Trockenlauf.

## Fehlerbehandlung

| Meldung | Bedeutung und Abhilfe |
|---|---|
| «kein Vorfahre … kein Fast-Forward» | Das Ziel enthält Commits, die die Quelle nicht hat. Nicht erzwingen: Abweichung klären |
| «main enthält Commits, die canary nicht hat» | Zuerst `main` nach `canary` zurückführen |
| «kein veröffentlichter Beta-Stand» | Zuerst Beta-Release ausführen |
| «bereits veröffentlicht» | Für diesen Stand existiert schon ein Release. Neuer Commit auf `canary` nötig |
| «hat sich seit der Planung verändert» | Der Quellbranch ist während des Laufs weitergewandert. Neu starten |
| «Push abgelehnt» | Branch-Schutz oder fehlende Berechtigung, siehe oben. Nichts wurde veröffentlicht |
| «konnte nicht veröffentlicht werden» | Branch und Tag stehen schon. Workflow erneut ausführen, er setzt fort |
| Qualitätsprüfung fehlgeschlagen | Fehler beheben, auf `canary` pushen, neu starten |

## Prüfung der Pipeline

`bash tests/test_release.sh` testet die Logik gegen ein lokales Testrepo mit simuliertem `gh` (Fast-Forward, Beta-Nummerierung, Versionsprüfung, Tag-Schutz, Duplikate, Wettlauf, Branch-Schutz, Wiederaufnahme, Beta-Bypass, Notes, Starter-Skript, Struktur der Workflow-Dateien). Zusätzlich wurden die Workflows mit `actionlint` geprüft. Ein echter Lauf auf GitHub, einschliesslich der tatsächlichen Branch-Schutzregeln, ist damit nicht abgedeckt; dafür gibt es den Trockenlauf.

## Grenzen

- Die Qualitätsprüfung im Workflow deckt nur ab, was ohne Datenbank und Browser läuft. Die Integrationstests (`tests/*.py`) laufen vor dem Beta-Release lokal; Claude bestätigt das mit `--tests-passed`.
- Actions sind auf Hauptversionen gepinnt (`@v4`), nicht auf Commit-SHAs.

## Anzeige in der App

Einstellungen, Updates zeigt neben dem Kanal eine Statuskarte, die Release-Notizen der verfügbaren Version und einen Versionsverlauf des gewählten Kanals (GitHub-Releases, eine Stunde zwischengespeichert; «Stable» ohne Vorabversionen). Die Notizen stammen aus den Release-Beschreibungen, die `release.sh` erzeugt, und werden mit einem kleinen, sicheren Markdown-Renderer dargestellt. Ohne Verbindung zu GitHub erscheint das lokale `CHANGELOG.md`.
