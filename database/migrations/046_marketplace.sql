-- Integrasi langsung marketplace (Shopee, TikTok Shop/Tokopedia): sinkron stok keluar dan tarik pesanan.
CREATE TABLE marketplace_connections (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    driver VARCHAR(12) NOT NULL COMMENT 'shopee, tiktok',
    channel VARCHAR(20) NOT NULL COMMENT 'kanal pesanan: shopee, tiktok, tokopedia',
    label VARCHAR(80) NOT NULL,
    branch_id BIGINT UNSIGNED NOT NULL COMMENT 'cabang/gudang sumber stok dan pemenuhan pesanan',
    shop_id VARCHAR(60) NOT NULL,
    credentials TEXT NOT NULL COMMENT 'JSON terenkripsi (AES-256-GCM dengan app_key)',
    base_url VARCHAR(160) NULL COMMENT 'kosong = produksi, isi untuk sandbox',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    order_cursor INT UNSIGNED NULL COMMENT 'unix time pembaruan pesanan terakhir yang sudah ditarik',
    last_sync_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    mapped_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_mp_company (company_id, is_active),
    CONSTRAINT fk_mp_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_mp_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE marketplace_items (
    connection_id BIGINT UNSIGNED NOT NULL,
    sku VARCHAR(60) NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    item_id VARCHAR(40) NOT NULL,
    model_id VARCHAR(40) NULL,
    pushed_qty INT NULL,
    pushed_at DATETIME NULL,
    PRIMARY KEY (connection_id, sku),
    KEY idx_mp_items_variant (variant_id),
    CONSTRAINT fk_mp_items_conn FOREIGN KEY (connection_id) REFERENCES marketplace_connections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE marketplace_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    connection_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(12) NOT NULL COMMENT 'map, stock, orders, error',
    message VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_mp_log (connection_id, id),
    CONSTRAINT fk_mp_log_conn FOREIGN KEY (connection_id) REFERENCES marketplace_connections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
