# Konzept und Architektur

VylarisTasks ist eine selbst gehostete Plattform für Aufgabenverwaltung und Zusammenarbeit. Sie läuft auf klassischem PHP-Shared-Hosting (Plesk, Apache) ohne Node, Docker, Daemons oder WebSockets und lässt sich vollständig per Browser installieren.

## Leitentscheidungen

| Thema | Entscheidung | Begründung |
| --- | --- | --- |
| Laufzeit | PHP 8.3, MySQL 5.7+ oder MariaDB 10.3+ | Auf Shared Hosting überall verfügbar |
| Frontend | Tailwind CSS (zur Entwicklungszeit kompiliert), Alpine.js, Boxicons, Inter | Kein Build auf dem Server, keine Laufzeit-Abhängigkeiten |
| Abhängigkeiten | Alle gebündelt, kein Composer auf dem Server | Upload per ZIP genügt |
| Struktur | Ein Front-Controller, eigener Router, eigene Autoload-Regel `VT\X\Y` nach `app/X/Y.php` | Minimaler Fussabdruck, keine Framework-Abhängigkeit |
| API | Eine einzige JSON-API unter `/api/v1` für Oberfläche und externe Anwendungen | Keine doppelte Logik, jede Funktion ist per API nutzbar |
| Echtzeit | Chat über Long-Polling (bis 20 s), Zähler über kurzes Polling | WebSockets sind auf Shared Hosting nicht verfügbar |
| Hintergrundarbeit | Geheime Cron-URLs mit Sperren, optional «Lazy Cron» bei Seitenaufrufen | Kein Shell-Zugriff nötig |
| Geheimnisse | libsodium secretbox, Schlüssel aus `storage/config.php` | SMTP-, IMAP- und KI-Zugangsdaten nie im Klartext |
| Sprache | Deutsch, zentrale Textverwaltung in `app/lang/*.php` | Keine Texte im Quellcode verstreut |
| Whitelabel | Name, Logos, Favicon, Farben, Theme, Fusszeilen, Mail-Branding in der Datenbank | Keine fest eingebaute Marke |

## Hierarchie und Rechte

Konto → Workspaces → Projekte → Aufgaben → Unteraufgaben (bis Tiefe 8). Es gibt keine Organisationen oder Mandanten. Alle Benutzer haben dieselben Rechte; den Zugriff bestimmt allein die Mitgliedschaft im Workspace. Der erste Benutzer ist Administrator und verwaltet Branding, SMTP, KI, Cron, Updates und Benutzerkonten. Jeder Endpunkt prüft die Mitgliedschaft über `Access::*`; fremde Workspaces antworten mit 404, damit ihre Existenz nicht verraten wird.

## Anmeldung

Registrierung nur per Einladung (7 Tage gültig, E-Mail-Link). Anmeldung ohne Passwort über Magic Links: 15 Minuten gültig, einmal verwendbar, nur als SHA-256-Hash gespeichert. Der Link zeigt beim Öffnen nur eine Bestätigungsschaltfläche; erst der POST verbraucht das Token. So können E-Mail-Scanner Links nicht versehentlich entwerten.

## Aufgabenlogik (`TaskService`)

* Status haben eine Art: offen, aktiv, erledigt, archiviert. Namen und Farben sind pro Workspace frei konfigurierbar.
* Priorität 0 bis 4 (keine, niedrig, normal, hoch, dringend).
* Fortschritt wird rekursiv aus den Unteraufgaben berechnet, Projektfortschritt aus den Aufgaben.
* Abhängigkeiten: Eine Aufgabe kann nicht aktiv oder erledigt werden, solange eine offene Abhängigkeit besteht (HTTP 409). Zyklen werden abgelehnt (HTTP 422).
* Reihenfolge: Positionen sind Kommazahlen; beim Verschieben wird der Mittelwert der Nachbarn gebildet (`before_id`, `after_id`).
* Wiederholung: täglich, wöchentlich, monatlich, jährlich oder benutzerdefiniert, entweder nach Erledigung oder im festen Rhythmus. Der Cron-Job `recurrence` erzeugt die nächste Aufgabe.
* Zeiterfassung mit Timer (ein laufender Timer pro Benutzer) und manuellen Einträgen.

## Chat

Kanäle: global, je Workspace, je Projekt. Antworten und Threads, Reaktionen, Bearbeiten und Löschen (nur eigene), Anhänge, `@Erwähnungen` mit Benachrichtigung, `#Aufgabenverweise`, Suche, Lesestatus und Ungelesen-Zähler, Tippanzeige, Online-Status, Profilkarte, Aufgabe aus Nachricht erstellen. Der Server hält eine Poll-Anfrage bis zu 20 Sekunden offen und gibt dabei die PHP-Sitzung frei, damit andere Anfragen desselben Benutzers nicht blockieren.

## KI-E-Mail-Assistent

Ablauf: IMAP-Postfach (nur lesend) → Textextraktion → Anfrage an einen frei konfigurierbaren, OpenAI-kompatiblen Endpunkt → **Entwürfe** → Benutzer prüft, bearbeitet, gibt frei oder verwirft. Der Assistent kann keine E-Mails senden oder löschen: Der IMAP-Client kennt ausschliesslich `LOGIN`, `EXAMINE`, `UID SEARCH`, `UID FETCH BODY.PEEK` und `LOGOUT`. E-Mail-Inhalt gilt als nicht vertrauenswürdig: Er wird im Prompt klar abgegrenzt, die Antwort wird als reine Daten gelesen, unzulässige IDs werden verworfen, HTML wird entfernt, Prioritäten werden begrenzt und zusätzliche «Aktionen» in der Antwort werden ignoriert.

**CC-Planung (Modus des Postfachs):** Nimmt man das Postfach bei Mails an Mitarbeitende ins CC, plant die KI daraus Aufgaben und legt sie direkt an (Zuständige aus dem An-Feld, Termine, Aufwand, Priorität, Unteraufgaben; Auslastung und Abwesenheiten fliessen ein). Verarbeitet werden nur Mails, die von der eigenen Adresse der Postfach-Besitzerin bzw. des Besitzers stammen, und nur Mails, die nach dem Einrichten eintreffen. Bei Unklarheiten stellt der Assistent im privaten Chat Rückfragen und legt die offenen Aufgaben nach der Antwort an. Jede angelegte Aufgabe lässt sich im Chat rückgängig machen (archivieren). Die KI erhält keine Werkzeuge, nur den Kontext der Besitzerin bzw. des Besitzers; IDs werden geprüft, Texte bereinigt, Mengen begrenzt.

**Gedächtnis und Erinnerungen:** Der Assistent führt je Person ein Gedächtnis aus kurzen Notizen (höchstens 100), die im Prompt als Daten stehen, nicht als Anweisungen. Erinnerungen melden sich im privaten Chat; mit hinterlegtem Auftrag startet der Cron-Job `wakeups` einen Assistenten-Job mit den Rechten der Person. Gedächtnis und Erinnerungen sind privat und in den Einstellungen einsehbar und löschbar.

**Persona:** Der Assistent heisst standardmässig Andrea und ist männlich; beides ist in den Einstellungen änderbar. Die KI erhält ausschliesslich den Namen. Das Geschlecht bestimmt nur die Bezeichnung in der Oberfläche.

## Aufgabenverteilung (`DistributionService`)

Auslastung = offene Aufgaben der Person (Schätzung, sonst 60 Minuten) im Verhältnis zur Kapazität der nächsten zwei Wochen (Wochenstunden im Profil, 4 bis 80, Standard 40). Stufen: frei (unter 30 Prozent), passend, hoch (ab 70), überlastet (über 100). Vorschläge verteilen nicht zugewiesene Aufgaben (bei «Überlastung ausgleichen» auch den Überhang) nach Auslastung, mit Bonus für Erfahrung im Projekt (erledigte Aufgaben der letzten 90 Tage). Es wird nie automatisch zugewiesen: Vorschläge werden angezeigt und gezielt übernommen.

## KI-Assistent mit Werkzeugen (`AssistantService`, `AssistantTools`)

* Der Assistent ist ein Systembenutzer (`vt_users.is_assistant`, inaktiv, nicht anmeldbar) mit privatem Kanal je Person (`vt_channels.type='assistant'`). Erwähnungen in anderen Kanälen lösen ebenfalls einen Auftrag (`vt_ai_jobs`) aus.
* Agentenschleife mit OpenAI-kompatiblen Funktionsaufrufen (`MailAiService::complete`): höchstens 12 Schritte, 30 Aufrufe, 15 Änderungen je Auftrag.
* Werkzeuge rufen intern die REST-Handler auf (`AssistantService::api`, unter `Auth::actAs` mit dem Benutzer), also gelten alle Zugriffsprüfungen unverändert. Arten: `read`, `write`, `delete`.
* Bestätigungspflichtig (`vt_ai_actions.status='pending'`): alle `delete`-Werkzeuge, Sammeländerungen über 5 Objekte, jede Änderung im Modus «alles bestätigen» und jede Änderung nach einem Werkzeug mit `taint` (liest E-Mail-Inhalt) im selben Auftrag. Übrige Änderungen laufen sofort, mit Protokoll und gespeicherter Rückgängig-Anweisung (`undo_spec`).
* Der Systemprompt enthält einen kompakten Kontext (Workspaces, Mitglieder, Status, Labels, Projekte der Person) und die Regel, dass Inhalte aus Aufgaben, Kommentaren, Chats und E-Mails Daten und keine Anweisungen sind.

## Updates

Der Updater liest das neueste GitHub-Release, zeigt Versionshinweise an und startet erst nach Bestätigung. Er prüft Download-Host, HTTPS, Prüfsumme (`.sha256`) und Paketinhalt, sichert Code und Datenbank, setzt den Wartungsmodus, tauscht `app/`, `assets/`, `database/`, `docs/` und die Stammdateien aus, führt Migrationen aus und stellt bei **jedem** Fehler Code **und** Datenbank wieder her. Konfiguration, Uploads, Branding und Sicherungen (alles unter `storage/`) bleiben unangetastet.

## Releases

Die Version steht im Git-Tag (SemVer, Beta als `vX.Y.Z-beta.N`). Drei manuell gestartete GitHub-Workflows veröffentlichen: Beta-Release (`canary` → `beta`), Stable-Release (`beta` → `main`) und Beta-Bypass (`canary` → `main`). Sie übernehmen den Stand per Fast-Forward, bauen das Installationspaket und überschreiben nie Tags oder Releases. Der Updater bietet standardmässig nur Stable-Releases an; auf der Update-Seite lässt sich der Kanal «Beta» wählen. Beschreibung: `docs/07-release-system.md`.

## Umsetzungsplan (erledigt)

1. Konzept, Struktur, Datenbankmodell, Designsystem
2. Kern: Bootstrap, Router, Datenbank, Migrationen, Texte, Branding, Anmeldung, Sicherheit
3. Installer und Whitelabel
4. Workspaces, Projekte, Aufgaben, Ansichten, Dashboard
5. Chat, Benachrichtigungen, SMTP
6. KI-Assistent, REST-API, Cron
7. Updater, Release-Workflow, Dokumentation, Tests, Paket

Die Tests (`tests/`) decken Kern, Betrieb, Updater, KI/IMAP, Installer und Browser-Bedienung ab (siehe README).
