-- Catatan eksekusi tugas terjadwal (cron) dan backup, ditampilkan di System Health.
CREATE TABLE system_runs (
    task         VARCHAR(40) NOT NULL,
    last_run_at  DATETIME NOT NULL,
    status       VARCHAR(10) NOT NULL,          -- ok | error
    message      VARCHAR(500) NULL,
    duration_ms  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (task)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
