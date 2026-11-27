<?php
declare(strict_types=1);

/**
 * Rekening koran piutang pelanggan (tagihan, pembayaran, saldo berjalan, umur piutang), tautan publik bertanda tangan,
 * dan pengingat jatuh tempo otomatis (email; WhatsApp bila gateway diatur) dari cron harian.
 * Tahap pengingat: H-n sebelum jatuh tempo (ar_reminder_days_before), hari jatuh tempo, lalu lewat 7, 14, dan 30 hari.
 */
final class Statements
{
    public const STAGES = ['before' => 'Akan jatuh tempo', 'due' => 'Jatuh tempo hari ini', 'late7' => 'Lewat 7 hari', 'late14' => 'Lewat 14 hari', 'late30' => 'Lewat 30 hari'];

    public static function signature(int $customerId): string
    {
        return substr(hash_hmac('sha256', "statement:$customerId", (string) config('app_key')), 0, 20);
    }

    public static function publicUrl(int $customerId): string
    {
        return rtrim((string) config('base_url'), '/') . "/tagihan/$customerId-" . self::signature($customerId);
    }

    /** @return array{customer:array, opening:string, lines:list<array>, closing:string, open:list<array>, aging:array} */
    public static function build(int $companyId, int $customerId, string $from, string $to): ?array
    {
        $c = Customers::find($companyId, $customerId);
        if (!$c) {
            return null;
        }
        $end = date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00';
        $start = $from . ' 00:00:00';
        $one = function (string $sql, array $p): string {
            $s = db()->prepare($sql);
            $s->execute($p);
            return (string) $s->fetchColumn();
        };
        $inv = "SELECT COALESCE(SUM(r.amount), 0) FROM receivables r WHERE r.company_id = ? AND r.customer_id = ? AND r.status <> 'void' AND r.created_at < ?";
        $pay = 'SELECT COALESCE(SUM(amount), 0) FROM customer_receipts WHERE company_id = ? AND customer_id = ? AND created_at < ?';
        $opening = bcsub($one($inv, [$companyId, $customerId, $start]), $one($pay, [$companyId, $customerId, $start]), 2);
        $s = db()->prepare("SELECT r.created_at AS at, 'invoice' AS kind, s.sale_no AS ref, r.due_date, r.amount AS debit, 0 AS credit, b.code AS branch
            FROM receivables r JOIN sales s ON s.id = r.sale_id JOIN branches b ON b.id = r.branch_id
            WHERE r.company_id = ? AND r.customer_id = ? AND r.status <> 'void' AND r.created_at >= ? AND r.created_at < ?
            UNION ALL SELECT cr.created_at, 'payment', cr.receipt_no, NULL, 0, cr.amount, cr.method FROM customer_receipts cr
            WHERE cr.company_id = ? AND cr.customer_id = ? AND cr.created_at >= ? AND cr.created_at < ? ORDER BY at, kind DESC");
        $s->execute([$companyId, $customerId, $start, $end, $companyId, $customerId, $start, $end]);
        $bal = $opening;
        $lines = [];
        foreach ($s->fetchAll() as $l) {
            $bal = bcadd(bcsub($bal, (string) $l['credit'], 2), (string) $l['debit'], 2);
            $lines[] = $l + ['balance' => $bal];
        }
        $s = db()->prepare("SELECT r.id, r.due_date, r.amount, r.paid_amount, r.amount - r.paid_amount AS open_amount, s.sale_no, DATEDIFF(?, r.due_date) AS late
            FROM receivables r JOIN sales s ON s.id = r.sale_id WHERE r.company_id = ? AND r.customer_id = ? AND r.status = 'open' ORDER BY r.due_date, r.id");
        $s->execute([today(), $companyId, $customerId]);
        $open = $s->fetchAll();
        $aging = ['current' => '0', 'd30' => '0', 'd60' => '0', 'd90' => '0'];
        foreach ($open as $o) {
            $k = $o['late'] <= 0 ? 'current' : ($o['late'] <= 30 ? 'd30' : ($o['late'] <= 60 ? 'd60' : 'd90'));
            $aging[$k] = bcadd($aging[$k], (string) $o['open_amount'], 2);
        }
        return ['customer' => $c, 'from' => $from, 'to' => $to, 'opening' => $opening, 'lines' => $lines, 'closing' => $bal, 'open' => $open, 'aging' => $aging,
            'outstanding' => array_reduce($open, fn ($x, $o) => bcadd($x, (string) $o['open_amount'], 2), '0')];
    }

    /** Pesan ringkas untuk WhatsApp/email. */
    public static function message(array $customer, array $open, string $company): string
    {
        $total = array_reduce($open, fn ($x, $o) => bcadd($x, (string) $o['open_amount'], 2), '0');
        $lines = array_map(fn ($o) => '- ' . $o['sale_no'] . ': Rp ' . Num::format((string) $o['open_amount']) . ' (jatuh tempo ' . format_date($o['due_date']) . ')', array_slice($open, 0, 10));
        return "Yth. {$customer['name']},\n\nBerikut tagihan Anda di $company:\n" . implode("\n", $lines) . "\nTotal: Rp " . Num::format($total)
            . "\n\nRincian: " . self::publicUrl((int) $customer['id']) . "\nAbaikan pesan ini bila sudah membayar. Terima kasih.";
    }

    /** Kirim rekening koran ke email pelanggan. */
    public static function email(int $companyId, int $customerId): bool
    {
        $c = Customers::find($companyId, $customerId);
        if (!$c || !$c['email']) {
            throw new PosError('Pelanggan belum punya alamat email.');
        }
        $b = self::build($companyId, $customerId, date('Y-m-01', clock()), today());
        $company = self::companyName($companyId);
        $text = self::message($c, $b['open'], $company);
        return Mailer::send($c['email'], "Tagihan $company", $text, nl2br(e($text)));
    }

    public static function companyName(int $companyId): string
    {
        $s = db()->prepare('SELECT name FROM companies WHERE id = ?');
        $s->execute([$companyId]);
        return (string) $s->fetchColumn();
    }

    /** Tahap pengingat yang berlaku hari ini untuk sebuah tagihan, atau null. */
    public static function stageFor(string $due, int $daysBefore): ?string
    {
        $late = (int) floor((strtotime(today()) - strtotime($due)) / 86400);
        return match (true) {
            $daysBefore > 0 && $late === -$daysBefore => 'before',
            $late === 0 => 'due',
            $late === 7 => 'late7',
            $late === 14 => 'late14',
            $late === 30 => 'late30',
            default => null,
        };
    }

    /** Cron: kirim pengingat per pelanggan (satu pesan berisi semua tagihan terbukanya). @return int pesan terkirim */
    public static function remind(int $companyId): int
    {
        if (Settings::get($companyId, 'ar_reminder_enabled') !== '1') {
            return 0;
        }
        $before = (int) Settings::get($companyId, 'ar_reminder_days_before');
        $s = db()->prepare("SELECT r.id, r.customer_id, r.due_date FROM receivables r JOIN customers c ON c.id = r.customer_id
            WHERE r.company_id = ? AND r.status = 'open' AND c.is_active = 1 AND r.due_date BETWEEN ? AND ?");
        $s->execute([$companyId, date('Y-m-d', clock() - 30 * 86400), date('Y-m-d', clock() + max(0, $before) * 86400)]);
        $due = [];
        foreach ($s->fetchAll() as $r) {
            if ($stage = self::stageFor($r['due_date'], $before)) {
                $due[(int) $r['customer_id']][] = [(int) $r['id'], $stage];
            }
        }
        $company = self::companyName($companyId);
        $sent = 0;
        foreach ($due as $customerId => $items) {
            $c = Customers::find($companyId, $customerId);
            $b = self::build($companyId, $customerId, date('Y-m-01', clock()), today());
            $text = self::message($c, $b['open'], $company);
            $channels = [];
            if ($c['email']) {
                $channels['email'] = fn () => Mailer::send($c['email'], "Pengingat tagihan $company", $text, nl2br(e($text)));
            }
            if ($c['phone'] && Messaging::wants($companyId, 'reminder')) {
                $channels['wa'] = fn () => Messaging::send($companyId, (string) $c['phone'], $text, 'reminder');
            }
            foreach ($channels as $ch => $send) {
                // Hanya tahap yang belum pernah dikirim lewat kanal ini.
                $fresh = array_filter($items, function ($it) use ($ch) {
                    $q = db()->prepare('SELECT 1 FROM receivable_reminders WHERE receivable_id = ? AND stage = ? AND channel = ?');
                    $q->execute([$it[0], $it[1], $ch]);
                    return !$q->fetchColumn();
                });
                if (!$fresh || !$send()) {
                    continue;
                }
                $ins = db()->prepare('INSERT IGNORE INTO receivable_reminders (company_id, receivable_id, customer_id, stage, channel, sent_at) VALUES (?, ?, ?, ?, ?, ?)');
                foreach ($fresh as [$rid, $stage]) {
                    $ins->execute([$companyId, $rid, $customerId, $stage, $ch, now()]);
                }
                $sent++;
            }
        }
        return $sent;
    }

    public static function lastReminders(int $companyId, int $customerId): array
    {
        $s = db()->prepare('SELECT rr.stage, rr.channel, rr.sent_at, s.sale_no FROM receivable_reminders rr JOIN receivables r ON r.id = rr.receivable_id JOIN sales s ON s.id = r.sale_id
            WHERE rr.company_id = ? AND rr.customer_id = ? ORDER BY rr.id DESC LIMIT 10');
        $s->execute([$companyId, $customerId]);
        return $s->fetchAll();
    }
}
