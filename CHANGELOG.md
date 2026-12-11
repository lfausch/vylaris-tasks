# Änderungsprotokoll

Versionierung nach SemVer: die zweite Stelle steigt bei grossen Änderungen, die letzte bei kleinen.

## [1.2.0] - 2026-12-11

- Abwesenheiten: Urlaub, Krankheit, Weiterbildung und Sonstiges mit Zeitraum, Notiz und optionaler Vertretung (wird benachrichtigt). Eigene Seite mit Team-Kalender über sechs Wochen und der Liste eigener Einträge; Administratoren können Abwesenheiten für andere eintragen
- Datenschutz: Andere sehen Zeitraum und Vertretung, Krankheit erscheint als «Sonstiges», die Notiz sehen nur die Person selbst und Administratoren
- Abwesende Werktage verringern die Kapazität in der Team-Auslastung; durchgehend Abwesende erhalten keine Verteil-Vorschläge, und «Überlastung ausgleichen» verlagert ihre offenen Aufgaben. Die Team-Ansicht zeigt «abwesend bis», die Auswahl der zuständigen Person und die Übergabe weisen auf Abwesenheiten hin
- Assistent: Werkzeuge `list_absences`, `create_absence` und `delete_absence` (Löschen nach Bestätigung, mit Rückgängig)
- Neue Routen `GET/POST /api/v1/absences`, `PATCH/DELETE /api/v1/absences/{id}`; Migration `003_absences.sql`

## [1.1.1] - 2026-12-11

- Aufgabenübergabe mit Übergabebericht: Im Aufgabenmenü «Aufgabe übergeben» wählt man eine Person und schreibt optional einen Hinweis. Der Assistent verfasst einen Bericht (Stand, Erledigt, Offen, Wichtig zu wissen, nächste Schritte), der als Kommentar an der Aufgabe steht. Die Aufgabe und offene Unteraufgaben gehen an die neue Person, sie wird benachrichtigt. Mit Vorschau; ohne KI oder bei Ausfall wird der Bericht aus den Aufgabendaten erstellt
- Der Assistent kann Aufgaben auf Zuruf übergeben (Werkzeug `handover_task`, mit Rückgängig)
- Neue Route `POST /api/v1/tasks/{id}/handover`

## [1.1.0] - 2026-12-11

- KI-Assistent mit über 50 Werkzeugen: eigener privater Chat, `@`-Erwähnung in jedem Kanal und Thread, Schnellaktionen. Er legt Aufgaben und Projekte an, ändert, weist zu, kommentiert, plant, fasst zusammen, wertet aus und schreibt in Chats. Er handelt mit den Rechten der fragenden Person. Löschen und Sammeländerungen nur nach Bestätigung, Aktionskarten mit Rückgängig, Protokoll, Schutz vor Anweisungen in E-Mails, Obergrenzen je Anfrage
- Einstellungen für den Assistenten (Name, Modus, zusätzliche Anweisungen, abschaltbar) und Cron-Job `assistant`
- Team-Seite: Auslastung je Person, Aufgaben per Ziehen neu verteilen, Verteil-Vorschläge, Überlastung ausgleichen; Wochenstunden im Profil
- Behoben: Die Projektstatus «Pausiert» und «Abgeschlossen» wurden von der Oberfläche nicht übernommen
- KI-Anbindung: Basisadressen werden automatisch zu `/chat/completions` ergänzt, Fehlermeldungen nennen die aufgerufene Adresse
- Dialoge: Hintergrund lag über Bestätigungsdialogen
- KI-Postfach: gebündelte Benachrichtigungsmail für neue Entwürfe

## [1.0.0] - 2026-12-11

Erste vollständige Version.

- Aufgabenverwaltung mit Workspaces, Projekten, Aufgaben und Unteraufgaben (bis Tiefe 8), Checklisten, Abhängigkeiten, Verknüpfungen, Wiederholungen, Zeiterfassung, benutzerdefinierten Feldern, Kommentaren und Anhängen
- Ansichten: Liste, gruppiert, Board, Zeitleiste, Abhängigkeiten, Struktur; Filter, Sortierung, Drag & Drop, gespeicherte Ansichten
- Dashboard mit konfigurierbaren Widgets
- Projektvorlagen (bearbeiten, duplizieren, löschen)
- Chat (global, Workspace, Projekt) mit Threads, Reaktionen, Erwähnungen, Suche und Aufgabenbezug
- Benachrichtigungen in der Oberfläche und per E-Mail (eigener SMTP-Client)
- KI-E-Mail-Assistent: lesender IMAP-Zugriff, Aufgabenentwürfe zur Freigabe
- REST-API mit API-Schlüsseln, Protokoll, Ratenbegrenzung und eingebauter Dokumentation
- Whitelabel: Produktname, Logos, Favicon, Farben, Theme, Fusszeilen, Mail-Branding
- Installer mit zehn Schritten, Cron über geheime URLs, In-App-Updater mit Sicherung und Rollback
- Anmeldung nur per Einladung, passwortlos über einmalige Anmeldelinks
