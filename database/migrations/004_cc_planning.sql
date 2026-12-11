-- CC-Planung: Postfächer können eingehende Mails direkt zu geplanten Aufgaben machen
ALTER TABLE vt_mail_accounts ADD COLUMN mode ENUM('drafts','cc') NOT NULL DEFAULT 'drafts' AFTER folder;
ALTER TABLE vt_mail_accounts ADD COLUMN address VARCHAR(190) NULL AFTER username;
ALTER TABLE vt_mail_accounts ADD COLUMN default_project_id INT UNSIGNED NULL AFTER default_workspace_id;

ALTER TABLE vt_mail_messages ADD COLUMN to_addrs TEXT NULL AFTER from_addr;
ALTER TABLE vt_mail_messages ADD COLUMN cc_addrs TEXT NULL AFTER to_addrs;
ALTER TABLE vt_mail_messages ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE vt_mail_messages ADD COLUMN outcome VARCHAR(255) NULL;
ALTER TABLE vt_mail_messages ADD COLUMN created_tasks TEXT NULL;
ALTER TABLE vt_mail_messages ADD COLUMN planned_at DATETIME NULL;

-- Standard-Persona des Assistenten: Andrea (nur dort, wo noch kein eigener Name gespeichert wurde)
UPDATE vt_users SET name='Andrea' WHERE is_assistant=1 AND name='Assistent' AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM vt_settings WHERE `key`='assistant_name') s);
