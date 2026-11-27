-- Loyalitas pelanggan: poin belanja, tingkatan member, voucher ulang tahun.
ALTER TABLE customers
    ADD COLUMN birth_date DATE NULL AFTER tax_id,
    ADD COLUMN points_balance INT NOT NULL DEFAULT 0 AFTER payment_terms;

CREATE TABLE IF NOT EXISTS loyalty_tiers (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(40) NOT NULL,
    min_spend   DECIMAL(14,2) NOT NULL DEFAULT 0,
    multiplier  DECIMAL(4,2) NOT NULL DEFAULT 1.00,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tier_name (company_id, name),
    CONSTRAINT fk_tier_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Buku poin: earn (+), redeem (−), reverse (koreksi void/retur), expire (−), adjust (±), bonus (+).
CREATE TABLE IF NOT EXISTS loyalty_ledger (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    customer_id  BIGINT UNSIGNED NOT NULL,
    kind         VARCHAR(10) NOT NULL,
    points       INT NOT NULL,
    sale_id      BIGINT UNSIGNED NULL,
    return_id    BIGINT UNSIGNED NULL,
    expires_on   DATE NULL,
    note         VARCHAR(255) NULL,
    created_by   BIGINT UNSIGNED NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_loyalty_customer (customer_id, created_at),
    KEY idx_loyalty_sale (sale_id),
    CONSTRAINT fk_loyalty_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Voucher khusus satu pelanggan (mis. voucher ulang tahun).
ALTER TABLE vouchers
    ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER usage_limit,
    ADD COLUMN source VARCHAR(20) NULL AFTER customer_id,
    ADD KEY idx_voucher_customer (customer_id, source);

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'customers.loyalty.view' FROM roles r
WHERE r.code IN ('auditor', 'branch_admin', 'cashier') AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'customers.loyalty.view');
