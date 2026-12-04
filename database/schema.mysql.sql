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

CREATE TABLE IF NOT EXISTS creators (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  token VARCHAR(64) NULL UNIQUE,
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
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  onboarded_at DATETIME NULL,
  INDEX idx_status (status),
  INDEX idx_vertical (vertical),
  INDEX idx_manager (manager_id),
  CONSTRAINT fk_creator_manager FOREIGN KEY (manager_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
