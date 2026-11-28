-- Harga per meter untuk roll utuh (belum dipotong) dan harga khusus per pelanggan per varian.
ALTER TABLE product_variants ADD COLUMN roll_price DECIMAL(14,2) NULL AFTER price;

CREATE TABLE IF NOT EXISTS customer_prices (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    customer_id  BIGINT UNSIGNED NOT NULL,
    variant_id   BIGINT UNSIGNED NOT NULL,
    price        DECIMAL(14,2) NOT NULL,
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_price (customer_id, variant_id),
    CONSTRAINT fk_cprice_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_cprice_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
