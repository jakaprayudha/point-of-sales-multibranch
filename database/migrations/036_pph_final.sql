-- PPh Final UMKM (PP 55/2022): setoran bulanan 0,5% dari peredaran bruto.
CREATE TABLE IF NOT EXISTS pph_payments (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    period      CHAR(7) NOT NULL,
    amount      DECIMAL(14,2) NOT NULL,
    paid_on     DATE NOT NULL,
    ntpn        VARCHAR(30) NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pph_period (company_id, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'finance.pph.view' FROM roles r
WHERE r.code = 'auditor' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'finance.pph.view');
