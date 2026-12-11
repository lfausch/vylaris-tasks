# Navigation und Komponentenarchitektur

## Navigation

```
Dashboard                      /
Meine Aufgaben                 /my-tasks
Chat                           /chat                    (globaler Kanal und alle Kanäle)
Benachrichtigungen             /notifications
KI-Postfach                    /inbox
Workspaces
  └ Workspace                  /w/{id}                  Übersicht, Projekte, Vorlagen
      ├ Aufgaben               /w/{id}/tasks            alle Aufgaben des Workspaces
      ├ Chat                   /w/{id}/chat
      ├ Einstellungen          /w/{id}/settings         Mitglieder, Status, Labels, Felder
      └ Projekt                /w/{id}/p/{pid}          Reiter: Aufgaben, Übersicht, Chat, Dateien
Einstellungen                  /settings                Profil, Darstellung, API, und für Admins:
                                                        Branding, E-Mail, KI, Cron, Benutzer, Updates
REST-API                       /api-docs
```

Die Befehlspalette (Strg+K) findet Seiten, Workspaces, Projekte und Aufgaben und führt Aktionen aus.

## Seitenaufbau

Jede Seite ist ein PHP-Template (`app/Views/pages/*.php`) innerhalb von `layout/app.php`. Das Layout schreibt `window.VT_BOOT` (Benutzer, Workspaces, CSRF-Token, Basis-Pfad, Version, Seitenparameter) und `window.VT_T` (die Oberflächentexte mit Präfix `js.`) in die Seite. Die Daten der Seite laden die Alpine-Komponenten über die JSON-API.

## JavaScript-Module (`assets/js`)

| Datei | Inhalt |
| --- | --- |
| `core.js` | `VT`-Hilfen (API-Aufrufe mit CSRF, Toasts, Bestätigungsdialoge, Formatierer, Prioritäten, Aktivitätstexte), Stores `ui` und `drawer`, Komponente `shell` (Palette, Zähler, Tastenkürzel, Theme) |
| `editor.js` | `richEditor`: Rich-Text mit Werkzeugleiste, @Erwähnungen, bereinigtem Einfügen |
| `tasks.js` | `taskDrawer`: vollständige Aufgabenansicht (Eigenschaften, Beschreibung, Unteraufgaben, Checklisten, Abhängigkeiten, Zeit, Anhänge, Kommentare, Verlauf) |
| `views.js` | `taskViews`: Liste, Gruppierung, Board, Zeitleiste, Struktur- und Abhängigkeitsgraph, Filter, Sortierung, gespeicherte Ansichten, Drag & Drop, Mehrfachauswahl, CSV-Export |
| `chat.js` | `chatPanel`: Long-Polling, Threads, Reaktionen, Suche, Anhänge, Profil |
| `pages.js` | Dashboard, Benachrichtigungen, Workspace, Projekt, Workspace-Einstellungen, KI-Postfach, Einstellungen |

Komponenten werden über `Alpine.data(...)` registriert. Komponenten sprechen über globale Ereignisse miteinander: `drawer-open`, `task-changed`, `task-created`, `task-removed`, `counts-changed`, `workspaces-changed`, `quick-add`, `timer-state`.

## Ansichten für Aufgaben

Liste (baumartig, mit Unteraufgaben), gruppiert (Status, Zuständige, Priorität, Fälligkeit, Label, Projekt), Board (Spalten pro Status, optional Swimlanes), Zeitleiste (Gantt mit Zoom Tag, Woche, Monat), Abhängigkeiten und Struktur (SVG-Graphen). Filter sind kombinierbar (Suche, Status, Zuständige, Priorität, Label, Fälligkeit, erledigte ein- und ausblenden), Sortierung und Gruppierung frei wählbar, und Kombinationen lassen sich als Ansicht speichern.
