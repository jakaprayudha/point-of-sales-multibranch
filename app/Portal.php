<?php
declare(strict_types=1);

/**
 * Portal pelanggan grosir (/portal/{kode perusahaan}): pelanggan login sendiri untuk melihat harga khususnya,
 * ketersediaan per cabang, memesan (menjadi Sales Order kanal "portal" dengan reservasi stok), melihat status
 * pesanan, tagihan terbuka, sisa limit kredit, dan rekening koran.
 *
 * Akses dibuat kantor pusat dari halaman pelanggan: tautan aktivasi sekali pakai (72 jam) untuk membuat password.
 * Pesanan dicatat atas nama admin HO yang mengaktifkan portal (portal_owner), seperti kunci API kanal online.
 */
final class Portal
{
    public const TOKEN_HOURS = 72;
    public const STATUS = ['open' => 'Disiapkan', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', 'expired' => 'Kedaluwarsa'];
    public const IDLE_SECONDS = 4 * 3600;

    public static function company(string $slug): ?array
    {
        $s = db()->prepare('SELECT id, code, name FROM companies WHERE LOWER(code) = ? AND is_active = 1');
        $s->execute([strtolower($slug)]);
        $c = $s->fetch();
        return $c && Settings::get((int) $c['id'], 'portal_enabled') === '1' ? $c : null;
    }

    public static function base(array $company): string
    {
        return '/portal/' . strtolower($company['code']);
    }

    /** Email dalam huruf kecil, atau nomor HP dinormalisasi ke 62…; null bila tidak valid. */
    public static function loginKey(string $raw): ?string
    {
        $raw = trim($raw);
        if (str_contains($raw, '@')) {
            return filter_var($raw, FILTER_VALIDATE_EMAIL) ? mb_strtolower($raw) : null;
        }
        return Messaging::normalize($raw);
    }

    public static function account(int $companyId, int $customerId): ?array
    {
        $s = db()->prepare('SELECT * FROM customer_portal_accounts WHERE company_id = ? AND customer_id = ?');
        $s->execute([$companyId, $customerId]);
        return $s->fetch() ?: null;
    }

    /** Buat/perbarui akses dan tautan aktivasi baru. Mengembalikan URL aktivasi (token hanya ditampilkan sekali). */
    public static function invite(array $user, int $customerId): array
    {
        $companyId = (int) $user['company_id'];
        $c = Customers::find($companyId, $customerId);
        if (!$c || !$c['is_active']) {
            throw new PosError('Pelanggan tidak ditemukan atau nonaktif.');
        }
        if (Settings::get($companyId, 'portal_enabled') !== '1') {
            throw new PosError('Aktifkan portal pelanggan terlebih dahulu.');
        }
        $login = self::loginKey((string) ($c['email'] ?: '')) ?? self::loginKey((string) $c['phone']);
        if ($login === null) {
            throw new PosError('Isi email atau nomor HP pelanggan terlebih dahulu (dipakai untuk login).');
        }
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $hash = hash('sha256', $token);
        $exp = date('Y-m-d H:i:s', clock() + self::TOKEN_HOURS * 3600);
        $acc = self::account($companyId, $customerId);
        try {
            if ($acc) {
                db()->prepare('UPDATE customer_portal_accounts SET login = ?, setup_token_hash = ?, setup_expires_at = ?, is_active = 1 WHERE id = ?')
                    ->execute([$login, $hash, $exp, $acc['id']]);
            } else {
                db()->prepare('INSERT INTO customer_portal_accounts (company_id, customer_id, login, setup_token_hash, setup_expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$companyId, $customerId, $login, $hash, $exp, $user['id'], now()]);
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                throw new PosError('Email/nomor HP ini sudah dipakai akun portal pelanggan lain.');
            }
            throw $ex;
        }
        $s = db()->prepare('SELECT code FROM companies WHERE id = ?');
        $s->execute([$companyId]);
        $url = rtrim((string) config('base_url'), '/') . '/portal/' . strtolower((string) $s->fetchColumn()) . '/aktivasi/' . $token;
        $sent = $c['phone'] && Messaging::send($companyId, (string) $c['phone'],
            "Halo {$c['name']}, akses portal pemesanan " . Statements::companyName($companyId) . " sudah dibuat. Buat password Anda di: $url (berlaku " . self::TOKEN_HOURS . ' jam).', 'portal');
        return ['url' => $url, 'login' => $login, 'sent' => $sent];
    }

    public static function disable(int $companyId, int $customerId): void
    {
        db()->prepare('UPDATE customer_portal_accounts SET is_active = 0, setup_token_hash = NULL, session_version = session_version + 1 WHERE company_id = ? AND customer_id = ?')
            ->execute([$companyId, $customerId]);
    }

    public static function byToken(int $companyId, string $token): ?array
    {
        $s = db()->prepare('SELECT a.*, c.name FROM customer_portal_accounts a JOIN customers c ON c.id = a.customer_id
            WHERE a.company_id = ? AND a.setup_token_hash = ? AND a.setup_expires_at > ? AND a.is_active = 1');
        $s->execute([$companyId, hash('sha256', $token), now()]);
        return $s->fetch() ?: null;
    }

    public static function activate(int $companyId, string $token, string $password, string $confirm): array
    {
        $acc = self::byToken($companyId, $token) ?? throw new PosError('Tautan aktivasi tidak valid atau sudah kedaluwarsa. Minta tautan baru ke toko.');
        if ($err = Auth::passwordError($password, $confirm, str_contains($acc['login'], '@') ? $acc['login'] : '')) {
            throw new PosError($err);
        }
        db()->prepare('UPDATE customer_portal_accounts SET password_hash = ?, setup_token_hash = NULL, setup_expires_at = NULL, session_version = session_version + 1 WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $acc['id']]);
        return $acc;
    }

    public static function attempt(int $companyId, string $login, string $password): ?array
    {
        $key = self::loginKey($login);
        if ($key === null) {
            return null;
        }
        $s = db()->prepare('SELECT a.*, c.is_active AS customer_active FROM customer_portal_accounts a JOIN customers c ON c.id = a.customer_id
            WHERE a.company_id = ? AND a.login = ?');
        $s->execute([$companyId, $key]);
        $a = $s->fetch();
        if (!$a || !$a['is_active'] || !$a['customer_active'] || !$a['password_hash'] || !password_verify($password, $a['password_hash'])) {
            return null;
        }
        db()->prepare('UPDATE customer_portal_accounts SET last_login_at = ? WHERE id = ?')->execute([now(), $a['id']]);
        return $a;
    }

    public static function login(array $acc): void
    {
        session_regenerate_id(true);
        $_SESSION['portal'] = ['id' => (int) $acc['id'], 'company' => (int) $acc['company_id'], 'ver' => (int) $acc['session_version'], 'at' => time(), 'cart' => []];
    }

    public static function logout(): void
    {
        unset($_SESSION['portal']);
        session_regenerate_id(true);
    }

    /** Akun portal yang sedang login untuk perusahaan ini (dengan data pelanggan), atau null. */
    public static function current(int $companyId): ?array
    {
        $p = $_SESSION['portal'] ?? null;
        if (!$p || (int) $p['company'] !== $companyId || time() - (int) $p['at'] > self::IDLE_SECONDS) {
            return null;
        }
        $s = db()->prepare('SELECT a.id AS account_id, a.session_version, a.is_active AS account_active, c.* FROM customer_portal_accounts a JOIN customers c ON c.id = a.customer_id
            WHERE a.id = ? AND a.company_id = ?');
        $s->execute([(int) $p['id'], $companyId]);
        $c = $s->fetch();
        if (!$c || !$c['account_active'] || !$c['is_active'] || (int) $c['session_version'] !== (int) $p['ver']) {
            self::logout();
            return null;
        }
        $_SESSION['portal']['at'] = time();
        return $c;
    }

    // ------------------------------------------------------------------ Katalog & harga pelanggan

    public static function stores(int $companyId): array
    {
        $s = db()->prepare("SELECT id, code, name, address FROM branches WHERE company_id = ? AND type = 'branch' AND is_active = 1 ORDER BY name");
        $s->execute([$companyId]);
        return array_column($s->fetchAll(), null, 'id');
    }

    /** Harga satuan untuk pelanggan ini (kelompok, harga khusus, price list), per meter/pcs pada qty 1. */
    public static function price(int $companyId, array $customer, int $branchId, int $variantId, string $qty = '1'): string
    {
        $tiers = Pricing::tiers($companyId, $branchId, $customer['group_id'] !== null ? (int) $customer['group_id'] : null, $variantId, (int) $customer['id']);
        return (string) Pricing::priceFor($tiers, $qty)['price'];
    }

    /** Stok bebas (dikurangi reservasi) per varian di satu cabang. */
    public static function available(int $branchId, array $variant): float
    {
        if ($variant['sell_mode'] === 'length') {
            $s = db()->prepare("SELECT COALESCE(SUM(remaining_length), 0) FROM rolls WHERE variant_id = ? AND branch_id = ? AND status IN ('available', 'partial')");
        } else {
            $s = db()->prepare('SELECT COALESCE(SUM(qty), 0) FROM inventory_balances WHERE variant_id = ? AND branch_id = ?');
        }
        $s->execute([$variant['id'], $branchId]);
        $r = db()->prepare('SELECT COALESCE(SUM(qty), 0) FROM stock_reservations WHERE variant_id = ? AND branch_id = ?');
        $r->execute([$variant['id'], $branchId]);
        return max(0.0, (float) $s->fetchColumn() - (float) $r->fetchColumn());
    }

    // ------------------------------------------------------------------ Kredit, pesanan, tagihan

    /** Limit kredit, piutang terbuka, lewat jatuh tempo, nilai pesanan terbuka, dan sisa limit. */
    public static function credit(int $companyId, array $customer): array
    {
        $s = db()->prepare("SELECT COALESCE(SUM(amount - paid_amount), 0) AS open, COALESCE(SUM(CASE WHEN due_date < ? THEN amount - paid_amount END), 0) AS overdue
            FROM receivables WHERE company_id = ? AND customer_id = ? AND status = 'open'");
        $s->execute([today(), $companyId, $customer['id']]);
        $r = $s->fetch();
        $o = db()->prepare("SELECT COALESCE(SUM(subtotal - dp_amount), 0) FROM sales_orders WHERE company_id = ? AND customer_id = ? AND status = 'open'");
        $o->execute([$companyId, $customer['id']]);
        $orders = (float) $o->fetchColumn();
        $limit = (float) $customer['credit_limit'];
        return ['limit' => $limit, 'open' => (float) $r['open'], 'overdue' => (float) $r['overdue'], 'orders' => $orders,
            'remaining' => $limit > 0 ? $limit - (float) $r['open'] - $orders : null];
    }

    public static function orders(int $companyId, int $customerId): array
    {
        $s = db()->prepare("SELECT o.id, o.order_no, o.created_at, o.due_date, o.ready_at, o.status, o.subtotal, o.channel, b.name AS branch_name, s.sale_no
            FROM sales_orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN sales s ON s.id = o.sale_id
            WHERE o.company_id = ? AND o.customer_id = ? ORDER BY o.id DESC LIMIT 50");
        $s->execute([$companyId, $customerId]);
        return $s->fetchAll();
    }

    /** Kirim keranjang sebagai pesanan. Ditolak bila ada tagihan lewat jatuh tempo atau melebihi sisa limit kredit. */
    public static function placeOrder(int $companyId, array $customer, array $cart, int $branchId, string $due, string $note): array
    {
        $stores = self::stores($companyId);
        if (!isset($stores[$branchId])) {
            throw new PosError('Pilih cabang pengambilan.');
        }
        if (!$cart) {
            throw new PosError('Keranjang masih kosong.');
        }
        if ($due !== '' && $due < today()) {
            throw new PosError('Tanggal ambil tidak boleh sebelum hari ini.');
        }
        $credit = self::credit($companyId, $customer);
        if ($credit['overdue'] > 0 && Settings::get($companyId, 'portal_block_overdue') === '1') {
            throw new PosError('Ada tagihan lewat jatuh tempo sebesar ' . rp($credit['overdue']) . '. Lunasi dulu atau hubungi toko.');
        }
        $owner = (int) Settings::get($companyId, 'portal_owner');
        $user = $owner ? Auth::profile($owner, $branchId) : null;
        if (!$user || $user['company_id'] === null || (int) $user['company_id'] !== $companyId) {
            throw new PosError('Portal belum siap menerima pesanan. Hubungi toko.');
        }
        $lines = [];
        $estimate = 0.0;
        foreach ($cart as $vid => $qty) {
            $s = db()->prepare('SELECT v.id, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1 AND p.is_active = 1');
            $s->execute([(int) $vid, $companyId]);
            $v = $s->fetch();
            if (!$v || $v['sell_mode'] === 'service') {
                continue;
            }
            $lines[] = ['variant_id' => (int) $v['id'], 'uom' => $v['sell_mode'] === 'length' ? 'm' : 'pcs', 'qty' => (string) $qty];
            $estimate += (float) self::price($companyId, $customer, $branchId, (int) $v['id'], (string) $qty) * (float) $qty;
        }
        if (!$lines) {
            throw new PosError('Barang di keranjang sudah tidak tersedia.');
        }
        if ($credit['remaining'] !== null && $estimate > $credit['remaining'] + 0.5) {
            throw new PosError('Pesanan ' . rp($estimate) . ' melebihi sisa limit kredit ' . rp(max(0, $credit['remaining'])) . '. Hubungi toko untuk menambah limit.');
        }
        $r = Sales::createOrder($user, Company::findBranch($companyId, $branchId), null, [
            'customer_id' => (int) $customer['id'], 'due_date' => $due, 'dp_amount' => '0',
            'note' => mb_substr('Portal pelanggan' . (trim($note) !== '' ? ' · ' . trim($note) : ''), 0, 255), 'lines' => $lines,
        ]);
        db()->prepare("UPDATE sales_orders SET channel = 'portal' WHERE id = ?")->execute([$r['order_id']]);
        Audit::log('sales.order_created', $companyId, (int) $user['id'], 'order', (string) $r['order_id'], ['order_no' => $r['order_no'], 'channel' => 'portal', 'customer_id' => (int) $customer['id']]);
        Notifications::notify($companyId, Notifications::locationAdmins($branchId), 'approval', "Pesanan portal {$r['order_no']}", $customer['name'] . ' · siapkan barang', '/app/sales/orders/' . $r['order_id'], 'portal:' . $r['order_id']);
        return $r;
    }
}
