-- Fase 1 Users & Roles dan System Settings.
-- Peran: deskripsi dan batas diskon transaksi (persen). Izin "kelola" (.manage) terpisah dari "lihat" (.view).
ALTER TABLE roles
    ADD COLUMN description     VARCHAR(255) NULL AFTER name,
    ADD COLUMN discount_limit  DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER scope,
    ADD COLUMN updated_at      DATETIME NULL AFTER created_at;

UPDATE roles SET discount_limit = 100 WHERE code = 'ho_admin';
UPDATE roles SET discount_limit = 10 WHERE code = 'branch_admin';

-- Admin Cabang tetap dapat membuka dan menutup shift kasir.
INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'finance.cash.manage' FROM roles r
WHERE r.code = 'branch_admin'
AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'finance.cash.manage');

-- Pengaturan per perusahaan (profil, nomor dokumen, satuan, kebijakan).
CREATE TABLE company_settings (
    company_id   BIGINT UNSIGNED NOT NULL,
    setting_key  VARCHAR(60) NOT NULL,
    value        VARCHAR(1000) NULL,
    updated_by   BIGINT UNSIGNED NULL,
    updated_at   DATETIME NOT NULL,
    PRIMARY KEY (company_id, setting_key),
    CONSTRAINT fk_company_settings_company FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
