-- Faktur pajak keluaran (PKP): draf per penjualan untuk pembeli ber-NPWP, ekspor XML Coretax, NSFP setelah unggah.
CREATE TABLE IF NOT EXISTS tax_invoices (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    sale_id       BIGINT UNSIGNED NOT NULL,
    customer_id   BIGINT UNSIGNED NOT NULL,
    invoice_date  DATE NOT NULL,
    buyer_tin     VARCHAR(20) NOT NULL,
    buyer_name    VARCHAR(160) NOT NULL,
    buyer_address VARCHAR(255) NULL,
    dpp           DECIMAL(14,2) NOT NULL,
    dpp_other     DECIMAL(14,2) NOT NULL,
    ppn           DECIMAL(14,2) NOT NULL,
    status        VARCHAR(10) NOT NULL DEFAULT 'draft',
    nsfp          VARCHAR(30) NULL,
    exported_at   DATETIME NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    updated_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tax_sale (sale_id),
    KEY idx_tax_company (company_id, invoice_date),
    CONSTRAINT fk_tax_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'finance.tax.view' FROM roles r
WHERE r.code = 'auditor' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'finance.tax.view');
