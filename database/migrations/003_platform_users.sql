-- Super Admin adalah akun vendor (platform): tidak terikat perusahaan klien, company_id NULL.
-- Login dapat memakai username atau email. Admin yang dibuat vendor wajib mengganti password awal.
ALTER TABLE companies
    ADD COLUMN code VARCHAR(30) NULL AFTER id,
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER name,
    ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER is_active,
    ADD UNIQUE KEY uq_companies_code (code);

ALTER TABLE users
    DROP FOREIGN KEY fk_users_company;

ALTER TABLE users
    MODIFY company_id BIGINT UNSIGNED NULL,
    ADD COLUMN username VARCHAR(50) NULL AFTER name,
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash,
    ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER last_login_at,
    ADD UNIQUE KEY uq_users_username (username),
    ADD CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies (id);

ALTER TABLE roles
    DROP FOREIGN KEY fk_roles_company;

ALTER TABLE roles
    MODIFY company_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_roles_company FOREIGN KEY (company_id) REFERENCES companies (id)
