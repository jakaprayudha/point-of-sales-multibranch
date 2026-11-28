-- Passkey (WebAuthn) untuk login tanpa password.
CREATE TABLE user_passkeys (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    credential_id VARCHAR(255) NOT NULL,
    public_key TEXT NOT NULL,
    alg VARCHAR(8) NOT NULL,
    sign_count INT UNSIGNED NOT NULL DEFAULT 0,
    name VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    UNIQUE KEY uq_passkey_credential (credential_id),
    KEY idx_passkey_user (user_id),
    CONSTRAINT fk_passkey_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Laporan kustom tersimpan dan pengiriman terjadwal (email/WhatsApp).
CREATE TABLE saved_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL COMMENT 'pemilik: laporan dijalankan dengan hak akses dan lokasinya',
    name VARCHAR(100) NOT NULL,
    definition JSON NOT NULL,
    schedule VARCHAR(10) NOT NULL DEFAULT 'none' COMMENT 'none, daily, weekly, monthly',
    schedule_day TINYINT UNSIGNED NULL COMMENT 'weekly: 1=Senin..7=Minggu, monthly: tanggal 1-28',
    schedule_hour TINYINT UNSIGNED NOT NULL DEFAULT 7,
    emails VARCHAR(500) NULL,
    phones VARCHAR(300) NULL,
    last_sent_at DATETIME NULL,
    last_error VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_saved_reports_company (company_id, schedule),
    CONSTRAINT fk_saved_reports_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
