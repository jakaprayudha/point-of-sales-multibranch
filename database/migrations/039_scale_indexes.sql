-- Review indeks dari uji skala 1 juta transaksi (tests/scale/run.sh).
-- Agregasi dashboard/laporan cukup membaca indeks (covering) tanpa membuka baris tabel.
-- Indeks unik berawalan company_id membuat optimizer memilih "ref company_id" (memindai semua penjualan perusahaan)
-- alih-alih rentang tanggal. Urutan kolom dibalik: keunikan sama, pencarian per nomor tetap memakai indeks.
ALTER TABLE sales
    DROP INDEX uq_sales_company_no, ADD UNIQUE KEY uq_sales_company_no (sale_no, company_id),
    DROP INDEX uq_sales_idempotency, ADD UNIQUE KEY uq_sales_idempotency (idempotency_key, company_id),
    DROP INDEX uq_sales_offline, ADD UNIQUE KEY uq_sales_offline (offline_no, company_id),
    DROP INDEX idx_sales_void_request, ADD KEY idx_sales_void_request (void_requested_at, company_id),
    ADD KEY idx_sales_report (company_id, status, created_at, branch_id, total, change_amount),
    DROP INDEX idx_sales_customer, ADD KEY idx_sales_customer_stats (customer_id, status, created_at, total);
ALTER TABLE payments ADD KEY idx_payments_sale_method (sale_id, method, amount), DROP INDEX idx_payments_sale;
ALTER TABLE sale_lines ADD KEY idx_sale_lines_report (sale_id, variant_id, base_qty, unit_cost, line_total), DROP INDEX idx_sale_lines_sale;
-- "Terakhir terjual" per lokasi+varian: loose index scan (type konstan di antara kolom GROUP BY).
ALTER TABLE inventory_movements ADD KEY idx_movements_branch_type (branch_id, type, variant_id, created_at);
-- Arsip transaksi lama.
INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'admin.archive.view' FROM roles r WHERE r.code = 'auditor'
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'admin.archive.view');
