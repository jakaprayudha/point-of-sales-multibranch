-- Tukar barang: retur dengan pengembalian "exchange" menjadi kredit yang dipakai membayar belanja pengganti.
ALTER TABLE sales_returns
    ADD COLUMN exchange_sale_id BIGINT UNSIGNED NULL AFTER refund_method,
    ADD COLUMN exchange_closed_at DATETIME NULL AFTER exchange_sale_id;
