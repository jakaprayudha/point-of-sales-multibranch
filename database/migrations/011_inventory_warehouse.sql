-- Fase 3 Inventory & Warehouse: roll tracking lengkap, aturan stok minimum, opname, penerimaan (GRN), putaway, dan transfer.
-- Status roll: available, partial, reserved (dipilih untuk transfer), in_transit, damaged, quarantine, empty, lost.
ALTER TABLE rolls
    ADD COLUMN supplier_id   BIGINT UNSIGNED NULL AFTER batch,
    ADD COLUMN grn_id        BIGINT UNSIGNED NULL AFTER supplier_id,
    ADD COLUMN unit_cost     DECIMAL(14,2) NULL AFTER grn_id,
    ADD COLUMN bin_location  VARCHAR(40) NULL AFTER unit_cost,
    ADD COLUMN transfer_id   BIGINT UNSIGNED NULL AFTER bin_location,
    ADD COLUMN note          VARCHAR(255) NULL AFTER status;

-- Harga pokok rata-rata (moving average) per satuan dasar, untuk estimasi margin.
ALTER TABLE product_variants
    ADD COLUMN cost_price  DECIMAL(14,2) NULL AFTER price,
    ADD COLUMN last_cost   DECIMAL(14,2) NULL AFTER cost_price;

ALTER TABLE sale_lines
    ADD COLUMN unit_cost DECIMAL(14,2) NULL AFTER unit_price;

-- Stok minimum dan target per lokasi (reorder).
CREATE TABLE stock_rules (
    company_id  BIGINT UNSIGNED NOT NULL,
    branch_id   BIGINT UNSIGNED NOT NULL,
    variant_id  BIGINT UNSIGNED NOT NULL,
    min_qty     DECIMAL(12,3) NOT NULL DEFAULT 0,
    target_qty  DECIMAL(12,3) NOT NULL DEFAULT 0,
    updated_at  DATETIME NOT NULL,
    PRIMARY KEY (branch_id, variant_id),
    CONSTRAINT fk_stock_rules_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_stock_rules_branch FOREIGN KEY (branch_id) REFERENCES branches (id),
    CONSTRAINT fk_stock_rules_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Histori perpindahan lokasi simpan (putaway) dan perubahan status roll.
CREATE TABLE roll_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    roll_id     BIGINT UNSIGNED NOT NULL,
    event       VARCHAR(30) NOT NULL,
    from_value  VARCHAR(60) NULL,
    to_value    VARCHAR(60) NULL,
    note        VARCHAR(255) NULL,
    created_by  BIGINT UNSIGNED NULL,
    created_at  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_roll_events_roll (roll_id, id),
    CONSTRAINT fk_roll_events_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_opnames (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    opname_no     VARCHAR(40) NOT NULL,
    scope         VARCHAR(20) NOT NULL,
    category_id   BIGINT UNSIGNED NULL,
    blind         TINYINT(1) NOT NULL DEFAULT 0,
    status        VARCHAR(20) NOT NULL DEFAULT 'counting',
    note          VARCHAR(255) NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    submitted_by  BIGINT UNSIGNED NULL,
    submitted_at  DATETIME NULL,
    posted_by     BIGINT UNSIGNED NULL,
    posted_at     DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_opnames_company_no (company_id, opname_no),
    KEY idx_opnames_branch (branch_id, status),
    CONSTRAINT fk_opnames_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_opnames_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_opname_lines (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    opname_id    BIGINT UNSIGNED NOT NULL,
    variant_id   BIGINT UNSIGNED NOT NULL,
    roll_id      BIGINT UNSIGNED NULL,
    system_qty   DECIMAL(12,3) NOT NULL,
    counted_qty  DECIMAL(12,3) NULL,
    posted_diff  DECIMAL(12,3) NULL,
    reason       VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_opname_lines_opname (opname_id),
    CONSTRAINT fk_opname_lines_opname FOREIGN KEY (opname_id) REFERENCES stock_opnames (id),
    CONSTRAINT fk_opname_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id),
    CONSTRAINT fk_opname_lines_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Goods Receipt Note: penerimaan dari PO atau tanpa PO.
CREATE TABLE goods_receipts (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id    BIGINT UNSIGNED NOT NULL,
    branch_id     BIGINT UNSIGNED NOT NULL,
    grn_no        VARCHAR(40) NOT NULL,
    po_id         BIGINT UNSIGNED NULL,
    supplier_id   BIGINT UNSIGNED NULL,
    supplier_ref  VARCHAR(60) NULL,
    note          VARCHAR(255) NULL,
    total_cost    DECIMAL(14,2) NOT NULL DEFAULT 0,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_grn_company_no (company_id, grn_no),
    KEY idx_grn_branch (branch_id, created_at),
    KEY idx_grn_po (po_id),
    CONSTRAINT fk_grn_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_grn_branch FOREIGN KEY (branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE goods_receipt_lines (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    grn_id        BIGINT UNSIGNED NOT NULL,
    po_line_id    BIGINT UNSIGNED NULL,
    variant_id    BIGINT UNSIGNED NOT NULL,
    qty           DECIMAL(12,3) NOT NULL,
    damaged_qty   DECIMAL(12,3) NOT NULL DEFAULT 0,
    roll_count    INT UNSIGNED NOT NULL DEFAULT 0,
    batch         VARCHAR(40) NULL,
    unit_cost     DECIMAL(14,2) NOT NULL DEFAULT 0,
    line_total    DECIMAL(14,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_grn_lines_grn (grn_id),
    CONSTRAINT fk_grn_lines_grn FOREIGN KEY (grn_id) REFERENCES goods_receipts (id),
    CONSTRAINT fk_grn_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Transfer antar-lokasi. Status: submitted, approved, rejected, picked, dispatched, received, discrepancy, cancelled.
CREATE TABLE transfers (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    company_id      BIGINT UNSIGNED NOT NULL,
    transfer_no     VARCHAR(40) NOT NULL,
    from_branch_id  BIGINT UNSIGNED NOT NULL,
    to_branch_id    BIGINT UNSIGNED NOT NULL,
    status          VARCHAR(20) NOT NULL DEFAULT 'submitted',
    note            VARCHAR(255) NULL,
    requested_by    BIGINT UNSIGNED NOT NULL,
    created_at      DATETIME NOT NULL,
    approved_by     BIGINT UNSIGNED NULL,
    approved_at     DATETIME NULL,
    reject_reason   VARCHAR(255) NULL,
    picked_by       BIGINT UNSIGNED NULL,
    picked_at       DATETIME NULL,
    dispatched_by   BIGINT UNSIGNED NULL,
    dispatched_at   DATETIME NULL,
    shipping_ref    VARCHAR(120) NULL,
    received_by     BIGINT UNSIGNED NULL,
    received_at     DATETIME NULL,
    receive_note    VARCHAR(255) NULL,
    closed_by       BIGINT UNSIGNED NULL,
    closed_at       DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transfers_company_no (company_id, transfer_no),
    KEY idx_transfers_from (from_branch_id, status),
    KEY idx_transfers_to (to_branch_id, status),
    CONSTRAINT fk_transfers_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_transfers_from FOREIGN KEY (from_branch_id) REFERENCES branches (id),
    CONSTRAINT fk_transfers_to FOREIGN KEY (to_branch_id) REFERENCES branches (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transfer_lines (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_id    BIGINT UNSIGNED NOT NULL,
    variant_id     BIGINT UNSIGNED NOT NULL,
    requested_qty  DECIMAL(12,3) NOT NULL,
    sent_qty       DECIMAL(12,3) NOT NULL DEFAULT 0,
    received_qty   DECIMAL(12,3) NULL,
    reason         VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY idx_transfer_lines_transfer (transfer_id),
    CONSTRAINT fk_transfer_lines_transfer FOREIGN KEY (transfer_id) REFERENCES transfers (id),
    CONSTRAINT fk_transfer_lines_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transfer_line_rolls (
    transfer_line_id  BIGINT UNSIGNED NOT NULL,
    roll_id           BIGINT UNSIGNED NOT NULL,
    sent_length       DECIMAL(12,3) NOT NULL,
    received_length   DECIMAL(12,3) NULL,
    PRIMARY KEY (transfer_line_id, roll_id),
    KEY idx_transfer_rolls_roll (roll_id),
    CONSTRAINT fk_transfer_rolls_line FOREIGN KEY (transfer_line_id) REFERENCES transfer_lines (id),
    CONSTRAINT fk_transfer_rolls_roll FOREIGN KEY (roll_id) REFERENCES rolls (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
