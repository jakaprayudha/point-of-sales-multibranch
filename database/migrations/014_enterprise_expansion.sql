-- Fase 6: Enterprise Expansion.
-- POS offline (nomor lokal + antrean konflik), master lokasi rak gudang, kunci API dan pesanan kanal online.

-- Penjualan yang dibuat saat offline: nomor lokal perangkat dan waktu transaksi sebenarnya.
ALTER TABLE sales
    ADD COLUMN offline_no VARCHAR(40) NULL AFTER idempotency_key,
    ADD COLUMN offline_at DATETIME NULL AFTER offline_no,
    ADD UNIQUE KEY uq_sales_offline (company_id, offline_no);

-- Transaksi offline yang gagal saat sinkronisasi (stok sudah terjual, shift tutup, dll.) menunggu rekonsiliasi.
CREATE TABLE pos_offline_conflicts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    user_id       BIGINT UNSIGNED NOT NULL,
    offline_no    VARCHAR(40) NOT NULL,
    offline_at    DATETIME NULL,
    total         DECIMAL(14,2) NOT NULL DEFAULT 0,
    payload       JSON NOT NULL,
    error         VARCHAR(255) NOT NULL,
    status        VARCHAR(10) NOT NULL DEFAULT 'open',      -- open | synced | closed
    sale_id       BIGINT UNSIGNED NULL,
    resolution    VARCHAR(255) NULL,
    resolved_by   BIGINT UNSIGNED NULL,
    resolved_at   DATETIME NULL,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conflict_no (company_id, offline_no),
    KEY idx_conflict_branch (branch_id, status),
    CONSTRAINT fk_conflict_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Master lokasi simpan (rak/bin) per gudang, dengan zona dan kapasitas roll.
CREATE TABLE warehouse_bins (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id      BIGINT UNSIGNED NOT NULL,
    branch_id       BIGINT UNSIGNED NOT NULL,
    code            VARCHAR(40) NOT NULL,
    zone            VARCHAR(40) NULL,
    capacity_rolls  INT UNSIGNED NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    note            VARCHAR(160) NULL,
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bins_code (branch_id, code),
    CONSTRAINT fk_bins_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kunci API untuk toko online / marketplace connector. Hanya hash yang disimpan.
CREATE TABLE api_keys (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    name          VARCHAR(80) NOT NULL,
    key_prefix    CHAR(8) NOT NULL,
    key_hash      CHAR(64) NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,                -- cabang pemenuhan pesanan online
    can_orders    TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at  DATETIME NULL,
    revoked_at    DATETIME NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_api_key_hash (key_hash),
    KEY idx_api_keys_company (company_id),
    CONSTRAINT fk_api_keys_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pesanan dari kanal online: sumber dan nomor pesanan eksternal (idempoten per kanal).
ALTER TABLE sales_orders
    ADD COLUMN channel VARCHAR(30) NOT NULL DEFAULT 'store' AFTER branch_id,
    ADD COLUMN external_ref VARCHAR(60) NULL AFTER channel,
    ADD UNIQUE KEY uq_orders_external (company_id, channel, external_ref);

-- Izin menu baru untuk peran bawaan yang sudah ada.
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'branch_admin' AS code, 'inventory.forecast.view' AS permission
    UNION ALL SELECT 'auditor', 'sales.sync.view' UNION ALL SELECT 'auditor', 'inventory.forecast.view'
    UNION ALL SELECT 'auditor', 'warehouse.bins.view' UNION ALL SELECT 'auditor', 'warehouse.cycle.view'
    UNION ALL SELECT 'auditor', 'finance.journal.view' UNION ALL SELECT 'auditor', 'admin.integrations.view'
    UNION ALL SELECT 'cashier', 'sales.sync.view'
) p ON p.code = r.code
WHERE NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = p.permission);
