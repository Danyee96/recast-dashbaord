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

CREATE TABLE IF NOT EXISTS terms_templates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  body TEXT NOT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS forms (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  slug TEXT NOT NULL UNIQUE,
  audience TEXT NULL,
  welcome_title TEXT NULL,
  intro TEXT NULL,
  terms_body TEXT NULL,
  expanded_intake INTEGER NOT NULL DEFAULT 1,
  terms_template_id INTEGER NULL,
  questions TEXT NOT NULL,
  is_default INTEGER NOT NULL DEFAULT 0,
  active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS creators (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token TEXT NULL UNIQUE,
  form_id INTEGER NULL REFERENCES forms(id) ON DELETE SET NULL,
  full_name TEXT NULL,
  email TEXT NULL,
  discord TEXT NULL,
  vertical TEXT NULL,
  country TEXT NULL,
  creator_gender TEXT NULL,
  creator_type TEXT NULL,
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
  accepted_terms_body TEXT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  onboarded_at TEXT NULL
);

CREATE INDEX IF NOT EXISTS idx_status ON creators(status);
CREATE INDEX IF NOT EXISTS idx_vertical ON creators(vertical);
CREATE INDEX IF NOT EXISTS idx_manager ON creators(manager_id);
CREATE INDEX IF NOT EXISTS idx_form ON creators(form_id)
;

CREATE TABLE IF NOT EXISTS contract_templates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  title TEXT NULL,
  body TEXT NOT NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS contracts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token TEXT NOT NULL UNIQUE,
  creator_id INTEGER NULL REFERENCES creators(id) ON DELETE SET NULL,
  recipient_name TEXT NULL,
  recipient_email TEXT NULL,
  title TEXT NOT NULL,
  body TEXT NOT NULL,
  rendered_body TEXT NULL,
  body_hash TEXT NULL,
  status TEXT NOT NULL DEFAULT 'draft',
  created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  sent_at TEXT NULL,
  viewed_at TEXT NULL,
  signed_at TEXT NULL,
  voided_at TEXT NULL,
  signer_name TEXT NULL,
  signature_type TEXT NULL,
  signature_data TEXT NULL,
  signer_ip TEXT NULL,
  signer_agent TEXT NULL
);

CREATE INDEX IF NOT EXISTS idx_contract_status ON contracts(status);
CREATE INDEX IF NOT EXISTS idx_contract_creator ON contracts(creator_id);

CREATE TABLE IF NOT EXISTS creator_social_profiles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  creator_id INTEGER NOT NULL,
  platform TEXT NOT NULL,
  handle TEXT NOT NULL,
  followers INTEGER NULL,
  synced_at TEXT NULL,
  run_id TEXT NULL,
  attempted_at TEXT NULL,
  sync_error TEXT NULL,
  UNIQUE (creator_id, platform, handle),
  FOREIGN KEY (creator_id) REFERENCES creators(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS creator_insights (
  creator_id INTEGER PRIMARY KEY,
  audience_country TEXT NULL,
  audience_age TEXT NULL,
  male_percent INTEGER NULL,
  avg_ccv INTEGER NULL,
  instagram_views_30d INTEGER NULL,
  instagram_views_90d INTEGER NULL,
  x_views_30d INTEGER NULL,
  x_views_90d INTEGER NULL,
  measured_at TEXT NOT NULL,
  source TEXT NOT NULL,
  FOREIGN KEY (creator_id) REFERENCES creators(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS deals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  creator_id INTEGER NOT NULL,
  title TEXT NOT NULL,
  brand TEXT NOT NULL,
  status TEXT NOT NULL,
  started_on TEXT NULL,
  ends_on TEXT NULL,
  invoice_on TEXT NULL,
  invoice_status TEXT NOT NULL,
  invoice_reference TEXT NULL,
  amount DECIMAL(14,2) NULL,
  currency VARCHAR(3) NULL,
  signing_provider TEXT NULL,
  agreement_url TEXT NULL,
  notes TEXT NULL,
  updated_at TEXT NOT NULL,
  FOREIGN KEY (creator_id) REFERENCES creators(id) ON DELETE CASCADE
);
