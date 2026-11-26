-- Cabang dan gudang milik perusahaan, serta cakupan akses pengguna per cabang.
CREATE TABLE branches (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    code        VARCHAR(30)  NOT NULL,
    name        VARCHAR(120) NOT NULL,
    type        VARCHAR(30)  NOT NULL DEFAULT 'branch',
    region      VARCHAR(80)  NULL,
    address     VARCHAR(255) NULL,
    phone       VARCHAR(30)  NULL,
    opened_at   DATE NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_by  BIGINT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_branches_company_code (company_id, code),
    KEY idx_branches_company (company_id, is_active),
    CONSTRAINT fk_branches_company FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cabang yang boleh diakses pengguna berperan cabang (misalnya Admin Cabang).
CREATE TABLE user_branches (
    user_id    BIGINT UNSIGNED NOT NULL,
    branch_id  BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, branch_id),
    KEY idx_user_branches_branch (branch_id),
    CONSTRAINT fk_user_branches_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_branches_branch FOREIGN KEY (branch_id) REFERENCES branches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cakupan peran: platform (vendor), company (seluruh perusahaan), branch (cabang tertentu).
ALTER TABLE roles ADD COLUMN scope VARCHAR(20) NOT NULL DEFAULT 'company' AFTER name;

UPDATE roles SET scope = 'platform' WHERE code = 'super_admin' AND company_id IS NULL
