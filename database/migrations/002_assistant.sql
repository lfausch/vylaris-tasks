-- KI-Assistent: eigener Benutzer, privater Chat je Person, Aufträge und Aktionsprotokoll
ALTER TABLE vt_users ADD COLUMN is_assistant TINYINT(1) NOT NULL DEFAULT 0 AFTER is_admin;

ALTER TABLE vt_channels MODIFY type ENUM('global','workspace','project','assistant') NOT NULL;
ALTER TABLE vt_channels ADD COLUMN owner_id INT UNSIGNED NULL AFTER project_id;
ALTER TABLE vt_channels ADD INDEX idx_channels_owner (type, owner_id);

INSERT INTO vt_users (email, name, color, is_assistant, active) VALUES ('assistent@vylaris-tasks.invalid', 'Assistent', '#8b5cf6', 1, 0);

CREATE TABLE vt_ai_jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  channel_id INT UNSIGNED NOT NULL,
  message_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','running','done','failed') NOT NULL DEFAULT 'pending',
  error VARCHAR(255) NULL,
  steps SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  INDEX (status, created_at),
  INDEX (user_id),
  FOREIGN KEY (channel_id) REFERENCES vt_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_ai_actions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  channel_id INT UNSIGNED NOT NULL,
  message_id BIGINT UNSIGNED NULL,
  tool VARCHAR(60) NOT NULL,
  summary VARCHAR(255) NOT NULL,
  params MEDIUMTEXT NULL,
  status ENUM('done','pending','rejected','failed','undone') NOT NULL DEFAULT 'done',
  result TEXT NULL,
  undo_spec MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  INDEX (message_id),
  INDEX (user_id, created_at),
  INDEX (job_id),
  FOREIGN KEY (channel_id) REFERENCES vt_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
