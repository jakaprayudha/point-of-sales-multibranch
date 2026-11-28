<?php
declare(strict_types=1);

/** Layar antrean lokasi (mode TV): pekerjaan gudang/cabang yang perlu dikerjakan sekarang. */
final class Board
{
    public static function build(int $companyId, int $branchId): array
    {
        $q = function (string $sql, array $p): array {
            $s = db()->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        return [
            // Transfer keluar: disetujui (perlu picking) dan siap kirim.
            'pick' => $q("SELECT t.id, t.transfer_no, t.status, t.created_at, b.name AS dest, (SELECT COUNT(*) FROM transfer_lines l WHERE l.transfer_id = t.id) AS n_lines
                FROM transfers t JOIN branches b ON b.id = t.to_branch_id WHERE t.company_id = ? AND t.from_branch_id = ? AND t.status IN ('approved', 'picked') ORDER BY t.status = 'picked' DESC, t.created_at", [$companyId, $branchId]),
            // Transfer masuk yang sedang di jalan.
            'incoming' => $q("SELECT t.id, t.transfer_no, t.dispatched_at, b.name AS origin FROM transfers t JOIN branches b ON b.id = t.from_branch_id
                WHERE t.company_id = ? AND t.to_branch_id = ? AND t.status = 'dispatched' ORDER BY t.dispatched_at", [$companyId, $branchId]),
            // PO yang ditunggu di lokasi ini.
            'po' => $q("SELECT po.id, po.po_no, po.status, po.expected_date, s.name AS supplier FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
                WHERE po.company_id = ? AND po.branch_id = ? AND po.status IN ('approved', 'partial') ORDER BY po.expected_date IS NULL, po.expected_date", [$companyId, $branchId]),
            // Roll belum ditaruh di rak.
            'putaway' => (int) ($q("SELECT COUNT(*) AS n FROM rolls WHERE company_id = ? AND branch_id = ? AND (bin_location IS NULL OR bin_location = '') AND remaining_length > 0
                AND status IN ('available', 'partial')", [$companyId, $branchId])[0]['n'] ?? 0),
            // Pesanan pelanggan aktif (cabang): yang belum siap diambil lebih dulu.
            'orders' => $q("SELECT o.id, o.order_no, o.customer_name, o.due_date, o.ready_at FROM sales_orders o WHERE o.company_id = ? AND o.branch_id = ? AND o.status = 'open'
                ORDER BY o.ready_at IS NOT NULL, o.due_date IS NULL, o.due_date LIMIT 30", [$companyId, $branchId]),
            'at' => now(),
        ];
    }
}
