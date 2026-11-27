-- Retur pembelian ke supplier (PRD 8.5): roll/pcs keluar dari gudang, memotong hutang atau dikembalikan uangnya.

CREATE TABLE purchase_returns (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    supplier_id   BIGINT UNSIGNED NOT NULL,
    grn_id        BIGINT UNSIGNED NULL,
    return_no     VARCHAR(40) NOT NULL,
    reason        VARCHAR(30) NOT NULL,
    note          VARCHAR(255) NULL,
    settlement    VARCHAR(10) NOT NULL,                 -- payable (potong hutang) | refund (uang kembali)
    refund_method VARCHAR(20) NULL,
    total         DECIMAL(14,2) NOT NULL,
    payment_id    BIGINT UNSIGNED NULL,                 -- supplier_payments (metode return) bila memotong hutang
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_preturns_no (company_id, return_no),
    KEY idx_preturns_supplier (supplier_id),
    CONSTRAINT fk_preturns_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_preturns_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_return_lines (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_id   BIGINT UNSIGNED NOT NULL,
    variant_id  BIGINT UNSIGNED NOT NULL,
    roll_id     BIGINT UNSIGNED NULL,
    qty         DECIMAL(12,3) NOT NULL,
    unit_cost   DECIMAL(14,2) NOT NULL,
    line_total  DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_preturn_lines (return_id),
    CONSTRAINT fk_preturn_lines_return FOREIGN KEY (return_id) REFERENCES purchase_returns (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'purchasing.returns.view' FROM roles r
WHERE r.code = 'auditor' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'purchasing.returns.view');
