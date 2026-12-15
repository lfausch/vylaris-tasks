-- Mitlesen: Aufträge unterscheiden zwischen Anfrage («ask») und stillem Mitlesen («listen»)
ALTER TABLE vt_ai_jobs ADD COLUMN kind ENUM('ask','listen') NOT NULL DEFAULT 'ask' AFTER message_id;
