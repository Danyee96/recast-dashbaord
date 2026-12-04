CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'manager',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  last_login_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS terms_templates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS forms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(80) NOT NULL UNIQUE,
  audience VARCHAR(160) NULL,
  welcome_title VARCHAR(160) NULL,
  intro TEXT NULL,
  terms_body MEDIUMTEXT NULL,
  terms_template_id INT UNSIGNED NULL,
  questions MEDIUMTEXT NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS creators (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token VARCHAR(64) NULL UNIQUE,
  form_id INT UNSIGNED NULL,
  full_name VARCHAR(190) NULL,
  email VARCHAR(190) NULL,
  discord VARCHAR(120) NULL,
  vertical VARCHAR(60) NULL,
  country VARCHAR(120) NULL,
  followers VARCHAR(40) NULL,
  data MEDIUMTEXT NULL,
  files TEXT NULL,
  tags VARCHAR(500) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'invited',
  contract_status VARCHAR(20) NOT NULL DEFAULT 'not_sent',
  manager_id INT UNSIGNED NULL,
  notes TEXT NULL,
  terms_accepted_at DATETIME NULL,
  terms_ip VARCHAR(64) NULL,
  accepted_terms_body MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  onboarded_at DATETIME NULL,
  INDEX idx_status (status),
  INDEX idx_vertical (vertical),
  INDEX idx_manager (manager_id),
  INDEX idx_form (form_id),
  CONSTRAINT fk_creator_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_creator_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
;

CREATE TABLE IF NOT EXISTS contract_templates (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  title VARCHAR(190) NULL,
  body MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contracts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token VARCHAR(64) NOT NULL UNIQUE,
  creator_id INT UNSIGNED NULL,
  recipient_name VARCHAR(190) NULL,
  recipient_email VARCHAR(190) NULL,
  title VARCHAR(190) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  rendered_body MEDIUMTEXT NULL,
  body_hash CHAR(64) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  viewed_at DATETIME NULL,
  signed_at DATETIME NULL,
  voided_at DATETIME NULL,
  signer_name VARCHAR(190) NULL,
  signature_type VARCHAR(10) NULL,
  signature_data MEDIUMTEXT NULL,
  signer_ip VARCHAR(64) NULL,
  signer_agent VARCHAR(255) NULL,
  INDEX idx_contract_status (status),
  INDEX idx_contract_creator (creator_id),
  CONSTRAINT fk_contract_creator FOREIGN KEY (creator_id) REFERENCES creators(id) ON DELETE SET NULL,
  CONSTRAINT fk_contract_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
