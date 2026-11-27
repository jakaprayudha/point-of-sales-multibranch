-- Impor data awal dari Excel/CSV: setiap impor yang berhasil dicatat sebagai batch (ref ledger saldo awal).
CREATE TABLE IF NOT EXISTS import_batches (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    type        VARCHAR(20) NOT NULL,
    filename    VARCHAR(190) NOT NULL,
    row_count   INT UNSIGNED NOT NULL DEFAULT 0,
    summary     JSON NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_import_company (company_id, created_at),
    CONSTRAINT fk_import_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'admin.import.view' FROM roles r
WHERE r.code = 'auditor' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'admin.import.view');
