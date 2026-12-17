<?php
declare(strict_types=1);

namespace VT\Core;

/**
 * Dokumentation der REST-API (Quelle für die Seite /api-docs).
 * Format je Zeile: METHODE /pfad | Beschreibung | Parameter (optional).
 * Ein Test (tests/test_docs.php) stellt sicher, dass jede Route der API hier beschrieben ist.
 */
final class ApiDocs
{
    private const DATA = <<<'TXT'
## Konto und Zugang
GET /me | Eigenes Profil, Einstellungen und (bei Sitzungsanmeldung) CSRF-Token
PATCH /me | Profil ändern | name, job_title, color, prefs{theme (default, light, dark, system), email, mute, dashboard, sidebar_collapsed, default_view}
POST /me/avatar | Profilbild hochladen (multipart) | file
GET /users | Alle Benutzer (Name, Farbe, Online-Status) | shared=1 (nur Personen aus gemeinsamen Workspaces)
POST /invitations | Person per E-Mail einladen | email, workspace_id (optional)
GET /invitations | Offene Einladungen
DELETE /invitations/{id} | Einladung zurückziehen
GET /api-keys | Eigene API-Schlüssel (ohne Klartext)
POST /api-keys | Schlüssel erstellen, Klartext wird nur einmal geliefert | name
DELETE /api-keys/{id} | Schlüssel widerrufen
GET /api-keys/{id}/log | Zugriffsprotokoll eines Schlüssels
## Workspaces
GET /workspaces | Workspaces, in denen du Mitglied bist
POST /workspaces | Workspace erstellen | name, description, color, icon
GET /workspaces/{id} | Workspace anzeigen
PATCH /workspaces/{id} | Workspace ändern | name, color, icon, description
DELETE /workspaces/{id} | Workspace samt Inhalt löschen (nur Ersteller oder Admin)
GET /workspaces/{id}/meta | Status, Labels, Felder, Mitglieder, gespeicherte Ansichten in einem Aufruf
GET /workspaces/{id}/members | Mitglieder
GET /absences | Abwesenheiten im Zeitraum (eigene und die von Personen aus gemeinsamen Workspaces; Krankheit und Notiz nur für die Person selbst und Admins) | from, to, workspace_id, user_id
POST /absences | Abwesenheit anlegen (Admins auch für andere Personen) | type (vacation, sick, training, other), start_date, end_date, note, substitute_id, user_id
PATCH /absences/{id} | Abwesenheit ändern | type, start_date, end_date, note, substitute_id
DELETE /absences/{id} | Abwesenheit löschen |
GET /workspaces/{id}/workload | Auslastung je Mitglied: offene, überfällige und bald fällige Aufgaben, geplante Zeit, Kapazität, Auslastung in Prozent | project_id
GET /workspaces/{id}/distribution/suggest | Vorschläge, wer welche nicht zugewiesene Aufgabe übernehmen sollte (Auslastung und Erfahrung im Projekt); mit rebalance=1 auch Überhang überlasteter Personen | project_id, rebalance (0 oder 1)
POST /workspaces/{id}/members | Mitglied hinzufügen (existierender Benutzer oder Einladung) | email
DELETE /workspaces/{id}/members/{uid} | Mitglied entfernen
POST /workspaces/{id}/statuses | Status anlegen | name, color, kind (open, active, done, archived)
POST /workspaces/{id}/statuses/reorder | Reihenfolge der Status setzen | order[] (Status-IDs)
PATCH /statuses/{id} | Status ändern | name, color, kind, position
DELETE /statuses/{id} | Status löschen, Aufgaben wandern automatisch in einen Status gleicher Art (mindestens zwei Status bleiben bestehen)
POST /workspaces/{id}/labels | Label anlegen | name, color
PATCH /labels/{id} | Label ändern | name, color
DELETE /labels/{id} | Label löschen
POST /workspaces/{id}/fields | Benutzerdefiniertes Feld anlegen | name, type (text, number, date, select, checkbox), options[]
DELETE /fields/{id} | Benutzerdefiniertes Feld löschen
GET /workspaces/{id}/activities | Aktivitätsverlauf des Workspaces | limit, before
POST /workspaces/{id}/views | Ansicht speichern (Filter, Sortierung, Gruppierung) | name, config, project_id (optional)
DELETE /views/{id} | Gespeicherte Ansicht löschen
## Projekte und Vorlagen
GET /workspaces/{id}/projects | Projekte eines Workspaces mit Fortschritt
POST /workspaces/{id}/projects | Projekt erstellen (optional aus Vorlage) | name, description, icon, color, priority, status (planned, active, on_hold, completed, archived), start_date, end_date, owner_id, member_ids[], label_ids[], template_id
GET /projects/{id} | Projekt mit Mitgliedern, Meilensteinen und Zielen
PATCH /projects/{id} | Projekt ändern | name, description, icon, color, priority, status (planned, active, on_hold, completed, archived), start_date, end_date, owner_id, member_ids[], label_ids[]
DELETE /projects/{id} | Projekt löschen
POST /projects/{id}/image | Projektbild hochladen (multipart) | file
GET /projects/{id}/activities | Aktivitätsverlauf des Projekts
POST /projects/{id}/milestones | Meilenstein anlegen | title, due_date
PATCH /milestones/{id} | Meilenstein ändern | title, due_date, done
DELETE /milestones/{id} | Meilenstein löschen
POST /projects/{id}/goals | Ziel anlegen | title
PATCH /goals/{id} | Ziel ändern oder als erreicht markieren | title, done
DELETE /goals/{id} | Ziel löschen
GET /workspaces/{id}/templates | Projektvorlagen
POST /workspaces/{id}/templates | Vorlage anlegen | name, description, data (Struktur als JSON)
POST /projects/{id}/save-as-template | Projekt als Vorlage speichern | name, description
GET /templates/{id} | Vorlage anzeigen
PATCH /templates/{id} | Vorlage bearbeiten | name, description, data
POST /templates/{id}/duplicate | Vorlage duplizieren
DELETE /templates/{id} | Vorlage löschen
## Aufgaben
GET /tasks | Dir zugewiesene Aufgaben aller Workspaces | Filter: q, status_id, assignee_id, priority, label_id, parent_id, open, due_before
GET /tasks/search | Aufgaben suchen (Titel oder Nummer) | q, workspace_id
POST /tasks/bulk | Bis zu 200 Aufgaben gleichzeitig ändern oder löschen | ids[], changes{status_id, assignee_id, priority, due_date, archived} oder delete=1
GET /workspaces/{id}/tasks | Aufgaben eines Workspaces | Filter: q, status_id, assignee_id, priority, label_id, parent_id, open, due_before
GET /projects/{id}/tasks | Aufgaben eines Projekts (inkl. Unteraufgaben) | Filter: q, status_id, assignee_id, priority, label_id, parent_id, open, due_before
POST /projects/{id}/tasks | Aufgabe oder Unteraufgabe erstellen | title, description, status_id, priority (0-4), assignee_id, participant_ids[], label_ids[], start_date, due_date, estimate_minutes, milestone_id, parent_id, recurrence{mode (on_complete, on_schedule), unit (day, week, month, year), interval, until}
GET /tasks/{id} | Aufgabe mit Unteraufgaben, Checklisten, Abhängigkeiten, Verknüpfungen, Zeiten
PATCH /tasks/{id} | Aufgabe ändern (Status, Zuständigkeit, Termine, Beschreibung, Wiederholung, ...) | dieselben Felder wie beim Erstellen, zusätzlich archived, project_id und fields{Feld-ID: Wert} für benutzerdefinierte Felder
DELETE /tasks/{id} | Aufgabe samt Unteraufgaben löschen
POST /tasks/{id}/handover | Aufgabe an ein Workspace-Mitglied übergeben: neue Zuständigkeit, Übergabebericht als Kommentar (vom KI-Assistenten, sonst aus den Daten), Benachrichtigung; mit preview=1 nur der Berichtstext | to_user_id, note, use_ai, with_subtasks, preview
POST /tasks/{id}/move | Aufgabe verschieben oder umsortieren | parent_id, before_id, after_id, status_id, assignee_id, priority
GET /tasks/{id}/activities | Verlauf einer Aufgabe
POST /tasks/{id}/checklists | Checkliste anlegen | title
PATCH /checklists/{id} | Checkliste umbenennen | title
DELETE /checklists/{id} | Checkliste löschen
POST /checklists/{id}/items | Eintrag hinzufügen | text
PATCH /checklist-items/{id} | Eintrag ändern oder abhaken | text, done
DELETE /checklist-items/{id} | Eintrag löschen
GET /{entity}/{id}/comments | Kommentare (entity: tasks oder projects)
POST /{entity}/{id}/comments | Kommentar schreiben (HTML wird bereinigt, @[id|Name] erwähnt Personen) | body
PATCH /comments/{id} | Eigenen Kommentar bearbeiten | body
DELETE /comments/{id} | Eigenen Kommentar löschen
GET /{entity}/{id}/attachments | Anhänge (entity: tasks oder projects)
POST /{entity}/{id}/attachments | Datei anhängen (multipart, Typen-Whitelist) | file
DELETE /attachments/{id} | Anhang löschen
POST /tasks/{id}/dependencies | Abhängigkeit hinzufügen (Zyklen werden abgelehnt) | depends_on_id
DELETE /tasks/{id}/dependencies/{other} | Abhängigkeit entfernen
POST /tasks/{id}/links | Aufgabe verknüpfen | linked_id
DELETE /tasks/{id}/links/{other} | Verknüpfung entfernen
POST /tasks/{id}/time/start | Timer starten (ein laufender Timer wird beendet) | note
POST /time/stop | Laufenden Timer stoppen
GET /time/running | Laufenden Timer abfragen
POST /tasks/{id}/time | Zeit manuell erfassen | minutes (1 bis 20160), note
DELETE /time/{id} | Zeiteintrag löschen
## Dashboard und Benachrichtigungen
GET /dashboard | Daten für das Dashboard (offen, überfällig, heute, 7 Tage, Projekte, Aktivität, Statistik)
GET /notifications | Benachrichtigungen | unread, limit, before
GET /notifications/count | Anzahl ungelesener Benachrichtigungen
POST /notifications/read | Als gelesen markieren (ohne ids: alle) | ids[]
POST /notifications/{id}/read | Eine Benachrichtigung als gelesen markieren
## Chat
GET /assistant/channel | Privaten Assistenten-Kanal der Person holen (legt ihn bei Bedarf an) mit Schnellaktionen
POST /assistant/jobs/{id}/run | Wartenden Assistenten-Auftrag ausführen und auf die Antwort warten (die Nachricht liefert nach dem Senden `ai_job`)
GET /assistant/actions | Protokoll der Assistenten-Aktionen der Person | limit
POST /assistant/actions/{id}/confirm | Vom Assistenten vorgeschlagene Aktion (Löschen, Sammeländerung) bestätigen und ausführen
POST /assistant/actions/{id}/reject | Vorgeschlagene Aktion verwerfen
POST /assistant/actions/{id}/undo | Bereits ausgeführte Assistenten-Aktion rückgängig machen
DELETE /assistant/channel/messages | Gesamten privaten Chatverlauf mit dem Assistenten löschen (Gedächtnis und Erinnerungen bleiben)
GET /assistant/memories | Gedächtnis des Assistenten (dauerhafte Notizen der Person)
POST /assistant/memories | Notiz im Gedächtnis ablegen (höchstens 100) | body
DELETE /assistant/memories/{id} | Notiz vergessen
GET /assistant/reminders | Erinnerungen des Assistenten (offene; all=1 auch erledigte)
POST /assistant/reminders | Erinnerung anlegen; mit instruction führt der Assistent zum Zeitpunkt einen Auftrag aus | remind_at, text, instruction, repeat (none, daily, weekdays, weekly, monthly), task_id
DELETE /assistant/reminders/{id} | Erinnerung löschen
GET /chat/channels | Kanäle (global, Workspace, Projekt) mit ungelesenen Nachrichten
GET /chat/channels/{id}/messages | Nachrichten | before, limit
GET /chat/channels/{id}/poll | Long-Polling auf neue Nachrichten, Änderungen und Tippanzeige | after, since, thread, wait (max. 20 s)
POST /chat/channels/{id}/messages | Nachricht senden, optional mit Dateien als multipart (@[id|Name] erwähnt, #[taskid|Titel] verweist auf Aufgaben) | body, parent_id (Antwort im Thread), files[]
POST /chat/channels/{id}/typing | Tippanzeige melden
POST /chat/channels/{id}/read | Kanal als gelesen markieren | up_to (Nachrichten-ID)
GET /chat/channels/{id}/search | Nachrichten im Kanal durchsuchen | q
GET /chat/messages/{id}/thread | Antworten auf eine Nachricht
PATCH /chat/messages/{id} | Eigene Nachricht bearbeiten | body
DELETE /chat/messages/{id} | Eigene Nachricht löschen
POST /chat/messages/{id}/reactions | Reaktion setzen oder entfernen | reaction (like, heart, party, check, laugh, eyes)
POST /chat/messages/{id}/task | Aus einer Nachricht eine Aufgabe erstellen | project_id, title, assignee_id
GET /chat/unread | Ungelesene Nachrichten gesamt
GET /chat/profile/{id} | Profil einer Person
## E-Mail-Postfächer und KI-Entwürfe
GET /mail-accounts | Eigene IMAP-Postfächer (ohne Passwort)
POST /mail-accounts | Postfach hinzufügen (nur Administratoren, nur eines für die ganze Plattform, sonst 409; Passwort wird verschlüsselt) | name, host, port, encryption (ssl, tls, none), username, address, password, folder, mode (drafts, cc), default_workspace_id, default_project_id
PATCH /mail-accounts/{id} | Postfach ändern | wie bei POST
DELETE /mail-accounts/{id} | Postfach entfernen
POST /mail-accounts/test | Verbindung testen | host, port, encryption, username, password (oder id eines gespeicherten Postfachs), folder
POST /mail-accounts/{id}/check | Jetzt auf neue E-Mails prüfen (nur lesend)
GET /mail-plan-log | Protokoll der CC-Planung: zuletzt verarbeitete Mails und was daraus wurde |
GET /drafts | Aufgabenentwürfe der KI | status (pending, approved, rejected)
PATCH /drafts/{id} | Entwurf bearbeiten (nur solange er aussteht) | title, description, priority, due_date, workspace_id, project_id, assignee_id
POST /drafts/{id}/approve | Entwurf freigeben und Aufgabe erstellen | optional Überschreibungen: title, description, workspace_id, project_id, assignee_id, priority, due_date
POST /drafts/{id}/reject | Entwurf verwerfen
## Administration (nur Administratoren)
GET /admin/settings | Branding, SMTP, KI, System und Cron
PATCH /admin/settings | Einstellungen speichern | branding{brand_name, brand_primary, …}, smtp{host, port, enc, user, pass, from, from_name}, ai{enabled, endpoint, model, key}, system{lazy_cron}
POST /admin/branding/{kind} | Logo oder Favicon hochladen oder entfernen (kind: logo, logo_dark, login_logo, favicon) | file oder remove=1
POST /admin/smtp-test | Test-E-Mail senden | to, optional smtp{} (ungespeicherte Einstellungen testen)
POST /admin/ai-test | Verbindung zum KI-Anbieter testen (optional model_id für ein zusätzliches Modell)
GET /admin/audit | Audit-Log | limit
GET /admin/users | Alle Benutzer mit Status
PATCH /admin/users/{id} | Benutzer aktivieren, deaktivieren, zum Admin machen | active, is_admin
POST /admin/cron-secret | Cron-Geheimnis erneuern
GET /admin/update/check | Nach einem Update suchen | force
GET /admin/update/history | Versionsverlauf mit Release-Notizen des gewählten Kanals (Fallback: lokales Änderungsprotokoll)
POST /admin/update/channel | Update-Kanal wählen (stable oder beta) | channel
POST /admin/update/run | Verfügbares Update installieren
POST /admin/update/rollback | Auf die letzte Sicherung zurücksetzen
TXT;

    /** @return array<int,array{title:string,items:array<int,array{method:string,path:string,desc:string,params:string}>}> */
    public static function groups(): array
    {
        $groups = [];
        $cur = null;
        foreach (preg_split('/\R/', self::DATA) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (str_starts_with($line, '## ')) {
                $groups[] = ['title' => substr($line, 3), 'items' => []];
                $cur = array_key_last($groups);
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            [$mp, $desc] = [$parts[0], $parts[1] ?? ''];
            [$method, $path] = explode(' ', $mp, 2);
            $groups[$cur]['items'][] = ['method' => $method, 'path' => $path, 'desc' => $desc, 'params' => $parts[2] ?? ''];
        }
        return $groups;
    }

    /** Alle dokumentierten "METHODE /pfad"-Schlüssel (für den Abgleich mit der Routentabelle). */
    public static function keys(): array
    {
        $k = [];
        foreach (self::groups() as $g) foreach ($g['items'] as $i) $k[] = $i['method'] . ' ' . $i['path'];
        return $k;
    }
}
