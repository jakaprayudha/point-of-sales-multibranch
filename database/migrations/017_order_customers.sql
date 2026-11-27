-- Sales Order terhubung ke pelanggan terdaftar (harga kelompok dan tempo saat diselesaikan di POS).
ALTER TABLE sales_orders
    ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER customer_phone,
    ADD KEY idx_orders_customer (customer_id);
