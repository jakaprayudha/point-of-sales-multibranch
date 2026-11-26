-- Sales orders (reservasi stok + uang muka), retur penjualan, dan void penjualan.

ALTER TABLE sales
    ADD COLUMN order_id     BIGINT UNSIGNED NULL AFTER shift_id,
    ADD COLUMN voided_at    DATETIME NULL AFTER status,
    ADD COLUMN voided_by    BIGINT UNSIGNED NULL AFTER voided_at,
    ADD COLUMN void_reason  VARCHAR(255) NULL AFTER voided_by;

-- status: open (stok direservasi), completed (sudah menjadi penjualan), cancelled.
CREATE TABLE sales_orders (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id      BIGINT UNSIGNED NOT NULL,
    branch_id       BIGINT UNSIGNED NOT NULL,
    order_no        VARCHAR(40) NOT NULL,
    customer_name   VARCHAR(120) NOT NULL,
    customer_phone  VARCHAR(30) NULL,
    due_date        DATE NULL,
    note            VARCHAR(255) NULL,
    status          VARCHAR(20) NOT NULL DEFAULT 'open',
    subtotal        DECIMAL(14,2) NOT NULL,
    dp_amount       DECIMAL(14,2) NOT NULL DEFAULT 0,
    sale_id         BIGINT UNSIGNED NULL,
    created_by      BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    closed_at       DATETIME NULL,
    closed_by       BIGINT UNSIGNED NULL,
    cancel_reason   VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_company_no (company_id, order_no),
    KEY idx_orders_branch_status (branch_id, status),
    CONSTRAINT fk_orders_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_orders_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_orders_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_order_lines (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id     BIGINT UNSIGNED NOT NULL,
    variant_id   BIGINT UNSIGNED NOT NULL,
    sku          VARCHAR(50) NOT NULL,
    description  VARCHAR(200) NOT NULL,
    uom          VARCHAR(10) NOT NULL,
    qty          DECIMAL(12,3) NOT NULL,
    base_qty     DECIMAL(12,3) NOT NULL,
    unit_price   DECIMAL(14,2) NOT NULL,
    line_total   DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_lines_order (order_id),
    CONSTRAINT fk_order_lines_order FOREIGN KEY (order_id) REFERENCES sales_orders (id),
    CONSTRAINT fk_order_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reservasi aktif. Tidak mengubah stok fisik; mengurangi stok yang tersedia untuk dijual.
-- Dihapus saat pesanan selesai atau dibatalkan.
CREATE TABLE stock_reservations (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    branch_id      BIGINT UNSIGNED NOT NULL,
    order_id       BIGINT UNSIGNED NOT NULL,
    order_line_id  BIGINT UNSIGNED NOT NULL,
    variant_id     BIGINT UNSIGNED NOT NULL,
    roll_id        BIGINT UNSIGNED NULL,
    qty            DECIMAL(12,3) NOT NULL,
    created_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_reservations_roll (roll_id),
    KEY idx_reservations_unit (branch_id, variant_id),
    KEY idx_reservations_order (order_id),
    CONSTRAINT fk_reservations_order FOREIGN KEY (order_id) REFERENCES sales_orders (id),
    CONSTRAINT fk_reservations_line FOREIGN KEY (order_line_id) REFERENCES sales_order_lines (id),
    CONSTRAINT fk_reservations_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uang muka pesanan dan pengembaliannya. kind: dp, dp_refund.
CREATE TABLE order_payments (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id    BIGINT UNSIGNED NOT NULL,
    shift_id    BIGINT UNSIGNED NULL,
    kind        VARCHAR(20) NOT NULL,
    method      VARCHAR(20) NOT NULL,
    amount      DECIMAL(14,2) NOT NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_payments_order (order_id),
    KEY idx_order_payments_shift (shift_id),
    CONSTRAINT fk_order_payments_order FOREIGN KEY (order_id) REFERENCES sales_orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- condition: good (masuk stok kembali) atau damaged (tidak masuk stok).
CREATE TABLE sales_returns (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    branch_id      BIGINT UNSIGNED NOT NULL,
    sale_id        BIGINT UNSIGNED NOT NULL,
    shift_id       BIGINT UNSIGNED NULL,
    return_no      VARCHAR(40) NOT NULL,
    reason         VARCHAR(255) NOT NULL,
    item_condition VARCHAR(20) NOT NULL,
    gross_amount   DECIMAL(14,2) NOT NULL,
    refund_amount  DECIMAL(14,2) NOT NULL,
    refund_method  VARCHAR(20) NOT NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_returns_company_no (company_id, return_no),
    KEY idx_returns_sale (sale_id),
    KEY idx_returns_branch_time (branch_id, created_at),
    CONSTRAINT fk_returns_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_returns_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_return_lines (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_id     BIGINT UNSIGNED NOT NULL,
    sale_line_id  BIGINT UNSIGNED NOT NULL,
    base_qty      DECIMAL(12,3) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_return_lines_return (return_id),
    KEY idx_return_lines_sale_line (sale_line_id),
    CONSTRAINT fk_return_lines_return FOREIGN KEY (return_id) REFERENCES sales_returns (id),
    CONSTRAINT fk_return_lines_sale_line FOREIGN KEY (sale_line_id) REFERENCES sale_lines (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales_return_line_rolls (
    return_line_id  BIGINT UNSIGNED NOT NULL,
    roll_id         BIGINT UNSIGNED NOT NULL,
    length          DECIMAL(12,3) NOT NULL,
    PRIMARY KEY (return_line_id, roll_id),
    CONSTRAINT fk_return_rolls_line FOREIGN KEY (return_line_id) REFERENCES sales_return_lines (id),
    CONSTRAINT fk_return_rolls_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
