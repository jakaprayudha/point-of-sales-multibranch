-- Super Admin (vendor) hanya mengelola platform: perusahaan, cabang, pengguna, dan audit log.
-- Akses ke modul operasional bisnis dicabut (dari "*" menjadi "platform.*").
UPDATE role_permissions rp
JOIN roles r ON r.id = rp.role_id
SET rp.permission = 'platform.*'
WHERE r.code = 'super_admin' AND r.company_id IS NULL AND rp.permission = '*'
