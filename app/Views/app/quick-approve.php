<?php /** @var string $token @var array $info @var ?string $result @var ?string $error */ ?>
<h1>Persetujuan</h1>
<?php if ($result): ?>
<div class="notice success"><?= icon('check') ?><span><?= e($result) ?></span></div>
<p class="muted">Tautan ini sudah tidak berlaku. Anda boleh menutup halaman.</p>
<?php elseif (isset($info['error'])): ?>
<div class="notice error"><?= icon('alert') ?><span><?= e($info['error']) ?></span></div>
<?php else: $d = $info['doc']; $k = $info['link']['kind']; ?>
<?php if ($error): ?><div class="notice error"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<p class="muted">Untuk <?= e($info['user']['name']) ?> · berlaku sampai <?= e(format_datetime($info['link']['expires_at'])) ?></p>
<dl class="kv">
    <div><dt>Jenis</dt><dd><?= e(QuickApprove::KINDS[$k]) ?></dd></div>
    <div><dt>Dokumen</dt><dd class="mono"><?= e($k === 'po' ? $d['po_no'] : ($k === 'void' ? $d['sale_no'] : $d['pr_no'])) ?></dd></div>
    <?php if ($k === 'po'): ?><div><dt>Supplier</dt><dd><?= e($d['supplier_name'] ?? '') ?></dd></div><div class="kv-strong"><dt>Nilai</dt><dd><?= rp($d['total']) ?></dd></div><?php endif; ?>
    <?php if ($k === 'void'): ?><div><dt>Cabang</dt><dd><?= e($d['branch_name']) ?></dd></div><div class="kv-strong"><dt>Nilai</dt><dd><?= rp($d['total']) ?></dd></div><div><dt>Alasan</dt><dd><?= e((string) $d['void_request_reason']) ?></dd></div><?php endif; ?>
    <?php if ($k === 'pr'): ?><div><dt>Lokasi</dt><dd><?= e($d['branch_name'] ?? '') ?></dd></div><div><dt>Barang</dt><dd><?= count($d['lines'] ?? []) ?> baris</dd></div><?php endif; ?>
</dl>
<form method="post" action="/setuju/<?= e($token) ?>" class="stack-form" style="margin-top:16px">
    <label class="field"><span>Catatan (opsional, terutama bila menolak)</span><input name="note" maxlength="255"></label>
    <button class="btn btn-primary btn-block" type="submit" name="decision" value="approve" data-confirm="Setujui dokumen ini?"><?= icon('check') ?> Setujui</button>
    <button class="btn btn-ghost btn-block danger" type="submit" name="decision" value="reject" data-confirm="Tolak dokumen ini?">Tolak</button>
</form>
<?php endif; ?>
