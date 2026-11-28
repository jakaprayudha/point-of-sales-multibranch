<?php
declare(strict_types=1);

/**
 * Kotak persetujuan kantor pusat (Administration > Approval Settings).
 * Alur dua tingkat: lokasi mengajukan, kantor pusat menyetujui. Dokumen tetap diproses di halamannya masing-masing.
 */
final class Approvals
{
    /** Jenis dokumen yang menunggu: key => [judul, ikon, penjelasan aturan]. */
    public const KINDS = [
        'void' => ['Void transaksi', 'receipt', 'Void oleh cabang di atas batas nilai.'],
        'po' => ['Purchase order', 'clipboard', 'PO dari gudang di atas batas nilai.'],
        'pr' => ['Purchase request', 'clipboard', 'Semua PR dari cabang dan gudang.'],
        'opname' => ['Posting stock opname', 'check', 'Semua opname yang diajukan lokasi.'],
        'transfer' => ['Selisih transfer', 'truck', 'Transfer yang diterima dengan selisih.'],
        'price' => ['Perubahan harga', 'percent', 'Perubahan harga jual di atas batas persen.'],
    ];

    /** @return array<string, array<int, array>> dokumen menunggu per jenis */
    public static function pending(int $companyId): array
    {
        $q = function (string $sql) use ($companyId): array {
            $stmt = db()->prepare($sql);
            $stmt->execute([$companyId]);
            return $stmt->fetchAll();
        };
        return [
            'void' => array_map(fn ($r) => ['no' => $r['sale_no'], 'href' => '/app/sales/history/' . $r['id'], 'at' => $r['void_requested_at'],
                'where' => $r['branch_code'], 'by' => $r['user_name'], 'amount' => $r['total'], 'note' => $r['void_request_reason'], 'id' => (int) $r['id'],
                'blocked' => $r['shift_status'] !== 'open' ? 'Shift sudah ditutup — tolak dan gunakan retur.' : null],
                $q("SELECT s.id, s.sale_no, s.total, s.void_requested_at, s.void_request_reason, b.code AS branch_code, u.name AS user_name, sh.status AS shift_status
                    FROM sales s JOIN branches b ON b.id = s.branch_id LEFT JOIN users u ON u.id = s.void_requested_by LEFT JOIN cashier_shifts sh ON sh.id = s.shift_id
                    WHERE s.company_id = ? AND s.status = 'completed' AND s.void_requested_at IS NOT NULL ORDER BY s.void_requested_at")),
            'po' => array_map(fn ($r) => ['no' => $r['po_no'], 'href' => '/app/purchasing/orders/' . $r['id'], 'at' => $r['created_at'],
                'where' => $r['branch_code'], 'by' => $r['user_name'], 'amount' => $r['total'],
                'note' => $r['supplier'] . ($r['first_name'] ? ' · persetujuan 1/2 oleh ' . $r['first_name'] : (Purchasing::needsTwoApprovals($companyId, $r['total']) ? ' · perlu 2 persetujuan' : ''))],
                $q("SELECT po.id, po.po_no, po.total, po.created_at, b.code AS branch_code, u.name AS user_name, s.name AS supplier,
                        (SELECT f.name FROM users f WHERE f.id = po.first_approved_by) AS first_name
                    FROM purchase_orders po JOIN branches b ON b.id = po.branch_id JOIN users u ON u.id = po.created_by JOIN suppliers s ON s.id = po.supplier_id
                    WHERE po.company_id = ? AND po.status = 'pending_approval' ORDER BY po.created_at")),
            'pr' => array_map(fn ($r) => ['no' => $r['pr_no'], 'href' => '/app/purchasing/requests/' . $r['id'], 'at' => $r['created_at'],
                'where' => $r['branch_code'], 'by' => $r['user_name'], 'amount' => null, 'note' => $r['line_count'] . ' barang' . ($r['note'] ? ' · ' . $r['note'] : '')],
                $q("SELECT pr.id, pr.pr_no, pr.created_at, pr.note, b.code AS branch_code, u.name AS user_name,
                        (SELECT COUNT(*) FROM purchase_request_lines l WHERE l.pr_id = pr.id) AS line_count
                    FROM purchase_requests pr JOIN branches b ON b.id = pr.branch_id JOIN users u ON u.id = pr.requested_by
                    WHERE pr.company_id = ? AND pr.status = 'submitted' ORDER BY pr.created_at")),
            'opname' => array_map(fn ($r) => ['no' => $r['opname_no'], 'href' => '/app/inventory/opname/' . $r['id'], 'at' => $r['submitted_at'],
                'where' => $r['branch_code'], 'by' => $r['user_name'], 'amount' => null, 'note' => $r['diffs'] . ' baris berselisih'],
                $q("SELECT o.id, o.opname_no, o.submitted_at, b.code AS branch_code, u.name AS user_name,
                        (SELECT COUNT(*) FROM stock_opname_lines l WHERE l.opname_id = o.id AND l.counted_qty IS NOT NULL AND l.counted_qty <> l.system_qty) AS diffs
                    FROM stock_opnames o JOIN branches b ON b.id = o.branch_id LEFT JOIN users u ON u.id = o.submitted_by
                    WHERE o.company_id = ? AND o.status = 'submitted' ORDER BY o.submitted_at")),
            'transfer' => array_map(fn ($r) => ['no' => $r['transfer_no'], 'href' => '/app/transfers/requests/' . $r['id'], 'at' => $r['received_at'],
                'where' => $r['from_code'] . ' → ' . $r['to_code'], 'by' => $r['user_name'], 'amount' => null, 'note' => $r['receive_note'] ?: 'Selisih saat penerimaan'],
                $q("SELECT t.id, t.transfer_no, t.received_at, t.receive_note, fb.code AS from_code, tb.code AS to_code, u.name AS user_name
                    FROM transfers t JOIN branches fb ON fb.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id LEFT JOIN users u ON u.id = t.received_by
                    WHERE t.company_id = ? AND t.status = 'discrepancy' ORDER BY t.received_at")),
            'price' => array_map(fn ($r) => ['no' => $r['sku'], 'href' => '/app/products/catalog/' . $r['product_id'], 'at' => $r['requested_at'], 'where' => 'HO',
                'by' => $r['user_name'], 'amount' => $r['new_price'], 'id' => (int) $r['id'], 'requested_by' => (int) $r['requested_by'],
                'note' => PriceApproval::FIELDS[$r['field']] . ' ' . $r['product_name'] . ($r['color_name'] ? ' ' . $r['color_name'] : '') . ': ' . rp($r['old_price']) . ' → ' . rp($r['new_price'])
                    . ' (' . ((float) $r['old_price'] > 0 ? ((float) $r['new_price'] >= (float) $r['old_price'] ? '+' : '−') . number_format(abs((float) $r['new_price'] - (float) $r['old_price']) / (float) $r['old_price'] * 100, 1, ',', '.') . '%' : 'baru') . ')'
                    . ($r['reason'] ? ' · ' . $r['reason'] : '')],
                PriceApproval::pending($companyId)),
        ];
    }

    public static function count(int $companyId): int
    {
        return array_sum(array_map('count', self::pending($companyId)));
    }
}
