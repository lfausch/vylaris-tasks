# Änderungsprotokoll

Versionierung nach SemVer: die zweite Stelle steigt bei grossen Änderungen, die letzte bei kleinen.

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
