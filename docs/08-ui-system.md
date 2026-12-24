# UI-System: Tokens, Rückmeldungen, Barrierefreiheit

Ergänzt `04-designsystem.md` und `05-navigation-und-komponenten.md`. Alles hier ist ohne zusätzliche Abhängigkeit umgesetzt (Tailwind, Alpine, Boxicons wie bisher).

## Tokens
- **Farbe:** `Branding::css()` berechnet aus der Primärfarbe `--c-primary-strong` (Flächen mit weisser Schrift, mind. 4,7:1) und `--c-primary-ink` (Schrift auf Tönung; im Dunkelmodus aufgehellt). Tailwind: `bg-primary-strong`, `text-primary-ink`. Reine `text-primary`-Schrift ist zu vermeiden. `--mute` ist auf 84 98 122 abgedunkelt (AA auf allen Flächen).
- **Nutzerfarben** (Projekte, Status, Chips): `VT.chipStyle(color)` setzt `--chip`; die Schriftfarbe wird per `color-mix` abgeleitet (hell: 58 % + Schwarz, dunkel: 55 % + Weiss). Avatare liegen auf einem dunklen Verlauf.
- **Bewegung:** `--dur-fast|base|slow` (120/160/240 ms) und `--ease`; Tailwind `duration-fast|base|slow`. `prefers-reduced-motion` setzt sie auf nahezu null, blendet Shimmer aus; der Lade-Spinner bleibt (er zeigt echten Zustand).

## Rückmeldungen
- `VT.toast(text, type, opts)`: type `ok|error|warn|info|loading`; `opts.action {label, fn}`, `opts.persist`, `opts.ms`. Gleiche Meldungen werden nicht gestapelt, höchstens 4 sichtbar, Hover/Fokus pausiert. Fehler und Warnungen sind `role=alert`, der Rest `role=status`. `VT.toastClose(id)` für `loading`.
- `VT.api` meldet Netzwerkereignisse (`vt:req`, `vt:done`, `vt:netfail`, `vt:netok`) und liefert je HTTP-Status eine verständliche Standardmeldung.
- **Ladebalken** (`#vt-topbar`): unbestimmt, nach 300 ms, nur bei nicht stillen API-Anfragen und internen Seitenwechseln. Es gibt bewusst keinen Prozentwert, weil keiner gemessen wird.
- **Verbindung:** `Alpine.store('net')`; Banner erscheint nur nach echtem Netzwerkfehler oder Browser-Offline. Wiederverbindung per stillem Ping (`/notifications/count`) mit Backoff 4 s bis 30 s.
- **Schaltflächen:** `aria-busy="true"` zeigt Spinner statt Icon und sperrt die Schaltfläche (`:aria-busy="busy"` zusammen mit `:disabled="busy"`). `VT.flash(btn)` zeigt kurz ein Häkchen, `VT.copyWith(text, btn)` kopiert und bestätigt.

## Bedienhilfen (`assets/js/ux.js`)
Automatische Verbindung von `label.label` mit dem folgenden Feld, Ersatznamen aus Titel/Platzhalter, Namen für Icon-Schaltflächen, Fokusfalle und Fokus-Rückgabe für `[role=dialog][aria-modal=true]`, Formularschutz gegen Doppelabsendung, schmale Seitenleiste (`VTUX.toggleSide()`, `localStorage vt-side-mini`).

## Entscheidungen
- Keine Click-/Press-Animationen für Buttons (Vorgabe); Hover bleibt.
- Kein simulierter Fortschritt, keine erfundenen Zustände.
- Wo ein Konzept keinen sinnvollen Einsatz hat (z. B. Onboarding-Tour für eine Anwendung mit Lernseite und Hilfedialog), wurde es nicht eingebaut.

## Prüfung
`tests/audit_a11y.py --strict` (axe-core, 19 Seiten, hell/dunkel, Desktop/Mobil, Überlauf, Konsole; axe via `npm i axe-core` in `/tmp/axe`), `tests/ui_ux.py` (35 Prüfungen).
