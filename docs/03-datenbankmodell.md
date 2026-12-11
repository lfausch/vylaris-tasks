# Datenbankmodell

Alle Tabellen tragen das Präfix `vt_`, verwenden InnoDB und `utf8mb4`. Das Schema umfasst 40 Tabellen mit 51 Fremdschlüsseln und 78 Indizes. Löschvorgänge laufen über `ON DELETE CASCADE` bzw. `SET NULL`; mehrteilige Änderungen laufen in Transaktionen. Migrationen liegen in `database/migrations/NNN_name.sql` und werden in `vt_migrations` festgehalten.

## Übersicht

| Bereich | Tabellen |
| --- | --- |
| Benutzer und Zugang | `vt_users`, `vt_login_tokens` (Magic Links, nur Hash), `vt_invitations` (nur Hash), `vt_api_keys` (nur Hash, Präfix), `vt_api_log` |
| Workspaces | `vt_workspaces`, `vt_workspace_members`, `vt_statuses`, `vt_labels`, `vt_custom_fields`, `vt_saved_views`, `vt_templates` |
| Projekte | `vt_projects`, `vt_project_members`, `vt_project_labels`, `vt_milestones`, `vt_goals` |
| Aufgaben | `vt_tasks` (Baum über `parent_id`), `vt_task_participants`, `vt_task_labels`, `vt_task_deps`, `vt_task_links`, `vt_task_field_values`, `vt_checklists`, `vt_checklist_items`, `vt_time_entries` |
| Zusammenarbeit | `vt_comments`, `vt_attachments`, `vt_activities`, `vt_notifications` |
| Chat | `vt_channels`, `vt_messages` (Antworten über `parent_id`), `vt_reactions`, `vt_chat_reads` (Lesestand, Tippanzeige) |
| KI und E-Mail | `vt_mail_accounts` (Passwort verschlüsselt), `vt_mail_messages`, `vt_task_drafts` |
| System | `vt_settings` (Branding, SMTP, KI, Cron-Geheimnis), `vt_audit_log`, `vt_rate_limits`, `vt_locks` (Cron-Sperren), `vt_migrations` |

## Wichtige Beziehungen

```
vt_workspaces 1─n vt_projects 1─n vt_tasks 1─n vt_tasks (parent_id)
vt_workspaces 1─n vt_statuses        vt_tasks n─1 vt_statuses
vt_tasks n─m vt_tasks  (vt_task_deps: task_id hängt ab von depends_on_id)
vt_tasks n─m vt_labels (vt_task_labels)     vt_tasks n─m vt_users (vt_task_participants)
vt_channels 1─n vt_messages 1─n vt_messages (parent_id)
vt_mail_accounts 1─n vt_mail_messages 1─n vt_task_drafts
```

## Entwurfsregeln

* **Zugriff:** Jede Abfrage auf Workspace-Daten schränkt über die Mitgliedschaft ein; Anhänge, Kommentare und Aktivitäten tragen `workspace_id` für die schnelle Prüfung.
* **Geheimnisse:** Token und API-Schlüssel nur als SHA-256-Hash; SMTP-, IMAP- und KI-Zugangsdaten verschlüsselt (`v1:`-Präfix, libsodium secretbox).
* **Sortierung:** `position` als DOUBLE, damit Einfügen ohne Neunummerierung möglich ist.
* **Bereinigung:** Der Cron-Job `cleanup` entfernt abgelaufene Token, alte Ratenbegrenzungs-Einträge, temporäre Dateien, alte Sitzungen und gelesene Benachrichtigungen (90 Tage).
* **Sicherung:** Der Updater erzeugt vor jedem Update einen vollständigen SQL-Dump (`storage/backups/db-*.sql.gz`) und stellt ihn bei Fehlern wieder her.
