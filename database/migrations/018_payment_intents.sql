-- QRIS dinamis lewat payment gateway (Midtrans) atau mode uji (fake).
CREATE TABLE payment_intents (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id      BIGINT UNSIGNED NOT NULL,
    branch_id       BIGINT UNSIGNED NOT NULL,
    provider        VARCHAR(20) NOT NULL,
    ref             VARCHAR(50) NOT NULL,                -- order_id di payment gateway
    amount          DECIMAL(14,2) NOT NULL,
    status          VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending | paid | expired | failed
    qr_string       TEXT NULL,
    provider_txn_id VARCHAR(80) NULL,
    expires_at      DATETIME NOT NULL,
    paid_at         DATETIME NULL,
    sale_id         BIGINT UNSIGNED NULL,
    raw             JSON NULL,
    created_by      BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_intents_ref (ref),
    KEY idx_intents_sale (sale_id),
    CONSTRAINT fk_intents_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
