-- Fase 1 Products: kategori bertingkat, data produk lengkap (PRD 4.1), dan grade per varian.
ALTER TABLE product_categories
    ADD COLUMN parent_id   BIGINT UNSIGNED NULL AFTER company_id,
    ADD COLUMN is_active   TINYINT(1) NOT NULL DEFAULT 1 AFTER name,
    ADD COLUMN updated_at  DATETIME NULL AFTER created_at,
    ADD KEY idx_categories_parent (parent_id);

ALTER TABLE products
    ADD COLUMN brand          VARCHAR(80) NULL AFTER name,
    ADD COLUMN gsm            DECIMAL(6,1) NULL AFTER width_cm,
    ADD COLUMN supplier_name  VARCHAR(120) NULL AFTER gsm,
    ADD COLUMN description    VARCHAR(1000) NULL AFTER supplier_name,
    ADD COLUMN photo_path     VARCHAR(255) NULL AFTER description,
    ADD COLUMN created_by     BIGINT UNSIGNED NULL AFTER is_active,
    ADD COLUMN updated_by     BIGINT UNSIGNED NULL AFTER created_by;

ALTER TABLE product_variants
    ADD COLUMN grade VARCHAR(40) NULL AFTER pattern;

UPDATE product_categories SET updated_at = created_at WHERE updated_at IS NULL
