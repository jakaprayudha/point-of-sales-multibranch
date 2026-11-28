<?php
declare(strict_types=1);

/**
 * Click & collect dari katalog publik (/katalog/{kode}/ambil): pelanggan memilih barang dan cabang, stok langsung
 * dicadangkan sebagai Sales Order kanal "web". Bila QRIS dinamis aktif dan "collect_pay" = 1, pesanan harus dibayar
 * penuh dalam collect_expiry_min menit; pembayaran dicatat sebagai uang muka (lunas) sehingga kasir tinggal menyerahkan
 * barang di POS. Pesanan yang tidak dibayar tepat waktu dibatalkan dan cadangan stok dilepas.
 * Halaman status: /katalog/{kode}/pesanan/{id}-{tanda tangan}.
 */
final class Collect
{
    public static function enabled(int $companyId): bool
    {
        return Settings::get($companyId, 'catalog_enabled') === '1' && Settings::get($companyId, 'collect_enabled') === '1';
    }

    public static function mustPay(int $companyId): bool
    {
        return Payments::enabled() && Settings::get($companyId, 'collect_pay') === '1';
    }

    public static function signature(int $orderId): string
    {
        return substr(hash_hmac('sha256', "collect:$orderId", (string) config('app_key')), 0, 20);
    }

    public static function url(array $company, int $orderId): string
    {
        return '/katalog/' . strtolower($company['code']) . '/pesanan/' . $orderId . '-' . self::signature($orderId);
    }

    private static function owner(int $companyId, int $branchId): array
    {
        $owner = (int) Settings::get($companyId, 'collect_owner');
        $user = $owner ? Auth::profile($owner, $branchId) : null;
        if (!$user || (int) $user['company_id'] !== $companyId) {
            throw new PosError('Pemesanan online belum siap. Hubungi toko.');
        }
        return $user;
    }

    /** Buat pesanan dari keranjang tamu. $cart: [variant_id => qty]. */
    public static function create(array $company, array $cart, int $branchId, string $name, string $phone, string $due): array
    {
        $companyId = (int) $company['id'];
        $name = trim($name);
        $wa = Messaging::normalize($phone);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new PosError('Isi nama Anda.');
        }
        if ($wa === null) {
            throw new PosError('Isi nomor HP/WhatsApp yang aktif, misalnya 0812…');
        }
        if (!isset(Portal::stores($companyId)[$branchId])) {
            throw new PosError('Pilih cabang pengambilan.');
        }
        if ($due !== '' && ($due < today() || $due > date('Y-m-d', clock() + 30 * 86400))) {
            throw new PosError('Tanggal ambil paling lambat 30 hari ke depan.');
        }
        $lines = [];
        foreach ($cart as $vid => $qty) {
            $s = db()->prepare("SELECT v.id, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1 AND p.is_active = 1 AND p.sell_mode <> 'service'");
            $s->execute([(int) $vid, $companyId]);
            if ($v = $s->fetch()) {
                $lines[] = ['variant_id' => (int) $v['id'], 'uom' => $v['sell_mode'] === 'length' ? 'm' : 'pcs', 'qty' => (string) $qty];
            }
        }
        if (!$lines) {
            throw new PosError('Keranjang masih kosong.');
        }
        $user = self::owner($companyId, $branchId);
        $r = Sales::createOrder($user, Company::findBranch($companyId, $branchId), null, [
            'customer_name' => $name, 'customer_phone' => $phone, 'due_date' => $due, 'dp_amount' => '0',
            'note' => 'Click & collect dari katalog', 'lines' => $lines,
        ]);
        $id = (int) $r['order_id'];
        $o = db()->prepare('SELECT subtotal FROM sales_orders WHERE id = ?');
        $o->execute([$id]);
        $total = (string) $o->fetchColumn();
        $intentId = null;
        $payBy = null;
        if (self::mustPay($companyId)) {
            $intent = Payments::createQris($user, $branchId, (string) (int) round((float) $total));
            $intentId = (int) $intent['id'];
            $payBy = date('Y-m-d H:i:s', clock() + max(10, (int) (Settings::get($companyId, 'collect_expiry_min') ?: 60)) * 60);
        }
        db()->prepare("UPDATE sales_orders SET channel = 'web', payment_intent_id = ?, pay_by = ? WHERE id = ?")->execute([$intentId, $payBy, $id]);
        Audit::log('sales.order_created', $companyId, (int) $user['id'], 'order', (string) $id, ['order_no' => $r['order_no'], 'channel' => 'web', 'collect' => true]);
        if ($intentId === null) {
            self::notifyStore($companyId, $id);
        }
        return ['id' => $id, 'order_no' => $r['order_no'], 'total' => $total, 'url' => self::url($company, $id)];
    }

    public static function order(int $companyId, int $id): ?array
    {
        $s = db()->prepare("SELECT o.*, b.name AS branch_name, b.address AS branch_address FROM sales_orders o JOIN branches b ON b.id = o.branch_id
            WHERE o.id = ? AND o.company_id = ? AND o.channel = 'web'");
        $s->execute([$id, $companyId]);
        $o = $s->fetch();
        if (!$o) {
            return null;
        }
        $l = db()->prepare('SELECT description, uom, qty, unit_price, line_total FROM sales_order_lines WHERE order_id = ? ORDER BY id');
        $l->execute([$id]);
        return $o + ['lines' => $l->fetchAll()];
    }

    /**
     * Sinkronkan status pembayaran: lunas → catat uang muka penuh dan kabari cabang; lewat batas → batalkan.
     * Idempoten; dipanggil dari halaman status dan cron.
     */
    public static function sync(int $companyId, int $id): ?array
    {
        $o = self::order($companyId, $id);
        if (!$o || $o['status'] !== 'open' || !$o['payment_intent_id'] || bccomp($o['dp_amount'], $o['subtotal'], 2) >= 0) {
            return $o;
        }
        $intent = Payments::find($companyId, (int) $o['payment_intent_id']);
        $intent = $intent ? Payments::refresh($intent) : null;
        if ($intent && $intent['status'] === 'paid') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("SELECT dp_amount, subtotal, status FROM sales_orders WHERE id = ? FOR UPDATE");
                $st->execute([$id]);
                $cur = $st->fetch();
                if ($cur['status'] === 'open' && bccomp($cur['dp_amount'], '0', 2) === 0) {
                    $pdo->prepare("INSERT INTO order_payments (order_id, shift_id, kind, method, amount, created_by, created_at) VALUES (?, NULL, 'dp', 'qris', ?, ?, ?)")
                        ->execute([$id, $intent['amount'], $o['created_by'], now()]);
                    $pdo->prepare('UPDATE sales_orders SET dp_amount = ?, pay_by = NULL WHERE id = ?')->execute([$intent['amount'], $id]);
                    $pdo->commit();
                    Audit::log('sales.order_paid', $companyId, (int) $o['created_by'], 'order', (string) $id, ['order_no' => $o['order_no'], 'amount' => $intent['amount'], 'via' => 'qris']);
                    self::notifyStore($companyId, $id);
                } else {
                    $pdo->commit();
                }
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
        } elseif ($o['pay_by'] && strtotime($o['pay_by']) < clock()) {
            $user = self::owner($companyId, (int) $o['branch_id']);
            Sales::cancelOrder($user, Company::findBranch($companyId, (int) $o['branch_id']), null, $id, 'Click & collect tidak dibayar sampai batas waktu', 'cash');
            Audit::log('sales.order_cancelled', $companyId, (int) $user['id'], 'order', (string) $id, ['order_no' => $o['order_no'], 'reason' => 'collect_unpaid']);
        }
        return self::order($companyId, $id);
    }

    /** Cron: proses semua pesanan web yang menunggu pembayaran. */
    public static function sweep(): int
    {
        $n = 0;
        foreach (db()->query("SELECT id, company_id FROM sales_orders WHERE channel = 'web' AND status = 'open' AND pay_by IS NOT NULL")->fetchAll() as $o) {
            $before = $o;
            $after = self::sync((int) $o['company_id'], (int) $o['id']);
            $n += $after && ($after['status'] !== 'open' || $after['pay_by'] === null) ? 1 : 0;
        }
        return $n;
    }

    private static function notifyStore(int $companyId, int $id): void
    {
        $o = self::order($companyId, $id);
        Notifications::notify($companyId, Notifications::locationAdmins((int) $o['branch_id']), 'order', "Click & collect {$o['order_no']}",
            $o['customer_name'] . (bccomp($o['dp_amount'], '0', 2) > 0 ? ' · sudah dibayar QRIS' : ' · bayar di toko') . ' · siapkan barang', '/app/sales/orders/' . $id, 'collect:' . $id);
    }
}
