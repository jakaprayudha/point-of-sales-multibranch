-- Persetujuan perubahan harga jual: perubahan di atas batas persen menunggu persetujuan pengguna lain.
CREATE TABLE price_change_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NOT NULL,
    field VARCHAR(12) NOT NULL COMMENT 'price atau roll_price',
    old_price DECIMAL(14,2) NULL,
    new_price DECIMAL(14,2) NULL,
    reason VARCHAR(255) NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected, superseded',
    requested_by BIGINT UNSIGNED NOT NULL,
    requested_at DATETIME NOT NULL,
    decided_by BIGINT UNSIGNED NULL,
    decided_at DATETIME NULL,
    decision_note VARCHAR(255) NULL,
    KEY idx_price_requests_status (company_id, status, requested_at),
    KEY idx_price_requests_variant (variant_id, field, status),
    CONSTRAINT fk_price_requests_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
