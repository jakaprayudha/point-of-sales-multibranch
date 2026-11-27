-- Pesan WhatsApp ke pelanggan lewat gateway (antrean + riwayat) dan penanda pesanan siap diambil.
CREATE TABLE IF NOT EXISTS whatsapp_messages (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id   BIGINT UNSIGNED NOT NULL,
    phone        VARCHAR(20) NOT NULL,
    kind         VARCHAR(20) NOT NULL,
    body         TEXT NOT NULL,
    status       VARCHAR(10) NOT NULL DEFAULT 'queued',
    provider     VARCHAR(20) NULL,
    error        VARCHAR(255) NULL,
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME NOT NULL,
    sent_at      DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_wa_status (status, id),
    KEY idx_wa_company (company_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sales_orders ADD COLUMN ready_at DATETIME NULL AFTER due_date;
