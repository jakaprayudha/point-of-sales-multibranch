<?php
declare(strict_types=1);

/**
 * Absensi & jadwal shift karyawan.
 *  - Kios QR di lokasi (/app/attendance/kiosk): kode berganti tiap 30 detik (HMAC app_key), jadi absen hanya bisa
 *    oleh orang yang melihat layar di toko. Karyawan memindai dengan HP yang sudah login → /app/attendance/scan.
 *    Pindaian pertama hari itu = masuk, berikutnya (≥ 5 menit) = pulang.
 *  - Jadwal per tanggal; terlambat = menit setelah jam mulai jadwal (toleransi attendance_grace_min).
 *  - Opsi attendance_require_shift: kasir harus sudah absen masuk sebelum membuka shift.
 *  - Rekap bulanan: hari hadir, jam kerja, terlambat, tidak hadir (dijadwalkan tetapi tidak absen), upah harian,
 *    potongan terlambat, dan komisi (Staff Performance).
 */
final class Attendance
{
    public const WINDOW = 30;

    public static function code(int $branchId, ?int $window = null): string
    {
        $window ??= intdiv(clock(), self::WINDOW);
        return strtoupper(substr(hash_hmac('sha256', "att:$branchId:$window", (string) config('app_key')), 0, 8));
    }

    public static function validCode(int $branchId, string $code): bool
    {
        $w = intdiv(clock(), self::WINDOW);
        $code = strtoupper(trim($code));
        return hash_equals(self::code($branchId, $w), $code) || hash_equals(self::code($branchId, $w - 1), $code);
    }

    public static function scanUrl(int $branchId): string
    {
        return rtrim((string) config('base_url'), '/') . '/app/attendance/scan?b=' . $branchId . '&c=' . self::code($branchId);
    }

    public static function today(int $userId): ?array
    {
        $s = db()->prepare('SELECT a.*, b.name AS branch_name FROM attendance a JOIN branches b ON b.id = a.branch_id WHERE a.user_id = ? AND a.work_date = ?');
        $s->execute([$userId, today()]);
        return $s->fetch() ?: null;
    }

    public static function schedule(int $userId, string $date): ?array
    {
        $s = db()->prepare('SELECT * FROM staff_schedules WHERE user_id = ? AND work_date = ?');
        $s->execute([$userId, $date]);
        return $s->fetch() ?: null;
    }

    private static function lateMinutes(int $companyId, int $userId, string $date, string $clockIn): int
    {
        $sch = self::schedule($userId, $date);
        if (!$sch) {
            return 0;
        }
        $grace = (int) (Settings::get($companyId, 'attendance_grace_min') ?: 0);
        $late = intdiv(strtotime($clockIn) - strtotime("$date {$sch['start_time']}"), 60) - $grace;
        return max(0, $late);
    }

    /** Pindaian QR: masuk atau pulang. @return array{action:string, at:string, late:int} */
    public static function scan(array $user, int $branchId, string $code): array
    {
        if (!isset($user['branches'][$branchId])) {
            throw new PosError('Anda tidak terdaftar di lokasi ini.');
        }
        if (!self::validCode($branchId, $code)) {
            throw new PosError('Kode QR sudah kedaluwarsa. Pindai ulang kode yang tampil di layar.');
        }
        $companyId = (int) $user['company_id'];
        $now = now();
        $cur = self::today((int) $user['id']);
        if (!$cur) {
            $late = self::lateMinutes($companyId, (int) $user['id'], today(), $now);
            db()->prepare("INSERT INTO attendance (company_id, branch_id, user_id, work_date, clock_in, in_method, late_minutes) VALUES (?, ?, ?, ?, ?, 'qr', ?)")
                ->execute([$companyId, $branchId, $user['id'], today(), $now, $late]);
            return ['action' => 'in', 'at' => $now, 'late' => $late];
        }
        if ($cur['clock_out']) {
            throw new PosError('Anda sudah absen pulang hari ini pukul ' . date('H.i', strtotime($cur['clock_out'])) . '.');
        }
        if (strtotime($now) - strtotime($cur['clock_in']) < 300) {
            throw new PosError('Anda sudah absen masuk pukul ' . date('H.i', strtotime($cur['clock_in'])) . '. Pindai lagi saat pulang.');
        }
        db()->prepare("UPDATE attendance SET clock_out = ?, out_method = 'qr' WHERE id = ?")->execute([$now, $cur['id']]);
        return ['action' => 'out', 'at' => $now, 'late' => (int) $cur['late_minutes']];
    }

    /** Koreksi oleh admin lokasi (lupa absen, dsb.). Waktu kosong untuk pulang = belum pulang. */
    public static function manual(array $admin, int $userId, int $branchId, string $date, string $in, string $out, string $note): void
    {
        $companyId = (int) $admin['company_id'];
        $u = db()->prepare('SELECT 1 FROM user_branches ub JOIN users u ON u.id = ub.user_id WHERE ub.user_id = ? AND ub.branch_id = ? AND u.company_id = ?');
        $u->execute([$userId, $branchId, $companyId]);
        if (!$u->fetchColumn() || !isset($admin['branches'][$branchId])) {
            throw new PosError('Karyawan tidak terdaftar di lokasi ini.');
        }
        if (!DateTime::createFromFormat('!Y-m-d', $date) || $date > today()) {
            throw new PosError('Tanggal tidak valid.');
        }
        if (!preg_match('/^\d{2}:\d{2}$/D', $in) || ($out !== '' && (!preg_match('/^\d{2}:\d{2}$/D', $out) || $out <= $in))) {
            throw new PosError('Isi jam masuk (dan jam pulang setelahnya), format JJ:MM.');
        }
        if (mb_strlen(trim($note)) < 3) {
            throw new PosError('Tulis alasan koreksi.');
        }
        $clockIn = "$date $in:00";
        $clockOut = $out !== '' ? "$date $out:00" : null;
        $late = self::lateMinutes($companyId, $userId, $date, $clockIn);
        db()->prepare("INSERT INTO attendance (company_id, branch_id, user_id, work_date, clock_in, clock_out, in_method, out_method, late_minutes, note, edited_by)
            VALUES (?, ?, ?, ?, ?, ?, 'manual', ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE branch_id = VALUES(branch_id), clock_in = VALUES(clock_in), clock_out = VALUES(clock_out), in_method = 'manual',
                out_method = VALUES(out_method), late_minutes = VALUES(late_minutes), note = VALUES(note), edited_by = VALUES(edited_by)")
            ->execute([$companyId, $branchId, $userId, $date, $clockIn, $clockOut, $clockOut ? 'manual' : null, $late, mb_substr(trim($note), 0, 255), $admin['id']]);
    }

    /** Karyawan lokasi (Admin, Kasir, Sales, Admin Gudang). */
    public static function staff(int $companyId, int $branchId): array
    {
        $s = db()->prepare("SELECT DISTINCT u.id, u.name, GROUP_CONCAT(DISTINCT r.name) AS roles FROM user_branches ub JOIN users u ON u.id = ub.user_id
            LEFT JOIN user_roles ur ON ur.user_id = u.id LEFT JOIN roles r ON r.id = ur.role_id
            WHERE ub.branch_id = ? AND u.company_id = ? AND u.is_active = 1 GROUP BY u.id, u.name ORDER BY u.name");
        $s->execute([$branchId, $companyId]);
        return array_column($s->fetchAll(), null, 'id');
    }

    public static function board(int $companyId, int $branchId, string $date): array
    {
        $staff = self::staff($companyId, $branchId);
        $a = db()->prepare('SELECT * FROM attendance WHERE branch_id = ? AND work_date = ?');
        $a->execute([$branchId, $date]);
        $att = array_column($a->fetchAll(), null, 'user_id');
        $sc = db()->prepare('SELECT * FROM staff_schedules WHERE branch_id = ? AND work_date = ?');
        $sc->execute([$branchId, $date]);
        $sch = array_column($sc->fetchAll(), null, 'user_id');
        $out = [];
        foreach ($staff as $uid => $u) {
            $out[] = $u + ['att' => $att[$uid] ?? null, 'schedule' => $sch[$uid] ?? null];
        }
        return $out;
    }

    /** Simpan jadwal satu minggu: $grid[user_id][Y-m-d] = "08:00-16:00" atau "" (libur). */
    public static function saveWeek(array $admin, int $branchId, array $grid): int
    {
        $companyId = (int) $admin['company_id'];
        $staff = self::staff($companyId, $branchId);
        $n = 0;
        $del = db()->prepare('DELETE FROM staff_schedules WHERE user_id = ? AND work_date = ?');
        $ins = db()->prepare('INSERT INTO staff_schedules (company_id, branch_id, user_id, work_date, start_time, end_time, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE branch_id = VALUES(branch_id), start_time = VALUES(start_time), end_time = VALUES(end_time)');
        foreach ($grid as $uid => $days) {
            if (!isset($staff[(int) $uid]) || !is_array($days)) {
                continue;
            }
            foreach ($days as $date => $val) {
                if (!DateTime::createFromFormat('!Y-m-d', (string) $date)) {
                    continue;
                }
                $val = trim((string) $val);
                if ($val === '') {
                    $del->execute([(int) $uid, $date]);
                    continue;
                }
                if (!preg_match('/^(\d{1,2})[.:](\d{2})\s*-\s*(\d{1,2})[.:](\d{2})$/D', $val, $m) || (int) $m[1] > 23 || (int) $m[3] > 23) {
                    throw new PosError("Jadwal {$staff[(int) $uid]['name']} $date: tulis seperti 08:00-16:00.");
                }
                $start = sprintf('%02d:%s:00', $m[1], $m[2]);
                $end = sprintf('%02d:%s:00', $m[3], $m[4]);
                $ins->execute([$companyId, $branchId, (int) $uid, $date, $start, $end, $admin['id'], now()]);
                $n++;
            }
        }
        return $n;
    }

    public static function week(int $branchId, string $monday): array
    {
        $s = db()->prepare('SELECT user_id, work_date, start_time, end_time FROM staff_schedules WHERE branch_id = ? AND work_date BETWEEN ? AND ?');
        $s->execute([$branchId, $monday, date('Y-m-d', strtotime("$monday +6 days"))]);
        $out = [];
        foreach ($s->fetchAll() as $r) {
            $out[(int) $r['user_id']][$r['work_date']] = substr($r['start_time'], 0, 5) . '-' . substr($r['end_time'], 0, 5);
        }
        return $out;
    }

    public static function saveWage(array $admin, int $userId, string $daily, string $penalty): void
    {
        $d = Num::parse(str_replace('.', '', $daily), 0);
        $p = Num::parse(str_replace(['.', ','], ['', '.'], $penalty), 2);
        if ($d === null || $p === null) {
            throw new PosError('Upah harian dan potongan per menit harus angka.');
        }
        db()->prepare('INSERT INTO staff_wages (user_id, company_id, daily_rate, late_penalty_per_minute, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE daily_rate = VALUES(daily_rate), late_penalty_per_minute = VALUES(late_penalty_per_minute), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)')
            ->execute([$userId, $admin['company_id'], $d, $p, $admin['id'], now()]);
    }

    /** Rekap bulanan per karyawan lokasi. */
    public static function recap(int $companyId, int $branchId, string $period): array
    {
        $from = $period . '-01';
        $to = date('Y-m-t', strtotime($from));
        $staff = self::staff($companyId, $branchId);
        $q = function (string $sql, array $p) {
            $s = db()->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        $att = [];
        foreach ($q('SELECT user_id, COUNT(*) AS days, SUM(late_minutes) AS late, SUM(late_minutes > 0) AS late_days,
                SUM(CASE WHEN clock_out IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, clock_in, clock_out) ELSE 0 END) AS minutes, SUM(clock_out IS NULL AND work_date < ?) AS no_out
            FROM attendance WHERE branch_id = ? AND work_date BETWEEN ? AND ? GROUP BY user_id', [today(), $branchId, $from, $to]) as $r) {
            $att[(int) $r['user_id']] = $r;
        }
        $absent = [];
        foreach ($q('SELECT s.user_id, COUNT(*) AS n FROM staff_schedules s LEFT JOIN attendance a ON a.user_id = s.user_id AND a.work_date = s.work_date
            WHERE s.branch_id = ? AND s.work_date BETWEEN ? AND ? AND s.work_date < ? AND a.id IS NULL GROUP BY s.user_id', [$branchId, $from, $to, today()]) as $r) {
            $absent[(int) $r['user_id']] = (int) $r['n'];
        }
        $wages = array_column($q('SELECT * FROM staff_wages WHERE company_id = ?', [$companyId]), null, 'user_id');
        $comm = array_column(Staff::performance($companyId, [$branchId], $period), 'commission', 'user_id');
        $out = [];
        foreach ($staff as $uid => $u) {
            $a = $att[$uid] ?? ['days' => 0, 'late' => 0, 'late_days' => 0, 'minutes' => 0, 'no_out' => 0];
            $w = $wages[$uid] ?? ['daily_rate' => 0, 'late_penalty_per_minute' => 0];
            $base = (float) $w['daily_rate'] * (int) $a['days'];
            $penalty = round((float) $w['late_penalty_per_minute'] * (int) $a['late']);
            $c = (float) ($comm[$uid] ?? 0);
            $out[] = ['user_id' => $uid, 'name' => $u['name'], 'roles' => $u['roles'], 'days' => (int) $a['days'], 'hours' => round((int) $a['minutes'] / 60, 1),
                'late' => (int) $a['late'], 'late_days' => (int) $a['late_days'], 'no_out' => (int) $a['no_out'], 'absent' => $absent[$uid] ?? 0,
                'daily_rate' => (float) $w['daily_rate'], 'penalty_rate' => (float) $w['late_penalty_per_minute'],
                'wage' => $base, 'penalty' => $penalty, 'commission' => $c, 'total' => $base - $penalty + $c];
        }
        return $out;
    }
}
