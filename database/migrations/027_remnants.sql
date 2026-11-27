-- Kain sisa: hak lihat untuk Admin Cabang dan Auditor (pengaturan ada di company_settings).
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'inventory.remnants.view' FROM roles r
WHERE r.code IN ('branch_admin', 'auditor') AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'inventory.remnants.view');
