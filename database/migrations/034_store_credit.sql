-- Saldo pelanggan (store credit / deposit): isi ulang di kasir, dipakai membayar, refund retur ke saldo.
ALTER TABLE customers ADD COLUMN credit_balance DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER points_balance;

CREATE TABLE IF NOT EXISTS customer_credit_ledger (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    customer_id  BIGINT UNSIGNED NOT NULL,
    branch_id    BIGINT UNSIGNED NULL,
    kind         VARCHAR(10) NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    method       VARCHAR(20) NULL,
    shift_id     BIGINT UNSIGNED NULL,
    sale_id      BIGINT UNSIGNED NULL,
    return_id    BIGINT UNSIGNED NULL,
    doc_no       VARCHAR(40) NULL,
    note         VARCHAR(255) NULL,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_credit_customer (customer_id, created_at),
    KEY idx_credit_shift (shift_id),
    CONSTRAINT fk_credit_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
