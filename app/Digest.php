<?php
declare(strict_types=1);

/**
 * Ringkasan harian untuk pemilik: penjualan, margin, biaya, laba operasional, kas, dan tutup harian per cabang
 * untuk satu tanggal (bawaan: kemarin), plus hal yang perlu perhatian. Dikirim cron pagi lewat email/WhatsApp.
 * digest_enabled, digest_emails (dipisah koma), digest_whatsapp (nomor, dipisah koma), digest_last (tanggal terakhir terkirim).
 */
final class Digest
{
    public static function build(int $companyId, string $date): array
    {
        $from = $date . ' 00:00:00';
        $to = date('Y-m-d', strtotime($date) + 86400) . ' 00:00:00';
        $wk = fn (string $d) => date('Y-m-d H:i:s', strtotime($d) - 7 * 86400);
        $stmt = db()->prepare("SELECT b.id, b.code, b.name,
                (SELECT COUNT(*) FROM sales s WHERE s.branch_id = b.id AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ?) AS trx,
                (SELECT COALESCE(SUM(s.total), 0) FROM sales s WHERE s.branch_id = b.id AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ?) AS net,
                (SELECT COALESCE(SUM(s.total), 0) FROM sales s WHERE s.branch_id = b.id AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ?) AS net_lw,
                (SELECT COALESCE(SUM(l.base_qty * l.unit_cost), 0) FROM sale_lines l JOIN sales s ON s.id = l.sale_id WHERE s.branch_id = b.id AND s.status = 'completed'
                    AND s.created_at >= ? AND s.created_at < ? AND l.unit_cost IS NOT NULL) AS cogs,
                (SELECT COALESCE(SUM(r.refund_amount), 0) FROM sales_returns r WHERE r.branch_id = b.id AND r.created_at >= ? AND r.created_at < ?) AS returns,
                (SELECT COALESCE(SUM(e.amount), 0) FROM expenses e WHERE e.branch_id = b.id AND e.expense_date = ? AND e.voided_at IS NULL) AS expenses,
                (SELECT COALESCE(SUM(sh.difference), 0) FROM cashier_shifts sh WHERE sh.branch_id = b.id AND sh.status = 'closed' AND sh.opened_at >= ? AND sh.opened_at < ?) AS cash_diff,
                (SELECT COUNT(*) FROM daily_closings c WHERE c.branch_id = b.id AND c.closing_date = ?) AS closed
            FROM branches b WHERE b.company_id = ? AND b.type = 'branch' AND b.is_active = 1 ORDER BY b.name");
        $stmt->execute([$from, $to, $from, $to, $wk($from), $wk($to), $from, $to, $from, $to, $date, $from, $to, $date, $companyId]);
        $rows = [];
        $tot = ['trx' => 0, 'net' => '0', 'net_lw' => '0', 'gross' => '0', 'expenses' => '0', 'profit' => '0', 'cash_diff' => '0'];
        foreach ($stmt->fetchAll() as $r) {
            $gross = bcsub(bcsub((string) $r['net'], (string) $r['returns'], 2), (string) $r['cogs'], 2);
            $profit = bcsub($gross, (string) $r['expenses'], 2);
            $rows[] = $r + ['gross' => $gross, 'profit' => $profit, 'growth' => (float) $r['net_lw'] > 0 ? round(100 * ((float) $r['net'] - (float) $r['net_lw']) / (float) $r['net_lw'], 1) : null];
            $tot['trx'] += (int) $r['trx'];
            foreach (['net', 'net_lw', 'expenses', 'cash_diff'] as $k) {
                $tot[$k] = bcadd($tot[$k], (string) $r[$k], 2);
            }
            $tot['gross'] = bcadd($tot['gross'], $gross, 2);
            $tot['profit'] = bcadd($tot['profit'], $profit, 2);
        }
        $stmt = db()->prepare("SELECT COALESCE(SUM(amount - paid_amount), 0) FROM receivables WHERE company_id = ? AND status = 'open' AND due_date < ?");
        $stmt->execute([$companyId, today()]);
        $overdue = (string) $stmt->fetchColumn();
        $stock = Stock::overview($companyId, array_map(fn ($b) => (int) $b, db()->query('SELECT id FROM branches WHERE company_id = ' . $companyId . ' AND is_active = 1')->fetchAll(PDO::FETCH_COLUMN)), [])['kpi'];
        return ['date' => $date, 'rows' => $rows, 'total' => $tot, 'growth' => (float) $tot['net_lw'] > 0 ? round(100 * ((float) $tot['net'] - (float) $tot['net_lw']) / (float) $tot['net_lw'], 1) : null,
            'not_closed' => array_values(array_filter($rows, fn ($r) => (int) $r['trx'] > 0 && !(int) $r['closed'])), 'overdue' => $overdue,
            'low' => (int) $stock['low'], 'out' => (int) $stock['out'], 'approvals' => Approvals::count($companyId)];
    }

    /** Versi teks (WhatsApp) ringkas. */
    public static function text(array $d, string $company): string
    {
        $pct = fn (?float $g) => $g === null ? '' : ' (' . ($g >= 0 ? '+' : '') . str_replace('.', ',', (string) $g) . '% vs minggu lalu)';
        $out = "Ringkasan $company · " . format_date($d['date']) . "\nPenjualan: Rp " . Num::format($d['total']['net']) . $pct($d['growth']) . " · {$d['total']['trx']} trx\n"
            . 'Laba kotor: Rp ' . Num::format($d['total']['gross']) . "\nBiaya: Rp " . Num::format($d['total']['expenses']) . "\nLaba operasional: Rp " . Num::format($d['total']['profit']) . "\n";
        foreach ($d['rows'] as $r) {
            $out .= "- {$r['name']}: Rp " . Num::format((string) $r['net']) . ((int) $r['trx'] > 0 && !(int) $r['closed'] ? ' (belum tutup)' : '') . "\n";
        }
        if ($d['not_closed']) {
            $out .= 'Belum kirim tutup harian: ' . implode(', ', array_column($d['not_closed'], 'name')) . "\n";
        }
        $out .= 'Piutang lewat jatuh tempo: Rp ' . Num::format($d['overdue']) . " · stok menipis {$d['low']}, habis {$d['out']} · menunggu persetujuan {$d['approvals']}";
        return $out;
    }

    /** Cron: kirim ringkasan kemarin sekali per hari. @return int penerima */
    public static function send(int $companyId, bool $force = false): int
    {
        if (Settings::get($companyId, 'digest_enabled') !== '1') {
            return 0;
        }
        $date = date('Y-m-d', clock() - 86400);
        if (!$force && Settings::get($companyId, 'digest_last') === $date) {
            return 0;
        }
        $d = self::build($companyId, $date);
        $company = Statements::companyName($companyId);
        $text = self::text($d, $company);
        $n = 0;
        foreach (array_filter(array_map('trim', explode(',', Settings::get($companyId, 'digest_emails')))) as $em) {
            if (filter_var($em, FILTER_VALIDATE_EMAIL) && Mailer::send($em, "Ringkasan harian $company · " . format_date($date), $text, nl2br(e($text)))) {
                $n++;
            }
        }
        foreach (array_filter(array_map('trim', explode(',', Settings::get($companyId, 'digest_whatsapp')))) as $ph) {
            if (Messaging::send($companyId, $ph, $text, 'digest')) {
                $n++;
            }
        }
        $s = db()->prepare("INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES (?, 'digest_last', ?, NULL, ?)
            ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)");
        $s->execute([$companyId, $date, now()]);
        return $n;
    }
}
