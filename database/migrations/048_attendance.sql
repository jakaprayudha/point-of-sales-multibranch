-- Absensi (QR di cabang), jadwal shift mingguan, dan upah harian untuk rekap penggajian sederhana.
CREATE TABLE staff_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_schedule_user_date (user_id, work_date),
    KEY idx_schedule_branch (company_id, branch_id, work_date),
    CONSTRAINT fk_schedule_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    clock_in DATETIME NOT NULL,
    clock_out DATETIME NULL,
    in_method VARCHAR(10) NOT NULL DEFAULT 'qr' COMMENT 'qr atau manual (dicatat admin)',
    out_method VARCHAR(10) NULL,
    late_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    note VARCHAR(255) NULL,
    edited_by BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_attendance_user_date (user_id, work_date),
    KEY idx_attendance_branch (company_id, branch_id, work_date),
    CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff_wages (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    daily_rate DECIMAL(14,2) NOT NULL DEFAULT 0,
    late_penalty_per_minute DECIMAL(10,2) NOT NULL DEFAULT 0,
    updated_by BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_wages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Semua pengguna cabang bisa absen; jadwal & rekap dikelola Admin Cabang/HO (sales.* / company scope).
INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'overview.attendance.view' FROM roles r WHERE r.code IN ('cashier', 'sales', 'auditor')
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'overview.attendance.view');
INSERT INTO role_permissions (role_id, permission)
    SELECT r.id, 'overview.attendance.manage' FROM roles r WHERE r.code IN ('branch_admin', 'warehouse_admin')
    AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'overview.attendance.manage');
