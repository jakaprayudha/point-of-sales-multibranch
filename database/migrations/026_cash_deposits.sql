-- Hitung pecahan uang saat tutup shift dan setoran kas toko ke bank.
ALTER TABLE cashier_shifts ADD COLUMN denominations JSON NULL AFTER closing_cash;

CREATE TABLE IF NOT EXISTS cash_deposits (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    deposit_no    VARCHAR(40) NOT NULL,
    deposit_date  DATE NOT NULL,
    amount        DECIMAL(14,2) NOT NULL,
    bank_account  VARCHAR(80) NOT NULL,
    reference     VARCHAR(60) NULL,
    note          VARCHAR(255) NULL,
    status        VARCHAR(10) NOT NULL DEFAULT 'pending',
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    verified_by   BIGINT UNSIGNED NULL,
    verified_at   DATETIME NULL,
    verify_note   VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_deposit_no (company_id, deposit_no),
    KEY idx_deposit_branch (branch_id, deposit_date),
    CONSTRAINT fk_deposit_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (SELECT 'branch_admin' AS code, 'finance.deposits.manage' AS permission UNION ALL SELECT 'auditor', 'finance.deposits.view') p ON p.code = r.code
WHERE NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = p.permission);
