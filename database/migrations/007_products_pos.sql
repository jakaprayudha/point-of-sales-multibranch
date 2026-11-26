-- Fase 2: katalog produk, stok per roll, POS, pembayaran, dan shift kasir.
-- Kuantitas panjang memakai DECIMAL (meter, 3 desimal); uang memakai DECIMAL (2 desimal).

CREATE TABLE product_categories (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_company_name (company_id, name),
    CONSTRAINT fk_categories_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- sell_mode: 'length' (kain per meter/yard, stok per roll) atau 'unit' (aksesori per pcs).
CREATE TABLE products (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    category_id  BIGINT UNSIGNED NULL,
    code         VARCHAR(40)  NOT NULL,
    name         VARCHAR(120) NOT NULL,
    material     VARCHAR(120) NULL,
    width_cm     DECIMAL(6,1) NULL,
    sell_mode    VARCHAR(10)  NOT NULL DEFAULT 'length',
    base_uom     VARCHAR(10)  NOT NULL DEFAULT 'm',
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_at   DATETIME NOT NULL,
    updated_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_company_code (company_id, code),
    KEY idx_products_name (company_id, name),
    CONSTRAINT fk_products_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES product_categories (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Harga jual per satuan dasar (per meter untuk kain, per pcs untuk aksesori).
CREATE TABLE product_variants (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    product_id  BIGINT UNSIGNED NOT NULL,
    sku         VARCHAR(50) NOT NULL,
    barcode     VARCHAR(60) NULL,
    color_name  VARCHAR(60) NULL,
    color_hex   CHAR(7) NULL,
    pattern     VARCHAR(60) NULL,
    price       DECIMAL(14,2) NOT NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_variants_company_sku (company_id, sku),
    UNIQUE KEY uq_variants_company_barcode (company_id, barcode),
    KEY idx_variants_product (product_id),
    CONSTRAINT fk_variants_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Setiap roll dilacak dengan panjang aktual. status: available, partial, empty, damaged, in_transfer.
CREATE TABLE rolls (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id        BIGINT UNSIGNED NOT NULL,
    variant_id        BIGINT UNSIGNED NOT NULL,
    branch_id         BIGINT UNSIGNED NOT NULL,
    roll_code         VARCHAR(40) NOT NULL,
    batch             VARCHAR(40) NULL,
    initial_length    DECIMAL(12,3) NOT NULL,
    remaining_length  DECIMAL(12,3) NOT NULL,
    status            VARCHAR(20) NOT NULL DEFAULT 'available',
    received_at       DATETIME NOT NULL,
    created_at        DATETIME NOT NULL,
    updated_at        DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rolls_company_code (company_id, roll_code),
    KEY idx_rolls_stock (branch_id, variant_id, status),
    CONSTRAINT fk_rolls_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_rolls_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id),
    CONSTRAINT fk_rolls_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT chk_rolls_remaining CHECK (remaining_length >= 0 AND remaining_length <= initial_length)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saldo stok barang satuan (pcs) per lokasi.
CREATE TABLE inventory_balances (
    company_id  BIGINT UNSIGNED NOT NULL,
    branch_id   BIGINT UNSIGNED NOT NULL,
    variant_id  BIGINT UNSIGNED NOT NULL,
    qty         DECIMAL(12,3) NOT NULL DEFAULT 0,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (branch_id, variant_id),
    CONSTRAINT fk_balances_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_balances_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_balances_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id),
    CONSTRAINT chk_balances_qty CHECK (qty >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ledger: setiap perubahan stok tercatat dan tidak dihapus. qty negatif berarti keluar.
CREATE TABLE inventory_movements (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    branch_id   BIGINT UNSIGNED NOT NULL,
    variant_id  BIGINT UNSIGNED NOT NULL,
    roll_id     BIGINT UNSIGNED NULL,
    type        VARCHAR(30) NOT NULL,
    qty         DECIMAL(12,3) NOT NULL,
    uom         VARCHAR(10) NOT NULL,
    ref_type    VARCHAR(30) NULL,
    ref_id      BIGINT UNSIGNED NULL,
    note        VARCHAR(255) NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_movements_variant (branch_id, variant_id, created_at),
    KEY idx_movements_roll (roll_id),
    KEY idx_movements_ref (ref_type, ref_id),
    CONSTRAINT fk_movements_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_movements_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_movements_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id),
    CONSTRAINT fk_movements_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cashier_shifts (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    branch_id      BIGINT UNSIGNED NOT NULL,
    user_id        BIGINT UNSIGNED NOT NULL,
    status         VARCHAR(10) NOT NULL DEFAULT 'open',
    opening_cash   DECIMAL(14,2) NOT NULL DEFAULT 0,
    expected_cash  DECIMAL(14,2) NULL,
    closing_cash   DECIMAL(14,2) NULL,
    difference     DECIMAL(14,2) NULL,
    note           VARCHAR(255) NULL,
    opened_at      DATETIME NOT NULL,
    closed_at      DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_shifts_open (branch_id, user_id, status),
    CONSTRAINT fk_shifts_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_shifts_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_shifts_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sales (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id       BIGINT UNSIGNED NOT NULL,
    branch_id        BIGINT UNSIGNED NOT NULL,
    shift_id         BIGINT UNSIGNED NULL,
    sale_no          VARCHAR(40) NOT NULL,
    idempotency_key  CHAR(36) NOT NULL,
    customer_name    VARCHAR(120) NULL,
    subtotal         DECIMAL(14,2) NOT NULL,
    discount_total   DECIMAL(14,2) NOT NULL DEFAULT 0,
    total            DECIMAL(14,2) NOT NULL,
    paid_total       DECIMAL(14,2) NOT NULL,
    change_amount    DECIMAL(14,2) NOT NULL DEFAULT 0,
    status           VARCHAR(20) NOT NULL DEFAULT 'completed',
    cashier_id       BIGINT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sales_company_no (company_id, sale_no),
    UNIQUE KEY uq_sales_idempotency (company_id, idempotency_key),
    KEY idx_sales_branch_time (branch_id, created_at),
    CONSTRAINT fk_sales_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_sales_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_sales_shift FOREIGN KEY (shift_id) REFERENCES cashier_shifts (id),
    CONSTRAINT fk_sales_cashier FOREIGN KEY (cashier_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot nama, SKU, dan harga saat transaksi, agar riwayat tidak berubah saat master diubah.
CREATE TABLE sale_lines (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id      BIGINT UNSIGNED NOT NULL,
    variant_id   BIGINT UNSIGNED NOT NULL,
    sku          VARCHAR(50) NOT NULL,
    description  VARCHAR(200) NOT NULL,
    uom          VARCHAR(10) NOT NULL,
    qty          DECIMAL(12,3) NOT NULL,
    base_qty     DECIMAL(12,3) NOT NULL,
    unit_price   DECIMAL(14,2) NOT NULL,
    line_total   DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sale_lines_sale (sale_id),
    CONSTRAINT fk_sale_lines_sale FOREIGN KEY (sale_id) REFERENCES sales (id),
    CONSTRAINT fk_sale_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sale_line_rolls (
    sale_line_id  BIGINT UNSIGNED NOT NULL,
    roll_id       BIGINT UNSIGNED NOT NULL,
    length        DECIMAL(12,3) NOT NULL,
    PRIMARY KEY (sale_line_id, roll_id),
    CONSTRAINT fk_line_rolls_line FOREIGN KEY (sale_line_id) REFERENCES sale_lines (id),
    CONSTRAINT fk_line_rolls_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id     BIGINT UNSIGNED NOT NULL,
    method      VARCHAR(20) NOT NULL,
    amount      DECIMAL(14,2) NOT NULL,
    reference   VARCHAR(60) NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_payments_sale (sale_id),
    CONSTRAINT fk_payments_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Penomoran dokumen unik per perusahaan, jenis dokumen, lokasi, dan periode.
CREATE TABLE document_sequences (
    company_id  BIGINT UNSIGNED NOT NULL,
    doc_type    VARCHAR(20) NOT NULL,
    scope_key   VARCHAR(60) NOT NULL,
    last_no     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (company_id, doc_type, scope_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
