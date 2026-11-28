-- Click & collect dari katalog publik: pesanan web dengan pembayaran QRIS dan batas waktu bayar.
ALTER TABLE sales_orders
    ADD COLUMN payment_intent_id BIGINT UNSIGNED NULL AFTER sale_id,
    ADD COLUMN pay_by DATETIME NULL AFTER payment_intent_id,
    ADD KEY idx_sales_orders_pay_by (status, pay_by);
