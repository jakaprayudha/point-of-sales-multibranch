<?php /** @var array $meta @var array $p */
$cfg = $meta['cfg'];
$show = $cfg['catalog_show_prices'] === '1';
$mode = $cfg['catalog_show_stock'];
$unit = $p['sell_mode'] === 'length' ? 'm' : 'pcs';
$wa = PublicCatalog::waLink((int) $meta['company']['id'], "Halo, saya ingin memesan {$p['name']} ({$p['code']}). Warna: ");
?>
<p><a href="/katalog/<?= e($meta['slug']) ?>">← Semua produk</a></p>
<div class="catalog-product">
    <?php if ($p['photo_path']): ?><img src="/katalog/<?= e($meta['slug']) ?>/foto/<?= (int) $p['id'] ?>" alt="<?= e($p['name']) ?>"><?php endif; ?>
    <div>
        <h1><?= e($p['name']) ?></h1>
        <p class="muted"><?= e(implode(' · ', array_filter([$p['code'], $p['category'], $p['material'], $p['width_cm'] ? 'lebar ' . rtrim(rtrim((string) $p['width_cm'], '0'), '.') . ' cm' : null, $p['gsm'] ? rtrim(rtrim((string) $p['gsm'], '0'), '.') . ' gsm' : null]))) ?></p>
        <?php if ($p['description']): ?><p><?= nl2br(e($p['description'])) ?></p><?php endif; ?>
        <?php if ($wa): ?><a class="btn btn-primary" href="<?= e($wa) ?>" target="_blank" rel="noopener">Pesan via WhatsApp</a><?php endif; ?>
    </div>
</div>
<div class="table-wrap catalog-table"><table class="table">
    <thead><tr><th>Warna / motif</th><?php if ($show): ?><th class="num">Harga</th><?php endif; ?><?php if ($mode !== 'none'): foreach ($p['stores'] as $s): ?><th><?= e($s['name']) ?></th><?php endforeach; endif; ?></tr></thead>
    <tbody><?php foreach ($p['variants'] as $v): ?><tr>
        <td><span class="color"><i class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></i><?= e(trim(($v['color_name'] ?? '') . ' ' . ($v['pattern'] ?? ''))) ?: e($v['sku']) ?></span><small class="block mono muted"><?= e($v['sku']) ?></small></td>
        <?php if ($show): ?><td class="num nowrap"><?= rp($v['price']) ?>/<?= $unit ?></td><?php endif; ?>
        <?php if ($mode !== 'none'): foreach ($p['stores'] as $s): $q = $v['stock'][(int) $s['id']]; ?>
        <td><?php if ($mode === 'qty'): ?><?= $q > 0 ? e(Num::length((string) $q)) . ' ' . $unit : '<span class="badge off">Habis</span>' ?><?php else: [$lb, $cl] = PublicCatalog::level($q, $p['sell_mode']); ?><span class="badge <?= $cl ?>"><?= $lb ?></span><?php endif; ?></td>
        <?php endforeach; endif; ?>
    </tr><?php endforeach; ?></tbody>
</table></div>
<?php if ($mode !== 'none' && $p['stores']): ?><p class="small muted">Alamat cabang: <?= e(implode(' · ', array_map(fn ($s) => $s['name'] . ($s['address'] ? ' (' . $s['address'] . ')' : ''), $p['stores']))) ?></p><?php endif; ?>
