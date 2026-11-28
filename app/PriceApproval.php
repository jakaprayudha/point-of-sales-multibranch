<?php
declare(strict_types=1);

/**
 * Persetujuan perubahan harga (maker–checker). Bila "price_approval_pct" diisi, perubahan harga jual atau harga roll
 * varian yang sudah ada lebih dari batas itu (naik atau turun) tidak langsung berlaku: dicatat sebagai permintaan dan
 * menunggu persetujuan pengguna lain yang berhak mengelola Approval Settings. Pengaju tidak bisa menyetujui sendiri.
 */
final class PriceApproval
{
    public const FIELDS = ['price' => 'Harga jual', 'roll_price' => 'Harga roll utuh'];

    public static function limit(int $companyId): ?float
    {
        $v = Settings::get($companyId, 'price_approval_pct');
        return $v === '' ? null : (float) $v;
    }

    /** Apakah perubahan $old → $new perlu persetujuan. Harga baru dari kosong, atau varian baru, tidak perlu. */
    public static function needs(int $companyId, ?string $old, ?string $new): bool
    {
        $limit = self::limit($companyId);
        if ($limit === null || $old === null || $new === null || bccomp($old, '0', 2) <= 0 || bccomp($old, $new, 2) === 0) {
            return false;
        }
        return abs((float) $new - (float) $old) / (float) $old * 100 > $limit + 1e-9;
    }

    /** Catat permintaan; permintaan lama yang masih menunggu untuk varian+kolom yang sama digantikan. */
    public static function request(int $companyId, int $variantId, string $field, ?string $old, ?string $new, int $userId, string $reason = ''): int
    {
        $pdo = db();
        $pdo->prepare("UPDATE price_change_requests SET status = 'superseded', decided_at = ? WHERE company_id = ? AND variant_id = ? AND field = ? AND status = 'pending'")
            ->execute([now(), $companyId, $variantId, $field]);
        $pdo->prepare('INSERT INTO price_change_requests (company_id, variant_id, field, old_price, new_price, reason, requested_by, requested_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $variantId, $field, $old, $new, mb_substr(trim($reason), 0, 255) ?: null, $userId, now()]);
        $id = (int) $pdo->lastInsertId();
        $sku = (string) $pdo->query('SELECT sku FROM product_variants WHERE id = ' . $variantId)->fetchColumn();
        Audit::log('catalog.price_requested', $companyId, $userId, 'variant', (string) $variantId, ['sku' => $sku, 'field' => $field, 'from' => $old, 'to' => $new, 'request' => $id]);
        return $id;
    }

    public static function pending(int $companyId): array
    {
        $s = db()->prepare("SELECT r.*, v.sku, v.product_id, v.color_name, p.name AS product_name, u.name AS user_name
            FROM price_change_requests r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN users u ON u.id = r.requested_by
            WHERE r.company_id = ? AND r.status = 'pending' ORDER BY r.requested_at");
        try {
            $s->execute([$companyId]);
        } catch (PDOException) {
            return [];
        }
        return $s->fetchAll();
    }

    public static function forVariants(int $companyId, array $variantIds): array
    {
        if (!$variantIds) {
            return [];
        }
        [$in, $ids] = Reports::in($variantIds);
        $s = db()->prepare("SELECT variant_id, field, new_price, requested_at FROM price_change_requests WHERE company_id = ? AND status = 'pending' AND variant_id IN ($in)");
        $s->execute(array_merge([$companyId], $ids));
        $out = [];
        foreach ($s->fetchAll() as $r) {
            $out[(int) $r['variant_id']][$r['field']] = $r;
        }
        return $out;
    }

    /** Setujui atau tolak. Disetujui: harga berlaku sekarang dan tercatat di riwayat harga (audit). */
    public static function decide(array $user, int $id, bool $approve, string $note): array
    {
        $companyId = (int) $user['company_id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $s = $pdo->prepare("SELECT r.*, v.sku, v.price AS cur_price, v.roll_price AS cur_roll FROM price_change_requests r JOIN product_variants v ON v.id = r.variant_id
                WHERE r.id = ? AND r.company_id = ? FOR UPDATE");
            $s->execute([$id, $companyId]);
            $r = $s->fetch();
            if (!$r || $r['status'] !== 'pending') {
                throw new PosError('Permintaan tidak ditemukan atau sudah diputuskan.');
            }
            if ((int) $r['requested_by'] === (int) $user['id']) {
                throw new PosError('Perubahan harga harus disetujui pengguna lain, bukan pengaju.');
            }
            if (!$approve && mb_strlen(trim($note)) < 3) {
                throw new PosError('Tulis alasan penolakan.');
            }
            if ($approve) {
                $col = $r['field'] === 'roll_price' ? 'roll_price' : 'price';
                $pdo->prepare("UPDATE product_variants SET $col = ?, updated_at = ? WHERE id = ?")->execute([$r['new_price'], now(), $r['variant_id']]);
            }
            $pdo->prepare('UPDATE price_change_requests SET status = ?, decided_by = ?, decided_at = ?, decision_note = ? WHERE id = ?')
                ->execute([$approve ? 'approved' : 'rejected', $user['id'], now(), mb_substr(trim($note), 0, 255) ?: null, $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        Audit::log($approve ? 'catalog.price_approved' : 'catalog.price_rejected', $companyId, (int) $user['id'], 'variant', (string) $r['variant_id'],
            ['sku' => $r['sku'], 'field' => $r['field'], 'from' => $r['old_price'], 'to' => $r['new_price'], 'request' => $id, 'note' => trim($note)]);
        return $r;
    }
}
