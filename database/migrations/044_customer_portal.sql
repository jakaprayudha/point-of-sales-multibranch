-- Portal pelanggan grosir: akun login pelanggan (terpisah dari pengguna staf).
CREATE TABLE customer_portal_accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    customer_id BIGINT UNSIGNED NOT NULL,
    login VARCHAR(160) NOT NULL COMMENT 'email (huruf kecil) atau nomor HP 62…',
    password_hash VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    setup_token_hash CHAR(64) NULL,
    setup_expires_at DATETIME NULL,
    session_version INT UNSIGNED NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_portal_customer (customer_id),
    UNIQUE KEY uq_portal_login (company_id, login),
    UNIQUE KEY uq_portal_token (setup_token_hash),
    CONSTRAINT fk_portal_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
