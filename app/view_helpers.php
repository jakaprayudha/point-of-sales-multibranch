<?php
declare(strict_types=1);

/** Field form dengan label, error, dan petunjuk yang terhubung untuk pembaca layar. */
function form_field(string $name, string $label, string $type = 'text', string $value = '', ?string $error = null, array $attr = [], string $hint = ''): string
{
    $id = 'f_' . $name;
    $describedBy = [];
    if ($hint !== '') {
        $describedBy[] = "$id-hint";
    }
    if ($error) {
        $describedBy[] = "$id-error";
    }
    $attrs = '';
    foreach ($attr as $k => $v) {
        $attrs .= $v === true ? ' ' . $k : ' ' . $k . '="' . e((string) $v) . '"';
    }
    if ($describedBy) {
        $attrs .= ' aria-describedby="' . implode(' ', $describedBy) . '"';
    }
    if ($error) {
        $attrs .= ' aria-invalid="true"';
    }
    $input = '<input id="' . $id . '" name="' . e($name) . '" type="' . e($type) . '"'
        . ($type === 'password' ? '' : ' value="' . e($value) . '"') . $attrs . '>';
    if ($type === 'password') {
        $input = '<div class="pw">' . $input
            . '<button type="button" class="pw-toggle" data-toggle-password aria-label="Tampilkan password" aria-pressed="false">'
            . icon('eye') . '</button></div>';
    }
    return '<div class="field">'
        . '<label for="' . $id . '">' . e($label) . '</label>'
        . $input
        . ($hint !== '' ? '<p class="hint" id="' . $id . '-hint">' . $hint . '</p>' : '')
        . ($error ? '<p class="error" id="' . $id . '-error">' . e($error) . '</p>' : '')
        . '</div>';
}

/** Pesan flash yang tersimpan di sesi. */
function flash_messages(): string
{
    $html = '';
    foreach (['success' => 'check', 'info' => 'clock', 'error' => 'alert'] as $type => $ic) {
        if ($msg = flash($type)) {
            $html .= '<div class="notice ' . $type . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . icon($ic) . '<span>' . e($msg) . '</span></div>';
        }
    }
    return $html;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

/** Dropdown dengan label dan error. $options: value => label */
function form_select(string $name, string $label, array $options, string $value = '', ?string $error = null, string $placeholder = 'Pilih…'): string
{
    $id = 'f_' . $name;
    $html = '<div class="field"><label for="' . $id . '">' . e($label) . '</label>'
        . '<select id="' . $id . '" name="' . e($name) . '" required'
        . ($error ? ' aria-invalid="true" aria-describedby="' . $id . '-error"' : '') . '>'
        . '<option value="">' . e($placeholder) . '</option>';
    foreach ($options as $v => $text) {
        $html .= '<option value="' . e((string) $v) . '"' . ((string) $v === $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select>' . ($error ? '<p class="error" id="' . $id . '-error">' . e($error) . '</p>' : '') . '</div>';
}

function format_datetime(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $bulan = Lang::current() === 'en' ? ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] : ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($value);
    return date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y, H:i', $t);
}

function format_date(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $bulan = Lang::current() === 'en' ? ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] : ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($value);
    return date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
}

/** Badge status dari peta [status => [label, kelas]]. */
function status_badge(array $map, string $status): string
{
    [$label, $cls] = $map[$status] ?? [$status, 'off'];
    return '<span class="badge ' . e($cls) . '">' . e($label) . '</span>';
}

/** Kuantitas dengan satuan: kain dalam meter, barang satuan dalam pcs. */
function qty_text(string|float|null $qty, string $sellMode): string
{
    return $sellMode === 'length' ? Num::length($qty) . ' m' : Num::format($qty) . ' pcs';
}

/** Rupiah. */
function rp(string|float|int|null $v): string
{
    return 'Rp ' . Num::format($v);
}

/** Nama varian: produk + warna/motif. */
function variant_label(array $r): string
{
    return trim(($r['product_name'] ?? '') . ' ' . ($r['color_name'] ?? '') . (!empty($r['pattern']) ? ' ' . $r['pattern'] : ''));
}

/** Tautan ke kartu stok varian. */
function stock_card_link(int $variantId, string $text): string
{
    return '<a href="/app/inventory/ledger?variant=' . $variantId . '">' . e($text) . '</a>';
}

// ====================================================================== Laporan & grafik (Fase 5)

/** Rupiah ringkas untuk grafik: Rp 1,2 jt / Rp 3,4 M. */
function rp_short(string|float|int|null $v): string
{
    $n = (float) $v;
    $abs = abs($n);
    return match (true) {
        $abs >= 1e9 => 'Rp ' . number_format($n / 1e9, 1, ',', '.') . ' M',
        $abs >= 1e6 => 'Rp ' . number_format($n / 1e6, 1, ',', '.') . ' jt',
        $abs >= 1e3 => 'Rp ' . number_format($n / 1e3, 0, ',', '.') . ' rb',
        default => 'Rp ' . number_format($n, 0, ',', '.'),
    };
}

/** Teks sel laporan (tanpa HTML) menurut tipe kolom. */
function report_text(array $col, array $row): string
{
    [$key, , $type] = $col;
    $v = $row[$key] ?? null;
    if ($v === null || $v === '') {
        return '—';
    }
    return match ($type) {
        'int' => Num::format($v),
        'money' => (bccomp((string) $v, '0', 2) < 0 ? '−' : '') . Num::format(abs((float) $v)),
        'm' => Num::length($v),
        'qty' => qty_text($v, $row['_mode'] ?? 'length'),
        'pct' => number_format((float) $v, 1, ',', '.') . (str_contains($col[1], 'hari') ? '' : '%'),
        'date' => format_date((string) $v),
        'datetime' => format_datetime((string) $v),
        'badge' => is_array($v) ? $v[0] : (string) $v,
        default => (string) $v,
    };
}

/** Sel HTML laporan: format angka, badge, dan tautan ke dokumen asal. */
function report_cell(array $col, array $row): string
{
    [$key, , $type] = $col;
    $v = $row[$key] ?? null;
    if ($type === 'badge' && is_array($v)) {
        return '<span class="badge ' . e($v[1]) . '">' . e($v[0]) . '</span>';
    }
    $text = e(report_text($col, $row));
    if ($v !== null && in_array($type, ['money', 'int', 'm', 'qty', 'pct'], true) && in_array($key, ['diff', 'diff_m', 'growth', 'value', 'profit'], true) && (float) $v < 0) {
        $text = '<span class="neg">' . $text . '</span>';
    }
    if (isset($row['_link'][$key])) {
        $text = '<a href="' . e($row['_link'][$key]) . '">' . $text . '</a>';
    }
    return $text;
}

/** Tabel laporan dari spec Reports, dengan baris total. */
function report_table(array $spec): string
{
    if (!$spec['rows']) {
        return '<div class="empty compact"><span class="empty-ico">' . icon('chart') . '</span><h3>Tidak ada data</h3><p class="muted">Tidak ada data untuk filter ini. Ubah periode atau lokasi.</p></div>';
    }
    $numeric = ['int', 'money', 'm', 'qty', 'pct'];
    $h = '<div class="table-wrap report-wrap"><table class="table report-table"><thead><tr>';
    foreach ($spec['columns'] as $c) {
        $h .= '<th' . (in_array($c[2], $numeric, true) ? ' class="num"' : '') . ' scope="col">' . e($c[1]) . ($c[2] === 'money' ? ' <small>(Rp)</small>' : '') . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($spec['rows'] as $row) {
        $h .= '<tr' . (!empty($row['_group']) ? ' class="group-row"' : '') . '>';
        foreach ($spec['columns'] as $c) {
            $cls = in_array($c[2], $numeric, true) ? 'num' : ($c[2] === 'mono' ? 'mono small' : (in_array($c[2], ['date', 'datetime'], true) ? 'nowrap small' : ''));
            $h .= '<td' . ($cls ? ' class="' . $cls . '"' : '') . '>' . report_cell($c, $row) . '</td>';
        }
        $h .= '</tr>';
    }
    $h .= '</tbody>';
    if (!empty($spec['totals'])) {
        $h .= '<tfoot><tr>';
        foreach ($spec['columns'] as $i => $c) {
            $has = array_key_exists($c[0], $spec['totals']);
            $h .= '<td' . (in_array($c[2], $numeric, true) ? ' class="num"' : '') . '>'
                . ($i === 0 ? '<b>Total</b>' : ($has ? '<b>' . e(report_text($c, $spec['totals'] + ['_mode' => 'length'])) . '</b>' : '')) . '</td>';
        }
        $h .= '</tr></tfoot>';
    }
    $h .= '</table></div>';
    if (!empty($spec['truncated'])) {
        $h .= '<p class="note-box">' . icon('files') . '<span>Menampilkan ' . Num::format(count($spec['rows'])) . ' baris pertama; ' . Num::format($spec['truncated'])
            . ' baris lainnya ada di file ekspor (XLSX/CSV).</span></p>';
    }
    return $h;
}

/**
 * Grafik bar horizontal satu seri (nilai per kategori). Satu hue, label nilai di ujung bar,
 * tooltip lewat title. $opt: unit ('rp'|'m'), top (int), target (key nilai target per baris).
 */
function chart_bars(array $rows, string $labelKey, string $valueKey, array $opt = []): string
{
    $rows = array_values(array_filter($rows, fn ($r) => empty($r['_group'])));
    if (($opt['top'] ?? null) !== null) {
        usort($rows, fn ($a, $b) => (float) $b[$valueKey] <=> (float) $a[$valueKey]);
        $rows = array_slice($rows, 0, (int) $opt['top']);
    }
    $targetKey = $opt['target'] ?? null;
    $max = 0.0;
    foreach ($rows as $r) {
        $max = max($max, (float) $r[$valueKey], $targetKey ? (float) ($r[$targetKey] ?? 0) : 0);
    }
    if (!$rows || $max <= 0) {
        return '<p class="muted small">Belum ada data untuk grafik.</p>';
    }
    $fmt = fn ($v) => ($opt['unit'] ?? 'rp') === 'm' ? Num::format(round((float) $v)) . ' m' : rp_short($v);
    $full = fn ($v) => ($opt['unit'] ?? 'rp') === 'm' ? Num::length($v) . ' m' : rp($v);
    $h = '<ul class="hbars" role="list">';
    foreach ($rows as $r) {
        $val = (float) $r[$valueKey];
        $w = max(0, $val) / $max * 100;
        $tip = $r[$labelKey] . ': ' . $full($r[$valueKey]);
        $tgt = $targetKey && !empty($r[$targetKey]) ? (float) $r[$targetKey] : null;
        if ($tgt) {
            $tip .= ' · target ' . $full($tgt) . ' (' . number_format($val / $tgt * 100, 0, ',', '.') . '%)';
        }
        $h .= '<li title="' . e($tip) . '"><span class="hb-label">' . e((string) $r[$labelKey]) . '</span>'
            . '<span class="hb-track"><i style="width:' . number_format($w, 2, '.', '') . '%"></i>'
            . ($tgt ? '<b class="hb-target" style="left:' . number_format($tgt / $max * 100, 2, '.', '') . '%" aria-hidden="true"></b>' : '') . '</span>'
            . '<span class="hb-value">' . e($fmt($r[$valueKey])) . '</span></li>';
    }
    $h .= '</ul>';
    if ($targetKey) {
        $h .= '<p class="chart-legend"><span class="lg-bar"></span> Penjualan bersih <span class="lg-target"></span> Target</p>';
    }
    return $h;
}

/**
 * Grafik kolom satu seri untuk deret waktu. $points: label (Y-m-d) => nilai.
 * Hover/fokus pada kolom menampilkan tanggal dan nilai; sumbu-x memberi label per minggu.
 */
function chart_columns(array $points, array $opt = []): string
{
    if (!$points) {
        return '<p class="muted small">Belum ada data untuk grafik.</p>';
    }
    $max = max(array_map('floatval', $points));
    if ($max <= 0) {
        return '<p class="muted small">Belum ada penjualan pada periode ini.</p>';
    }
    // Skala bulat agar garis bantu mudah dibaca.
    $mag = 10 ** floor(log10($max));
    $nice = ceil($max / $mag * 2) / 2 * $mag;
    $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $n = count($points);
    $every = $n > 60 ? 14 : ($n > 21 ? 7 : ($n > 10 ? 2 : 1));
    $h = '<div class="vchart" role="img" aria-label="' . e($opt['title'] ?? 'Grafik') . '">'
        . '<div class="vc-grid"><span style="bottom:100%">' . e(rp_short($nice)) . '</span><span style="bottom:50%">' . e(rp_short($nice / 2)) . '</span><span style="bottom:0">0</span></div>'
        . '<div class="vc-cols" style="--n:' . $n . '">';
    $i = 0;
    foreach ($points as $label => $v) {
        $t = strtotime((string) $label);
        $nameDay = $t ? $hari[(int) date('w', $t)] . ', ' . format_date((string) $label) : (string) $label;
        $pct = max(0, (float) $v) / $nice * 100;
        $show = $i % $every === 0;
        $isFc = isset($opt['forecastFrom']) && (string) $label >= $opt['forecastFrom'];
        $h .= '<div class="vc-col' . ($isFc ? ' fc' : '') . '" tabindex="0" data-tip="' . e($nameDay . ' · ' . ($isFc ? 'proyeksi ' : '') . rp($v)) . '">'
            . '<i style="height:' . number_format($pct, 2, '.', '') . '%"></i>'
            . ($show ? '<small>' . e($t ? date('j/n', $t) : (string) $label) . '</small>' : '') . '</div>';
        $i++;
    }
    $h .= '</div></div>';
    if (isset($opt['forecastFrom'])) {
        $h .= '<p class="chart-legend"><span class="lg-bar"></span> Aktual <span class="lg-bar fc"></span> Proyeksi</p>';
    }
    return $h;
}

/** Sparkline SVG kecil (satu seri), untuk tren 28 hari per baris tabel. */
function sparkline(array $values, int $w = 84, int $h = 22): string
{
    $n = count($values);
    $max = $n ? max($values) : 0;
    if ($n < 2 || $max <= 0) {
        return '<span class="muted small">—</span>';
    }
    $pts = [];
    foreach (array_values($values) as $i => $v) {
        $pts[] = round($i / ($n - 1) * ($w - 2) + 1, 1) . ',' . round($h - 2 - ((float) $v / $max) * ($h - 4), 1);
    }
    return '<svg class="spark" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true"><polyline points="' . implode(' ', $pts) . '"/></svg>';
}
