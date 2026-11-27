-- Biaya pendaratan (ongkir, bea masuk) pada penerimaan barang, dialokasikan ke HPP barang.
ALTER TABLE goods_receipts
    ADD COLUMN landed_cost DECIMAL(14,2) NOT NULL DEFAULT 0 AFTER total_cost,
    ADD COLUMN landed_method VARCHAR(20) NULL AFTER landed_cost;
