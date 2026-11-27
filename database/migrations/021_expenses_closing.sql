-- Biaya operasional per lokasi (termasuk kas keluar dari laci kasir) dan laporan tutup harian per cabang.
CREATE TABLE expense_categories (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    name          VARCHAR(80) NOT NULL,
    account_code  VARCHAR(20) NULL,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expense_cat (company_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE expenses (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    category_id   BIGINT UNSIGNED NOT NULL,
    expense_no    VARCHAR(40) NOT NULL,
    expense_date  DATE NOT NULL,
    amount        DECIMAL(14,2) NOT NULL,
    method        VARCHAR(20) NOT NULL,             -- drawer (laci kasir) | cash | transfer | qris | debit
    shift_id      BIGINT UNSIGNED NULL,
    description   VARCHAR(255) NOT NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    voided_at     DATETIME NULL,
    voided_by     BIGINT UNSIGNED NULL,
    void_reason   VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_expenses_no (company_id, expense_no),
    KEY idx_expenses_branch_date (branch_id, expense_date),
    KEY idx_expenses_shift (shift_id),
    CONSTRAINT fk_expenses_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_expenses_category FOREIGN KEY (category_id) REFERENCES expense_categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE daily_closings (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    closing_date  DATE NOT NULL,
    totals        JSON NOT NULL,
    note          VARCHAR(255) NULL,
    submitted_by  BIGINT UNSIGNED NOT NULL,
    submitted_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_closing (branch_id, closing_date),
    CONSTRAINT fk_closing_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'branch_admin' AS code, 'finance.expenses.manage' AS permission
    UNION ALL SELECT 'branch_admin', 'finance.closing.manage'
    UNION ALL SELECT 'warehouse_admin', 'finance.expenses.manage'
    UNION ALL SELECT 'cashier', 'finance.closing.view'
    UNION ALL SELECT 'auditor', 'finance.expenses.view' UNION ALL SELECT 'auditor', 'finance.closing.view'
) p ON p.code = r.code
WHERE NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = p.permission);
