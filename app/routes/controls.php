<?php
declare(strict_types=1);

/**
 * Fase 5: Approval Settings (aturan + kotak persetujuan) dan Audit Trail perusahaan.
 * Dimuat dari routes/app.php setelah routes/stock.php (memakai $opsContext dan $deny).
 * @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth @var Closure $opsContext @var Closure $deny
 */

// ---------------------------------------------------------------- Approval Settings
if ($path === '/app/admin/approvals') {
    [$user, $module, $companyId, $canManage] = $opsContext('admin', 'approvals');
    $errors = [];
    $values = array_intersect_key(Settings::all($companyId), array_flip(Settings::APPROVAL_KEYS));
    $roles = array_values(array_filter(Users::roles($companyId), fn ($r) => !Users::isLocked($r)));

    if ($method === 'POST') {
        if (!$canManage || $user['scope'] !== 'company') {
            $deny($user, $module);
        }
        $action = input('action');
        if ($action === 'price') {
            try {
                $r = PriceApproval::decide($user, (int) input('id'), input('decision') === 'approve', input('note'));
                flash('success', 'Perubahan harga ' . $r['sku'] . (input('decision') === 'approve' ? ' disetujui dan berlaku sekarang.' : ' ditolak.'));
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/admin/approvals');
        }
        if ($action === 'quick') {
            $changed = Settings::save($companyId, ['quick_approval' => input('quick_approval') === '1' ? '1' : '0'], (int) $user['id']);
            if ($changed) {
                Audit::log('company.approvals_updated', $companyId, (int) $user['id'], 'settings', null, ['quick_approval' => input('quick_approval') === '1' ? '1' : '0']);
            }
            flash('success', 'Pengaturan persetujuan dari HP disimpan.');
            redirect('/app/admin/approvals#hp');
        }
        if ($action === 'rules') {
            [$clean, $errors] = Settings::validateApprovals($_POST);
            if (!$errors) {
                $changed = Settings::save($companyId, $clean, (int) $user['id']);
                if ($changed) {
                    Audit::log('company.approvals_updated', $companyId, (int) $user['id'], 'settings', null, array_intersect_key($clean, array_flip($changed)));
                }
                flash('success', $changed ? 'Aturan persetujuan disimpan.' : 'Tidak ada perubahan.');
                redirect('/app/admin/approvals#aturan');
            }
            $values = $clean + $values;
        }
        if ($action === 'discounts') {
            $in = is_array($_POST['discount'] ?? null) ? $_POST['discount'] : [];
            $changed = [];
            foreach ($roles as $r) {
                $raw = str_replace(',', '.', trim((string) ($in[$r['id']] ?? '')));
                if ($raw === '' || !preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $raw) || (float) $raw > 100) {
                    $errors['discount'] = 'Batas diskon diisi 0–100 (persen) untuk setiap peran.';
                    break;
                }
                if (bccomp($raw, (string) $r['discount_limit'], 2) !== 0) {
                    $changed[$r['name']] = [(float) $r['discount_limit'], (float) $raw];
                    db()->prepare('UPDATE roles SET discount_limit = ?, updated_at = ? WHERE id = ? AND company_id = ?')->execute([$raw, now(), $r['id'], $companyId]);
                }
            }
            if (!isset($errors['discount'])) {
                if ($changed) {
                    Audit::log('company.approvals_updated', $companyId, (int) $user['id'], 'roles', null, ['discount_limit' => $changed]);
                }
                flash('success', $changed ? 'Batas diskon diperbarui untuk ' . count($changed) . ' peran.' : 'Tidak ada perubahan.');
                redirect('/app/admin/approvals#diskon');
            }
        }
    }
    $pending = $user['scope'] === 'company' ? Approvals::pending($companyId) : [];
    $appPage('approvals', 'Approval Settings', compact('user', 'module', 'values', 'errors', 'roles', 'pending', 'canManage'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Notifikasi
if ($path === '/app/notifications' || preg_match('#^/app/notifications/(\d+)$#', $path, $nm)) {
    $user = $requireAuth();
    $uid = (int) $user['id'];
    if (isset($nm[1])) {
        // Buka notifikasi: tandai dibaca lalu menuju dokumennya.
        $stmt = db()->prepare('SELECT * FROM notifications WHERE id = ? AND user_id = ?');
        $stmt->execute([(int) $nm[1], $uid]);
        $n = $stmt->fetch();
        if ($n) {
            db()->prepare('UPDATE notifications SET read_at = COALESCE(read_at, ?) WHERE id = ?')->execute([now(), $n['id']]);
        }
        redirect($n && $n['url'] && str_starts_with($n['url'], '/app/') ? $n['url'] : '/app/notifications');
    }
    if ($method === 'POST') {
        if (input('action') === 'read_all') {
            db()->prepare('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL')->execute([now(), $uid]);
            flash('success', 'Semua notifikasi ditandai dibaca.');
        } elseif (input('action') === 'email') {
            db()->prepare('UPDATE users SET notify_email = ? WHERE id = ?')->execute([input('notify_email') === '1' ? 1 : 0, $uid]);
            flash('success', 'Pengaturan email notifikasi disimpan.');
        }
        redirect('/app/notifications');
    }
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY read_at IS NULL DESC, id DESC LIMIT 100');
    $stmt->execute([$uid]);
    $items = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT notify_email FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $notifyEmail = (bool) $stmt->fetchColumn();
    $appPage('notifications', 'Notifikasi', ['user' => $user, 'module' => ['groupLabel' => 'Akun', 'label' => 'Notifikasi'], 'items' => $items, 'notifyEmail' => $notifyEmail]);
}

// ---------------------------------------------------------------- Audit Trail
if ($path === '/app/admin/audit') {
    [$user, $module, $companyId] = $opsContext('admin', 'audit');
    $f = [
        'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : date('Y-m-d', clock() - 29 * 86400),
        'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : today(),
        'cat' => isset(Audit::COMPANY_CATEGORIES[(string) ($_GET['cat'] ?? '')]) ? (string) $_GET['cat'] : '',
        'user' => max(0, (int) ($_GET['user'] ?? 0)),
        'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60),
    ];
    $where = 'a.company_id = ? AND a.created_at >= ? AND a.created_at < ?';
    $params = [$companyId, $f['from'] . ' 00:00:00', date('Y-m-d', strtotime($f['to']) + 86400) . ' 00:00:00'];
    // Login vendor ke perusahaan tidak ada; audit platform tetap di menu vendor.
    $where .= " AND a.action NOT LIKE 'platform.%'";
    if ($f['cat'] !== '') {
        $where .= ' AND a.action LIKE ?';
        $params[] = $f['cat'] . '.%';
    }
    if ($f['user']) {
        $where .= ' AND a.user_id = ?';
        $params[] = $f['user'];
    }
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $where .= ' AND (a.entity_id LIKE ? OR a.meta LIKE ? OR a.action LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    $pageNo = max(1, (int) ($_GET['page'] ?? 1));
    $per = 100;
    $isCsv = ($_GET['export'] ?? '') === 'csv';
    $cnt = db()->prepare("SELECT COUNT(*) FROM audit_logs a WHERE $where");
    $cnt->execute($params);
    $total = (int) $cnt->fetchColumn();
    $limit = $isCsv ? 'LIMIT 20000' : 'LIMIT ' . $per . ' OFFSET ' . (($pageNo - 1) * $per);
    $stmt = db()->prepare("SELECT a.*, u.name AS user_name, u.username FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $where ORDER BY a.id DESC $limit");
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    if ($isCsv) {
        Audit::log('reports.exported', $companyId, (int) $user['id'], 'report', 'audit', ['format' => 'csv', 'from' => $f['from'], 'to' => $f['to'], 'rows' => count($logs)]);
        $spec = ['columns' => [['time', 'Waktu', 'datetime'], ['user', 'Pengguna', 'text'], ['action', 'Aksi', 'text'], ['code', 'Kode aksi', 'mono'],
            ['entity', 'Objek', 'text'], ['detail', 'Detail', 'text']], 'rows' => [], 'totals' => null];
        foreach ($logs as $l) {
            $spec['rows'][] = ['time' => $l['created_at'], 'user' => $l['user_name'] ?? 'Sistem', 'action' => Audit::label($l['action']), 'code' => $l['action'],
                'entity' => trim(($l['entity_type'] ?? '') . ' ' . ($l['entity_id'] ?? '')), 'detail' => (string) $l['meta']];
        }
        Export::csv($spec, 'joinner-audit-' . str_replace('-', '', $f['from']) . '-' . str_replace('-', '', $f['to']), ['Audit Trail ' . $user['company_name'], 'Periode ' . $f['from'] . ' s/d ' . $f['to']]);
    }
    $stmt = db()->prepare('SELECT id, name FROM users WHERE company_id = ? ORDER BY name');
    $stmt->execute([$companyId]);
    $users = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $pages = max(1, (int) ceil($total / $per));
    $appPage('audit', 'Audit Trail', compact('user', 'module', 'f', 'logs', 'total', 'pageNo', 'pages', 'users'));
}
