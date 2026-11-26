-- MySQL / MariaDB
CREATE TABLE IF NOT EXISTS leads (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_code     VARCHAR(24)  NOT NULL,
    full_name     VARCHAR(120) NOT NULL,
    company_name  VARCHAR(160) NOT NULL,
    job_title     VARCHAR(100) NOT NULL,
    email         VARCHAR(160) NOT NULL,
    phone         VARCHAR(30)  NOT NULL,
    branch_range  VARCHAR(20)  NOT NULL,
    sku_estimate  VARCHAR(40)  NULL,
    main_need     VARCHAR(40)  NOT NULL,
    notes         TEXT         NULL,
    consent_at    DATETIME     NOT NULL,
    ip_hash       CHAR(64)     NOT NULL,
    created_at    DATETIME     NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_leads_code (lead_code),
    KEY idx_leads_rate (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
