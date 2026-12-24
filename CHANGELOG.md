# Änderungsprotokoll

Versionierung nach SemVer: die zweite Stelle steigt bei grossen Änderungen, die letzte bei kleinen.

## [1.3.0] - 2026-12-11

- Bedienung und Barrierefreiheit überarbeitet: Hinweise (Toasts) mit Aktion (z. B. «Rückgängig»), Typen (Erfolg, Fehler, Warnung, Info, Laden), Fortschrittsanzeige der Anzeigedauer, Pause beim Darüberfahren und höchstens vier gleichzeitig; Fehlertexte je nach Ursache (keine Berechtigung, nicht gefunden, zu gross, zu viele Anfragen, Serverproblem).
- Verbindungsstatus: Bei echtem Netzwerkausfall erscheint oben ein Hinweis mit automatischer Wiederverbindung und «Jetzt erneut versuchen». Ein dünner Ladebalken zeigt längere Anfragen und Seitenwechsel an (erst nach 0,3 s, ohne erfundenen Fortschritt).
- Seitenleiste lässt sich auf dem Desktop verkleinern (merkt sich die Wahl), ein Knopf «Nach oben» erscheint bei langen Seiten, Schaltflächen zeigen beim Speichern einen Spinner und sind gegen Doppelklicks gesperrt, klassische Formulare werden nur einmal abgeschickt.
- Barrierefreiheit: kontrastsichere Primärfarbe auch bei eigenem Branding (berechnet), Beschriftungen automatisch mit den Feldern verbunden, Fokus bleibt in Dialogen und kehrt danach zurück, scrollbare Bereiche per Tastatur erreichbar, Überschriften ergänzt, Farben von Statusfeldern und Chips mit ausreichendem Kontrast, Reduced-Motion setzt alle Bewegungen auf nahezu null. Automatische Prüfung mit axe-core über 19 Seiten, hell/dunkel, Desktop/Mobil: keine kritischen oder ernsten Befunde.
- Update-Seite überarbeitet: Statuskarte mit installierter und neuester Version, Kanal und Datum; «Das ist neu» mit lesbar dargestellten Release-Notizen (Überschriften, Listen, Tabellen, Code, Links; HTML wird nie ausgeführt); neuer Versionsverlauf mit aufklappbaren Notizen je Version, Markierung «Installiert», «Neu» und «Vorabversion» und Link zu GitHub. Ist GitHub nicht erreichbar, zeigt die Seite das Änderungsprotokoll dieser Installation. Neue Route `GET /api/v1/admin/update/history`.
- Mehrere KI-Modelle: Neben dem Standardmodell lassen sich in den KI-Einstellungen bis zu 12 weitere Modelle anlegen (Name, Modell, optional eigener Endpunkt und Schlüssel; ohne eigenen Endpunkt gelten Adresse und Schlüssel des Standards) und einzeln testen. Sie lassen sich vier Zwecken zuordnen: Assistent im Chat, Mitlesen, Mail-Analyse und CC-Planung, Übergabeberichte. Ohne Zuordnung, oder wenn ein Modell gelöscht wird, gilt das Standardmodell. Schlüssel werden verschlüsselt gespeichert und nie ausgegeben.
- Assistent liest mit: In Team-Chats (global, Workspace, Projekt) beobachtet er neue Nachrichten und meldet sich nur, wenn er klar etwas beitragen kann (zum Beispiel wer Kapazität hat, ein Hinweis zu einer Aufgabe), sonst bleibt er still. Er antwortet als Thread unter der Nachricht, erwähnt die Person leise (ohne Benachrichtigung) und darf dabei nur lesen und vorschlagen, nie ändern. Persönliche Notizen und die Lage der Person bleiben aussen vor. Schutz: höchstens ein wartender Auftrag je Kanal, 8 pro Kanal und 15 Minuten, 60 pro Stunde insgesamt; kurze Nachrichten, Nachrichten an andere Personen und reine Links lösen nichts aus; Fehler bleiben still. In den KI-Einstellungen abschaltbar.
- Antworten auf Rückfragen ohne erneutes Erwähnen: Hat der Assistent eine Person gefragt, genügt ihre Antwort im Chat (bis 15 Minuten, solange niemand sonst dazwischen geschrieben hat); kein @ mehr nötig.
- Weniger Mails: Benachrichtigungen kommen als eine gesammelte Mail statt einer je Hinweis, frühestens nach 10 Minuten. Was du in der App schon gelesen hast, wird nicht mehr gemailt. Nachts (21 bis 7 Uhr) ruhen die Mails und kommen am Morgen gebündelt. Im Profil lässt sich zusätzlich «einmal täglich am Morgen» wählen.
- Updates: Auf der Update-Seite lässt sich der Kanal wählen. «Stable» bietet nur reguläre Versionen an (Standard), «Beta» zusätzlich Vorabversionen zum Testen. Die Wahl wird gespeichert und im Audit-Log festgehalten; vor jedem Update wird wie gewohnt gesichert
- Release-System: Branches `canary` (Entwicklung), `beta` und `main`; drei manuell gestartete Workflows (Beta-Release, Stable-Release, Beta-Bypass) mit Fast-Forward-Übernahme, eindeutigen Tags (`vX.Y.Z-beta.N`, `vX.Y.Z`), Qualitätsprüfung, Release-Notes mit Quellcommit und Trockenlauf. Der bisherige Workflow `release.yml` entfällt. Beta-Versionen erscheinen im Updater nur im Kanal «Beta». Dokumentation: `docs/07-release-system.md`
- CC-Planung: Ein Postfach im Modus «CC-Planung» wird bei Mails an Mitarbeitende ins CC genommen. Die KI liest die Mail und legt die Aufgaben fertig geplant an: Zuständige aus den Empfängern im An-Feld, Termine (aus der Mail oder vorgeschlagen), Aufwand, Priorität, Unteraufgaben, Projekt. Sie berücksichtigt Auslastung und Abwesenheiten. Die Zuständigen werden benachrichtigt
- Rückmeldung im Chat: Der Assistent schreibt, was er angelegt hat (mit Rückgängig je Aufgabe), und fragt nach, wenn etwas unklar ist. Seine Rückfrage führt er nach deiner Antwort im Chat zu Ende
- Schutz: Es werden nur Mails verarbeitet, die du von deiner eigenen Adresse schickst; ältere Mails im Postfach werden nicht rückwirkend geplant; der Mailtext gilt als nicht vertrauenswürdig, die KI hat keine Werkzeuge, IDs werden geprüft, doppelte Aufgaben vermieden. Nach drei Fehlversuchen meldet der Assistent den Ausfall. Protokoll im KI-Postfach unter «CC-Planung»
- Persona: Der Assistent heisst standardmässig Andrea (männlich). Name und Geschlecht lassen sich in den Einstellungen ändern. Die KI kennt nur den Namen, das Geschlecht bestimmt lediglich Bezeichnungen in der Oberfläche («KI-Assistent», «KI-Assistentin», «KI-Assistenz»). Bestehende eigene Namen bleiben erhalten
- Es gibt nur noch ein KI-Postfach für die ganze Plattform; es wird ausschliesslich von Administratoren verwaltet (Postfach-Tab und CC-Protokoll sind für andere ausgeblendet)
- Assistent: Erwähnte Personen (@Name) erreichen die KI jetzt mit Benutzer-ID, und das neue Werkzeug «find_users» sucht Personen nach Name. Zuvor konnte Andrea Aufgaben für erwähnte Personen nicht anlegen, weil ihr die ID fehlte
- Assistent mit Gedächtnis: Er legt dauerhaft Notizen über die Person ab («Max übernimmt Kundenanfragen»), nutzt sie künftig ungefragt und vergisst sie auf Zuruf. Einsehbar, ergänzbar und löschbar unter Einstellungen > Assistent-Gedächtnis; Anlegen per Chat hat «Rückgängig»
- Erinnerungen und geplante Aufträge: Der Assistent meldet sich zum Zeitpunkt im privaten Chat; mit hinterlegtem Auftrag führt er ihn selbst aus («jeden Werktag um 07:30 die Tagesplanung»), auch wiederkehrend (täglich, werktags, wöchentlich, monatlich). Der Auftrag steht transparent im Chat, läuft mit den Rechten der Person und denselben Regeln (Löschen braucht Bestätigung). Neuer Cron-Job `wakeups`
- Mehr Wissen und Spielraum: Der Assistent kennt jetzt die aktuelle Lage (eigene offene und überfällige Aufgaben, nächste Fristen, Abwesenheiten im Team, Erinnerungen), hat längere Chat-Verläufe im Blick und einen grösseren Kontext (bis 12'000 Zeichen). Neue Werkzeuge: `remember`, `forget`, `list_memories`, `create_reminder`, `list_reminders`, `delete_reminder`, `person_overview`. Grenzen pro Anfrage erhöht (20 Schritte, 60 Aufrufe, 30 Änderungen)
- Assistent klüger: Der System-Prompt ist neu aufgebaut. Er enthält eine feste Arbeitsweise (handeln statt fragen, Fakten selbst holen, Workspace und Projekt wählen, gute Aufgaben formulieren, Team begründet verteilen, nicht auffindbare Personen blockieren nichts), widerspruchsfreie Regeln zu Rückfragen und eine klare Antwortform. Neues Werkzeug `plan_work` legt Projekt, mehrere Aufgaben und Unteraufgaben in einem Schritt an (findet gleichnamige Projekte, meldet Probleme, mit Rückgängig)
- Chat mit dem Assistenten löschen: Button «Chat löschen» im Chat-Kopf entfernt den gesamten Verlauf samt Aktionsprotokoll; Gedächtnis und Erinnerungen bleiben. Nicht möglich, solange der Assistent arbeitet. Neue Route `DELETE /api/v1/assistant/channel/messages`
- Assistent bleibt nicht mehr bei «Soll ich das tun?» hängen: Sagt die Person «Ja» und die KI antwortet nur mit Ankündigung oder Rückfrage, wird sie einmal angestossen, jetzt die Werkzeuge aufzurufen. Der Prompt verbietet ausserdem erfundene Namensvarianten, IDs und Markdown-Links
- Projektkarten im Dashboard und in der Workspace-Ansicht: gleichmässiges, automatisch umbrechendes Raster ohne Überlauf und Zerquetschen, lange Namen laufen über zwei Zeilen
- Neue Routen `/assistant/memories` und `/assistant/reminders`; Migration `005_assistant_memory.sql`
- Neue Route `GET /api/v1/mail-plan-log`; Postfächer kennen `mode`, `address` und `default_project_id`; Migration `004_cc_planning.sql`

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
