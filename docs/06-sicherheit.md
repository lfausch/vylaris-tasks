# Sicherheitskonzept

| Bereich | Massnahme |
| --- | --- |
| SQL | Ausschliesslich Prepared Statements (PDO, echte Prepares) |
| XSS | Ausgaben werden mit `e()` maskiert; Rich-Text und Chat laufen durch `Html::clean` (Whitelist für Tags, Attribute und Links, `rel="noopener noreferrer"`) |
| CSRF | Token für alle zustandsändernden Sitzungs-Anfragen (Header `X-CSRF-Token` oder Formularfeld); API-Schlüssel-Anfragen brauchen keines |
| Sitzungen | `HttpOnly`, `SameSite=Lax`, `Secure` bei HTTPS, eigenes Sitzungsverzeichnis, ID-Erneuerung bei Anmeldung, Sitzung wird beim Long-Polling freigegeben |
| Anmeldung | Passwortlos; Magic Links 15 Minuten, einmalig, gehasht; Bestätigung per POST; Ratenbegrenzung je IP und je E-Mail (Brute-Force-Schutz), neutrale Antworten, die keine Konten verraten |
| API-Schlüssel | Nur als Hash gespeichert, Präfix zur Anzeige, widerrufbar, Zugriffsprotokoll, 120 Anfragen pro Minute |
| Geheimnisse | libsodium secretbox mit dem `app_key` aus `storage/config.php` (Datei `0640`) |
| Uploads | Whitelist aus Endung **und** tatsächlichem MIME-Typ (`finfo`), Zufallsnamen, Ablage ausserhalb des Web-Zugriffs, Auslieferung nur nach Rechteprüfung, `Content-Disposition: attachment`, `nosniff`, CSP-Sandbox |
| Workspace-Trennung | Jede Abfrage prüft die Mitgliedschaft; Fremdzugriff antwortet mit 404 |
| Cron | Starkes Geheimnis (Vergleich mit `hash_equals`), Ratenbegrenzung gegen Raten, atomare Sperren in `vt_locks`, Mindestabstände je Job |
| Assistent: Gedächtnis und geplante Aufträge | Privat je Person, Notizen als Daten im Prompt, begrenzte Anzahl, Änderungen nach dem Lesen von E-Mail-Inhalt brauchen Bestätigung (auch Notizen und Aufträge), geplante Aufträge laufen mit den Rechten der Person, Löschen braucht weiter Bestätigung |
| KI und IMAP | Nur lesender IMAP-Zugriff, Passwörter verschlüsselt, E-Mail-Inhalt als nicht vertrauenswürdig behandelt, Entwürfe zur Freigabe oder (Modus CC-Planung) direkt angelegte Aufgaben aus Mails der Besitzerin bzw. des Besitzers mit «Rückgängig», keine Werkzeuge für die KI, Endpunkt nur `https://` (oder localhost) |
| Mehrere KI-Modelle | Schlüssel zusätzlicher Modelle verschlüsselt (wie der Standardschlüssel), nie in API-Antworten; Endpunkte nur https (oder localhost); nur Administratoren; höchstens 12 Modelle | Einstellungen, KI |
| Assistent liest mit | Nur wenn in den KI-Einstellungen aktiv. Der Wortlaut der neuesten Nachricht und der letzte Gesprächsverlauf des Kanals gehen dabei an den KI-Anbieter, ohne persönliche Notizen oder Lage der Person. Nur Lese-Werkzeuge, keine Änderungen; Ratenbegrenzung je Kanal und gesamt; Fehler bleiben still | Abschalten in Einstellungen, KI |
| KI-Assistent | Handelt nur mit den Rechten der fragenden Person (interne API-Aufrufe unter deren Konto), Löschen und Sammeländerungen nur nach Bestätigung, Änderungen nach dem Lesen von E-Mail-Inhalt ebenfalls, Obergrenzen je Auftrag, keine Werkzeuge zum Senden oder Löschen von E-Mails oder für Einstellungen, Schlüssel, Einladungen und Postfächer (Sperrliste für `api_read`), private Kanäle nur für den Besitzer, alle Aktionen im Protokoll (`vt_ai_actions`) und im Audit-Log, Ratenbegrenzung je Person |
| Updates | Nur HTTPS und bekannte GitHub-Hosts, Prüfsumme, Zip-Slip-Schutz, Paketprüfung, Sicherung und automatischer Rollback von Code und Datenbank |
| Audit | `vt_audit_log` protokolliert Anmeldungen, Einstellungen, Schlüssel, Updates und Cron-Zugriffsversuche |
| Header | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Cache-Control: no-store` für Seiten mit Sitzung |
| Installer | Sperre über `storage/installed.lock` und Konfiguration, löscht sich selbst, Abschlussseite nur einmal und nur für die abschliessende Sitzung |

## Hinweise für den Betrieb

* Die Plattform sollte nur über HTTPS betrieben werden.
* `storage/` darf nie öffentlich erreichbar sein. Auf Apache übernimmt das die mitgelieferte `.htaccess`.
* Benutzer können IMAP-Postfächer mit beliebigem Host eintragen. Auf Servern mit internen Diensten empfiehlt sich, die Plattform nur vertrauenswürdigen Personen zugänglich zu machen (Registrierung ist ohnehin nur per Einladung möglich).
