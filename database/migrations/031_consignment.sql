-- Barang titipan (konsinyasi): produk milik supplier, dibayar setelah laku melalui tagihan konsinyasi.
ALTER TABLE products ADD COLUMN consignment_supplier_id BIGINT UNSIGNED NULL AFTER supplier_name;
ALTER TABLE sale_lines ADD COLUMN consignment_settlement_id BIGINT UNSIGNED NULL;
ALTER TABLE sales_return_lines ADD COLUMN consignment_settlement_id BIGINT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS consignment_settlements (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    supplier_id    BIGINT UNSIGNED NOT NULL,
    settlement_no  VARCHAR(40) NOT NULL,
    period_to      DATE NOT NULL,
    sold_value     DECIMAL(14,2) NOT NULL,
    return_value   DECIMAL(14,2) NOT NULL,
    amount         DECIMAL(14,2) NOT NULL,
    line_count     INT UNSIGNED NOT NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settlement_no (company_id, settlement_no),
    KEY idx_settlement_supplier (supplier_id, period_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hutang dari tagihan konsinyasi tidak berasal dari GRN.
ALTER TABLE payables MODIFY grn_id BIGINT UNSIGNED NULL, ADD COLUMN consignment_settlement_id BIGINT UNSIGNED NULL AFTER po_id;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'purchasing.consignment.view' FROM roles r
WHERE r.code = 'auditor' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'purchasing.consignment.view');
