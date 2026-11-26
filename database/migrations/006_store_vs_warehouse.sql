-- Cabang untuk penjualan, gudang untuk pembelian dan stok.
-- Admin Cabang: penjualan. Admin Gudang (peran baru): pembelian dan stok.
DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'branch_admin';

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'overview.cabang.view' AS permission UNION ALL SELECT 'products.catalog.view' UNION ALL SELECT 'products.variants.view'
    UNION ALL SELECT 'products.barcode.view' UNION ALL SELECT 'sales.*' UNION ALL SELECT 'customers.*'
    UNION ALL SELECT 'finance.cash.view' UNION ALL SELECT 'transfers.*' UNION ALL SELECT 'reports.sales.view'
) p
WHERE r.code = 'branch_admin';

INSERT INTO roles (company_id, code, name, scope, is_system, created_at)
SELECT c.id, 'warehouse_admin', 'Admin Gudang', 'branch', 1, NOW() FROM companies c
WHERE NOT EXISTS (SELECT 1 FROM roles r WHERE r.company_id = c.id AND r.code = 'warehouse_admin');

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, p.permission FROM roles r
JOIN (
    SELECT 'overview.cabang.view' AS permission UNION ALL SELECT 'products.catalog.view' UNION ALL SELECT 'products.variants.view'
    UNION ALL SELECT 'products.barcode.view' UNION ALL SELECT 'purchasing.*' UNION ALL SELECT 'inventory.*'
    UNION ALL SELECT 'warehouse.*' UNION ALL SELECT 'transfers.*' UNION ALL SELECT 'reports.inventory.view'
) p
WHERE r.code = 'warehouse_admin'
AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id);

-- Admin yang ditugaskan di gudang dipindahkan ke peran Admin Gudang.
UPDATE user_roles ur
JOIN roles r ON r.id = ur.role_id AND r.code = 'branch_admin'
JOIN user_branches ub ON ub.user_id = ur.user_id
JOIN branches b ON b.id = ub.branch_id AND b.type <> 'branch'
JOIN roles w ON w.company_id = r.company_id AND w.code = 'warehouse_admin'
SET ur.role_id = w.id
