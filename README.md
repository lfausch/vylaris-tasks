# VylarisTasks

Selbst gehostete Plattform für Aufgabenverwaltung und Zusammenarbeit: Workspaces, Projekte, Aufgaben, Chat, KI-gestützte E-Mail-Auswertung und eine vollständige REST-API. Sie läuft auf klassischem PHP-Shared-Hosting (Plesk, Apache), braucht weder Node noch Docker noch Daemons und lässt sich komplett im Browser installieren. Das Erscheinungsbild ist vollständig anpassbar (Whitelabel), die Oberfläche ist deutsch.

Hierarchie: **Konto → Workspaces → Projekte → Aufgaben → Unteraufgaben.** Es gibt keine Mandanten; alle Benutzer haben dieselben Rechte, der erste Benutzer verwaltet zusätzlich das System.

## Funktionen

* **Aufgaben:** Status (frei konfigurierbar), fünf Prioritäten, Zuständige und Beteiligte, Start- und Fälligkeitsdatum, Labels, tief verschachtelte Unteraufgaben mit automatischem Fortschritt, Checklisten, Kommentare, Anhänge, Abhängigkeiten, Verknüpfungen, Wiederholungen, Zeiterfassung, eigene Felder, Verlauf.
* **Projekte:** Beschreibung mit Rich-Text, Symbol, Farbe, Priorität, Status, Zeitraum, Verantwortliche, Mitglieder, Meilensteine, Ziele, Fortschritt, Aktivität, Vorlagen.
* **Ansichten:** Liste, gruppiert, Board, Zeitleiste, Abhängigkeiten, Struktur; kombinierbare Filter, Sortierung, Drag & Drop, gespeicherte Ansichten, CSV-Export.
* **Dashboard:** Begrüssung, offene, überfällige und anstehende Aufgaben, Projekte, Aktivität, Statistik; Widgets ein- und ausblendbar.
* **Chat:** global, pro Workspace und pro Projekt; Antworten, Threads, Reaktionen, Erwähnungen, Suche, Lesestatus, Tippanzeige, Aufgabenbezug.
* **Gedächtnis und Erinnerungen:** Der Assistent merkt sich Absprachen und Vorlieben, kennt die aktuelle Lage (Fristen, Abwesenheiten) und meldet sich zu Zeitpunkten, auf Wunsch mit einem Auftrag, den er selbst ausführt.
* **CC-Planung:** Postfach bei Mails an Mitarbeitende ins CC nehmen; die KI legt daraus geplante Aufgaben an und fragt bei Unklarheit im Chat nach. Persona des Assistenten (Standard Andrea) in den Einstellungen anpassbar.
* **Abwesenheiten:** Urlaub, Krankheit, Weiterbildung mit Vertretung; Team-Kalender; fliessen in Auslastung und Verteil-Vorschläge ein.
* **Übergabe:** Aufgaben mit einem Übergabebericht an andere übergeben (Bericht vom Assistenten oder aus den Daten, als Kommentar, mit Benachrichtigung; auch per Assistent-Chat).
* **Mitlesen und Mails:** Der Assistent liest in Team-Chats mit und meldet sich nur, wenn er etwas beitragen kann; Antworten auf seine Fragen brauchen kein @. Benachrichtigungs-Mails kommen gesammelt, nicht für Gelesenes und nicht nachts; im Profil wählbar (gesammelt oder täglich am Morgen).
* **Mehrere KI-Modelle:** Standardmodell plus Zusatzmodelle, getrennt zuweisbar für Assistent, Mitlesen, Mail-Analyse/CC-Planung und Übergabeberichte (Einstellungen, KI).
* **Team:** Auslastung je Person (offene Aufgaben und Schätzungen gegen die Wochenstunden im Profil), Aufgaben per Ziehen neu verteilen, Verteil-Vorschläge und «Überlastung ausgleichen».
* **KI-Assistent:** eigener privater Chat und `@`-Erwähnung in jedem Chat. Mit über 50 Werkzeugen legt er Aufgaben und Projekte an, ändert, weist zu, kommentiert, plant, verteilt, fasst zusammen und schreibt in Chats. Er handelt mit den Rechten der fragenden Person; Löschen und Sammeländerungen erst nach Bestätigung; jede Aktion ist protokolliert und meist rückgängig zu machen.
* **KI-Postfach:** liest IMAP-Postfächer (nur lesend) und schlägt Aufgaben vor. Nichts wird ohne Freigabe angelegt.
* **REST-API:** alle Funktionen, API-Schlüssel, Protokoll, Ratenbegrenzung, Dokumentation unter `/api-docs`.
* **Betrieb:** Installer, Cron über URLs, In-App-Updates mit Sicherung und Rollback.

Die technische Dokumentation steht im Ordner [`docs/`](docs/).

## Anforderungen

* PHP 8.3 oder neuer mit `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `curl`, `fileinfo`, `zip`, `dom`, `json`, `ctype`
* MySQL 5.7+ oder MariaDB 10.3+
* Apache mit `mod_rewrite` und `.htaccess` (Plesk-Standard). Für Nginx siehe [`docs/02-verzeichnisstruktur.md`](docs/02-verzeichnisstruktur.md)
* Eine Domain oder Subdomain, möglichst mit HTTPS
* Ein SMTP-Konto für Einladungen und Anmeldelinks

## Installation (Plesk)

1. In Plesk die Domain bzw. Subdomain anlegen, PHP 8.3 wählen und eine leere Datenbank samt Benutzer erstellen.
2. Das Release-ZIP (`vylaris-tasks-X.Y.Z.zip`) von der [Release-Seite](https://github.com/lfausch/vylaris-tasks/releases) herunterladen.
3. Im Dateimanager in das Document-Root der Domain (meist `httpdocs`) wechseln, das ZIP hochladen und dort entpacken. Die Dateien liegen direkt im ZIP, es entsteht kein Unterordner; danach müssen `index.php` und `setup.php` direkt im Document-Root liegen.
4. Im Browser `https://ihre-domain/setup.php` öffnen und dem Installer folgen:
   1. Willkommen
   2. Serveranforderungen (Schreibrechte, Speicher, Upload-Grenzen, HTTPS)
   3. PHP-Version und Erweiterungen
   4. Datenbankverbindung
   5. Datenbankinstallation
   6. SMTP-Konfiguration (mit Test-E-Mail)
   7. Grundeinstellungen (Adresse, Zeitzone)
   8. Whitelabel (Name, Logos, Farben, Theme)
   9. Erstes Benutzerkonto (wird Administrator)
   10. Abschluss: zeigt einmalig die Cron-URL, sperrt den Installer und löscht `setup.php`
5. Die angezeigte Cron-URL notieren und einrichten (siehe unten). Anmelden erfolgt ohne Passwort über einen Link per E-Mail.

Bleibt `setup.php` nach der Installation liegen (fehlende Löschrechte), ist es durch `storage/installed.lock` trotzdem gesperrt. Bitte löschen Sie die Datei dann von Hand.

## Konfiguration

Alle Einstellungen sind in der Oberfläche unter **Einstellungen** erreichbar (Administratoren sehen zusätzliche Reiter):

* **Branding:** Produktname, Logo (hell und dunkel), Anmelde-Logo, Favicon, Primär-, Sekundär- und Akzentfarbe, Hintergründe, Eckenradius, Standard-Theme, Fusszeile, Absendername und Fusszeile der E-Mails.
* **E-Mail (SMTP):** Server, Port, Verschlüsselung (SSL, TLS, keine), Zugangsdaten, Absender, Test-E-Mail.
* **KI:** API-Adresse (OpenAI-kompatibel, `https://…`; eine Basisadresse wie `https://api.openai.com/v1` genügt, `/chat/completions` wird automatisch ergänzt), Modell und Schlüssel. Der Schlüssel wird verschlüsselt gespeichert und nie wieder angezeigt. Bei einem 404 des Anbieters nennt die Fehlermeldung die tatsächlich aufgerufene Adresse.
* **Cron und System:** Cron-URL, Geheimnis erneuern, Lazy-Cron.
* **Benutzer:** aktivieren, deaktivieren, Administrator-Rechte, Einladungen.

Die Datei `storage/config.php` enthält nur die technischen Grundlagen (Datenbank, Schlüssel, Adresse, Zeitzone). Sie wird vom Installer erzeugt und bei Updates nie verändert.

### KI-Assistent

Voraussetzung ist die KI-Anbindung (Endpunkt und Modell); das Modell muss Funktionsaufrufe (`tools`) unterstützen. Unter **Einstellungen > KI** lassen sich Name, Modus (Änderungen sofort oder nur nach Bestätigung) und zusätzliche Anweisungen festlegen, oder der Assistent abschalten.

* **Bedienung:** Menüpunkt **Assistent** (privater Chat mit Schnellaktionen) oder `@Assistent` in einem Kanal oder Thread. Im Kanal antwortet er sichtbar und erwähnt die fragende Person.
* **Rechte:** Jeder Werkzeugaufruf läuft intern über dieselbe API und dieselben Zugriffsprüfungen wie die Oberfläche. Der Assistent sieht und ändert nur, was die fragende Person sehen und ändern darf.
* **Bestätigung:** Löschen, Sammeländerungen (mehr als 5 Objekte) und alle Änderungen nach dem Lesen von E-Mail-Inhalt erscheinen als Karte mit **Bestätigen** und **Verwerfen**. Alles andere läuft sofort, steht im Protokoll und lässt sich meist mit **Rückgängig** zurücknehmen.
* **Grenzen:** Er kann keine E-Mails senden oder löschen und keine Einstellungen, API-Schlüssel, Einladungen oder Postfächer ändern. Höchstens 12 Schritte, 30 Werkzeugaufrufe und 15 Änderungen je Anfrage.
* **Betrieb:** Der Browser startet die Anfrage direkt nach dem Senden. Bricht er ab, holt der Cron-Job `assistant` den Auftrag nach.

### Postfächer und KI

Unter **KI-Postfach** trägt jeder Benutzer eigene IMAP-Postfächer ein (Server, Port, Verschlüsselung, Zugangsdaten, Ordner, Standard-Workspace). Der Server holt neue Mails ausschliesslich lesend ab (die Mails werden nicht als gelesen markiert, nichts wird gelöscht oder verschoben). Ist die KI eingerichtet, entstehen daraus **Entwürfe**. Diese lassen sich prüfen, bearbeiten, freigeben (erst dann wird eine Aufgabe angelegt) oder verwerfen. Der Mailinhalt gilt als nicht vertrauenswürdig, der Assistent kann nichts senden oder löschen.

## Cron

Hintergrundaufgaben (Wiederholungen, Erinnerungen, E-Mail-Versand, Postfachprüfung, Aufräumen) laufen über eine geheime URL:

```
https://ihre-domain/cron/all?key=GEHEIMNIS
```

In Plesk unter **Geplante Aufgaben** eine Aufgabe vom Typ «URL abrufen» anlegen, **alle 5 Minuten**. Alternativ ein Shell-Befehl:

```
curl -fsS "https://ihre-domain/cron/all?key=GEHEIMNIS" > /dev/null
```

Einzelne Jobs: `/cron/recurrence`, `/cron/reminders`, `/cron/mail`, `/cron/imap`, `/cron/cleanup`. Der Schlüssel kann auch im Header `X-Cron-Key` mitgegeben werden. Jeder Job hat einen Mindestabstand und eine Sperre; parallele oder zu häufige Aufrufe werden übersprungen, nichts wird doppelt verarbeitet. Das Geheimnis lässt sich unter **Einstellungen, Cron** erneuern.

Ohne eingerichteten Cron arbeitet die Plattform trotzdem (Lazy-Cron führt leichte Jobs bei Seitenaufrufen aus), zuverlässig ist aber nur der echte Cron.

## Updates

Unter **Einstellungen, Updates** zeigt die Plattform neue Versionen von GitHub samt Versionshinweisen an. Das Update startet erst auf Knopfdruck und läuft so ab:

1. Prüfung des Pakets (nur HTTPS und GitHub, Prüfsumme, Struktur, Versionsnummer)
2. Wartungsmodus an, Sicherung von Programmcode und Datenbank in `storage/backups/`
3. Austausch des Programmcodes (`app/`, `assets/`, `database/`, `docs/`, Stammdateien)
4. Datenbank-Migrationen
5. Wartungsmodus aus

Bei **jedem** Fehler werden Code und Datenbank automatisch aus der Sicherung wiederhergestellt. Konfiguration, Uploads, Branding und Sicherungen (alles unter `storage/`) bleiben unberührt. Über «Auf letzte Sicherung zurücksetzen» lässt sich der Programmcode auch manuell zurückholen.

Manuelles Update: das neue ZIP über die vorhandenen Dateien entpacken (`storage/` nicht überschreiben). Fehlende Migrationen werden beim nächsten Aufruf automatisch angewendet.

## REST-API

Die vollständige Dokumentation (alle 126 Endpunkte, Parameter, Beispiele) steht in der Anwendung unter `/api-docs`. Kurzfassung:

```
curl -H "Authorization: Bearer vt_IHR_SCHLUESSEL" https://ihre-domain/api/v1/tasks
```

* Schlüssel erstellen: **Einstellungen, API** (Klartext wird nur einmal angezeigt, gespeichert wird nur ein Hash)
* Antworten: `{"data": …}`, Fehler: `{"error": {"code": "…", "message": "…"}}`
* Begrenzung: 120 Anfragen pro Minute und Schlüssel, Zugriffsprotokoll je Schlüssel, Widerruf jederzeit

## Releases (Maintainer)

Drei Branches: `canary` (Entwicklung), `beta` (veröffentlichte Beta-Stände), `main` (Stable). Es gibt drei Workflows, alle nur von Hand startbar (**Actions → Workflow wählen → Run workflow**):

| Workflow | Weg | Ergebnis |
| --- | --- | --- |
| Beta-Release | `canary` → `beta` | Pre-Release `vX.Y.Z-beta.N` |
| Stable-Release | `beta` → `main` | Release `vX.Y.Z` |
| Beta-Bypass | `canary` → `main` (Beta wird übersprungen, Bestätigung und Begründung nötig) | Release `vX.Y.Z` |

Die Übernahme erfolgt per Fast-Forward ohne zusätzliche Commits, die Version steht im Tag, Tags und Releases werden nie überschrieben. Vor jedem Release läuft eine Qualitätsprüfung, danach wird das Paket `vylaris-tasks-X.Y.Z.zip` samt `.sha256` gebaut. Mit der Option «Trockenlauf» wird alles geprüft, aber nichts veröffentlicht. Beta-Versionen bietet der Updater nur an, wenn ein Administrator auf der Update-Seite den Kanal «Beta» gewählt hat. Aus der Konsole: `build/release-dispatch.sh beta|stable|bypass` (siehe `CLAUDE.md`). Vollständige Beschreibung, Versionsschema und GitHub-Einstellungen: `docs/07-release-system.md`.

Lokal bauen: `build/package.sh dist`

## Entwicklung

* CSS bauen (nur bei Änderungen an Views oder `build/src.css`): `cd build && npm install && npm run build`. Das Ergebnis `assets/css/app.css` gehört ins Repository, auf dem Server ist kein Node nötig.
* Entwicklungsserver: `PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8081 -t . tests/router.php` (mehrere Worker, damit Long-Polling im Chat andere Anfragen nicht blockiert)
* Tests (benötigen MariaDB/MySQL, Python mit `requests` und `playwright`; Zugangsdaten stehen in den Skripten):

| Test | Prüft |
| --- | --- |
| `tests/test_core.py` | Anmeldung, Aufgabenlogik, Rechte, Chat, API-Schlüssel |
| `tests/test_ops.py` | Cron, Sperren, Uploads, Branding |
| `tests/test_ai.py` | IMAP und KI gegen Fake-Server (`tests/fake_servers.py`) |
| `tests/test_update.sh`, `tests/ui_update.py` | Updater: Erfolg, Rollback, Zip-Slip, Kanalwahl Stable/Beta |
| `tests/test_setup.sh` | Installer komplett auf frischer Datenbank |
| `tests/test_assistant.py` | KI-Assistent: Werkzeuge, Rechte, Bestätigung, Rückgängig, E-Mail-Schutz, Erwähnung (`tests/fake_ai_tools.py`) |
| `tests/test_team.py` | Auslastung, Verteil-Vorschläge, Sammelzuweisung |
| `tests/test_memory.py`, `tests/ui_memory.py` | Gedächtnis, Erinnerungen, geplante Aufträge, Personenübersicht |
| `tests/test_ccplan.py`, `tests/ui_ccplan.py` | CC-Planung, Rückfragen, Schutzmassnahmen, Persona |
| `tests/test_absences.py`, `tests/ui_absences.py` | Abwesenheiten, Rechte, Auslastung, Assistent, Seite |
| `tests/test_handover.py`, `tests/ui_handover.py` | Übergabe mit Bericht, Rückgängig, Dialog |
| `tests/ui_smoke.py`, `tests/ui_flow.py`, `tests/ui_dialogs.py`, `tests/ui_team.py`, `tests/ui_assistant.py` | Alle Seiten und Bedienung im Browser |
| `bash tests/env_up.sh` | Startet Datenbank, Entwicklungsserver und Mail-Senke |
| `php tests/test_docs.php` | API-Dokumentation vollständig |
| `bash tests/test_release.sh` | Release-Logik gegen lokales Testrepo (Fast-Forward, Tags, Duplikate, Bypass, Starter-Skript) |

## Fehlersuche

* **Weisse Seite oder Fehler 500:** `storage/logs/php-error.log` und das PHP-Fehlerprotokoll der Domain prüfen; PHP-Version 8.3 und die Erweiterungen kontrollieren.
* **Keine E-Mails:** Einstellungen, E-Mail, Test-E-Mail senden; Port und Verschlüsselung prüfen (587 mit TLS oder 465 mit SSL).
* **Hintergrundaufgaben laufen nicht:** Cron-URL im Browser aufrufen. Antwort `{"ok":true,…}` bedeutet, dass sie funktioniert; `403` heisst falsches Geheimnis.
* **Wartungsseite bleibt stehen:** Datei `storage/maintenance.flag` löschen, danach ein Rollback über die Einstellungen.
* **Anmeldelink abgelaufen:** Links gelten 15 Minuten und einmal; einfach einen neuen anfordern.

## Lizenz

Noch nicht festgelegt.
