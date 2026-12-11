-- Abwesenheiten: Urlaub, Krankheit, Weiterbildung usw. mit optionaler Vertretung
CREATE TABLE vt_absences (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type ENUM('vacation','sick','training','other') NOT NULL DEFAULT 'vacation',
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  note VARCHAR(500) NULL,
  substitute_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_abs_user (user_id, start_date, end_date),
  INDEX idx_abs_range (start_date, end_date),
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE,
  FOREIGN KEY (substitute_id) REFERENCES vt_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
