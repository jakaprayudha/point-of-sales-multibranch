-- Order jahit / konveksi ringan: alur kerja kain → potong → jahit → siap diambil. Uang tetap lewat POS (struk terkait).
CREATE TABLE tailor_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NOT NULL,
    order_no VARCHAR(40) NOT NULL,
    customer_id BIGINT UNSIGNED NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_phone VARCHAR(30) NULL,
    item VARCHAR(160) NOT NULL COMMENT 'mis. Kemeja lengan panjang',
    pieces INT UNSIGNED NOT NULL DEFAULT 1,
    measurements TEXT NULL,
    material VARCHAR(12) NOT NULL DEFAULT 'shop' COMMENT 'shop = kain dari toko, customer = kain pelanggan',
    material_note VARCHAR(255) NULL,
    service_fee DECIMAL(14,2) NOT NULL DEFAULT 0 COMMENT 'ongkos jahit yang disepakati (ditagih lewat POS)',
    tailor VARCHAR(80) NULL COMMENT 'penjahit / vendor',
    due_date DATE NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'received' COMMENT 'received, cutting, sewing, finishing, ready, delivered, cancelled',
    note VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_tailor_no (company_id, order_no),
    KEY idx_tailor_status (company_id, branch_id, status, due_date),
    CONSTRAINT fk_tailor_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tailor_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(12) NOT NULL,
    note VARCHAR(255) NULL,
    user_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    KEY idx_tailor_events (order_id, id),
    CONSTRAINT fk_tailor_events_order FOREIGN KEY (order_id) REFERENCES tailor_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tailor_sales (
    order_id BIGINT UNSIGNED NOT NULL,
    sale_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (order_id, sale_id),
    CONSTRAINT fk_tailor_sales_order FOREIGN KEY (order_id) REFERENCES tailor_orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_tailor_sales_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kasir dan Sales mengelola order jahit (Admin Cabang dan HO sudah lewat sales.*; Auditor otomatis .view).
INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'sales.tailoring.manage' FROM roles r WHERE r.code IN ('cashier', 'sales')
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'sales.tailoring.manage');
INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'sales.tailoring.view' FROM roles r WHERE r.code = 'auditor'
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'sales.tailoring.view');
