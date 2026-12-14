# Arbeitsregeln für Claude (VylarisTasks)

## Branches
- Entwicklung findet auf `canary` statt. Nie direkt auf `beta` oder `main` pushen.
- `beta` und `main` bewegen ausschliesslich die Release-Workflows (Fast-Forward, kein Force-Push).
- Details: `docs/07-release-system.md`.

## Beta-Release (darf Claude gezielt starten)
Nur nach einer **abgeschlossenen, zusammengehörenden** Entwicklungsaufgabe, nie nach jedem Push oder kleinen Fix:
1. Änderungen vollständig? Offene Teile oder halbfertige Stände nicht veröffentlichen.
2. Alle erforderlichen Tests erfolgreich (Backend- und Browsertests, siehe README «Entwicklung»), Ergebnis selbst prüfen.
3. Änderungen sind auf `canary` gepusht, der Arbeitsbaum ist sauber.
4. `build/release-dispatch.sh beta --tests-passed` ausführen (optional `--version X.Y.Z`; zuerst mit `--dry-run` möglich).
5. Das Skript wartet auf GitHub und prüft Lauf, Pre-Release, Tag und Branch. Erst danach den Erfolg melden, mit Version und Tag.
Schlägt der Lauf fehl, wird kein Erfolg gemeldet; Ursache nennen.

## Stable-Release (nur auf ausdrückliche Anweisung)
Claude startet `stable-release` **nie** von sich aus, auch nicht nach einem Beta-Release. Nur wenn der Nutzer es ausdrücklich verlangt:
`build/release-dispatch.sh stable --approved-by-user`.

## Beta-Bypass (nur auf ausdrückliche Anweisung oder Freigabe)
Nie als Ersatz für den normalen Beta-Release verwenden. Nur wenn der Nutzer den direkten Stable-Release ausdrücklich verlangt oder eindeutig freigibt. **Vor der Ausführung** dem Nutzer klar sagen:
- `beta` wird übersprungen.
- Der aktuelle Stand von `canary` wird direkt produktiv veröffentlicht.
- Es entsteht ein regulärer Stable-Release.

Dann: `build/release-dispatch.sh bypass --approved-by-user --reason "Begründung"`.

## Verboten
- Release bei jedem Push, nach kleinen Fixes oder mit unvollständigem Stand.
- Einen Release als erfolgreich melden, bevor GitHub den Abschluss bestätigt hat.
- Tags überschreiben oder löschen, Force-Push, Branch-Schutz umgehen.
- Tokens oder Zugangsdaten ins Repository oder in Ausgaben schreiben.
