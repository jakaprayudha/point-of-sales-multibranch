-- Promo otomatis di POS: beli X gratis/diskon Y, paket (kain + aksesoris), happy hour per cabang.
CREATE TABLE IF NOT EXISTS promotions (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    name        VARCHAR(80) NOT NULL,
    kind        VARCHAR(12) NOT NULL,
    rules       JSON NOT NULL,
    branch_id   BIGINT UNSIGNED NULL,
    days        VARCHAR(20) NULL,
    time_from   TIME NULL,
    time_to     TIME NULL,
    starts_on   DATE NULL,
    ends_on     DATE NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_promo_company (company_id, is_active),
    CONSTRAINT fk_promo_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sales ADD COLUMN promo_total DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER discount_total;

CREATE TABLE IF NOT EXISTS sale_promotions (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sale_id       BIGINT UNSIGNED NOT NULL,
    promotion_id  BIGINT UNSIGNED NOT NULL,
    name          VARCHAR(80) NOT NULL,
    amount        DECIMAL(14,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sale_promo (sale_id),
    KEY idx_promo_sales (promotion_id),
    CONSTRAINT fk_sale_promo_sale FOREIGN KEY (sale_id) REFERENCES sales (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
