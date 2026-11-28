<?php
declare(strict_types=1);

/**
 * Persetujuan dari HP: penyetuju kantor pusat menerima tautan sekali pakai (berlaku 48 jam) lewat email dan WhatsApp
 * untuk menyetujui/menolak PO, void, atau Purchase Request tanpa membuka aplikasi penuh. Token hanya disimpan sebagai hash;
 * keputusan dijalankan atas nama penyetuju itu (hak akses diperiksa ulang) dan semua tautan dokumen itu ikut ditutup.
 */
final class QuickApprove
{
    public const KINDS = ['po' => 'Purchase order', 'void' => 'Void transaksi', 'pr' => 'Purchase request'];
    private const TTL = 48 * 3600;

    public static function enabled(int $companyId): bool
    {
        return Settings::get($companyId, 'quick_approval') === '1';
    }

    public static function url(string $token): string
    {
        return rtrim((string) config('base_url'), '/') . '/setuju/' . $token;
    }

    /** Kirim tautan ke setiap penyetuju. @return int tautan dibuat */
    public static function send(int $companyId, array $userIds, string $kind, int $refId, string $title): int
    {
        if (!self::enabled($companyId) || !$userIds) {
            return 0;
        }
        $n = 0;
        foreach ($userIds as $uid) {
            $u = db()->prepare('SELECT id, name, email, wa_phone FROM users WHERE id = ? AND company_id = ? AND is_active = 1');
            $u->execute([$uid, $companyId]);
            if (!$u = $u->fetch()) {
                continue;
            }
            $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
            db()->prepare('INSERT INTO approval_links (company_id, user_id, kind, ref_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $uid, $kind, $refId, hash('sha256', $token), date('Y-m-d H:i:s', time() + self::TTL), now()]);
            $text = "$title\nSetujui atau tolak dari HP: " . self::url($token) . "\nTautan berlaku 48 jam dan hanya untuk Anda.";
            if ($u['email']) {
                Mailer::send($u['email'], $title, $text, nl2br(e($text)));
            }
            if ($u['wa_phone'] && Messaging::wants($companyId, 'approval')) {
                Messaging::send($companyId, (string) $u['wa_phone'], $text, 'approval');
            }
            $n++;
        }
        return $n;
    }

    /** Tautan yang masih berlaku beserta dokumen dan penyetujunya, atau pesan kenapa tidak berlaku. */
    public static function resolve(string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/D', $token)) {
            return ['error' => 'Tautan tidak valid.'];
        }
        $s = db()->prepare('SELECT * FROM approval_links WHERE token_hash = ?');
        $s->execute([hash('sha256', $token)]);
        $l = $s->fetch();
        if (!$l) {
            return ['error' => 'Tautan tidak valid.'];
        }
        if ($l['used_at']) {
            return ['error' => 'Dokumen ini sudah diputuskan (' . format_datetime($l['used_at']) . ').'];
        }
        if (strtotime($l['expires_at']) < time()) {
            return ['error' => 'Tautan sudah kedaluwarsa. Buka dokumen di aplikasi.'];
        }
        $user = Auth::profile((int) $l['user_id']);
        if (!$user || !$user['is_active'] || $user['scope'] !== 'company') {
            return ['error' => 'Akun penyetuju tidak aktif lagi.'];
        }
        $companyId = (int) $l['company_id'];
        $doc = match ($l['kind']) {
            'po' => Purchasing::findPo($companyId, (int) $l['ref_id'], null),
            'void' => Pos::findSale($companyId, (int) $l['ref_id'], null),
            'pr' => Purchasing::findPr($companyId, (int) $l['ref_id'], null),
            default => null,
        };
        $pending = $doc && match ($l['kind']) {
            'po' => $doc['status'] === 'pending_approval',
            'void' => $doc['status'] === 'completed' && !empty($doc['void_requested_at']),
            'pr' => $doc['status'] === 'submitted',
        };
        if (!$pending) {
            return ['error' => 'Dokumen ini tidak lagi menunggu persetujuan.'];
        }
        return ['link' => $l, 'user' => $user, 'doc' => $doc];
    }

    /** Jalankan keputusan. @return string pesan hasil */
    public static function decide(string $token, bool $approve, string $note): string
    {
        $r = self::resolve($token);
        if (isset($r['error'])) {
            throw new PosError($r['error']);
        }
        ['link' => $l, 'user' => $user, 'doc' => $doc] = $r;
        $companyId = (int) $l['company_id'];
        $uid = (int) $user['id'];
        $msg = '';
        switch ($l['kind']) {
            case 'po':
                if ($approve) {
                    $step = Purchasing::approvePo($user, $doc);
                    Audit::log('purchasing.po_approve', $companyId, $uid, 'purchase_order', (string) $doc['id'], ['po_no' => $doc['po_no'], 'via' => 'quick_link']);
                    $msg = $step === 'first' ? "Persetujuan pertama PO {$doc['po_no']} dicatat; menunggu penyetuju kedua." : "PO {$doc['po_no']} disetujui.";
                } else {
                    Purchasing::cancelPo($user, $doc, $note ?: 'Ditolak dari tautan persetujuan');
                    Audit::log('purchasing.po_cancel', $companyId, $uid, 'purchase_order', (string) $doc['id'], ['po_no' => $doc['po_no'], 'via' => 'quick_link']);
                    $msg = "PO {$doc['po_no']} ditolak dan dibatalkan.";
                }
                break;
            case 'void':
                if ($approve) {
                    Sales::void($user, (int) $doc['id'], (string) $doc['void_request_reason']);
                    Audit::log('sales.void', $companyId, $uid, 'sale', (string) $doc['id'], ['sale_no' => $doc['sale_no'], 'approved_request' => true, 'via' => 'quick_link']);
                    $msg = "Void {$doc['sale_no']} disetujui.";
                } else {
                    Sales::rejectVoid($doc);
                    Audit::log('sales.void_rejected', $companyId, $uid, 'sale', (string) $doc['id'], ['sale_no' => $doc['sale_no'], 'note' => $note, 'via' => 'quick_link']);
                    $msg = "Permintaan void {$doc['sale_no']} ditolak.";
                }
                break;
            case 'pr':
                Purchasing::decidePr($user, $doc, $approve, $note ?: ($approve ? '' : 'Ditolak dari tautan persetujuan'));
                Audit::log($approve ? 'purchasing.pr_approved' : 'purchasing.pr_rejected', $companyId, $uid, 'purchase_request', (string) $doc['id'], ['pr_no' => $doc['pr_no'], 'via' => 'quick_link']);
                $msg = "PR {$doc['pr_no']} " . ($approve ? 'disetujui.' : 'ditolak.');
                break;
        }
        // Persetujuan pertama PO dua tingkat: hanya tautan penyetuju ini yang ditutup; selain itu semua tautan dokumen ditutup.
        $partial = $l['kind'] === 'po' && $approve && str_contains($msg, 'pertama');
        db()->prepare('UPDATE approval_links SET used_at = ?, decision = ? WHERE kind = ? AND ref_id = ? AND used_at IS NULL' . ($partial ? ' AND user_id = ?' : ''))
            ->execute(array_merge([now(), $approve ? 'approve' : 'reject', $l['kind'], $l['ref_id']], $partial ? [$uid] : []));
        return $msg;
    }
}
