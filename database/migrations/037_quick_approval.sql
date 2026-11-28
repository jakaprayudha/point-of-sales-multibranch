-- Persetujuan dari HP: tautan sekali pakai untuk penyetuju (email/WhatsApp).
ALTER TABLE users ADD COLUMN wa_phone VARCHAR(20) NULL AFTER email;

CREATE TABLE IF NOT EXISTS approval_links (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    kind        VARCHAR(10) NOT NULL,
    ref_id      BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    decision    VARCHAR(10) NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_approval_token (token_hash),
    KEY idx_approval_ref (kind, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
