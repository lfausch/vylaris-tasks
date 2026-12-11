# Verzeichnisstruktur

Das Installationspaket enthält die Dateien **direkt im Wurzelverzeichnis** (kein Unterordner). Sie gehören in das Document-Root der Domain.

```
/
├── index.php                 Front-Controller für alle Anfragen
├── setup.php                 Installer (löscht sich nach Abschluss selbst)
├── .htaccess                 Rewrite-Regeln, Sperren, Sicherheits-Header
├── VERSION                   Aktuelle Version (SemVer)
├── README.md, CHANGELOG.md, LICENSE
├── app/
│   ├── bootstrap.php         Autoloader, Fehlerbehandlung, Hilfsfunktionen
│   ├── routes.php            Alle Seiten- und API-Routen
│   ├── Core/                 Config, DB, Http (Request, Router), Auth, Security, Crypto,
│   │                         Mailer (SMTP), Html (Bereinigung), Lang, Branding, Migrator,
│   │                         View, ApiDocs, helpers
│   ├── Controllers/          Auth, User, Workspace, Project, Task, Chat, Notification,
│   │                         MailAi, Admin, Cron, Page
│   ├── Services/             Access, TaskService, TemplateService, Activity, Notifier,
│   │                         CronService, ImapClient, MailAiService, Updater
│   ├── Views/                layout/, partials/, pages/, mail/
│   └── lang/                 Zentrale deutsche Texte
├── assets/
│   ├── css/app.css           Kompiliertes Tailwind (Quelle in build/)
│   ├── js/                   core, editor, tasks, views, chat, pages
│   └── vendor/               Alpine.js, Boxicons, Inter
├── database/migrations/      NNN_name.sql, fortlaufend
├── docs/                     Diese Dokumentation
└── storage/                  Konfiguration, Uploads, Sicherungen, Sitzungen (nie ausgeliefert)
```

Nicht im Paket, aber im Repository: `build/` (Tailwind-Konfiguration und Quell-CSS), `tests/`, `.github/`.

## Schutz sensibler Verzeichnisse

`.htaccess` verweigert `app/`, `database/`, `storage/`, `build/`, `tests/`, `docs/` und `.github/` mit HTTP 403. `storage/.htaccess` sperrt zusätzlich alles. Uploads liegen nur in `storage/uploads` und werden ausschliesslich über `/files/{id}` nach Rechteprüfung ausgeliefert.

## Nginx

Bei reinem Nginx-Betrieb (ohne Apache) die Verzeichnisse `app`, `database`, `storage`, `build`, `tests`, `docs` per `location ~ ^/(app|database|storage|build|tests|docs)/ { deny all; }` sperren und alle nicht vorhandenen Dateien an `index.php` weiterreichen (`try_files $uri /index.php?$query_string;`).
