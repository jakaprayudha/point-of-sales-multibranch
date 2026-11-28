-- Penyelesaian retur pembelian "consignment" (barang titipan dikembalikan) lebih panjang dari kolom lama.
ALTER TABLE purchase_returns MODIFY settlement VARCHAR(20) NOT NULL;
