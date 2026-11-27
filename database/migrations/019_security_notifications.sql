-- Login 2 langkah (TOTP), notifikasi dalam aplikasi, dan persetujuan PO dua tingkat.
ALTER TABLE users
    ADD COLUMN totp_secret VARCHAR(255) NULL AFTER password_hash,
    ADD COLUMN totp_enabled_at DATETIME NULL AFTER totp_secret,
    ADD COLUMN totp_recovery JSON NULL AFTER totp_enabled_at,
    ADD COLUMN notify_email TINYINT(1) NOT NULL DEFAULT 1 AFTER totp_recovery;

CREATE TABLE notifications (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    kind        VARCHAR(30) NOT NULL,
    title       VARCHAR(160) NOT NULL,
    body        VARCHAR(500) NULL,
    url         VARCHAR(255) NULL,
    dedupe_key  VARCHAR(120) NULL,
    created_at  DATETIME NOT NULL,
    read_at     DATETIME NULL,
    emailed_at  DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifications_dedupe (user_id, dedupe_key),
    KEY idx_notifications_user (user_id, read_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE purchase_orders
    ADD COLUMN first_approved_by BIGINT UNSIGNED NULL AFTER approved_at,
    ADD COLUMN first_approved_at DATETIME NULL AFTER first_approved_by;
