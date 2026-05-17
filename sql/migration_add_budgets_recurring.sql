USE gestion_gastos;

ALTER TABLE transactions
    MODIFY source ENUM('manual', 'bank_api', 'import', 'recurring') NOT NULL DEFAULT 'manual';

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
