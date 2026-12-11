-- Gedächtnis und Erinnerungen des Assistenten
CREATE TABLE vt_assistant_memories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  body VARCHAR(600) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mem_user (user_id, id),
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_assistant_reminders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  remind_at DATETIME NOT NULL,
  text VARCHAR(600) NOT NULL,
  instruction VARCHAR(1500) NULL,
  task_id INT UNSIGNED NULL,
  repeat_every ENUM('none','daily','weekdays','weekly','monthly') NOT NULL DEFAULT 'none',
  done_at DATETIME NULL,
  last_fired_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rem_due (done_at, remind_at),
  INDEX idx_rem_user (user_id, done_at, remind_at),
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE,
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
