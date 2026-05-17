CREATE DATABASE IF NOT EXISTS gestion_gastos
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE gestion_gastos;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('guest', 'editor', 'admin') NOT NULL DEFAULT 'guest',
    mfa_secret TEXT NULL,
    mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
    must_change_password TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    category_group ENUM('fixed', 'variable', 'loan', 'savings', 'other') NOT NULL DEFAULT 'other',
    transaction_kind ENUM('income', 'expense') NOT NULL DEFAULT 'expense',
    color CHAR(7) NOT NULL DEFAULT '#1E7A78',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_category_kind_name (name, transaction_kind)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    kind ENUM('income', 'expense') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    occurred_on DATE NOT NULL,
    description_enc TEXT NULL,
    merchant_enc TEXT NULL,
    source ENUM('manual', 'bank_api', 'import', 'recurring') NOT NULL DEFAULT 'manual',
    external_id VARCHAR(180) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_transactions_date (occurred_on),
    INDEX idx_transactions_kind (kind),
    INDEX idx_transactions_category (category_id),
    UNIQUE KEY uk_transactions_external_source (external_id, source),
    CONSTRAINT fk_transactions_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_transactions_category FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS budgets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    month_key CHAR(7) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_budget_category_month (category_id, month_key),
    INDEX idx_budget_month (month_key),
    CONSTRAINT fk_budget_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT fk_budget_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recurring_transactions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    kind ENUM('income', 'expense') NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    day_of_month TINYINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    description_enc TEXT NULL,
    merchant_enc TEXT NULL,
    last_generated_on DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_recurring_active (is_active),
    INDEX idx_recurring_start_end (start_date, end_date),
    CONSTRAINT fk_recurring_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_recurring_category FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bank_connections (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    provider VARCHAR(120) NOT NULL,
    access_token_enc TEXT NULL,
    refresh_token_enc TEXT NULL,
    expires_at DATETIME NULL,
    status ENUM('pending', 'active', 'revoked') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uniq_user_provider (user_id, provider),
    CONSTRAINT fk_bank_connections_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(180) NOT NULL,
    ip_address VARCHAR(64) NOT NULL,
    attempted_at DATETIME NOT NULL,
    INDEX idx_login_attempt_email_ip_time (email, ip_address, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(140) NOT NULL,
    ip_address VARCHAR(64) NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    meta_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_audit_action_time (action, created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name, category_group, transaction_kind, color, is_active, created_at, updated_at) VALUES
('Nomina', 'other', 'income', '#15803D', 1, NOW(), NOW()),
('Freelance', 'other', 'income', '#0F766E', 1, NOW(), NOW()),
('Transferencias', 'other', 'income', '#166534', 1, NOW(), NOW()),
('Vivienda', 'fixed', 'expense', '#0E7490', 1, NOW(), NOW()),
('Suministros', 'fixed', 'expense', '#0369A1', 1, NOW(), NOW()),
('Seguros', 'fixed', 'expense', '#1D4ED8', 1, NOW(), NOW()),
('Alimentacion', 'variable', 'expense', '#7C3AED', 1, NOW(), NOW()),
('Transporte', 'variable', 'expense', '#9333EA', 1, NOW(), NOW()),
('Salud', 'variable', 'expense', '#BE185D', 1, NOW(), NOW()),
('Ocio', 'variable', 'expense', '#DB2777', 1, NOW(), NOW()),
('Prestamo', 'loan', 'expense', '#B45309', 1, NOW(), NOW()),
('Ahorro e Inversion', 'savings', 'expense', '#1E7A78', 1, NOW(), NOW());
