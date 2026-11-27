-- Fase 4 Purchasing & Pricing: supplier, PR, PO, pelanggan, kelompok harga, price list, voucher, piutang, dan hutang.
CREATE TABLE suppliers (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    code           VARCHAR(30) NOT NULL,
    name           VARCHAR(160) NOT NULL,
    contact_name   VARCHAR(120) NULL,
    phone          VARCHAR(30) NULL,
    email          VARCHAR(160) NULL,
    address        VARCHAR(255) NULL,
    payment_terms  INT UNSIGNED NOT NULL DEFAULT 0,
    bank_name      VARCHAR(60) NULL,
    bank_account   VARCHAR(40) NULL,
    bank_holder    VARCHAR(120) NULL,
    note           VARCHAR(255) NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_suppliers_company_code (company_id, code),
    CONSTRAINT fk_suppliers_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Purchase Request. Status: submitted, approved, rejected, ordered.
CREATE TABLE purchase_requests (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    branch_id      BIGINT UNSIGNED NOT NULL,
    pr_no          VARCHAR(40) NOT NULL,
    status         VARCHAR(20) NOT NULL DEFAULT 'submitted',
    needed_by      DATE NULL,
    note           VARCHAR(255) NULL,
    requested_by   BIGINT UNSIGNED NOT NULL,
    created_at     DATETIME NOT NULL,
    decided_by     BIGINT UNSIGNED NULL,
    decided_at     DATETIME NULL,
    reject_reason  VARCHAR(255) NULL,
    po_id          BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pr_company_no (company_id, pr_no),
    KEY idx_pr_status (company_id, status),
    CONSTRAINT fk_pr_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_pr_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_request_lines (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pr_id       BIGINT UNSIGNED NOT NULL,
    variant_id  BIGINT UNSIGNED NOT NULL,
    qty         DECIMAL(12,3) NOT NULL,
    note        VARCHAR(120) NULL,
    PRIMARY KEY (id),
    KEY idx_pr_lines_pr (pr_id),
    CONSTRAINT fk_pr_lines_pr FOREIGN KEY (pr_id) REFERENCES purchase_requests (id),
    CONSTRAINT fk_pr_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Purchase Order. Status: pending_approval, approved, partial, received, cancelled.
CREATE TABLE purchase_orders (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id      BIGINT UNSIGNED NOT NULL,
    po_no           VARCHAR(40) NOT NULL,
    supplier_id     BIGINT UNSIGNED NOT NULL,
    branch_id       BIGINT UNSIGNED NOT NULL,
    pr_id           BIGINT UNSIGNED NULL,
    status          VARCHAR(20) NOT NULL,
    order_date      DATE NOT NULL,
    expected_date   DATE NULL,
    payment_terms   INT UNSIGNED NOT NULL DEFAULT 0,
    subtotal        DECIMAL(14,2) NOT NULL,
    discount_total  DECIMAL(14,2) NOT NULL DEFAULT 0,
    tax_pct         DECIMAL(5,2) NOT NULL DEFAULT 0,
    tax_amount      DECIMAL(14,2) NOT NULL DEFAULT 0,
    total           DECIMAL(14,2) NOT NULL,
    note            VARCHAR(255) NULL,
    created_by      BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    approved_by     BIGINT UNSIGNED NULL,
    approved_at     DATETIME NULL,
    cancelled_by    BIGINT UNSIGNED NULL,
    cancelled_at    DATETIME NULL,
    cancel_reason   VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_po_company_no (company_id, po_no),
    KEY idx_po_status (company_id, status),
    KEY idx_po_supplier (supplier_id),
    CONSTRAINT fk_po_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
    CONSTRAINT fk_po_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_order_lines (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    po_id         BIGINT UNSIGNED NOT NULL,
    variant_id    BIGINT UNSIGNED NOT NULL,
    qty           DECIMAL(12,3) NOT NULL,
    received_qty  DECIMAL(12,3) NOT NULL DEFAULT 0,
    unit_cost     DECIMAL(14,2) NOT NULL,
    discount_pct  DECIMAL(5,2) NOT NULL DEFAULT 0,
    line_total    DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_po_lines_po (po_id),
    CONSTRAINT fk_po_lines_po FOREIGN KEY (po_id) REFERENCES purchase_orders (id),
    CONSTRAINT fk_po_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_groups (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    name          VARCHAR(80) NOT NULL,
    description   VARCHAR(255) NULL,
    discount_pct  DECIMAL(5,2) NOT NULL DEFAULT 0,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_groups_name (company_id, name),
    CONSTRAINT fk_customer_groups_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    code           VARCHAR(30) NOT NULL,
    name           VARCHAR(120) NOT NULL,
    type           VARCHAR(20) NOT NULL DEFAULT 'retail',
    group_id       BIGINT UNSIGNED NULL,
    phone          VARCHAR(30) NULL,
    email          VARCHAR(160) NULL,
    address        VARCHAR(255) NULL,
    tax_id         VARCHAR(40) NULL,
    credit_limit   DECIMAL(14,2) NOT NULL DEFAULT 0,
    payment_terms  INT UNSIGNED NOT NULL DEFAULT 0,
    note           VARCHAR(255) NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_by     BIGINT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customers_company_code (company_id, code),
    KEY idx_customers_name (company_id, name),
    KEY idx_customers_phone (company_id, phone),
    CONSTRAINT fk_customers_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_customers_group FOREIGN KEY (group_id) REFERENCES customer_groups (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sales
    ADD COLUMN customer_id     BIGINT UNSIGNED NULL AFTER customer_name,
    ADD COLUMN voucher_code    VARCHAR(30) NULL AFTER discount_total,
    ADD COLUMN voucher_amount  DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER voucher_code,
    ADD KEY idx_sales_customer (customer_id);

-- Price list: harga khusus per varian, atau diskon persen per kategori, untuk cabang / kelompok pelanggan / periode / minimum qty.
CREATE TABLE price_lists (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id         BIGINT UNSIGNED NOT NULL,
    name               VARCHAR(120) NOT NULL,
    branch_id          BIGINT UNSIGNED NULL,
    customer_group_id  BIGINT UNSIGNED NULL,
    starts_on          DATE NULL,
    ends_on            DATE NULL,
    is_active          TINYINT(1) NOT NULL DEFAULT 1,
    created_by         BIGINT UNSIGNED NULL,
    created_at         DATETIME NOT NULL,
    updated_at         DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_price_lists_company (company_id, is_active),
    CONSTRAINT fk_price_lists_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE price_list_items (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    price_list_id  BIGINT UNSIGNED NOT NULL,
    variant_id     BIGINT UNSIGNED NULL,
    category_id    BIGINT UNSIGNED NULL,
    min_qty        DECIMAL(12,3) NOT NULL DEFAULT 0,
    price          DECIMAL(14,2) NULL,
    discount_pct   DECIMAL(5,2) NULL,
    PRIMARY KEY (id),
    KEY idx_price_items_list (price_list_id),
    KEY idx_price_items_variant (variant_id),
    CONSTRAINT fk_price_items_list FOREIGN KEY (price_list_id) REFERENCES price_lists (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vouchers (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    code          VARCHAR(30) NOT NULL,
    description   VARCHAR(160) NULL,
    kind          VARCHAR(10) NOT NULL,
    value         DECIMAL(14,2) NOT NULL,
    max_discount  DECIMAL(14,2) NULL,
    min_purchase  DECIMAL(14,2) NOT NULL DEFAULT 0,
    starts_on     DATE NULL,
    ends_on       DATE NULL,
    usage_limit   INT UNSIGNED NULL,
    used_count    INT UNSIGNED NOT NULL DEFAULT 0,
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vouchers_company_code (company_id, code),
    CONSTRAINT fk_vouchers_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Piutang pelanggan dari penjualan tempo, dan penerimaan pembayarannya (dialokasikan ke piutang terlama).
CREATE TABLE receivables (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    customer_id  BIGINT UNSIGNED NOT NULL,
    branch_id    BIGINT UNSIGNED NOT NULL,
    sale_id      BIGINT UNSIGNED NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    paid_amount  DECIMAL(14,2) NOT NULL DEFAULT 0,
    due_date     DATE NOT NULL,
    status       VARCHAR(10) NOT NULL DEFAULT 'open',
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_receivables_customer (customer_id, status),
    KEY idx_receivables_sale (sale_id),
    CONSTRAINT fk_receivables_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_receivables_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_receivables_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_receipts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    customer_id  BIGINT UNSIGNED NOT NULL,
    receipt_no   VARCHAR(40) NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    method       VARCHAR(20) NOT NULL,
    reference    VARCHAR(60) NULL,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_receipts_company_no (company_id, receipt_no),
    KEY idx_receipts_customer (customer_id),
    CONSTRAINT fk_receipts_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE receivable_allocations (
    receipt_id     BIGINT UNSIGNED NOT NULL,
    receivable_id  BIGINT UNSIGNED NOT NULL,
    amount         DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (receipt_id, receivable_id),
    CONSTRAINT fk_rcv_alloc_receipt FOREIGN KEY (receipt_id) REFERENCES customer_receipts (id),
    CONSTRAINT fk_rcv_alloc_receivable FOREIGN KEY (receivable_id) REFERENCES receivables (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hutang supplier dari GRN, dan pembayarannya.
CREATE TABLE payables (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    supplier_id  BIGINT UNSIGNED NOT NULL,
    grn_id       BIGINT UNSIGNED NOT NULL,
    po_id        BIGINT UNSIGNED NULL,
    amount       DECIMAL(14,2) NOT NULL,
    paid_amount  DECIMAL(14,2) NOT NULL DEFAULT 0,
    due_date     DATE NOT NULL,
    status       VARCHAR(10) NOT NULL DEFAULT 'open',
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_payables_supplier (supplier_id, status),
    CONSTRAINT fk_payables_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_payables_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
    CONSTRAINT fk_payables_grn FOREIGN KEY (grn_id) REFERENCES goods_receipts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE supplier_payments (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    supplier_id  BIGINT UNSIGNED NOT NULL,
    payment_no   VARCHAR(40) NOT NULL,
    amount       DECIMAL(14,2) NOT NULL,
    method       VARCHAR(20) NOT NULL,
    reference    VARCHAR(60) NULL,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_supplier_payments_no (company_id, payment_no),
    CONSTRAINT fk_supplier_payments_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payable_allocations (
    payment_id  BIGINT UNSIGNED NOT NULL,
    payable_id  BIGINT UNSIGNED NOT NULL,
    amount      DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (payment_id, payable_id),
    CONSTRAINT fk_pay_alloc_payment FOREIGN KEY (payment_id) REFERENCES supplier_payments (id),
    CONSTRAINT fk_pay_alloc_payable FOREIGN KEY (payable_id) REFERENCES payables (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin Cabang: terima pembayaran piutang, lihat stok dan opname cabangnya, dan ajukan Purchase Request.
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'finance.receivables.manage' AS permission UNION ALL SELECT 'inventory.overview.view' UNION ALL SELECT 'inventory.ledger.view'
    UNION ALL SELECT 'inventory.rolls.view' UNION ALL SELECT 'inventory.reservations.view' UNION ALL SELECT 'inventory.opname.manage'
    UNION ALL SELECT 'purchasing.requests.manage'
) p
WHERE r.code = 'branch_admin'
AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = p.permission)
