<?php
/**
 * @var array $user @var array $keys @var array $stores @var array $orders @var ?string $newKey @var ?array $importResult
 * @var bool $canManage @var string $baseUrl
 */
$edit = $canManage && $user['scope'] === 'company';
$api = $baseUrl . '/api/v1';
$orderStatus = ['open' => ['Menunggu diambil', 'warn'], 'completed' => ['Selesai', 'ok'], 'cancelled' => ['Dibatalkan', 'off']];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Integrations &amp; API</h1>
        <p class="muted">Hubungkan toko online atau marketplace. Kanal membaca katalog, harga, dan stok tersedia, lalu mengirim pesanan. Pesanan masuk sebagai Sales Order dengan stok direservasi di cabang pemenuhan, lalu diselesaikan kasir di POS.</p>
    </div>
</div>

<?php if ($newKey): ?>
<div class="notice success key-reveal" role="status"><?= icon('check') ?><span><b>Kunci API dibuat. Salin sekarang; kunci ini tidak akan ditampilkan lagi.</b>
    <code class="mono" id="new-key"><?= e($newKey) ?></code> <button type="button" class="btn btn-ghost btn-sm" data-copy="#new-key">Salin</button></span></div>
<?php endif; ?>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Kunci API</h2></div>
        <?php if (!$keys): ?><p class="muted">Belum ada kunci. Buat satu untuk setiap toko online atau aplikasi penghubung marketplace.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Nama</th><th>Kunci</th><th>Cabang pemenuhan</th><th>Terakhir dipakai</th><th>Status</th><th></th></tr></thead>
            <tbody><?php foreach ($keys as $k): ?>
            <tr>
                <td class="key-name"><b><?= e($k['name']) ?></b><small class="block muted">oleh <?= e($k['created_by_name']) ?> · <?= e(format_date($k['created_at'])) ?></small></td>
                <td class="mono small">jnr_<?= e($k['key_prefix']) ?>_••••</td>
                <td class="small"><?= e($k['branch_name']) ?></td>
                <td class="small nowrap"><?= e(format_datetime($k['last_used_at'])) ?></td>
                <td><?= $k['revoked_at'] ? '<span class="badge off">Dicabut</span>' : '<span class="badge ok">Aktif</span>' ?></td>
                <td><?php if ($edit && !$k['revoked_at']): ?><form method="post" action="/app/admin/integrations" data-confirm="Cabut kunci <?= e($k['name']) ?>? Aplikasi yang memakainya langsung berhenti."><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><button class="btn btn-ghost btn-sm danger" type="submit">Cabut</button></form><?php endif; ?></td>
            </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($edit): ?>
    <section class="panel">
        <div class="panel-head"><h2>Buat kunci</h2></div>
        <form method="post" action="/app/admin/integrations" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create_key">
            <?= form_field('name', 'Nama kanal', 'text', '', null, ['required' => true, 'maxlength' => 80, 'placeholder' => 'Website toko / Konektor Shopee']) ?>
            <?= form_select('branch_id', 'Cabang pemenuhan pesanan', array_map(fn ($b) => $b['name'], $stores), (string) array_key_first($stores)) ?>
            <p class="hint">Stok yang ditampilkan ke kanal adalah stok tersedia di cabang ini, dan pesanan direservasi di sini.</p>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buat kunci API</button>
        </form>
    </section>
    <?php endif; ?>
</div>

<section class="panel">
    <div class="panel-head"><h2>Dokumentasi API</h2><span class="muted small">JSON · header <code>Authorization: Bearer &lt;kunci&gt;</code> · 600 permintaan/jam</span></div>
    <div class="api-docs">
        <div><h3><span class="badge info">GET</span> <code>/api/v1/products</code></h3><p class="small muted">Katalog, harga, dan stok tersedia (sudah dikurangi reservasi). Filter opsional <code>?sku=A,B</code> dan <code>?updated_since=2026-11-01T00:00:00</code>.</p></div>
        <div><h3><span class="badge info">GET</span> <code>/api/v1/stock?sku=A,B</code></h3><p class="small muted">Stok tersedia dan harga untuk SKU tertentu. Kain dalam meter, aksesori dalam pcs.</p></div>
        <div><h3><span class="badge ok">POST</span> <code>/api/v1/orders</code></h3><p class="small muted">Buat pesanan. Aman dikirim ulang: <code>channel</code> + <code>external_ref</code> yang sama mengembalikan pesanan yang sudah ada (HTTP 200, <code>duplicate: true</code>).</p></div>
        <div><h3><span class="badge info">GET</span> <code>/api/v1/orders/{external_ref}?channel=web</code></h3><p class="small muted">Status pesanan: <code>open</code> (menunggu diambil/dikirim), <code>completed</code> (sudah dibayar di POS, ada <code>sale_no</code>), <code>cancelled</code>.</p></div>
    </div>
    <pre class="code-block" tabindex="0"><code>curl -X POST <?= e($api) ?>/orders \
  -H "Authorization: Bearer jnr_xxxxxxxx_…" -H "Content-Type: application/json" \
  -d '{"channel":"shopee","external_ref":"240112ABC","customer_name":"Rina","customer_phone":"0812…",
       "lines":[{"sku":"KT-001-NVY","qty":"3.5"},{"sku":"AK-018-NAT","qty":"24"}]}'</code></pre>
    <p class="small muted">Kanal: <?= e(implode(', ', array_keys(Integrations::CHANNELS))) ?>. Harga mengikuti harga jual cabang; ongkir dan biaya platform dicatat di aplikasi kanal.</p>
</section>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Pesanan kanal online</h2><a class="btn btn-ghost btn-sm" href="/app/sales/orders">Sales Orders</a></div>
        <?php if (!$orders): ?><p class="muted">Belum ada pesanan dari kanal online.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Pesanan</th><th>Kanal</th><th>Cabang</th><th class="num">Nilai</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($orders as $o): ?>
            <tr><td class="mono small"><a href="/app/sales/orders/<?= (int) $o['id'] ?>"><?= e($o['order_no']) ?></a><small class="block muted"><?= e(format_datetime($o['created_at'])) ?></small></td>
                <td class="small"><?= e(Integrations::CHANNELS[$o['channel']] ?? $o['channel']) ?><small class="block mono muted">#<?= e($o['external_ref']) ?></small></td>
                <td class="mono small"><?= e($o['branch_code']) ?></td><td class="num"><?= rp($o['subtotal']) ?></td>
                <td><?= status_badge($orderStatus, $o['status']) ?><?php if ($o['sale_no']): ?><small class="block mono"><?= e($o['sale_no']) ?></small><?php endif; ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($edit): ?>
    <section class="panel">
        <div class="panel-head"><h2>Impor pesanan (CSV)</h2></div>
        <p class="small muted">Untuk marketplace tanpa API: ekspor pesanan dari Seller Center, sesuaikan kolom, lalu unggah. Kolom: <code>external_ref, channel, customer_name, customer_phone, sku, qty</code>; satu baris per barang, baris dengan nomor pesanan sama digabung.</p>
        <form method="post" action="/app/admin/integrations" enctype="multipart/form-data" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="import">
            <?= form_select('branch_id', 'Cabang pemenuhan', array_map(fn ($b) => $b['name'], $stores), (string) array_key_first($stores)) ?>
            <div class="field"><label for="csv-file">File CSV (maks. 2 MB)</label><input id="csv-file" type="file" name="file" accept=".csv,text/csv" required></div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('files') ?> Impor pesanan</button>
        </form>
        <?php if ($importResult !== null): ?>
        <p class="form-section">Hasil impor: <?= count(array_filter($importResult, fn ($r) => $r['ok'])) ?> berhasil, <?= count(array_filter($importResult, fn ($r) => !$r['ok'])) ?> gagal</p>
        <ul class="import-result">
            <?php foreach ($importResult as $r): ?><li class="<?= $r['ok'] ? 'ok-text' : 'warn-text' ?>"><b class="mono"><?= e($r['ref']) ?></b> · <?= e($r['message']) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>

<section class="panel" id="whatsapp">
    <div class="panel-head"><h2>WhatsApp ke pelanggan</h2><span class="badge <?= Messaging::enabled() ? 'ok' : 'off' ?>"><?= Messaging::enabled() ? e(Messaging::PROVIDERS[Messaging::provider()]) : 'Gateway belum diatur' ?></span></div>
    <?php if (!Messaging::enabled()): ?><p class="small muted">Atur <code>whatsapp</code> di config.php (Fonnte, Wablas, atau webhook penyedia lain) untuk mengirim struk, kabar pesanan siap, voucher ulang tahun, dan pengingat tagihan.</p><?php endif; ?>
    <?php if ($canManage): ?>
    <form method="post" action="/app/admin/integrations" class="stack-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="whatsapp">
        <div class="chips"><?php foreach (Messaging::KINDS as $k => $label): ?><label class="check"><input type="checkbox" name="wa[]" value="<?= $k ?>"<?= ($waCfg["wa_$k"] ?? '0') === '1' ? ' checked' : '' ?>> <span><?= e($label) ?></span></label><?php endforeach; ?></div>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan pilihan</button>
    </form>
    <?php if (Messaging::enabled()): ?>
    <form method="post" action="/app/admin/integrations" class="field-row" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="action" value="whatsapp_test">
        <?= form_field('phone', 'Kirim pesan uji ke', 'tel', '', null, ['placeholder' => '0812…', 'maxlength' => 20]) ?>
        <button class="btn btn-ghost btn-sm" type="submit">Kirim uji</button>
    </form>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($waLog): ?>
    <div class="table-wrap" style="margin-top:14px"><table class="table compact">
        <thead><tr><th>Waktu</th><th>Nomor</th><th>Jenis</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($waLog as $m): ?><tr><td class="small nowrap"><?= e(format_datetime($m['created_at'])) ?></td><td class="mono small"><?= e(substr($m['phone'], 0, -4)) ?>••••</td>
            <td class="small"><?= e(Messaging::KINDS[$m['kind']] ?? $m['kind']) ?></td>
            <td><span class="badge <?= ['sent' => 'ok', 'failed' => 'bad', 'queued' => 'warn', 'sending' => 'info'][$m['status']] ?? 'off' ?>"><?= e(['sent' => 'Terkirim', 'failed' => 'Gagal', 'queued' => 'Antre', 'sending' => 'Mengirim'][$m['status']] ?? $m['status']) ?></span>
                <?= $m['error'] ? '<small class="block muted">' . e($m['error']) . '</small>' : '' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>

<section class="panel" id="katalog">
    <?php $catUrl = rtrim((string) config('base_url'), '/') . '/katalog/' . strtolower((string) db()->query('SELECT code FROM companies WHERE id = ' . (int) $user['company_id'])->fetchColumn()); ?>
    <div class="panel-head"><h2>Katalog publik</h2><span class="badge <?= $waCfg['catalog_enabled'] === '1' ? 'ok' : 'off' ?>"><?= $waCfg['catalog_enabled'] === '1' ? 'Aktif' : 'Nonaktif' ?></span></div>
    <p class="small muted">Halaman produk untuk pelanggan grosir dengan ketersediaan per cabang. Bagikan tautan: <?php if ($waCfg['catalog_enabled'] === '1'): ?><a class="mono" href="<?= e($catUrl) ?>" target="_blank" rel="noopener"><?= e($catUrl) ?></a><?php else: ?><span class="mono"><?= e($catUrl) ?></span> (aktifkan dulu)<?php endif; ?></p>
    <?php if ($canManage): ?>
    <form method="post" action="/app/admin/integrations" class="stack-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="catalog">
        <label class="check"><input type="checkbox" name="catalog_enabled" value="1"<?= $waCfg['catalog_enabled'] === '1' ? ' checked' : '' ?>> <span>Aktifkan katalog publik</span></label>
        <label class="check"><input type="checkbox" name="catalog_show_prices" value="1"<?= $waCfg['catalog_show_prices'] === '1' ? ' checked' : '' ?>> <span>Tampilkan harga</span></label>
        <?= form_select('catalog_show_stock', 'Tampilkan stok', PublicCatalog::STOCK_MODES, $waCfg['catalog_show_stock']) ?>
        <?= form_field('catalog_whatsapp', 'WhatsApp untuk pemesanan', 'tel', $waCfg['catalog_whatsapp'], null, ['placeholder' => '0812…', 'maxlength' => 20]) ?>
        <label class="check"><input type="checkbox" name="catalog_indexable" value="1"<?= $waCfg['catalog_indexable'] === '1' ? ' checked' : '' ?>> <span>Boleh muncul di mesin pencari</span></label>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan katalog</button>
    </form>
    <?php endif; ?>
</section>

