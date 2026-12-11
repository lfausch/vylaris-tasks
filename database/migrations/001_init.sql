-- VylarisTasks Grundschema (MySQL / MariaDB, InnoDB, utf8mb4)

CREATE TABLE vt_settings (
  `key` VARCHAR(120) NOT NULL PRIMARY KEY,
  `value` MEDIUMTEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  color VARCHAR(9) NOT NULL DEFAULT '#6366f1',
  avatar VARCHAR(190) NULL,
  job_title VARCHAR(120) NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  prefs MEDIUMTEXT NULL,
  last_seen DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_invitations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  invited_by INT UNSIGNED NOT NULL,
  workspace_id INT UNSIGNED NULL,
  expires_at DATETIME NOT NULL,
  accepted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (email),
  FOREIGN KEY (invited_by) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_login_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_rate_limits (
  rkey VARCHAR(190) NOT NULL PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  window_start INT UNSIGNED NOT NULL,
  blocked_until INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  target VARCHAR(190) NULL,
  data TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (action), INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_workspaces (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description TEXT NULL,
  color VARCHAR(9) NOT NULL DEFAULT '#6366f1',
  icon VARCHAR(60) NOT NULL DEFAULT 'bx-briefcase',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  archived TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_workspace_members (
  workspace_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (workspace_id, user_id),
  INDEX (user_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_statuses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  color VARCHAR(9) NOT NULL DEFAULT '#94a3b8',
  kind ENUM('open','active','done','archived') NOT NULL DEFAULT 'open',
  position INT NOT NULL DEFAULT 0,
  INDEX (workspace_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_labels (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  color VARCHAR(9) NOT NULL DEFAULT '#64748b',
  UNIQUE (workspace_id, name),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_projects (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  description MEDIUMTEXT NULL,
  icon VARCHAR(60) NOT NULL DEFAULT 'bx-folder',
  image VARCHAR(190) NULL,
  color VARCHAR(9) NOT NULL DEFAULT '#6366f1',
  priority TINYINT NOT NULL DEFAULT 2,
  status ENUM('planned','active','on_hold','completed','archived') NOT NULL DEFAULT 'active',
  start_date DATE NULL,
  end_date DATE NULL,
  owner_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (workspace_id, status),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (owner_id) REFERENCES vt_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_project_members (
  project_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (project_id, user_id),
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_project_labels (
  project_id INT UNSIGNED NOT NULL,
  label_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (project_id, label_id),
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE,
  FOREIGN KEY (label_id) REFERENCES vt_labels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_milestones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  due_date DATE NULL,
  done TINYINT(1) NOT NULL DEFAULT 0,
  position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_goals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  done TINYINT(1) NOT NULL DEFAULT 0,
  position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  project_id INT UNSIGNED NOT NULL,
  parent_id INT UNSIGNED NULL,
  milestone_id INT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  description MEDIUMTEXT NULL,
  status_id INT UNSIGNED NULL,
  priority TINYINT NOT NULL DEFAULT 2,
  assignee_id INT UNSIGNED NULL,
  start_date DATE NULL,
  due_date DATE NULL,
  estimate_minutes INT UNSIGNED NULL,
  recurrence TEXT NULL,
  completed_at DATETIME NULL,
  position DOUBLE NOT NULL DEFAULT 0,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (project_id, parent_id),
  INDEX (workspace_id, assignee_id),
  INDEX (due_date),
  INDEX (status_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE,
  FOREIGN KEY (parent_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (status_id) REFERENCES vt_statuses(id) ON DELETE SET NULL,
  FOREIGN KEY (assignee_id) REFERENCES vt_users(id) ON DELETE SET NULL,
  FOREIGN KEY (milestone_id) REFERENCES vt_milestones(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_participants (
  task_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (task_id, user_id),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_labels (
  task_id INT UNSIGNED NOT NULL,
  label_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (task_id, label_id),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (label_id) REFERENCES vt_labels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_deps (
  task_id INT UNSIGNED NOT NULL,
  depends_on_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (task_id, depends_on_id),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (depends_on_id) REFERENCES vt_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_links (
  task_id INT UNSIGNED NOT NULL,
  linked_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (task_id, linked_id),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (linked_id) REFERENCES vt_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_checklists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_checklist_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  checklist_id INT UNSIGNED NOT NULL,
  text VARCHAR(255) NOT NULL,
  done TINYINT(1) NOT NULL DEFAULT 0,
  position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (checklist_id) REFERENCES vt_checklists(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  entity ENUM('task','project') NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  body MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  edited_at DATETIME NULL,
  INDEX (entity, entity_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_attachments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NULL,
  entity ENUM('task','project','message') NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  filename VARCHAR(255) NOT NULL,
  stored_name VARCHAR(80) NOT NULL UNIQUE,
  mime VARCHAR(120) NOT NULL,
  size INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_time_entries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  minutes INT UNSIGNED NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  INDEX (task_id), INDEX (user_id, ended_at),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_custom_fields (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  type ENUM('text','number','date','select','checkbox','url') NOT NULL DEFAULT 'text',
  options TEXT NULL,
  position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_field_values (
  task_id INT UNSIGNED NOT NULL,
  field_id INT UNSIGNED NOT NULL,
  value TEXT NULL,
  PRIMARY KEY (task_id, field_id),
  FOREIGN KEY (task_id) REFERENCES vt_tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (field_id) REFERENCES vt_custom_fields(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_activities (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  project_id INT UNSIGNED NULL,
  task_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  data TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (workspace_id, created_at), INDEX (project_id), INDEX (task_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_saved_views (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  workspace_id INT UNSIGNED NOT NULL,
  project_id INT UNSIGNED NULL,
  name VARCHAR(80) NOT NULL,
  config TEXT NOT NULL,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE,
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  workspace_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  description TEXT NULL,
  data MEDIUMTEXT NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_channels (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('global','workspace','project') NOT NULL,
  workspace_id INT UNSIGNED NULL,
  project_id INT UNSIGNED NULL,
  UNIQUE (type, workspace_id, project_id),
  FOREIGN KEY (workspace_id) REFERENCES vt_workspaces(id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES vt_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  channel_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  parent_id BIGINT UNSIGNED NULL,
  body TEXT NOT NULL,
  task_id INT UNSIGNED NULL,
  edited_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (channel_id, id),
  INDEX (channel_id, updated_at),
  INDEX (parent_id),
  FOREIGN KEY (channel_id) REFERENCES vt_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_reactions (
  message_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(20) NOT NULL,
  PRIMARY KEY (message_id, user_id, reaction),
  FOREIGN KEY (message_id) REFERENCES vt_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_chat_reads (
  channel_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  last_read_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  typing_until DATETIME NULL,
  PRIMARY KEY (channel_id, user_id),
  FOREIGN KEY (channel_id) REFERENCES vt_channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(255) NOT NULL,
  body VARCHAR(500) NULL,
  url VARCHAR(255) NULL,
  actor_id INT UNSIGNED NULL,
  dedupe VARCHAR(120) NULL,
  emailed TINYINT(1) NOT NULL DEFAULT 0,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, read_at),
  INDEX (user_id, created_at),
  UNIQUE (user_id, dedupe),
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  prefix VARCHAR(12) NOT NULL,
  key_hash CHAR(64) NOT NULL UNIQUE,
  last_used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_api_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  key_id INT UNSIGNED NULL,
  method VARCHAR(8) NOT NULL,
  path VARCHAR(255) NOT NULL,
  status SMALLINT NOT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (key_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_mail_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  host VARCHAR(190) NOT NULL,
  port SMALLINT UNSIGNED NOT NULL DEFAULT 993,
  encryption ENUM('ssl','tls','none') NOT NULL DEFAULT 'ssl',
  username VARCHAR(190) NOT NULL,
  password_enc TEXT NOT NULL,
  folder VARCHAR(120) NOT NULL DEFAULT 'INBOX',
  last_uid INT UNSIGNED NOT NULL DEFAULT 0,
  uid_validity VARCHAR(40) NULL,
  default_workspace_id INT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_checked_at DATETIME NULL,
  last_error VARCHAR(255) NULL,
  FOREIGN KEY (user_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_mail_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  uid INT UNSIGNED NOT NULL,
  message_id VARCHAR(255) NULL,
  from_addr VARCHAR(255) NULL,
  subject VARCHAR(500) NULL,
  body MEDIUMTEXT NULL,
  received_at DATETIME NULL,
  analyzed TINYINT(1) NOT NULL DEFAULT 0,
  analysis_error VARCHAR(255) NULL,
  UNIQUE (account_id, uid),
  FOREIGN KEY (account_id) REFERENCES vt_mail_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_task_drafts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mail_id INT UNSIGNED NOT NULL,
  owner_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  workspace_id INT UNSIGNED NULL,
  project_id INT UNSIGNED NULL,
  assignee_id INT UNSIGNED NULL,
  priority TINYINT NOT NULL DEFAULT 2,
  due_date DATE NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  task_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (owner_id, status),
  FOREIGN KEY (mail_id) REFERENCES vt_mail_messages(id) ON DELETE CASCADE,
  FOREIGN KEY (owner_id) REFERENCES vt_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vt_locks (
  name VARCHAR(80) NOT NULL PRIMARY KEY,
  locked_until INT UNSIGNED NOT NULL DEFAULT 0,
  last_run_at DATETIME NULL,
  last_result VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
