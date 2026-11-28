<?php
declare(strict_types=1);

/**
 * Notifikasi dalam aplikasi (lonceng di topbar) dan ringkasan email harian.
 * Sumber: aksi yang dicatat Audit::log (dokumen menunggu persetujuan, keputusan, transfer, konflik offline)
 * dan pemeriksaan harian cron (stok menipis, piutang lewat jatuh tempo, pesanan ber-DP lewat tanggal ambil).
 */
final class Notifications
{
    /** Kirim ke beberapa pengguna. $dedupe mencegah notifikasi ganda untuk hal yang sama. */
    public static function notify(int $companyId, array $userIds, string $kind, string $title, string $body = '', string $url = '', ?string $dedupe = null): int
    {
        $ins = db()->prepare('INSERT IGNORE INTO notifications (company_id, user_id, kind, title, body, url, dedupe_key, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $n = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if ($uid > 0) {
                $ins->execute([$companyId, $uid, $kind, mb_substr($title, 0, 160), mb_substr($body, 0, 500) ?: null, $url ?: null, $dedupe, now()]);
                $n += $ins->rowCount();
            }
        }
        return $n;
    }

    /** Pengguna kantor pusat aktif yang dapat menyetujui (HO Admin), kecuali pelaku. */
    public static function hoApprovers(int $companyId, ?int $except = null): array
    {
        $stmt = db()->prepare("SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.company_id = ? AND u.is_active = 1 AND r.code = 'ho_admin' AND u.id <> ?");
        $stmt->execute([$companyId, $except ?? 0]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Admin lokasi (Admin Cabang/Gudang) aktif di satu lokasi, kecuali pelaku. */
    public static function locationAdmins(int $branchId, ?int $except = null): array
    {
        $stmt = db()->prepare("SELECT DISTINCT u.id FROM users u JOIN user_branches ub ON ub.user_id = u.id JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE ub.branch_id = ? AND u.is_active = 1 AND r.code IN ('branch_admin', 'warehouse_admin') AND u.id <> ?");
        $stmt->execute([$branchId, $except ?? 0]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private static function one(string $sql, array $p): ?array
    {
        $stmt = db()->prepare($sql);
        $stmt->execute($p);
        return $stmt->fetch() ?: null;
    }

    /** Dipanggil Audit::log: ubah aksi penting menjadi notifikasi untuk pihak yang perlu bertindak. */
    public static function fromAudit(string $action, ?int $companyId, ?int $actor, ?string $entityType, ?string $entityId, array $meta): void
    {
        if (!$companyId || !$entityId || !ctype_digit($entityId)) {
            return;
        }
        $id = (int) $entityId;
        switch ($action) {
            case 'purchasing.po_created':
                $po = self::one("SELECT po_no, total, status FROM purchase_orders WHERE id = ?", [$id]);
                if ($po && $po['status'] === 'pending_approval') {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', "PO {$po['po_no']} menunggu persetujuan", 'Nilai ' . rp($po['total']), "/app/purchasing/orders/$id", "po:$id");
                    QuickApprove::send($companyId, self::hoApprovers($companyId, $actor), 'po', $id, "PO {$po['po_no']} menunggu persetujuan (" . rp($po['total']) . ')');
                }
                break;
            case 'catalog.price_requested':
                self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', 'Perubahan harga ' . ($meta['sku'] ?? '') . ' menunggu persetujuan',
                    rp($meta['from'] ?? 0) . ' → ' . rp($meta['to'] ?? 0), '/app/admin/approvals', 'price:' . ($meta['sku'] ?? '') . ':' . ($meta['field'] ?? '') . ':' . ($meta['to'] ?? ''));
                break;
            case 'purchasing.po_approve':
                $po = self::one('SELECT po_no, status, created_by, first_approved_by FROM purchase_orders WHERE id = ?', [$id]);
                if ($po && $po['status'] === 'pending_approval' && $po['first_approved_by']) {
                    // Persetujuan pertama dari dua: minta penyetuju kedua.
                    self::notify($companyId, array_diff(self::hoApprovers($companyId, $actor), [(int) $po['first_approved_by']]), 'approval',
                        "PO {$po['po_no']} perlu persetujuan kedua", 'Persetujuan pertama sudah diberikan.', "/app/purchasing/orders/$id", "po2:$id");
                    QuickApprove::send($companyId, array_values(array_diff(self::hoApprovers($companyId, $actor), [(int) $po['first_approved_by']])), 'po', $id, "PO {$po['po_no']} perlu persetujuan kedua");
                } elseif ($po) {
                    self::notify($companyId, [(int) $po['created_by']], 'decision', "PO {$po['po_no']} disetujui", 'Lanjutkan pemesanan ke supplier.', "/app/purchasing/orders/$id", "po-ok:$id");
                }
                break;
            case 'purchasing.pr_created':
                $pr = self::one('SELECT pr_no FROM purchase_requests WHERE id = ?', [$id]);
                if ($pr) {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', "PR {$pr['pr_no']} menunggu persetujuan", '', "/app/purchasing/requests/$id", "pr:$id");
                    QuickApprove::send($companyId, self::hoApprovers($companyId, $actor), 'pr', $id, "PR {$pr['pr_no']} menunggu persetujuan");
                }
                break;
            case 'purchasing.pr_approved':
            case 'purchasing.pr_rejected':
                $pr = self::one('SELECT pr_no, requested_by FROM purchase_requests WHERE id = ?', [$id]);
                if ($pr) {
                    $ok = $action === 'purchasing.pr_approved';
                    self::notify($companyId, [(int) $pr['requested_by']], 'decision', "PR {$pr['pr_no']} " . ($ok ? 'disetujui' : 'ditolak'), '', "/app/purchasing/requests/$id", "pr-d:$id");
                }
                break;
            case 'inventory.opname_submitted':
                $o = self::one('SELECT opname_no, branch_id FROM stock_opnames WHERE id = ?', [$id]);
                if ($o) {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', "Opname {$o['opname_no']} menunggu posting", '', "/app/inventory/opname/$id", "opn:$id");
                }
                break;
            case 'inventory.opname_posted':
                $o = self::one('SELECT opname_no, submitted_by FROM stock_opnames WHERE id = ?', [$id]);
                if ($o && $o['submitted_by']) {
                    self::notify($companyId, [(int) $o['submitted_by']], 'decision', "Opname {$o['opname_no']} diposting", 'Selisih sudah masuk ledger.', "/app/inventory/opname/$id", "opn-p:$id");
                }
                break;
            case 'sales.void_requested':
                $s = self::one('SELECT sale_no, total FROM sales WHERE id = ?', [$id]);
                if ($s) {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', "Void {$s['sale_no']} menunggu persetujuan", 'Nilai ' . rp($s['total']) . '. Shift kasir harus masih berjalan.', "/app/sales/history/$id", "void:$id");
                    QuickApprove::send($companyId, self::hoApprovers($companyId, $actor), 'void', $id, "Void {$s['sale_no']} menunggu persetujuan (" . rp($s['total']) . ')');
                }
                break;
            case 'transfers.created':
                $t = self::one('SELECT transfer_no, from_branch_id FROM transfers WHERE id = ?', [$id]);
                if ($t) {
                    self::notify($companyId, self::locationAdmins((int) $t['from_branch_id'], $actor), 'transfer', "Permintaan transfer {$t['transfer_no']}", 'Setujui dan lakukan picking.', "/app/transfers/requests/$id", "trf:$id");
                }
                break;
            case 'transfers.dispatch':
                $t = self::one('SELECT transfer_no, to_branch_id FROM transfers WHERE id = ?', [$id]);
                if ($t) {
                    self::notify($companyId, self::locationAdmins((int) $t['to_branch_id'], $actor), 'transfer', "Transfer {$t['transfer_no']} dalam perjalanan", 'Terima barang saat tiba.', "/app/transfers/requests/$id", "trf-d:$id");
                }
                break;
            case 'finance.deposit_created':
                $d = self::one('SELECT d.deposit_no, d.amount, b.name FROM cash_deposits d JOIN branches b ON b.id = d.branch_id WHERE d.id = ?', [$id]);
                if ($d) {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'deposit', "Setoran {$d['name']} Rp " . Num::format($d['amount']) . ' menunggu verifikasi',
                        'Cocokkan dengan mutasi rekening.', '/app/finance/deposits?status=pending', "dep:$id");
                }
                break;
            case 'finance.closing_submitted':
                $c = self::one('SELECT c.closing_date, b.name FROM daily_closings c JOIN branches b ON b.id = c.branch_id WHERE c.id = ?', [$id]);
                if ($c) {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'closing', "Tutup harian {$c['name']} " . format_date($c['closing_date']), '',
                        '/app/finance/closing?date=' . $c['closing_date'], "close:$id");
                }
                break;
            case 'transfers.receive':
                $t = self::one('SELECT transfer_no, status FROM transfers WHERE id = ?', [$id]);
                if ($t && $t['status'] === 'discrepancy') {
                    self::notify($companyId, self::hoApprovers($companyId, $actor), 'approval', "Selisih transfer {$t['transfer_no']}", 'Tinjau dan tutup selisih penerimaan.', "/app/transfers/requests/$id", "trf-x:$id");
                }
                break;
        }
    }

    /** Konflik transaksi offline (dipanggil dari route sync). */
    public static function offlineConflict(int $companyId, int $branchId, string $offlineNo, string $error): void
    {
        self::notify($companyId, self::locationAdmins($branchId), 'offline', "Konflik transaksi offline $offlineNo", $error, '/app/sales/sync', "off:$offlineNo");
    }

    /**
     * Pemeriksaan harian (cron): stok di bawah minimum per lokasi, piutang lewat jatuh tempo, pesanan ber-DP lewat tanggal ambil,
     * lalu kirim ringkasan email notifikasi yang belum dibaca. @return int notifikasi baru
     */
    public static function daily(): int
    {
        $n = 0;
        $day = date('Y-m-d', clock());
        foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $cid = (int) $cid;
            $stmt = db()->prepare('SELECT id, code, name FROM branches WHERE company_id = ? AND is_active = 1');
            $stmt->execute([$cid]);
            foreach ($stmt->fetchAll() as $b) {
                $rows = Stock::overview($cid, [(int) $b['id']], ['filter' => 'low'])['rows'];
                $low = array_filter($rows, fn ($r) => in_array($r['state'], ['low', 'out'], true));
                if ($low) {
                    $names = implode(', ', array_slice(array_map(fn ($r) => $r['sku'], $low), 0, 6)) . (count($low) > 6 ? ', …' : '');
                    $n += self::notify($cid, self::locationAdmins((int) $b['id']), 'stock', count($low) . " barang di bawah minimum di {$b['name']}", $names,
                        '/app/inventory/overview?filter=low', "low:{$b['id']}:$day");
                }
            }
            // Cabang yang kemarin berjualan tetapi belum mengirim laporan tutup harian.
            $yday = date('Y-m-d', clock() - 86400);
            $stmt = db()->prepare("SELECT b.id, b.name FROM branches b WHERE b.company_id = ? AND b.type = 'branch' AND b.is_active = 1
                AND EXISTS (SELECT 1 FROM sales s WHERE s.branch_id = b.id AND s.created_at >= ? AND s.created_at < ?)
                AND NOT EXISTS (SELECT 1 FROM daily_closings c WHERE c.branch_id = b.id AND c.closing_date = ?)");
            $stmt->execute([$cid, "$yday 00:00:00", "$day 00:00:00", $yday]);
            foreach ($stmt->fetchAll() as $b) {
                $n += self::notify($cid, self::locationAdmins((int) $b['id']), 'closing', "Laporan tutup {$b['name']} " . format_date($yday) . ' belum dikirim', '',
                    '/app/finance/closing?date=' . $yday, "close-miss:{$b['id']}:$yday");
            }
            $stmt = db()->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(amount - paid_amount), 0) AS v FROM receivables WHERE company_id = ? AND status = 'open' AND due_date < ?");
            $stmt->execute([$cid, $day]);
            $ar = $stmt->fetch();
            if ((int) $ar['n'] > 0) {
                $n += self::notify($cid, self::hoApprovers($cid), 'finance', "{$ar['n']} piutang lewat jatuh tempo", 'Total ' . rp($ar['v']), '/app/finance/receivables', "ar:$day");
            }
            $stmt = db()->prepare("SELECT id, order_no, branch_id FROM sales_orders WHERE company_id = ? AND status = 'open' AND dp_amount > 0 AND due_date IS NOT NULL AND due_date < ?");
            $stmt->execute([$cid, $day]);
            foreach ($stmt->fetchAll() as $o) {
                $n += self::notify($cid, self::locationAdmins((int) $o['branch_id']), 'order', "Pesanan {$o['order_no']} lewat tanggal ambil", 'Hubungi pelanggan atau batalkan dan kembalikan uang muka.',
                    "/app/sales/orders/{$o['id']}", "so-late:{$o['id']}:$day");
            }
        }
        self::emailDigest();
        return $n;
    }

    /** Ringkasan email: satu email per pengguna berisi notifikasi belum dibaca yang belum pernah diemailkan. */
    public static function emailDigest(): int
    {
        $base = rtrim((string) config('base_url', ''), '/');
        $users = db()->query('SELECT DISTINCT u.id, u.name, u.email FROM notifications n JOIN users u ON u.id = n.user_id
            WHERE n.read_at IS NULL AND n.emailed_at IS NULL AND u.is_active = 1 AND u.notify_email = 1')->fetchAll();
        $sent = 0;
        foreach ($users as $u) {
            $stmt = db()->prepare('SELECT id, title, body, url FROM notifications WHERE user_id = ? AND read_at IS NULL AND emailed_at IS NULL ORDER BY id LIMIT 50');
            $stmt->execute([$u['id']]);
            $items = $stmt->fetchAll();
            $text = "Halo {$u['name']},\n\nAda " . count($items) . " hal yang perlu perhatian di Joinner POS:\n\n";
            $html = '<p>Halo ' . e($u['name']) . ',</p><p>Ada ' . count($items) . ' hal yang perlu perhatian di Joinner POS:</p><ul>';
            foreach ($items as $i) {
                $text .= "- {$i['title']}" . ($i['body'] ? " ({$i['body']})" : '') . ($i['url'] ? "\n  $base{$i['url']}" : '') . "\n";
                $html .= '<li>' . ($i['url'] ? '<a href="' . e($base . $i['url']) . '">' . e($i['title']) . '</a>' : e($i['title'])) . ($i['body'] ? '<br><small>' . e($i['body']) . '</small>' : '') . '</li>';
            }
            $html .= '</ul><p><small>Atur email notifikasi di menu akun Anda.</small></p>';
            if (Mailer::send($u['email'], 'Ringkasan Joinner POS: ' . count($items) . ' notifikasi', $text, $html)) {
                $ids = array_column($items, 'id');
                db()->prepare('UPDATE notifications SET emailed_at = ? WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute(array_merge([now()], $ids));
                $sent++;
            }
        }
        return $sent;
    }

    public static function unread(int $userId): int
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }
}
