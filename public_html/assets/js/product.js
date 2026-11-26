/* Form produk: baris varian, pemilih warna, saran SKU, label satuan, dan pratinjau foto. */
(function () {
    'use strict';
    var form = document.getElementById('product-form');
    if (!form) return;
    var rows = document.getElementById('variant-rows');
    var tpl = document.getElementById('variant-template');
    var codeInput = form.querySelector('[data-product-code]');
    var next = rows.querySelectorAll('tr').length;

    // Tambah baris varian baru dari template.
    var addBtn = document.querySelector('[data-add-variant]');
    if (addBtn) {
        addBtn.addEventListener('click', function () {
            var html = tpl.innerHTML.replace(/__i__/g, String(next++));
            rows.insertAdjacentHTML('beforeend', html);
            var row = rows.lastElementChild;
            row.querySelector('[data-color-name]').focus();
        });
    }

    // Pemilih warna mengisi kode hex.
    rows.addEventListener('input', function (ev) {
        var t = ev.target;
        if (t.matches('[data-color-picker]')) {
            t.parentNode.querySelector('[data-color-hex]').value = t.value.toUpperCase();
        }
        // Saran SKU: KODE-PRODUK + 3 huruf pertama warna/motif, selama SKU belum diisi manual.
        if (t.matches('[data-color-name]') || t.name.indexOf('[pattern]') > 0) {
            var row = t.closest('tr'), sku = row.querySelector('[data-sku]');
            if (sku.dataset.manual === '1' || !codeInput.value.trim()) return;
            var src = row.querySelector('[data-color-name]').value || row.querySelector('[name$="[pattern]"]').value;
            var part = src.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 3);
            sku.value = part ? codeInput.value.trim().toUpperCase() + '-' + part : '';
        }
        if (t.matches('[data-sku]')) t.dataset.manual = t.value ? '1' : '';
    });
    // SKU yang sudah ada dianggap manual (tidak ditimpa saran).
    rows.querySelectorAll('[data-sku]').forEach(function (s) { if (s.value) s.dataset.manual = '1'; });

    // Label satuan harga mengikuti mode jual.
    form.querySelectorAll('input[name="sell_mode"]').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('[data-uom-label]').forEach(function (el) { el.textContent = r.value === 'unit' ? '/pcs' : '/m'; });
        });
    });

    // Pratinjau foto sebelum diunggah.
    var photo = form.querySelector('[data-photo-input]');
    if (photo) {
        photo.addEventListener('change', function () {
            var file = photo.files[0], img = document.getElementById('photo-preview'), ph = document.getElementById('photo-ph');
            if (!file) return;
            if (file.size > 2097152) { alert('Foto maksimal 2 MB.'); photo.value = ''; return; }
            img.src = URL.createObjectURL(file);
            img.hidden = false;
            if (ph) ph.hidden = true;
        });
    }

    // Cegah kirim ganda.
    form.addEventListener('submit', function () {
        var btn = form.querySelector('[type=submit]');
        if (btn) btn.disabled = true;
    });
})();
