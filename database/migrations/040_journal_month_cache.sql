-- Snapshot total jurnal per bulan untuk Laporan Keuangan (dihitung ulang bila sidik jari data bulan itu berubah).
CREATE TABLE journal_month_cache (
    company_id BIGINT UNSIGNED NOT NULL,
    scope_hash CHAR(32) NOT NULL,
    period CHAR(7) NOT NULL,
    fingerprint CHAR(32) NOT NULL,
    totals MEDIUMTEXT NOT NULL,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (company_id, scope_hash, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
