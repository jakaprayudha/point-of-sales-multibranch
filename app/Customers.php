<?php
declare(strict_types=1);

/** Pelanggan dan kelompok pelanggan (PRD bab 10). POS tetap mendukung pelanggan umum tanpa profil. */
final class Customers
{
    public const TYPES = ['retail' => 'Retail', 'wholesale' => 'Grosir', 'reseller' => 'Reseller'];

    public static function list(int $companyId, array $f): array
    {
        $where = 'c.company_id = ?';
        $params = [$companyId];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where .= ' AND (c.name LIKE ? OR c.code LIKE ? OR c.phone LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if (isset(self::TYPES[$f['type'] ?? ''])) {
            $where .= ' AND c.type = ?';
            $params[] = $f['type'];
        }
        if ((int) ($f['group'] ?? 0) > 0) {
            $where .= ' AND c.group_id = ?';
            $params[] = (int) $f['group'];
        }
        if (($f['status'] ?? '') === 'inactive') {
            $where .= ' AND c.is_active = 0';
        } elseif (($f['status'] ?? '') === 'credit') {
            $where .= " AND EXISTS (SELECT 1 FROM receivables r WHERE r.customer_id = c.id AND r.status = 'open')";
        }
        $stmt = db()->prepare("SELECT c.*, g.name AS group_name,
                (SELECT COALESCE(SUM(amount - paid_amount), 0) FROM receivables r WHERE r.customer_id = c.id AND r.status = 'open') AS outstanding,
                (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id AND s.status = 'completed') AS trx,
                (SELECT COALESCE(SUM(total), 0) FROM sales s WHERE s.customer_id = c.id AND s.status = 'completed') AS spent,
                (SELECT MAX(created_at) FROM sales s WHERE s.customer_id = c.id AND s.status = 'completed') AS last_purchase
            FROM customers c LEFT JOIN customer_groups g ON g.id = c.group_id WHERE $where ORDER BY c.is_active DESC, c.name LIMIT 500");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function find(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare("SELECT c.*, g.name AS group_name, g.discount_pct AS group_discount,
                (SELECT COALESCE(SUM(amount - paid_amount), 0) FROM receivables r WHERE r.customer_id = c.id AND r.status = 'open') AS outstanding
            FROM customers c LEFT JOIN customer_groups g ON g.id = c.group_id WHERE c.id = ? AND c.company_id = ?");
        $stmt->execute([$id, $companyId]);
        return $stmt->fetch() ?: null;
    }

    /** Kode otomatis CUST-00001. */
    public static function nextCode(int $companyId): string
    {
        db()->prepare("INSERT INTO document_sequences (company_id, doc_type, scope_key, last_no) VALUES (?, 'CUST', '-', LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)")->execute([$companyId]);
        return sprintf('CUST-%05d', (int) db()->lastInsertId());
    }

    public static function validate(int $companyId, array $d, ?int $exceptId): array
    {
        $e = [];
        if ($d['code'] !== '' && !preg_match('/^[A-Z0-9][A-Z0-9-]{1,29}$/D', $d['code'])) {
            $e['code'] = 'Kode 2–30 karakter: huruf besar, angka, atau tanda hubung. Kosongkan untuk dibuat otomatis.';
        } elseif ($d['code'] !== '') {
            $s = db()->prepare('SELECT 1 FROM customers WHERE company_id = ? AND code = ? AND id <> ?');
            $s->execute([$companyId, $d['code'], $exceptId ?? 0]);
            if ($s->fetchColumn()) {
                $e['code'] = 'Kode pelanggan sudah dipakai.';
            }
        }
        if ($d['name'] === '' || mb_strlen($d['name']) > 120) {
            $e['name'] = 'Nama pelanggan wajib diisi, maksimal 120 karakter.';
        }
        if (!isset(self::TYPES[$d['type']])) {
            $e['type'] = 'Pilih jenis pelanggan.';
        }
        if ($d['group_id'] !== '' && !self::findGroup($companyId, (int) $d['group_id'])) {
            $e['group_id'] = 'Kelompok tidak ditemukan.';
        }
        if ($d['phone'] !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $d['phone'])) {
            $e['phone'] = 'Nomor telepon tidak valid.';
        }
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $e['email'] = 'Email tidak valid.';
        }
        if (Num::parse(str_replace('.', '', $d['credit_limit']) ?: '0', 2) === null) {
            $e['credit_limit'] = 'Isi angka rupiah, 0 bila tidak boleh tempo.';
        }
        if (!preg_match('/^\d{1,3}$/D', $d['payment_terms'])) {
            $e['payment_terms'] = 'Isi 0–999 hari.';
        }
        $bd = (string) ($d['birth_date'] ?? '');
        if ($bd !== '') {
            $dt = DateTime::createFromFormat('!Y-m-d', $bd);
            if (!$dt || $dt->format('Y-m-d') !== $bd || $bd > today() || $bd < '1900-01-01') {
                $e['birth_date'] = 'Tanggal lahir tidak valid.';
            }
        }
        foreach (['address' => 255, 'tax_id' => 40, 'note' => 255] as $k => $max) {
            if (mb_strlen($d[$k]) > $max) {
                $e[$k] = "Maksimal $max karakter.";
            }
        }
        return $e;
    }

    public static function save(int $companyId, ?int $id, array $d, int $userId): int
    {
        $code = $d['code'] !== '' ? $d['code'] : ($id === null ? self::nextCode($companyId) : null);
        $vals = [$d['name'], $d['type'], $d['group_id'] !== '' ? (int) $d['group_id'] : null, $d['phone'] ?: null, $d['email'] ?: null,
            $d['address'] ?: null, $d['tax_id'] ?: null, Num::parse(str_replace('.', '', $d['credit_limit']) ?: '0', 2), (int) $d['payment_terms'], $d['note'] ?: null];
        // Tanggal lahir (program loyalitas) hanya diubah bila dikirim.
        $hasBd = array_key_exists('birth_date', $d);
        $bd = $hasBd && $d['birth_date'] !== '' ? $d['birth_date'] : null;
        if ($id === null) {
            db()->prepare('INSERT INTO customers (company_id, code, name, type, group_id, phone, email, address, tax_id, credit_limit, payment_terms, note, birth_date, is_active, created_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)')
                ->execute(array_merge([$companyId, $code], $vals, [$bd, $userId, now(), now()]));
            return (int) db()->lastInsertId();
        }
        db()->prepare('UPDATE customers SET ' . ($code !== null ? 'code = ?, ' : '') . 'name = ?, type = ?, group_id = ?, phone = ?, email = ?, address = ?, tax_id = ?, credit_limit = ?,
                payment_terms = ?, note = ?, ' . ($hasBd ? 'birth_date = ?, ' : '') . 'updated_at = ? WHERE id = ? AND company_id = ?')
            ->execute(array_merge($code !== null ? [$code] : [], $vals, $hasBd ? [$bd] : [], [now(), $id, $companyId]));
        return $id;
    }

    /** Pencarian cepat di POS (aktif saja). */
    public static function search(int $companyId, string $q): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $stmt = db()->prepare("SELECT c.id, c.code, c.name, c.phone, c.type, c.group_id, c.credit_limit, c.payment_terms, c.points_balance, c.credit_balance, g.name AS group_name,
                (SELECT COALESCE(SUM(amount - paid_amount), 0) FROM receivables r WHERE r.customer_id = c.id AND r.status = 'open') AS outstanding
            FROM customers c LEFT JOIN customer_groups g ON g.id = c.group_id
            WHERE c.company_id = ? AND c.is_active = 1 AND (c.name LIKE ? OR c.code = ? OR c.phone LIKE ?) ORDER BY c.name LIMIT 10");
        $stmt->execute([$companyId, $like, strtoupper($q), $like]);
        $loyalty = Loyalty::enabled($companyId);
        return array_map(function ($c) use ($companyId, $loyalty) {
            $out = [
                'id' => (int) $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'phone' => $c['phone'], 'type' => self::TYPES[$c['type']] ?? $c['type'],
                'group_id' => $c['group_id'] !== null ? (int) $c['group_id'] : null, 'group' => $c['group_name'],
                'credit_limit' => (int) $c['credit_limit'], 'outstanding' => (int) $c['outstanding'],
                'credit_available' => max(0, (int) $c['credit_limit'] - (int) $c['outstanding']), 'terms' => (int) $c['payment_terms'],
                'saldo' => (int) $c['credit_balance'],
            ];
            if ($loyalty) {
                $sum = Loyalty::summary($companyId, $c);
                $out['loyalty'] = ['points' => $sum['points'], 'tier' => $sum['tier'], 'point_value' => $sum['point_value'], 'min_redeem' => $sum['min_redeem'],
                    'vouchers' => array_map(fn ($v) => ['code' => $v['code'], 'value' => (int) $v['value'], 'ends_on' => $v['ends_on']], Loyalty::vouchersFor($companyId, (int) $c['id']))];
            }
            return $out;
        }, $stmt->fetchAll());
    }

    public static function history(int $companyId, int $customerId): array
    {
        $stmt = db()->prepare("SELECT s.id, s.sale_no, s.created_at, s.total, s.status, b.code AS branch_code,
                (SELECT GROUP_CONCAT(DISTINCT p.method) FROM payments p WHERE p.sale_id = s.id) AS methods
            FROM sales s JOIN branches b ON b.id = s.branch_id WHERE s.company_id = ? AND s.customer_id = ? ORDER BY s.id DESC LIMIT 50");
        $stmt->execute([$companyId, $customerId]);
        return $stmt->fetchAll();
    }

    // ------------------------------------------------------------------ Kelompok

    public static function groups(int $companyId): array
    {
        $stmt = db()->prepare('SELECT g.*, (SELECT COUNT(*) FROM customers c WHERE c.group_id = g.id) AS members,
                (SELECT COUNT(*) FROM price_lists pl WHERE pl.customer_group_id = g.id AND pl.is_active = 1) AS price_lists
            FROM customer_groups g WHERE g.company_id = ? ORDER BY g.is_active DESC, g.name');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function findGroup(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM customer_groups WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        return $stmt->fetch() ?: null;
    }

    public static function saveGroup(int $companyId, ?int $id, string $name, string $description, string $discount): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new PosError('Nama kelompok wajib diisi, maksimal 80 karakter.');
        }
        $pct = Num::parse(str_replace(',', '.', $discount) ?: '0', 2);
        if ($pct === null || bccomp($pct, '100', 2) >= 0) {
            throw new PosError('Diskon kelompok 0–99%.');
        }
        $s = db()->prepare('SELECT 1 FROM customer_groups WHERE company_id = ? AND name = ? AND id <> ?');
        $s->execute([$companyId, $name, $id ?? 0]);
        if ($s->fetchColumn()) {
            throw new PosError('Nama kelompok sudah dipakai.');
        }
        if ($id === null) {
            db()->prepare('INSERT INTO customer_groups (company_id, name, description, discount_pct, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([$companyId, $name, mb_substr(trim($description), 0, 255) ?: null, $pct, now()]);
            return (int) db()->lastInsertId();
        }
        db()->prepare('UPDATE customer_groups SET name = ?, description = ?, discount_pct = ? WHERE id = ? AND company_id = ?')
            ->execute([$name, mb_substr(trim($description), 0, 255) ?: null, $pct, $id, $companyId]);
        return $id;
    }
}
