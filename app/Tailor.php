<?php
declare(strict_types=1);

/**
 * Order jahit / konveksi ringan di cabang. Mencatat alur kerja dan ukuran; uang (kain dan ongkos jahit sebagai
 * produk jasa) tetap ditagih lewat POS lalu struknya ditautkan ke order, sehingga kas dan jurnal tidak terpisah.
 */
final class Tailor
{
    public const STATUS = ['received' => 'Diterima', 'cutting' => 'Potong', 'sewing' => 'Jahit', 'finishing' => 'Finishing', 'ready' => 'Siap diambil', 'delivered' => 'Diserahkan', 'cancelled' => 'Dibatalkan'];
    /** Langkah berikut yang boleh dari tiap status. */
    public const NEXT = ['received' => ['cutting', 'cancelled'], 'cutting' => ['sewing', 'cancelled'], 'sewing' => ['finishing', 'ready', 'cancelled'],
        'finishing' => ['ready', 'cancelled'], 'ready' => ['delivered', 'sewing'], 'delivered' => [], 'cancelled' => []];
    public const MATERIALS = ['shop' => 'Kain dari toko', 'customer' => 'Kain pelanggan'];

    public static function create(array $user, array $branch, array $in): int
    {
        $companyId = (int) $user['company_id'];
        $cust = (int) ($in['customer_id'] ?? 0) > 0 ? Customers::find($companyId, (int) $in['customer_id']) : null;
        $name = $cust ? $cust['name'] : trim((string) ($in['customer_name'] ?? ''));
        $phone = trim((string) ($in['customer_phone'] ?? '')) ?: ($cust['phone'] ?? '');
        $item = trim((string) ($in['item'] ?? ''));
        $pieces = (int) ($in['pieces'] ?? 1);
        $fee = Num::parse(str_replace('.', '', (string) ($in['service_fee'] ?? '0')), 0);
        $due = trim((string) ($in['due_date'] ?? ''));
        $material = (string) ($in['material'] ?? 'shop');
        if ($name === '' || mb_strlen($name) > 120) {
            throw new PosError('Isi nama pelanggan.');
        }
        if ($phone !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $phone)) {
            throw new PosError('Nomor telepon tidak valid.');
        }
        if ($item === '' || mb_strlen($item) > 160) {
            throw new PosError('Isi jenis jahitan, misalnya "Kemeja lengan panjang".');
        }
        if ($pieces < 1 || $pieces > 10000) {
            throw new PosError('Jumlah potong 1–10.000.');
        }
        if ($fee === null) {
            throw new PosError('Ongkos jahit tidak valid.');
        }
        if (!isset(self::MATERIALS[$material])) {
            throw new PosError('Pilih asal kain.');
        }
        if ($due !== '' && (!DateTime::createFromFormat('!Y-m-d', $due) || $due < today())) {
            throw new PosError('Tanggal jadi tidak valid.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $no = Pos::nextNumber($companyId, 'JHT', $branch['code']);
            $now = now();
            $pdo->prepare('INSERT INTO tailor_orders (company_id, branch_id, order_no, customer_id, customer_name, customer_phone, item, pieces, measurements, material, material_note,
                    service_fee, tailor, due_date, note, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $branch['id'], $no, $cust['id'] ?? null, $name, $phone ?: null, $item, $pieces, mb_substr(trim((string) ($in['measurements'] ?? '')), 0, 4000) ?: null,
                    $material, mb_substr(trim((string) ($in['material_note'] ?? '')), 0, 255) ?: null, $fee, mb_substr(trim((string) ($in['tailor'] ?? '')), 0, 80) ?: null,
                    $due ?: null, mb_substr(trim((string) ($in['note'] ?? '')), 0, 255) ?: null, $user['id'], $now, $now]);
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO tailor_events (order_id, status, note, user_id, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$id, 'received', 'Order dibuat', $user['id'], $now]);
            foreach (preg_split('/[\s,]+/', trim((string) ($in['sale_nos'] ?? ''))) ?: [] as $saleNo) {
                if ($saleNo !== '') {
                    self::linkSale($companyId, $id, $saleNo, (int) $branch['id']);
                }
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function linkSale(int $companyId, int $orderId, string $saleNo, int $branchId): void
    {
        $s = db()->prepare("SELECT id FROM sales WHERE company_id = ? AND sale_no = ? AND branch_id = ? AND status = 'completed'");
        $s->execute([$companyId, strtoupper(trim($saleNo)), $branchId]);
        $sid = $s->fetchColumn();
        if (!$sid) {
            throw new PosError("Struk $saleNo tidak ditemukan di cabang ini.");
        }
        db()->prepare('INSERT IGNORE INTO tailor_sales (order_id, sale_id) VALUES (?, ?)')->execute([$orderId, $sid]);
    }

    public static function find(int $companyId, int $id, ?array $branchIds): ?array
    {
        $s = db()->prepare('SELECT t.*, b.name AS branch_name, b.code AS branch_code, u.name AS created_name FROM tailor_orders t JOIN branches b ON b.id = t.branch_id
            LEFT JOIN users u ON u.id = t.created_by WHERE t.id = ? AND t.company_id = ?');
        $s->execute([$id, $companyId]);
        $t = $s->fetch();
        if (!$t || ($branchIds !== null && !in_array((int) $t['branch_id'], $branchIds, true))) {
            return null;
        }
        $e = db()->prepare('SELECT e.*, u.name AS user_name FROM tailor_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.order_id = ? ORDER BY e.id');
        $e->execute([$id]);
        $sl = db()->prepare('SELECT s.id, s.sale_no, s.total, s.created_at FROM tailor_sales ts JOIN sales s ON s.id = ts.sale_id WHERE ts.order_id = ? ORDER BY s.id');
        $sl->execute([$id]);
        return $t + ['events' => $e->fetchAll(), 'sales' => $sl->fetchAll()];
    }

    public static function list(int $companyId, array $branchIds, string $status, string $q): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $w = "t.company_id = ? AND t.branch_id IN ($in)";
        $p = array_merge([$companyId], $ids);
        if ($status === 'open') {
            $w .= " AND t.status NOT IN ('delivered', 'cancelled')";
        } elseif (isset(self::STATUS[$status])) {
            $w .= ' AND t.status = ?';
            $p[] = $status;
        }
        if ($q !== '') {
            $w .= ' AND (t.order_no LIKE ? OR t.customer_name LIKE ? OR t.customer_phone LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($p, $like, $like, $like);
        }
        $s = db()->prepare("SELECT t.*, b.code AS branch_code FROM tailor_orders t JOIN branches b ON b.id = t.branch_id WHERE $w
            ORDER BY t.status IN ('delivered', 'cancelled'), t.due_date IS NULL, t.due_date, t.id DESC LIMIT 300");
        $s->execute($p);
        return $s->fetchAll();
    }

    /** Pindah status (sesuai NEXT). Siap diambil: kabari pelanggan lewat WhatsApp bila jenis pesan "pesanan siap" aktif. */
    public static function advance(array $user, array $t, string $to, string $note, string $tailor = ''): void
    {
        if (!in_array($to, self::NEXT[$t['status']] ?? [], true)) {
            throw new PosError('Status tidak dapat diubah dari ' . self::STATUS[$t['status']] . ' ke ' . (self::STATUS[$to] ?? $to) . '.');
        }
        if ($to === 'cancelled' && mb_strlen(trim($note)) < 5) {
            throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->prepare('UPDATE tailor_orders SET status = ?, tailor = COALESCE(?, tailor), updated_at = ? WHERE id = ? AND status = ?')
            ->execute([$to, trim($tailor) !== '' ? mb_substr(trim($tailor), 0, 80) : null, now(), $t['id'], $t['status']]);
        $pdo->prepare('INSERT INTO tailor_events (order_id, status, note, user_id, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$t['id'], $to, mb_substr(trim($note), 0, 255) ?: null, $user['id'], now()]);
        if ($to === 'ready' && $t['customer_phone'] && Settings::get((int) $t['company_id'], 'wa_order_ready') === '1') {
            Messaging::send((int) $t['company_id'], (string) $t['customer_phone'],
                "Halo {$t['customer_name']}, jahitan {$t['item']} ({$t['order_no']}) sudah selesai dan siap diambil di {$t['branch_name']}." . ((float) $t['service_fee'] > 0 ? ' Ongkos jahit Rp ' . Num::format((string) $t['service_fee']) . '.' : ''), 'order_ready');
        }
    }

    /** Jumlah order terbuka per status (dashboard/papan). */
    public static function counts(int $companyId, array $branchIds): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $s = db()->prepare("SELECT status, COUNT(*) AS n, SUM(due_date < ?) AS late FROM tailor_orders WHERE company_id = ? AND branch_id IN ($in) AND status NOT IN ('delivered', 'cancelled') GROUP BY status");
        $s->execute(array_merge([today(), $companyId], $ids));
        return array_column($s->fetchAll(), null, 'status');
    }
}
