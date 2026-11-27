-- Pengingat piutang: catatan pengiriman per tagihan per tahap (agar tidak terkirim dua kali).
CREATE TABLE IF NOT EXISTS receivable_reminders (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id     BIGINT UNSIGNED NOT NULL,
    receivable_id  BIGINT UNSIGNED NOT NULL,
    customer_id    BIGINT UNSIGNED NOT NULL,
    stage          VARCHAR(10) NOT NULL,
    channel        VARCHAR(10) NOT NULL,
    sent_at        DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reminder (receivable_id, stage, channel),
    KEY idx_reminder_customer (customer_id, sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
