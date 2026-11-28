-- Rekonsiliasi mutasi bank: impor CSV mutasi rekening dan cocokkan dengan dokumen di sistem.
CREATE TABLE bank_statements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    account VARCHAR(60) NOT NULL,
    file_name VARCHAR(160) NOT NULL,
    line_count INT UNSIGNED NOT NULL DEFAULT 0,
    skipped INT UNSIGNED NOT NULL DEFAULT 0,
    period_from DATE NULL,
    period_to DATE NULL,
    imported_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_bank_statements_company (company_id, created_at),
    CONSTRAINT fk_bank_statements_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bank_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    statement_id BIGINT UNSIGNED NOT NULL,
    account VARCHAR(60) NOT NULL,
    txn_date DATE NOT NULL,
    description VARCHAR(255) NOT NULL,
    amount DECIMAL(16,2) NOT NULL COMMENT 'positif = uang masuk (kredit), negatif = keluar (debit)',
    balance DECIMAL(16,2) NULL,
    line_hash CHAR(40) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'unmatched' COMMENT 'unmatched, matched, ignored',
    match_key VARCHAR(60) NULL COMMENT 'dokumen sistem, mis. dep:12, pay:345, agg:qris:2026-11-27',
    match_note VARCHAR(255) NULL,
    fee DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'potongan MDR pada setelmen QRIS/kartu',
    category VARCHAR(12) NULL COMMENT 'untuk ignored: fee, interest, other',
    matched_by BIGINT UNSIGNED NULL,
    matched_at DATETIME NULL,
    UNIQUE KEY uq_bank_lines_hash (company_id, line_hash),
    UNIQUE KEY uq_bank_lines_match (company_id, match_key),
    KEY idx_bank_lines_status (company_id, status, txn_date),
    KEY idx_bank_lines_date (company_id, txn_date),
    CONSTRAINT fk_bank_lines_statement FOREIGN KEY (statement_id) REFERENCES bank_statements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'finance.bank.view' FROM roles r WHERE r.code = 'auditor'
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'finance.bank.view');
