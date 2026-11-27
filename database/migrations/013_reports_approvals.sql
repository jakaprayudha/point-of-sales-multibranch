-- Fase 5: HO Analytics & Controls.
-- Target penjualan bulanan per cabang, permintaan void yang menunggu persetujuan kantor pusat,
-- indeks untuk laporan, dan izin Audit Trail untuk Auditor.

CREATE TABLE sales_targets (
    company_id  BIGINT UNSIGNED NOT NULL,
    branch_id   BIGINT UNSIGNED NOT NULL,
    period      CHAR(7) NOT NULL,            -- YYYY-MM
    amount      DECIMAL(14,2) NOT NULL,
    updated_by  BIGINT UNSIGNED NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (branch_id, period),
    KEY idx_targets_company (company_id, period),
    CONSTRAINT fk_targets_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sales
    ADD COLUMN void_requested_by BIGINT UNSIGNED NULL AFTER void_reason,
    ADD COLUMN void_requested_at DATETIME NULL AFTER void_requested_by,
    ADD COLUMN void_request_reason VARCHAR(255) NULL AFTER void_requested_at,
    ADD KEY idx_sales_company_time (company_id, created_at),
    ADD KEY idx_sales_void_request (company_id, void_requested_at);

ALTER TABLE inventory_movements ADD KEY idx_movements_company_time (company_id, type, created_at);

-- Auditor: lihat Audit Trail, Approval Settings, dan semua laporan Fase 5.
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'admin.audit.view' AS permission UNION ALL SELECT 'admin.approvals.view'
    UNION ALL SELECT 'reports.sales.view' UNION ALL SELECT 'reports.inventory.view'
    UNION ALL SELECT 'reports.margin.view' UNION ALL SELECT 'reports.branches.view'
) p
WHERE r.code = 'auditor'
AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = p.permission);

-- Admin Gudang: laporan persediaan sudah ada; Admin Cabang: laporan penjualan sudah ada.
-- Admin Cabang juga dapat melihat laporan persediaan lokasinya.
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'reports.inventory.view' FROM roles r
WHERE r.code = 'branch_admin'
AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'reports.inventory.view');
