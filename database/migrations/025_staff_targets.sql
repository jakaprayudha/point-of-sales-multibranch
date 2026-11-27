-- Target dan komisi per kasir/sales (Staff Performance).
CREATE TABLE IF NOT EXISTS staff_targets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id  BIGINT UNSIGNED NOT NULL,
    user_id     BIGINT UNSIGNED NOT NULL,
    period      CHAR(7) NOT NULL,
    amount      DECIMAL(14,2) NOT NULL,
    updated_by  BIGINT UNSIGNED NOT NULL,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_staff_target (user_id, period),
    KEY idx_staff_target_company (company_id, period),
    CONSTRAINT fk_staff_target_user FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO role_permissions (role_id, permission)
SELECT r.id, 'reports.staff.view' FROM roles r
WHERE r.code IN ('auditor', 'branch_admin', 'cashier', 'sales') AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = r.id AND x.permission = 'reports.staff.view');
