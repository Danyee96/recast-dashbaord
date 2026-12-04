CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'manager',
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL,
  last_login_at TEXT NULL
);

CREATE TABLE IF NOT EXISTS creators (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token TEXT NULL UNIQUE,
  full_name TEXT NULL,
  email TEXT NULL,
  discord TEXT NULL,
  vertical TEXT NULL,
  country TEXT NULL,
  followers TEXT NULL,
  data TEXT NULL,
  files TEXT NULL,
  tags TEXT NULL,
  status TEXT NOT NULL DEFAULT 'invited',
  contract_status TEXT NOT NULL DEFAULT 'not_sent',
  manager_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  notes TEXT NULL,
  terms_accepted_at TEXT NULL,
  terms_ip TEXT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  onboarded_at TEXT NULL
);

CREATE INDEX IF NOT EXISTS idx_status ON creators(status);
CREATE INDEX IF NOT EXISTS idx_vertical ON creators(vertical);
CREATE INDEX IF NOT EXISTS idx_manager ON creators(manager_id)
