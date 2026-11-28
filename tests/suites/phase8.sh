#!/bin/bash
# Penyempurnaan tahap 2: biaya operasional & laporan tutup harian (dan fitur berikutnya).
# Dijalankan oleh tests/run.sh pada database berisi transaksi demo 90 hari.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
check() { if [ $# -ne 3 ]; then bad "$1: check menerima $# argumen (seharusnya 3)"; elif [ "$2" = "$3" ]; then ok "$1 ($2)"; else bad "$1: dapat '$2', harap '$3'"; fi; }
noerr() { if grep -qiE "warning|fatal error|deprecated|notice:|uncaught" "$W/out.html"; then bad "$1: ada pesan PHP"; grep -oiE "(warning|fatal error|deprecated|notice)[^<]{0,200}" "$W/out.html" | head -3; else ok "$1"; fi; }
# Kas seharusnya shift berjalan dihitung langsung oleh aplikasi.
expected() { php -r 'require "'"$ROOT"'/app/bootstrap.php"; $s = db()->query("SELECT * FROM cashier_shifts WHERE id='"$1"'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];'; }
TODAY=$(php -r 'require "'"$ROOT"'/app/bootstrap.php"; echo today();'); YDAY=$(php -r 'require "'"$ROOT"'/app/bootstrap.php"; echo date("Y-m-d", clock() - 86400);')

login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);')
q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
login k "$K" 'KasirUji#2026'
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
RINA=$(q "SELECT id FROM users WHERE username='rina.bdg'")

echo "== Biaya operasional"
check "Halaman biaya (admin cabang)" "$(get r /app/finance/expenses)" 200; noerr "Biaya tanpa error"
check "Kategori bawaan dibuat" "$(q "SELECT COUNT(*) FROM expense_categories WHERE company_id=(SELECT company_id FROM branches WHERE id=$BDG)")" 8
check "Kasir tidak bisa membuka biaya" "$(get k /app/finance/expenses)" 403
CAT=$(q "SELECT id FROM expense_categories WHERE name='Konsumsi'"); CAT2=$(q "SELECT id FROM expense_categories WHERE name='Listrik, air & internet'")
N0=$(q "SELECT COUNT(*) FROM expenses")
post r /app/finance/expenses action=create category_id=$CAT amount=20000 'description=Air minum' method=drawer expense_date=$TODAY >/dev/null
check "Biaya laci tanpa shift ditolak" "$(q "SELECT COUNT(*) FROM expenses")" "$N0"
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE user_id=$RINA AND status='open'"
post r /app/finance/cash action=open opening_cash=300000 >/dev/null
SH=$(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")
E0=$(expected $SH)
check "Biaya dari laci" "$(post r /app/finance/expenses action=create category_id=$CAT amount=25.000 'description=Makan siang kuli angkut' method=drawer expense_date=$TODAY)" 303
EX1=$(q "SELECT id FROM expenses WHERE shift_id=$SH ORDER BY id DESC LIMIT 1")
check "Tercatat dengan shift & nomor EXP" "$(q "SELECT CONCAT(ROUND(amount), '/', expense_no LIKE 'EXP%') FROM expenses WHERE id=$EX1")" "25000/1"
check "Kas seharusnya berkurang 25.000" "$(expected $SH)" "$((E0-25000))"
get r /app/finance/cash >/dev/null; grep -q "Biaya dari laci" $W/out.html && ok "Halaman kas menampilkan biaya laci" || bad "kas tanpa baris biaya"
N1=$(q "SELECT COUNT(*) FROM expenses")
post r /app/finance/expenses action=create category_id=$CAT amount=$((E0+1000000)) 'description=Terlalu besar' method=drawer expense_date=$TODAY >/dev/null
check "Melebihi kas laci ditolak" "$(q "SELECT COUNT(*) FROM expenses")" "$N1"
post r /app/finance/expenses action=create category_id=$CAT amount=5000 'description=Besok' method=cash expense_date=2099-01-01 >/dev/null
check "Tanggal masa depan ditolak" "$(q "SELECT COUNT(*) FROM expenses")" "$N1"
post r /app/finance/expenses action=create category_id=$CAT amount=5000 'description=Kemarin dari laci' method=drawer expense_date=$YDAY >/dev/null
check "Biaya laci tanggal lain ditolak" "$(q "SELECT COUNT(*) FROM expenses")" "$N1"
post r /app/finance/expenses action=create category_id=$CAT2 amount=450000 'description=Token listrik' method=transfer expense_date=$YDAY >/dev/null
check "Biaya transfer tanggal kemarin" "$(q "SELECT COUNT(*) FROM expenses WHERE expense_date='$YDAY' AND method='transfer' AND amount=450000")" 1
post r /app/finance/expenses action=create category_id=$CAT amount=40000 'description=Salah input' method=cash expense_date=$TODAY >/dev/null
EX3=$(q "SELECT MAX(id) FROM expenses")
post r /app/finance/expenses action=void id=$EX3 'reason=Salah input nominal' >/dev/null
check "Biaya dibatalkan dengan alasan" "$(q "SELECT CONCAT(voided_at IS NOT NULL, '/', void_reason) FROM expenses WHERE id=$EX3")" "1/Salah input nominal"
check "Audit biaya" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action IN ('finance.expense_created','finance.expense_voided') AND entity_id IN ('$EX1','$EX3')")" 3
get r "/app/finance/expenses?from=$YDAY&to=$TODAY" >/dev/null
grep -q "Token listrik" $W/out.html && grep -q "<s>Rp" $W/out.html && ok "Daftar: biaya & yang dibatalkan dicoret" || bad "daftar biaya"
grep -q "Total Rp 475.000" $W/out.html && ok "Total periode tanpa yang batal (475.000)" || bad "total: $(grep -o 'Total Rp [0-9.]*' $W/out.html)"
post r /app/finance/expenses action=category name=Iklan account_code=6108 >/dev/null
check "Admin cabang tidak bisa menambah kategori" "$(q "SELECT COUNT(*) FROM expense_categories WHERE name='Iklan'")" 0
post h /app/finance/expenses action=category name=Iklan account_code=6108 >/dev/null
check "HO menambah kategori" "$(q "SELECT account_code FROM expense_categories WHERE name='Iklan'")" 6108
check "HO melihat semua biaya" "$(get h "/app/finance/expenses?from=$YDAY&to=$TODAY")" 200; noerr "Biaya HO tanpa error"

echo "== Jurnal & laporan"
get h "/app/finance/journal?from=$YDAY&to=$TODAY" >/dev/null
grep -q ">Seimbang<" $W/out.html && ok "Jurnal tetap seimbang" || bad "jurnal tidak seimbang"
grep -q ">6101<" $W/out.html && grep -q "Biaya operasional" $W/out.html && ok "Biaya masuk jurnal ke akun kategori (6101)" || bad "jurnal biaya"
get h "/app/finance/journal?from=$YDAY&to=$TODAY&mode=detail" >/dev/null
grep -q "Token listrik" $W/out.html && ok "Jurnal per dokumen memuat biaya" || bad "jurnal detail biaya"
grep -q "Salah input" $W/out.html && bad "biaya batal ikut dijurnal" || ok "Biaya batal tidak dijurnal"
check "Branch Performance" "$(get h "/app/reports/branches?from=$YDAY&to=$TODAY")" 200; noerr "Branch Performance tanpa error"
grep -q "Laba bersih" $W/out.html && grep -q "Biaya operasional" $W/out.html && ok "Kolom biaya & laba bersih" || bad "kolom laba"

echo "== Tutup harian"
check "Halaman tutup harian (cabang)" "$(get r /app/finance/closing)" 200; noerr "Tutup harian tanpa error"
grep -q "1 shift masih berjalan" $W/out.html && ok "Shift berjalan terdeteksi" || { cp $W/out.html $W/closing-debug.html; bad "shift berjalan"; }
post r "/app/finance/closing?date=$TODAY" date=$TODAY 'note=Coba' >/dev/null
check "Kirim saat shift berjalan ditolak" "$(q "SELECT COUNT(*) FROM daily_closings WHERE branch_id=$BDG AND closing_date='$TODAY'")" 0
EXP=$(expected $SH)
post r /app/finance/cash action=close closing_cash=$((EXP-3000)) >/dev/null
check "Tutup shift: kas seharusnya termasuk biaya laci" "$(q "SELECT CONCAT(ROUND(expected_cash), '/', ROUND(difference)) FROM cashier_shifts WHERE id=$SH")" "$EXP/-3000"
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE branch_id=$BDG AND status='open'"
check "Kirim laporan tutup" "$(post r "/app/finance/closing?date=$TODAY" date=$TODAY 'note=Semua aman')" 303
CL=$(q "SELECT id FROM daily_closings WHERE branch_id=$BDG AND closing_date='$TODAY'")
[ -n "$CL" ] && ok "Laporan tersimpan" || bad "laporan tidak tersimpan"
check "Snapshot biaya hari ini (tanpa yang batal)" "$(q "SELECT ROUND(JSON_EXTRACT(totals, '$.expenses')) FROM daily_closings WHERE id=$CL")" 25000
check "Snapshot selisih kas = jumlah selisih shift hari ini" "$(q "SELECT ROUND(JSON_UNQUOTE(JSON_EXTRACT(totals, '$.cash_difference'))) FROM daily_closings WHERE id=$CL")" "$(q "SELECT ROUND(SUM(difference)) FROM cashier_shifts WHERE branch_id=$BDG AND DATE(opened_at)='$TODAY'")"
check "Snapshot penjualan = laporan" "$(q "SELECT ROUND(JSON_UNQUOTE(JSON_EXTRACT(totals, '$.net'))) FROM daily_closings WHERE id=$CL")" "$(q "SELECT ROUND(COALESCE(SUM(total),0)) FROM sales WHERE branch_id=$BDG AND status='completed' AND DATE(created_at)='$TODAY'")"
post r "/app/finance/closing?date=$TODAY" date=$TODAY >/dev/null
check "Tidak bisa dikirim dua kali" "$(q "SELECT COUNT(*) FROM daily_closings WHERE branch_id=$BDG AND closing_date='$TODAY'")" 1
check "Audit tutup harian" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='finance.closing_submitted' AND entity_id='$CL'")" 1
check "HO mendapat notifikasi" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='close:$CL' AND user_id=(SELECT id FROM users WHERE username='andi.w')")" 1
post r /app/finance/expenses action=void id=$EX1 'reason=Coba batal setelah tutup' >/dev/null
check "Biaya laci shift tertutup tidak bisa dibatalkan" "$(q "SELECT voided_at IS NULL FROM expenses WHERE id=$EX1")" 1
get r /app/finance/closing >/dev/null; grep -q "Laporan dikirim" $W/out.html && ok "Cabang melihat status terkirim" || bad "status terkirim"
check "HO: status semua cabang" "$(get h "/app/finance/closing?date=$TODAY")" 200; noerr "Status HO tanpa error"
grep -q "Terkirim" $W/out.html && grep -q "Belum tutup" $W/out.html && ok "Terkirim & belum tutup tampil" || bad "status cabang"
check "HO: detail cabang" "$(get h "/app/finance/closing?date=$TODAY&branch=$BDG")" 200; noerr "Detail HO tanpa error"
grep -q "Kas laci per shift" $W/out.html && ok "Rincian shift tampil" || bad "rincian shift"
check "Cetak laporan tutup" "$(get h "/app/finance/closing?date=$TODAY&branch=$BDG&print=1")" 200
grep -q "LAPORAN TUTUP HARIAN" $W/out.html && grep -q "Makan siang kuli angkut" $W/out.html && ok "Isi cetakan" || bad "isi cetakan"
check "Kasir bisa melihat tutup harian" "$(get k /app/finance/closing)" 200
grep -q "Kirim laporan tutup" $W/out.html && bad "kasir bisa mengirim" || ok "Kasir tidak bisa mengirim"
GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'")
get h "/app/finance/closing?date=$TODAY&branch=$GDG" >/dev/null; grep -q "Kas laci per shift" $W/out.html && bad "gudang dianggap cabang" || ok "Gudang tidak punya tutup harian"
# Cron: cabang yang berjualan kemarin tapi belum tutup -> admin cabang diingatkan.
php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron: pengingat belum tutup" "$(q "SELECT COUNT(*) > 0 FROM notifications WHERE dedupe_key = CONCAT('close-miss:', $BDG, ':$YDAY')")" 1

echo "== Impor data (Excel/CSV)"
# upload <user> <type> <action> <file> -> kode HTTP; halaman di $W/out.html
upload() { local T; T=$(tok $1 "/app/admin/import?type=$2"); curl -s -c "$(jar $1)" -b "$(jar $1)" -o "$W/out.html" -w '%{http_code}' "$B/app/admin/import" \
    --form-string "csrf=$T" --form-string "type=$2" --form-string "action=$3" -F "file=@$4"; }
confirm() { local T; T=$(tok $1 "/app/admin/import?type=$2"); local K; K=$(sed -n 's/.*name="token" value="\([a-f0-9]*\)".*/\1/p' "$W/out.html" | head -1)
    curl -s -c "$(jar $1)" -b "$(jar $1)" -o "$W/out.html" -w '%{http_code}' "$B/app/admin/import" -d "csrf=$T" -d "type=$2" -d action=import -d "token=$K"; }
check "Halaman impor (HO)" "$(get h /app/admin/import)" 200; noerr "Impor tanpa error"
check "Admin cabang tidak bisa impor" "$(get r /app/admin/import)" 403
curl -s -b "$(jar h)" "$B/app/admin/import?type=products&template=csv" -o $W/tpl.csv
check "Template CSV: BOM + header baku" "$(head -1 $W/tpl.csv | LC_ALL=C sed $'s/^\xef\xbb\xbf/BOM:/' | cut -d, -f1-4)" "BOM:product_code,product_name,sku,price"
curl -s -b "$(jar h)" "$B/app/admin/import?type=products&template=xlsx" -o $W/tpl.xlsx
P0=$(q "SELECT COUNT(*) FROM products"); V0=$(q "SELECT COUNT(*) FROM product_variants")
check "Template Excel dibaca balik (pratinjau)" "$(upload h products preview $W/tpl.xlsx)" 200; noerr "Pratinjau tanpa error"
grep -q "Semua baris valid" $W/out.html && ok "Template Excel valid tanpa diubah" || bad "template xlsx: $(grep -o '<td class="small">[^<]*' $W/out.html | head -3)"
check "Pratinjau tidak menyimpan apa pun" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM products), '/', (SELECT COUNT(*) FROM import_batches))")" "$P0/0"
cat > $W/prod-bad.csv <<'CSV'
product_code,product_name,category,sell_mode,width_cm,sku,color,color_hex,price
IMP-LINEN,Linen Impor,Linen Impor,meter,145,IMP-LINEN-KRM,Krem,#EEE2C8,"65.000"
IMP-LINEN,Linen Impor,Linen Impor,meter,145,IMP-LINEN-KRM,Krem dobel,,65000
IMP-BTN,Kancing Impor,Aksesoris Impor,pcs,,IMP-BTN-HTM,Hitam,,abc
IMP-RIB,Rib Impor,,meter,,EXISTINGSKU,Biru,,30000
CSV
SKU1=$(q "SELECT sku FROM product_variants ORDER BY id LIMIT 1"); sedi "s/EXISTINGSKU/$SKU1/" $W/prod-bad.csv
upload h products preview $W/prod-bad.csv >/dev/null
check "Kesalahan per baris" "$(grep -o '<td class="mono small nowrap">' $W/out.html | wc -l | tr -d ' ')" 3
grep -q "ganda di file" $W/out.html && grep -q "tidak valid" $W/out.html && grep -q "sudah dipakai produk" $W/out.html && ok "Pesan: SKU ganda, harga salah, SKU produk lain" || bad "pesan kesalahan: $(grep -o "<td class=\"small\">[^<]*" $W/out.html | head -3 | tr "\n" "|")"
grep -q 'name="token"' $W/out.html && bad "tombol impor muncul padahal ada kesalahan" || ok "Tidak bisa impor bila ada kesalahan"
cat > $W/prod.csv <<'CSV'
product_code,product_name,category,sell_mode,width_cm,sku,color,color_hex,price,cost_price
IMP-LINEN,Linen Impor,Linen Impor,meter,145,IMP-LINEN-KRM,Krem,#EEE2C8,"65.000",
IMP-LINEN,Linen Impor,Linen Impor,meter,145,IMP-LINEN-HJU,Hijau Sage,#9CAF88,65000,
IMP-BTN,Kancing Impor,Aksesoris Impor,pcs,,IMP-BTN-HTM,Hitam,,1500,700
CSV
upload h products preview $W/prod.csv >/dev/null; grep -q "Semua baris valid" $W/out.html && ok "File produk valid" || bad "produk: $(grep -o '<td class="small">[^<]*' $W/out.html | head -3)"
check "Impor produk" "$(confirm h products)" 303
check "Produk & varian bertambah" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM products) - $P0, '/', (SELECT COUNT(*) FROM product_variants) - $V0)")" "2/3"
check "Kategori dibuat, mode, lebar, harga" "$(q "SELECT CONCAT(c.name, '/', p.sell_mode, '/', ROUND(p.width_cm), '/', ROUND(v.price)) FROM products p JOIN product_categories c ON c.id=p.category_id JOIN product_variants v ON v.product_id=p.id WHERE v.sku='IMP-LINEN-KRM'")" "Linen Impor/length/145/65000"
check "Barcode internal dibuat" "$(q "SELECT LENGTH(barcode) FROM product_variants WHERE sku='IMP-LINEN-HJU'")" 13
check "HPP awal barang pcs" "$(q "SELECT ROUND(cost_price) FROM product_variants WHERE sku='IMP-BTN-HTM'")" 700
check "Batch impor tercatat" "$(q "SELECT CONCAT(type, '/', row_count) FROM import_batches WHERE summary IS NOT NULL ORDER BY id DESC LIMIT 1")" "products/3"
printf 'product_code,sku,price,color\nIMP-LINEN,IMP-LINEN-KRM,67500,\nIMP-LINEN,IMP-LINEN-NAV,66000,Navy\n' > $W/prod2.csv
upload h products preview $W/prod2.csv >/dev/null; get h /app/admin/import >/dev/null
grep -q "Kolom wajib tidak ada: product_name" $W/out.html && ok "Kolom wajib diperiksa" || bad "kolom wajib"
printf 'product_code,product_name,sku,price,color\nIMP-LINEN,,IMP-LINEN-KRM,67500,\nIMP-LINEN,,IMP-LINEN-NAV,66000,Navy\n' > $W/prod2.csv
upload h products preview $W/prod2.csv >/dev/null; confirm h products >/dev/null
check "Impor ulang: harga diperbarui, varian lama tetap, varian baru" "$(q "SELECT CONCAT(COUNT(*), '/', ROUND(MAX(CASE WHEN sku='IMP-LINEN-KRM' THEN price END)), '/', MAX(CASE WHEN sku='IMP-LINEN-KRM' THEN color_name END)) FROM product_variants WHERE sku LIKE 'IMP-LINEN-%'")" "3/67500/Krem"
check "Nama produk tetap (sel kosong)" "$(q "SELECT name FROM products WHERE code='IMP-LINEN'")" "Linen Impor"
check "Perubahan harga diaudit" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='products.price_changed' AND JSON_UNQUOTE(JSON_EXTRACT(meta, '$.source'))='import'")" 1
printf 'sku;harga\nIMP-LINEN-HJU;"62.500"\nTIDAK-ADA;1000\n' > $W/price.csv
upload h prices preview $W/price.csv >/dev/null; grep -q "TIDAK-ADA tidak ditemukan" $W/out.html && ok "Harga: SKU tidak dikenal ditolak" || bad "harga sku"
printf 'sku;harga\nIMP-LINEN-HJU;"62.500"\n' > $W/price.csv
upload h prices preview $W/price.csv >/dev/null; confirm h prices >/dev/null
check "Harga diperbarui (titik ribuan, pemisah ;)" "$(q "SELECT ROUND(price) FROM product_variants WHERE sku='IMP-LINEN-HJU'")" 62500
printf 'location_code,sku,length,qty,unit_cost,batch,bin\nGDG-PUSAT,IMP-LINEN-KRM,"50,5",,32000,B01,a-01-1\nGDG-PUSAT,IMP-LINEN-KRM,48,,34000,B01,A-01-1\nBDG-01,IMP-BTN-HTM,,500,700,,\nXXX-01,IMP-BTN-HTM,,5,,,\nBDG-01,IMP-LINEN-HJU,,10,,,\n' > $W/stock.csv
upload h stock preview $W/stock.csv >/dev/null
check "Stok: lokasi salah & kain tanpa panjang ditolak" "$(grep -o '<td class="mono small nowrap">' $W/out.html | wc -l | tr -d ' ')" 2
sedi '/XXX-01/d; /IMP-LINEN-HJU,,10/d' $W/stock.csv
R0=$(q "SELECT COUNT(*) FROM rolls")
upload h stock preview $W/stock.csv >/dev/null; grep -q "GDG-PUSAT: 2 roll" $W/out.html && ok "Pratinjau stok per lokasi" || bad "ringkasan stok"
check "Pratinjau stok tidak membuat roll" "$(q "SELECT COUNT(*) FROM rolls")" "$R0"
confirm h stock >/dev/null
check "Roll saldo awal dibuat (rak, batch)" "$(q "SELECT CONCAT(COUNT(*), '/', SUM(remaining_length), '/', MIN(bin_location), '/', MIN(batch)) FROM rolls r JOIN product_variants v ON v.id=r.variant_id WHERE v.sku='IMP-LINEN-KRM'")" "2/98.500/A-01-1/B01"
check "Ledger saldo awal" "$(q "SELECT CONCAT(COUNT(*), '/', SUM(qty)) FROM inventory_movements WHERE type='opening_balance' AND ref_type='import'")" "3/598.500"
check "Stok pcs cabang" "$(q "SELECT ROUND(b.qty) FROM inventory_balances b JOIN product_variants v ON v.id=b.variant_id WHERE v.sku='IMP-BTN-HTM' AND b.branch_id=$BDG")" 500
check "HPP rata-rata dari stok awal" "$(q "SELECT cost_price FROM product_variants WHERE sku='IMP-LINEN-KRM'")" "32974.62"
printf 'nama;telepon;jenis;kelompok;limit_kredit;tempo;alamat\nKonveksi Uji Impor;0812-1111-2222;grosir;Konveksi Impor;"5.000.000";30;Jl. Uji 1\nButik Impor;08123334444;eceran;;;0;\n' > $W/cust.csv
C0=$(q "SELECT COUNT(*) FROM customers")
upload h customers preview $W/cust.csv >/dev/null; confirm h customers >/dev/null
check "Pelanggan dibuat (header Indonesia)" "$(q "SELECT COUNT(*) FROM customers") - $C0" "$((C0+2)) - $C0"
check "Jenis, kelompok, limit kredit, tempo" "$(q "SELECT CONCAT(c.type, '/', g.name, '/', ROUND(c.credit_limit), '/', c.payment_terms, '/', c.code LIKE 'CUST-%') FROM customers c JOIN customer_groups g ON g.id=c.group_id WHERE c.phone='0812-1111-2222'")" "wholesale/Konveksi Impor/5000000/30/1"
printf 'nama;telepon;limit_kredit\nKonveksi Uji Impor Baru;0812-1111-2222;7500000\n' > $W/cust2.csv
upload h customers preview $W/cust2.csv >/dev/null; confirm h customers >/dev/null
check "Impor ulang dicocokkan dengan telepon (tidak ganda)" "$(q "SELECT CONCAT(COUNT(*), '/', MAX(name), '/', ROUND(MAX(credit_limit)), '/', MAX(type)) FROM customers WHERE phone='0812-1111-2222'")" "1/Konveksi Uji Impor Baru/7500000/wholesale"
python3 - "$W/sup.xlsx" <<'PY'
import sys, zipfile
rows = [["code", "name", "contact_name", "phone", "payment_terms", "bank_account"], ["SUP-IMP-01", "PT Benang Impor", "Sari", "0225551234", 45, "0012345678"], [], ["sup-imp-02", "CV Kain Ekspor", None, None, 14, None]]
ss = []; idx = {}
def si(s):
    if s not in idx: idx[s] = len(ss); ss.append(s)
    return idx[s]
cols = "ABCDEF"; xr = []
for r, row in enumerate(rows, 1):
    cells = []
    for c, v in enumerate(row):
        ref = f"{cols[c]}{r}"
        if v is None: continue
        if isinstance(v, int): cells.append(f'<c r="{ref}"><v>{v}</v></c>')
        elif r == 4 and c == 1: cells.append(f'<c r="{ref}" t="inlineStr"><is><t>{v}</t></is></c>')
        else: cells.append(f'<c r="{ref}" t="s"><v>{si(v)}</v></c>')
    if cells: xr.append(f'<row r="{r}">{"".join(cells)}</row>')
z = zipfile.ZipFile(sys.argv[1], "w")
z.writestr("[Content_Types].xml", '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>')
z.writestr("xl/workbook.xml", '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Supplier" sheetId="1" r:id="rId7"/></sheets></workbook>')
z.writestr("xl/_rels/workbook.xml.rels", '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="x" Target="worksheets/data.xml"/></Relationships>')
z.writestr("xl/sharedStrings.xml", '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' + "".join(f"<si><t>{s}</t></si>" for s in ss) + "</sst>")
z.writestr("xl/worksheets/data.xml", '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' + "".join(xr) + "</sheetData></worksheet>")
z.close()
PY
upload h suppliers preview $W/sup.xlsx >/dev/null; grep -q "Semua baris valid" $W/out.html && ok "Excel supplier (shared/inline string, lembar dari relasi)" || bad "xlsx supplier: $(grep -o '<td class="small">[^<]*' $W/out.html | head -3)"
confirm h suppliers >/dev/null
check "Supplier dari Excel" "$(q "SELECT GROUP_CONCAT(CONCAT(code, ':', payment_terms, ':', COALESCE(bank_account, '-')) ORDER BY code) FROM suppliers WHERE code LIKE 'SUP-IMP-%'")" "SUP-IMP-01:45:0012345678,SUP-IMP-02:14:-"
printf 'x' > $W/old.xls
upload h suppliers preview $W/old.xls >/dev/null; get h /app/admin/import >/dev/null; grep -q "harus .xlsx atau .csv" $W/out.html && ok "Format .xls ditolak" || bad "format xls"
check "Audit impor" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='admin.data_imported'")" 7
get h /app/admin/import >/dev/null; grep -q "sup.xlsx" $W/out.html && ok "Riwayat impor tampil" || bad "riwayat impor"
post h /app/admin/users/new 'name=Audi Impor' username=audi.impor email=audi.impor@kain.test role_id=$(q "SELECT id FROM roles WHERE code='auditor' AND company_id=(SELECT company_id FROM branches WHERE id=$BDG)") "branch_ids[]=$BDG" 'password=AudiImpor#2026' >/dev/null
q "UPDATE users SET must_change_password=0 WHERE username='audi.impor'"
login a audi.impor 'AudiImpor#2026'
check "Auditor bisa melihat tanpa form" "$(get a /app/admin/import)" 200
grep -q 'type="file"' $W/out.html && bad "auditor melihat form unggah" || ok "Auditor tanpa form unggah"

echo "== Keamanan: matriks akses menu"
login w wawan.gdg 'WawanGdg#2026'
for who in "h andi.w" "r rina.bdg" "w wawan.gdg" "k $K" "a audi.impor"; do
    set -- $who; u=$1; name=$2; bad_n=0; total=0
    while read -r url want; do
        total=$((total+1)); code=$(get $u "$url")
        if [ "$want" = deny ] && [ "$code" != 403 ]; then bad_n=$((bad_n+1)); echo "     $name $url: $code (harus 403)"; fi
        if [ "$want" = allow ] && [ "$code" != 200 ]; then bad_n=$((bad_n+1)); echo "     $name $url: $code (harus 200)"; fi
        if [ "$code" = 200 ] && grep -qiE "fatal error|uncaught|warning</b>" $W/out.html; then bad_n=$((bad_n+1)); echo "     $name $url: pesan PHP"; fi
    done < <(php "$T/access-matrix.php" "$name")
    [ $bad_n = 0 ] && ok "Matriks akses $name ($total menu)" || bad "matriks akses $name: $bad_n tidak sesuai"
done
check "Tanpa login diarahkan ke login" "$(curl -s -o /dev/null -w '%{http_code}' $B/app/finance/expenses)" 303

echo "== Keamanan: isolasi antar perusahaan"
login v vendor.uji 'VendorTest#2026'
post v /app/platform/companies action=create code=KAIN-LAIN 'name=PT Kain Lain' >/dev/null
C2=$(q "SELECT id FROM companies WHERE code='KAIN-LAIN'")
post v /app/platform/admins action=create company_id=$C2 'name=Lain HO' username=lain.ho email=lain@lain.test 'password=LainHO#20261' >/dev/null
login x lain.ho 'LainHO#20261'
check "HO perusahaan lain masuk" "$(get x /app/dashboard)" 200
C1=$(q "SELECT company_id FROM branches WHERE id=$BDG")
id1() { q "SELECT MAX(id) FROM $1 WHERE company_id=$C1"; }
leak=0; n=0
for url in "/app/sales/history/$(id1 sales)" "/app/sales/receipt/$(id1 sales)" "/app/sales/receipt/$(id1 sales)/escpos" "/app/products/catalog/$(id1 products)" \
    "/app/inventory/rolls/$(id1 rolls)" "/app/purchasing/orders/$(id1 purchase_orders)" "/app/purchasing/orders/$(id1 purchase_orders)/print" \
    "/app/purchasing/requests/$(id1 purchase_requests)" "/app/purchasing/suppliers/$(id1 suppliers)" "/app/customers/list/$(id1 customers)" \
    "/app/sales/orders/$(id1 sales_orders)" "/app/sales/returns/$(id1 sales_returns)" "/app/transfers/requests/$(id1 transfers)" \
    "/app/inventory/opname/$(id1 stock_opnames)" "/app/warehouse/receiving/$(id1 goods_receipts)" "/app/admin/branches/$BDG" "/app/admin/users/$RINA" \
    "/app/admin/pricing/$(id1 price_lists)" "/app/files/product/$(id1 products)" "/app/sales/pos/variant/$(id1 product_variants)" \
    "/app/finance/closing?branch=$BDG&date=$TODAY" "/app/inventory/ledger?variant=$(id1 product_variants)"; do
    n=$((n+1)); code=$(get x "$url")
    # Halaman daftar ber-filter (?…) boleh 200 asalkan tidak memuat data perusahaan lain.
    if [ "$code" = 200 ] && [ "${url#*\?}" = "$url" ] && ! grep -q "tidak ditemukan\|Pilih cabang" $W/out.html; then leak=$((leak+1)); echo "     bocor: $url ($code)"; fi
    grep -q "Kain Nusantara\|Cabang Bandung\|rina.bdg\|$SKU1" $W/out.html && { leak=$((leak+1)); echo "     data perusahaan lain tampil: $url"; }
done
[ $leak = 0 ] && ok "Dokumen perusahaan lain tidak dapat dibuka ($n URL)" || bad "isolasi: $leak kebocoran"
EX9=$(q "SELECT MAX(id) FROM expenses WHERE company_id=$C1 AND voided_at IS NULL")
post x /app/finance/expenses action=void id=$EX9 'reason=Coba dari perusahaan lain' >/dev/null
check "Batal biaya perusahaan lain ditolak" "$(q "SELECT voided_at IS NULL FROM expenses WHERE id=$EX9")" 1
post x /app/admin/import action=preview type=stock >/dev/null
printf 'location_code,sku,qty\nBDG-01,IMP-BTN-HTM,5\n' > $W/x.csv
upload x stock preview $W/x.csv >/dev/null
grep -q "Lokasi \"BDG-01\" tidak ditemukan\|Lokasi &quot;BDG-01&quot; tidak ditemukan" $W/out.html && ok "Impor stok ke lokasi perusahaan lain ditolak" || bad "impor lintas perusahaan"
check "Pindah ke cabang perusahaan lain ditolak" "$(post x /app/branch/switch branch_id=$BDG >/dev/null; q "SELECT 1")" 1
get x /app/dashboard >/dev/null; grep -q "Cabang Bandung" $W/out.html && bad "cabang perusahaan lain terpilih" || ok "Cabang perusahaan lain tidak terpilih"
check "Pencarian varian tidak lintas perusahaan" "$(curl -s -b "$(jar x)" "$B/app/api/variants?q=IMP-LINEN" | grep -c IMP-LINEN)" 0

echo "== Keamanan: header & unggahan"
H=$(curl -s -D - -o /dev/null -b "$(jar h)" $B/app/finance/expenses)
echo "$H" | grep -qi "^content-security-policy: default-src 'self'; script-src 'self' 'nonce-" && ok "CSP dengan nonce" || bad "CSP"
echo "$H" | grep -qi "object-src 'none'" && echo "$H" | grep -qi "base-uri 'self'" && ok "CSP: object-src none, base-uri self" || bad "CSP detail"
echo "$H" | grep -qi "^x-content-type-options: nosniff" && echo "$H" | grep -qi "^x-frame-options: DENY" && echo "$H" | grep -qi "^permissions-policy: camera=(self)" && ok "nosniff, X-Frame-Options, Permissions-Policy" || bad "header keamanan"
N1=$(echo "$H" | sed -n "s/.*'nonce-\([A-Za-z0-9_-]*\)'.*/\1/p" | head -1); N2=$(curl -s -D - -o /dev/null $B/app/login | sed -n "s/.*'nonce-\([A-Za-z0-9_-]*\)'.*/\1/p" | head -1)
[ -n "$N1" ] && [ "$N1" != "$N2" ] && ok "Nonce berbeda per permintaan" || bad "nonce sama"
curl -s -D - -o /dev/null $B/ | grep -qi "^content-security-policy" && ok "CSP juga di website publik" || bad "CSP publik"
get h "/app/finance/journal?print=1" >/dev/null; get h /app/sales/receipt/$(id1 sales) >/dev/null; grep -q '<script nonce="' $W/out.html && ok "Skrip inline memakai nonce" || bad "nonce skrip inline"
! grep -rqE ' on(click|change|load|submit|input)="|javascript:' "$ROOT/app/Views" && ok "Tidak ada handler inline di view" || bad "handler inline tersisa"
grep -q "Set-Cookie: joinner_session=.*HttpOnly.*SameSite=Lax\|Set-Cookie: joinner_session=.*SameSite=Lax.*HttpOnly" <(curl -s -D - -o /dev/null $B/app/login) && ok "Cookie sesi HttpOnly + SameSite" || bad "cookie sesi"
# Foto produk palsu (PHP berekstensi .jpg) ditolak.
printf '<?php echo 1; ?>' > $W/evil.jpg
PID=$(q "SELECT MAX(id) FROM products WHERE company_id=$C1")
TK=$(tok h /app/products/catalog/$PID)
curl -s -b "$(jar h)" -o $W/out.html -w '' "$B/app/products/catalog/$PID" --form-string "csrf=$TK" -F "photo=@$W/evil.jpg;type=image/jpeg" --form-string code=X >/dev/null
check "File PHP sebagai foto tidak tersimpan" "$(find "$ROOT/storage/uploads-test" -type f -exec grep -l '<?php' {} + 2>/dev/null | wc -l | tr -d ' ')" 0
ls "$ROOT/public_html" | grep -qE "uploads|storage" && bad "folder unggahan di public_html" || ok "Unggahan di luar public_html"
check "Folder storage tidak dapat diakses web" "$(curl -s -o /dev/null -w '%{http_code}' $B/../storage/backups)" 404
N0=$(q "SELECT COUNT(*) FROM expense_categories")
check "POST tanpa CSRF ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar h)" -d action=category -d name=TanpaToken $B/app/finance/expenses)/$(q "SELECT COUNT(*) FROM expense_categories")" "303/$N0"
check "JSON tanpa CSRF ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar r)" -H 'Content-Type: application/json' -d '{}' $B/app/sales/pos/checkout)" 419

echo "== Backup offsite (S3-compatible)"
sig() { php -r 'require getenv("ROOT")."/app/Offsite.php"; $a = json_decode($argv[1], true); echo substr(Offsite::authorization(...$a), -64);' -- "$1"; }
export ROOT
E=$(php -r 'echo hash("sha256", "");')
check "SigV4 = vektor uji AWS (get-vanilla)" "$(sig '["GET","/",[],{"host":"example.amazonaws.com","x-amz-date":"20150830T123600Z"},"'$E'","AKIDEXAMPLE","wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY","us-east-1","service"]')" 5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31
check "SigV4 = contoh AWS S3 GetObject" "$(sig '["GET","/test.txt",[],{"host":"examplebucket.s3.amazonaws.com","range":"bytes=0-9","x-amz-content-sha256":"'$E'","x-amz-date":"20130524T000000Z"},"'$E'","AKIAIOSFODNN7EXAMPLE","wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY","us-east-1","s3"]')" f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41
check "SigV4 = contoh AWS S3 ListObjects (query)" "$(sig '["GET","/",{"max-keys":"2","prefix":"J"},{"host":"examplebucket.s3.amazonaws.com","x-amz-content-sha256":"'$E'","x-amz-date":"20130524T000000Z"},"'$E'","AKIAIOSFODNN7EXAMPLE","wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY","us-east-1","s3"]')" 34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7
S3=$W/s3; rm -rf "$S3"; mkdir -p "$S3"
(cd "$ROOT" && php -S localhost:8098 tests/fake-s3.php > "$W/s3.log" 2>&1) & S3PID=$!
for i in $(seq 1 30); do curl -s -o /dev/null localhost:8098 && break; sleep 0.2; done
offcfg() { cat > $W/config.offsite.php <<PHP
<?php
\$c = require '$ROOT/config/config.test.php';
\$c['backup']['offsite'] = ['endpoint' => 'http://localhost:8098', 'region' => 'auto', 'bucket' => 'uji-bucket', 'key' => 'UJIKEY', 'secret' => '$1',
    'prefix' => 'joinner-uji/', 'keep_days' => 30, 'encrypt_key' => '$2'];
return \$c;
PHP
}
offcfg UJISECRET kunci-enkripsi-uji
OUT=$(JOINNER_CONFIG=$W/config.offsite.php php "$ROOT/database/backup.php" 2>&1)
echo "$OUT" | grep -q "Offsite: joinner-uji/.*\.sql\.gz\.enc (terenkripsi)" && ok "Backup + kirim offsite terenkripsi" || bad "offsite: $OUT"
OBJ=$(ls "$S3/uji-bucket/joinner-uji/" | head -1); LOCAL=$(ls -t "$ROOT/storage/backups-test/"*.sql.gz | head -1)
[ -n "$OBJ" ] && ok "Objek tersimpan di bucket: $OBJ" || bad "objek tidak ada"
check "Isi offsite terenkripsi (bukan gzip)" "$(head -c 9 "$S3/uji-bucket/joinner-uji/$OBJ")" "JNPOSENC1"
check "File .enc sementara dihapus" "$(ls "$ROOT/storage/backups-test/" | grep -c '\.enc$')" 0
JOINNER_CONFIG=$W/config.offsite.php php "$ROOT/database/backup.php" --decrypt="$S3/uji-bucket/joinner-uji/$OBJ" --out=$W/restored.sql.gz >/dev/null
cmp -s $W/restored.sql.gz "$LOCAL" && ok "Dekripsi = file backup asli" || bad "hasil dekripsi berbeda"
offcfg UJISECRET kunci-salah
JOINNER_CONFIG=$W/config.offsite.php php "$ROOT/database/backup.php" --decrypt="$S3/uji-bucket/joinner-uji/$OBJ" --out=$W/x.gz >/dev/null 2>&1 && bad "kunci salah bisa membuka" || ok "Kunci enkripsi salah ditolak"
check "Status offsite tercatat" "$(q "SELECT status FROM system_runs WHERE task='offsite'")" ok
for i in 1 2 3 4; do printf 'lama' > "$S3/uji-bucket/joinner-uji/lama-$i.sql.gz"; touch -t 202601010000 "$S3/uji-bucket/joinner-uji/lama-$i.sql.gz"; done
printf 'lain' > "$S3/uji-bucket/lain.txt"; touch -t 202601010000 "$S3/uji-bucket/lain.txt"
offcfg UJISECRET ''
OUT=$(JOINNER_CONFIG=$W/config.offsite.php php "$ROOT/database/cron.php" 2>&1)
echo "$OUT" | grep -q "Offsite: joinner-uji/.*\.sql\.gz$" && ok "Cron mengirim backup offsite (tanpa enkripsi)" || bad "cron offsite: $OUT"
check "Salinan > keep_days dihapus, 3 terbaru disimpan" "$(ls "$S3/uji-bucket/joinner-uji/" | wc -l | tr -d ' ')" 3
check "Objek di luar prefix tidak disentuh" "$(ls "$S3/uji-bucket/lain.txt" | wc -l | tr -d ' ')" 1
check "Tanpa enkripsi: gzip utuh" "$(LATEST=$(ls -t "$S3/uji-bucket/joinner-uji/"*.sql.gz | head -1); gzip -t "$LATEST" && echo ok)" ok
offcfg SALAH ''
JOINNER_CONFIG=$W/config.offsite.php php "$ROOT/database/backup.php" >/dev/null 2>&1 && bad "rahasia salah berhasil" || ok "Rahasia salah: backup offsite gagal (kode keluar ≠ 0)"
check "Pesan error dari penyimpanan tercatat" "$(q "SELECT CONCAT(status, '/', message LIKE '%SignatureDoesNotMatch%') FROM system_runs WHERE task='offsite'")" "error/1"
kill $S3PID 2>/dev/null; wait $S3PID 2>/dev/null
login v vendor.uji 'VendorTest#2026'; get v /app/platform/health >/dev/null
grep -q "Salinan offsite (S3/R2)" $W/out.html && grep -q "Backup offsite" $W/out.html && ok "Health: status offsite & riwayat" || bad "health offsite"
grep -q "UJISECRET\|SALAH'" $W/out.html && bad "rahasia tampil di Health" || ok "Rahasia tidak ditampilkan"

echo "== Loyalitas: poin, tingkatan, voucher ulang tahun"
CU=$(q "SELECT id FROM customers WHERE phone='08123334444'")
login r rina.bdg 'RinaCab#2026'
get r /app/sales/pos >/dev/null; grep -q '&quot;points&quot;' $W/out.html && bad "metode Poin muncul saat program nonaktif" || ok "Program nonaktif: tanpa metode Poin"
check "Halaman Loyalty (HO)" "$(get h /app/customers/loyalty)" 200; noerr "Loyalty tanpa error"
check "Aturan tidak valid ditolak" "$(post h /app/customers/loyalty action=settings loyalty_enabled=1 loyalty_earn_per=0 loyalty_point_value=100 loyalty_min_redeem=50 loyalty_expiry_months=12 birthday_voucher_value=50000 birthday_voucher_days=14 birthday_min_purchase=0)" 422
check "Aktifkan program" "$(post h /app/customers/loyalty action=settings loyalty_enabled=1 loyalty_earn_per=10.000 loyalty_point_value=100 loyalty_min_redeem=50 loyalty_expiry_months=12 birthday_voucher_value=50000 birthday_voucher_days=14 birthday_min_purchase=0)" 303
check "Program aktif tersimpan" "$(q "SELECT value FROM company_settings WHERE setting_key='loyalty_enabled'")" 1
post h /app/customers/loyalty action=tier name=Gold min_spend=100.000 multiplier=2 >/dev/null
check "Tingkatan Gold ×2" "$(q "SELECT CONCAT(ROUND(min_spend), '/', multiplier) FROM loyalty_tiers WHERE name='Gold'")" "100000/2.00"
check "Admin cabang tidak bisa mengubah aturan" "$(post r /app/customers/loyalty action=tier name=Diamond min_spend=1 multiplier=3)" 403
check "Kasir melihat Loyalty" "$(get k /app/customers/loyalty)" 200
grep -q 'name="loyalty_earn_per"' $W/out.html && bad "kasir melihat form aturan" || ok "Kasir tanpa form aturan"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
get r /app/sales/pos >/dev/null; grep -q '&quot;points&quot;:&quot;Poin&quot;' $W/out.html && ok "POS: metode Poin tersedia" || bad "metode poin"
# Kancing hasil impor (500 pcs di cabang), harga dinaikkan agar transaksi cukup besar untuk tingkatan Gold.
PV=$(q "SELECT id FROM product_variants WHERE sku='IMP-BTN-HTM'"); q "UPDATE product_variants SET price=20000 WHERE id=$PV"; PP=20000
QTY=$(( (600000 + PP - 1) / PP ))
C=$(poscsrf r)
_r=$(co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CU,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"$QTY\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*QTY+50000))\"}]}")
S1=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); T1=$(q "SELECT ROUND(total) FROM sales WHERE id=$S1")
E1=$(( T1 * 2 / 10000 ))
check "Poin didapat = total ×2 (Gold) / 10.000" "$(echo "$_r" | sed -n 's/.*"points_earned":\([0-9]*\).*/\1/p')" "$E1"
check "Saldo = buku poin" "$(q "SELECT CONCAT(points_balance, '/', (SELECT SUM(points) FROM loyalty_ledger WHERE customer_id=$CU)) FROM customers WHERE id=$CU")" "$E1/$E1"
check "Poin berlaku 12 bulan" "$(q "SELECT expires_on = DATE_ADD(CURDATE(), INTERVAL 12 MONTH) FROM loyalty_ledger WHERE sale_id=$S1")" 1
_r=$(curl -s -b "$(jar r)" "$B/app/sales/pos/customers?q=08123334444")
check "Pencarian POS: poin & tingkat" "$(echo "$_r" | python3 -c 'import json,sys; c=json.load(sys.stdin)["results"][0]["loyalty"]; print(c["points"], c["tier"], c["point_value"])')" "$E1 Gold 100"
get r /app/sales/receipt/$S1 >/dev/null; grep -q "Poin didapat" $W/out.html && grep -q "Saldo poin" $W/out.html && ok "Struk menampilkan poin" || bad "struk poin"
# Penukaran poin.
pay() { co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$1,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[$2]}"; }
pchk() { local r; r=$(pay "$1" "$2"); echo "$r" | grep -q "$4" && ok "$3" || bad "$3: $r"; }
CP=",\"customer_id\":$CU"
pchk "$CP" "{\"method\":\"points\",\"amount\":\"5050\"},{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}" "Poin bukan kelipatan nilai poin ditolak" kelipatan
pchk "$CP" "{\"method\":\"points\",\"amount\":\"3000\"},{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}" "Di bawah minimal tukar ditolak" "Minimal penukaran 50 poin"
pchk "$CP" "{\"method\":\"points\",\"amount\":\"$(( (E1+10)*100 ))\"},{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}" "Melebihi saldo ditolak" "Poin pelanggan hanya $E1"
pchk "" "{\"method\":\"points\",\"amount\":\"5000\"},{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}" "Poin tanpa pelanggan ditolak" "pelanggan terdaftar"
_r=$(pay "$CP" "{\"method\":\"points\",\"amount\":\"5000\"},{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}")
S2=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); T2=$(q "SELECT ROUND(total) FROM sales WHERE id=$S2")
[ -n "$S2" ] && ok "Bayar sebagian dengan 50 poin" || bad "bayar poin: $_r"
check "Pembayaran poin tercatat" "$(q "SELECT CONCAT(ROUND(amount), '/', reference) FROM payments WHERE sale_id=$S2 AND method='points'")" "5000/50 poin"
E2=$(( (T2 - 5000) * 2 / 10000 ))
check "Poin ditukar & poin dari sisa bayar" "$(q "SELECT GROUP_CONCAT(CONCAT(kind, ':', points) ORDER BY id) FROM loyalty_ledger WHERE sale_id=$S2")" "redeem:-50,earn:$E2"
B2=$((E1 - 50 + E2))
check "Saldo setelah tukar" "$(q "SELECT points_balance FROM customers WHERE id=$CU")" "$B2"
get h "/app/finance/journal?from=$TODAY&to=$TODAY" >/dev/null
grep -q ">6201<" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal: poin ditukar ke akun loyalitas, seimbang" || bad "jurnal loyalitas"
check "Void mengembalikan poin" "$(post r /app/sales/history/$S2 action=void 'reason=Pelanggan batal beli' >/dev/null; q "SELECT CONCAT((SELECT status FROM sales WHERE id=$S2), '/', points_balance, '/', (SELECT SUM(points) FROM loyalty_ledger WHERE sale_id=$S2)) FROM customers WHERE id=$CU")" "void/$E1/0"
# Retur penjualan yang sebagian dibayar poin: porsi poin kembali sebagai poin, sisanya uang.
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$CP,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"4\"}],\"payments\":[{\"method\":\"points\",\"amount\":\"10000\"},{\"method\":\"cash\",\"amount\":\"$((PP*4))\"}]}")
S3=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); T3=$(q "SELECT ROUND(total) FROM sales WHERE id=$S3"); L3=$(q "SELECT id FROM sale_lines WHERE sale_id=$S3")
BAL3=$(q "SELECT points_balance FROM customers WHERE id=$CU")
post r "/app/sales/returns/new?sale=$S3" sale_id=$S3 "qty[$L3]=4" reason=wrong_item condition=good refund_method=cash >/dev/null
check "Retur: uang kembali = total − porsi poin" "$(q "SELECT ROUND(refund_amount) FROM sales_returns WHERE sale_id=$S3")" "$((T3 - 10000))"
check "Retur: 100 poin kembali, poin didapat dibatalkan" "$(q "SELECT SUM(points) FROM loyalty_ledger WHERE sale_id=$S3")" 0
check "Saldo setelah retur penuh" "$(q "SELECT points_balance FROM customers WHERE id=$CU")" "$((BAL3 - $(q "SELECT points FROM loyalty_ledger WHERE sale_id=$S3 AND kind='earn'") + 100))"
# Penyesuaian manual.
check "Admin cabang menambah poin bonus" "$(post r /app/customers/list/$CU action=points points=100 'points_note=Bonus pembukaan toko' >/dev/null; q "SELECT CONCAT(kind, ':', points) FROM loyalty_ledger WHERE customer_id=$CU ORDER BY id DESC LIMIT 1")" "bonus:100"
BAL=$(q "SELECT points_balance FROM customers WHERE id=$CU")
post r /app/customers/list/$CU action=points points=-$((BAL+1)) 'points_note=Koreksi terlalu besar' >/dev/null
check "Koreksi melebihi saldo ditolak" "$(q "SELECT points_balance FROM customers WHERE id=$CU")" "$BAL"
get r /app/customers/list/$CU >/dev/null; grep -q "Loyalitas" $W/out.html && grep -q "Gold" $W/out.html && ok "Halaman pelanggan: panel loyalitas" || bad "panel loyalitas"
check "Audit penyesuaian poin" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='customers.points_adjusted' AND entity_id='$CU'")" 1
# Kedaluwarsa (FIFO): poin bonus lama lewat masa berlaku.
q "UPDATE loyalty_ledger SET expires_on = DATE_SUB(CURDATE(), INTERVAL 1 DAY) WHERE customer_id=$CU AND kind='bonus'"
VALID=$(q "SELECT SUM(points) FROM loyalty_ledger WHERE customer_id=$CU AND points > 0 AND (expires_on IS NULL OR expires_on >= CURDATE())")
EXPECT=$(( BAL < VALID ? BAL : VALID ))
# Ulang tahun hari ini + email.
q "UPDATE customers SET birth_date = CONCAT('1990-', DATE_FORMAT(CURDATE(), '%m-%d')), email='butik@impor.test' WHERE id=$CU"
[ "$(date +%m-%d)" = "02-29" ] && q "UPDATE customers SET birth_date='1992-02-29' WHERE id=$CU"
M0=$(grep -c "Hadiah ulang tahun dari" "$ROOT/storage/logs/mail.log" 2>/dev/null); M0=${M0:-0}
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron: poin kedaluwarsa dipotong" "$(q "SELECT points_balance FROM customers WHERE id=$CU")" "$EXPECT"
check "Saldo tetap = buku poin" "$(q "SELECT points_balance = (SELECT SUM(points) FROM loyalty_ledger WHERE customer_id=$CU) FROM customers WHERE id=$CU")" 1
VC=$(q "SELECT code FROM vouchers WHERE customer_id=$CU AND source='birthday'")
check "Voucher ulang tahun dibuat" "$(q "SELECT CONCAT(ROUND(value), '/', usage_limit, '/', DATEDIFF(ends_on, starts_on)) FROM vouchers WHERE code='$VC'")" "50000/1/13"
check "Email ucapan ulang tahun terkirim" "$(grep -c "Hadiah ulang tahun dari" "$ROOT/storage/logs/mail.log")" "$((M0+1))"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron kedua tidak membuat voucher ganda" "$(q "SELECT COUNT(*) FROM vouchers WHERE customer_id=$CU AND source='birthday'")" 1
check "Voucher pelanggan lain ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar r)" "$B/app/sales/pos/voucher?code=$VC&subtotal=200000")" 422
check "Voucher untuk pemiliknya" "$(curl -s -b "$(jar r)" "$B/app/sales/pos/voucher?code=$VC&subtotal=200000&customer=$CU" | python3 -c 'import json,sys; print(json.load(sys.stdin)["amount"])')" 50000
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"voucher_code\":\"$VC\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"$QTY\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*QTY))\"}]}")
echo "$_r" | grep -q "khusus untuk pelanggan" && ok "Checkout: voucher ulang tahun tanpa pemilik ditolak" || bad "voucher tanpa pemilik: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$CP,\"voucher_code\":\"$VC\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"$QTY\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*QTY))\"}]}")
check "Checkout dengan voucher ulang tahun" "$(q "SELECT CONCAT(ROUND(voucher_amount), '/', (SELECT used_count FROM vouchers WHERE code='$VC')) FROM sales WHERE id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "50000/1"
_r=$(curl -s -b "$(jar r)" "$B/app/sales/pos/customers?q=08123334444" | python3 -c 'import json,sys; print(len(json.load(sys.stdin)["results"][0]["loyalty"]["vouchers"]))')
check "Voucher terpakai tidak tampil lagi di POS" "$_r" 0
printf 'name,phone,tanggal_lahir\nPelanggan Lahir,0899111222,23/04/1991\n' > $W/cust3.csv
upload h customers preview $W/cust3.csv >/dev/null; confirm h customers >/dev/null
check "Impor tanggal lahir (dd/mm/yyyy)" "$(q "SELECT birth_date FROM customers WHERE phone='0899111222'")" "1991-04-23"
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== Promo otomatis: beli X dapat Y, paket, happy hour"
JKT=$(q "SELECT id FROM branches WHERE code='JKT-01'")
check "Tab promo" "$(get h '/app/admin/pricing?tab=promos')" 200; noerr "Promo tanpa error"
check "Admin cabang tidak bisa membuat promo" "$(post r /app/admin/pricing action=promo name=X kind=bxgy buy=1 get=1 pct=100)" 403
post h /app/admin/pricing action=promo 'name=Kancing beli 3 gratis 1' kind=bxgy product_code=IMP-BTN buy=3 get=1 pct=100 >/dev/null
BX=$(q "SELECT id FROM promotions WHERE name='Kancing beli 3 gratis 1'")
[ -n "$BX" ] && ok "Promo beli 3 gratis 1 dibuat" || bad "promo bxgy: $(flashmsg)"
post h /app/admin/pricing action=promo 'name=Salah' kind=bxgy product_code=TIDAK-ADA buy=3 get=1 pct=100 >/dev/null
check "Kode produk tidak dikenal ditolak" "$(q "SELECT COUNT(*) FROM promotions WHERE name='Salah'")" 0
post h /app/admin/pricing action=promo 'name=HH tanpa jam' kind=happy_hour pct=10 >/dev/null
check "Happy hour tanpa jam ditolak" "$(q "SELECT COUNT(*) FROM promotions WHERE name='HH tanpa jam'")" 0
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
prev() { curl -s -b "$(jar r)" "$B/app/sales/pos/promotions?lines=$(python3 -c 'import sys,urllib.parse; print(urllib.parse.quote(sys.argv[1]))' "$1")"; }
_p=$(prev '[{"v":'$PV',"q":"8"}]' | python3 -c 'import json,sys; d=json.load(sys.stdin); print(d["total"], d["applied"][0]["name"] if d["applied"] else "-")')
check "Pratinjau: 8 pcs → 2 gratis (Rp 40.000)" "$_p" "40000 Kancing beli 3 gratis 1"
_p=$(prev '[{"v":'$PV',"q":"3"}]' | python3 -c 'import json,sys; print(json.load(sys.stdin)["total"])')
check "Pratinjau: 3 pcs belum dapat" "$_p" 0
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"8\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"120000\"}]}")
SP=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
check "Checkout: promo dipotong dari total" "$(q "SELECT CONCAT(ROUND(subtotal), '/', ROUND(promo_total), '/', ROUND(total)) FROM sales WHERE id=$SP")" "160000/40000/120000"
check "Promo tercatat di transaksi" "$(q "SELECT CONCAT(promotion_id, '/', ROUND(amount)) FROM sale_promotions WHERE sale_id=$SP")" "$BX/40000"
get r /app/sales/receipt/$SP >/dev/null; grep -q "Promo Kancing beli 3 gratis 1" $W/out.html && ok "Struk menampilkan promo" || bad "struk promo"
post h /app/admin/pricing action=toggle_promo id=$BX >/dev/null
_p=$(prev '[{"v":'$PV',"q":"8"}]' | python3 -c 'import json,sys; print(json.load(sys.stdin)["total"])')
check "Promo nonaktif tidak berlaku" "$_p" 0
# Paket kain + aksesoris: 3 m kain (produk roll di cabang) + 1 kancing, diskon 10%.
read RL KV KP <<< "$(q "SELECT r.id, r.variant_id, p.code FROM rolls r JOIN product_variants v ON v.id=r.variant_id JOIN products p ON p.id=v.product_id
    WHERE r.branch_id=$BDG AND r.status IN ('available','partial') AND r.remaining_length >= 5 AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=r.id) ORDER BY r.id LIMIT 1")"
post h /app/admin/pricing action=promo 'name=Paket kain + kancing' kind=bundle product_code=$KP buy=3 b_product_code=IMP-BTN get=1 pct=10 >/dev/null
BU=$(q "SELECT id FROM promotions WHERE name='Paket kain + kancing'")
[ -n "$BU" ] && ok "Promo paket dibuat" || bad "promo paket: $(flashmsg)"
KPRICE=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$KV")
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$KV,\"uom\":\"m\",\"qty\":\"3.5\",\"rolls\":[{\"roll_id\":$RL,\"length\":\"3.5\"}]},{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((KPRICE*4+40000))\"}]}")
SB=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
EXP_B=$(php -r 'echo round((3 * '"$KPRICE"' + 20000) * 0.10);')
check "Paket: 1 paket (3 m + 1 pcs) diskon 10%" "$(q "SELECT ROUND(promo_total) FROM sales WHERE id=$SB")" "$EXP_B"
check "Paket: hanya 1 paket (kain 3,5 m)" "$(q "SELECT COUNT(*) FROM sale_promotions WHERE sale_id=$SB")" 1
post h /app/admin/pricing action=toggle_promo id=$BU >/dev/null
# Happy hour: hari ini sepanjang hari di Bandung; Jakarta dan hari lain tidak.
DOW=$(php -r 'require getenv("ROOT")."/app/bootstrap.php"; echo date("N", clock());'); OTHER=$(( DOW % 7 + 1 ))
post h /app/admin/pricing action=promo 'name=Happy hour Bandung' kind=happy_hour pct=15 branch_id=$BDG "days[]=$DOW" time_from=00:00 time_to=23:59 >/dev/null
post h /app/admin/pricing action=promo 'name=Happy hour Jakarta' kind=happy_hour pct=50 branch_id=$JKT time_from=00:00 time_to=23:59 >/dev/null
post h /app/admin/pricing action=promo 'name=Happy hour besok' kind=happy_hour pct=40 branch_id=$BDG "days[]=$OTHER" time_from=00:00 time_to=23:59 >/dev/null
post h /app/admin/pricing action=promo 'name=Happy hour tengah malam' kind=happy_hour pct=30 time_from=00:00 time_to=00:01 >/dev/null
_p=$(prev '[{"v":'$PV',"q":"5"}]' | python3 -c 'import json,sys; d=json.load(sys.stdin); print(d["total"], ",".join(a["name"] for a in d["applied"]))')
check "Happy hour: hanya promo cabang & hari ini (15%)" "$_p" "15000 Happy hour Bandung"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"5\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"85000\"}]}")
check "Checkout happy hour (bayar pas setelah promo)" "$(q "SELECT CONCAT(ROUND(promo_total), '/', ROUND(total), '/', ROUND(change_amount)) FROM sales WHERE id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "15000/85000/0"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"offline_no\":\"OFF-PROMO-1\",\"offline_at\":\"$(php -r 'require getenv("ROOT")."/app/bootstrap.php"; echo date("c", clock() - 60);')\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"5\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"100000\"}]}")
check "Offline tanpa promo (kasir tidak memakai promo)" "$(q "SELECT ROUND(promo_total) FROM sales WHERE offline_no='OFF-PROMO-1'")" 0
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"offline_no\":\"OFF-PROMO-2\",\"promotions\":true,\"offline_at\":\"$(php -r 'require getenv("ROOT")."/app/bootstrap.php"; echo date("c", clock() - 60);')\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"5\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"85000\"}]}")
check "Offline dengan promo: dihitung pada waktu transaksi" "$(q "SELECT ROUND(promo_total) FROM sales WHERE offline_no='OFF-PROMO-2'")" 15000
get h "/app/finance/journal?from=$TODAY&to=$TODAY" >/dev/null; grep -q ">Seimbang<" $W/out.html && ok "Jurnal seimbang dengan promo" || bad "jurnal promo"
get h '/app/admin/pricing?tab=promos' >/dev/null
grep -q "Beli 3 IMP-BTN, 1 berikutnya gratis" $W/out.html && grep -q "Sen\|Sel\|Rab\|Kam\|Jum\|Sab\|Min" $W/out.html && ok "Daftar promo: aturan & hari" || bad "daftar promo"
check "Audit promo" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='pricing.promo_saved'")" 6
get r /app/sales/pos >/dev/null; grep -q 'id="sum-promo-row"' $W/out.html && ok "POS: baris promo di ringkasan" || bad "baris promo POS"
for pid in $(q "SELECT id FROM promotions WHERE is_active=1"); do post h /app/admin/pricing action=toggle_promo id=$pid >/dev/null; done
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== Target & komisi staf"
MONTH=$(php -r 'require getenv("ROOT")."/app/bootstrap.php"; echo date("Y-m", clock());')
check "Staff Performance (HO)" "$(get h /app/reports/staff)" 200; noerr "Staff Performance tanpa error"
grep -q "Rina Lestari" $W/out.html && ok "Staf cabang tampil" || bad "staf tidak tampil"
check "Aturan komisi tidak valid ditolak" "$(post h /app/reports/staff action=rates commission_pct=60 commission_bonus_pct=0 >/dev/null; q "SELECT COUNT(*) FROM company_settings WHERE setting_key='commission_pct'")" 0
post h /app/reports/staff action=rates commission_pct=1 commission_bonus_pct=0,5 >/dev/null
check "Aturan komisi tersimpan" "$(q "SELECT GROUP_CONCAT(value ORDER BY setting_key) FROM company_settings WHERE setting_key LIKE 'commission_%'")" "0.5,1"
KID=$(q "SELECT id FROM users WHERE username='$K'")
NET_R=$(q "SELECT ROUND(COALESCE((SELECT SUM(s.total) FROM sales s LEFT JOIN sales_orders o ON o.id=s.order_id WHERE COALESCE(o.created_by, s.cashier_id)=$RINA AND s.status='completed' AND DATE_FORMAT(s.created_at,'%Y-%m')='$MONTH'),0)
    - COALESCE((SELECT SUM(rt.refund_amount) FROM sales_returns rt JOIN sales s ON s.id=rt.sale_id LEFT JOIN sales_orders o ON o.id=s.order_id WHERE COALESCE(o.created_by, s.cashier_id)=$RINA AND DATE_FORMAT(rt.created_at,'%Y-%m')='$MONTH'),0))")
post h "/app/reports/staff?month=$MONTH" action=targets month=$MONTH "target[$RINA]=$((NET_R + 1000000))" "target[$KID]=1" >/dev/null
check "Target tersimpan" "$(q "SELECT COUNT(*) FROM staff_targets WHERE period='$MONTH' AND user_id IN ($RINA, $KID)")" 2
curl -s -b "$(jar h)" "$B/app/reports/staff?month=$MONTH&export=csv" -o $W/staff.csv
_c=$(python3 - "$W/staff.csv" Rina <<'PY'
import csv, sys
rows = list(csv.reader(open(sys.argv[1], encoding="utf-8-sig")))
head = next(i for i, r in enumerate(rows) if r and r[0] == "Staf")
r = next(r for r in rows[head + 1:] if r and r[0].startswith(sys.argv[2]))
print(r[6], r[9])
PY
)
check "Komisi Rina = 1% (target belum tercapai)" "$_c" "$NET_R $(php -r 'echo round('"$NET_R"' * 0.01);')"
netof() { q "SELECT ROUND(COALESCE((SELECT SUM(s.total) FROM sales s LEFT JOIN sales_orders o ON o.id=s.order_id WHERE COALESCE(o.created_by, s.cashier_id)=$1 AND s.status='completed' AND DATE_FORMAT(s.created_at,'%Y-%m')='$MONTH'),0)
    - COALESCE((SELECT SUM(rt.refund_amount) FROM sales_returns rt JOIN sales s ON s.id=rt.sale_id LEFT JOIN sales_orders o ON o.id=s.order_id WHERE COALESCE(o.created_by, s.cashier_id)=$1 AND DATE_FORMAT(rt.created_at,'%Y-%m')='$MONTH'),0))"; }
NET_K=$(netof $KID)
if [ "$NET_K" -gt 0 ]; then
    _c=$(python3 -c 'import csv,sys; rows=list(csv.reader(open(sys.argv[1],encoding="utf-8-sig"))); h=next(i for i,r in enumerate(rows) if r and r[0]=="Staf"); r=[r for r in rows[h+1:] if r and r[0]==sys.argv[2]]; print(r[0][9] if r else "-")' $W/staff.csv "$(q "SELECT name FROM users WHERE id=$KID")")
    check "Komisi kasir = 1,5% (target tercapai, bonus)" "$_c" "$(php -r 'echo round('"$NET_K"' * 0.015);')"
else ok "Lewati: kasir belum bertransaksi bulan ini"; fi
python3 - "$W/staff.csv" > $W/staff-sum.txt <<'PY'
import csv, sys
rows = list(csv.reader(open(sys.argv[1], encoding="utf-8-sig")))
h = next(i for i, r in enumerate(rows) if r and r[0] == "Staf")
print(sum(int(float(r[6] or 0)) for r in rows[h + 1:] if r))
PY
ALL=$(q "SELECT ROUND(COALESCE((SELECT SUM(total) FROM sales s JOIN branches b ON b.id=s.branch_id WHERE s.company_id=$C1 AND b.type='branch' AND s.status='completed' AND DATE_FORMAT(s.created_at,'%Y-%m')='$MONTH'),0)
    - COALESCE((SELECT SUM(rt.refund_amount) FROM sales_returns rt JOIN sales s ON s.id=rt.sale_id JOIN branches b ON b.id=s.branch_id WHERE rt.company_id=$C1 AND b.type='branch' AND DATE_FORMAT(rt.created_at,'%Y-%m')='$MONTH'),0))")
check "Jumlah penjualan bersih semua staf = penjualan bersih perusahaan" "$(cat $W/staff-sum.txt)" "$ALL"
check "Kasir melihat kinerjanya sendiri" "$(get k /app/reports/staff)" 200
grep -q "Kinerja Saya" $W/out.html && ! grep -q "Rina Lestari" $W/out.html && ok "Kasir tidak melihat staf lain" || bad "kasir melihat staf lain"
grep -q 'name="target\[' $W/out.html && bad "kasir dapat mengubah target" || ok "Kasir tanpa input target"
check "Kasir tidak bisa menyimpan target" "$(post k /app/reports/staff action=targets "target[$KID]=999")" 403
check "Admin cabang melihat staf cabangnya" "$(get r /app/reports/staff)" 200
grep -q "Rina Lestari" $W/out.html && ! grep -q 'name="target\[' $W/out.html && ok "Admin cabang: lihat tanpa ubah target" || bad "admin cabang staff"
check "Gudang tidak punya Staff Performance" "$(get w /app/reports/staff)" 403
check "Audit target & komisi" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action IN ('reports.staff_targets_updated','reports.commission_updated')")" 2

echo "== PWA seluruh aplikasi"
H=$(curl -s -D - -o $W/manifest.json $B/app/manifest.webmanifest)
echo "$H" | grep -qi "^content-type: application/manifest+json" && ok "Manifest (tanpa login, tipe manifest)" || bad "manifest header"
check "Manifest: start_url, scope, display, ikon" "$(python3 -c 'import json,sys; m=json.load(open(sys.argv[1])); print(m["start_url"], m["scope"], m["display"], len(m["icons"]), len(m["shortcuts"]))' $W/manifest.json)" "/app/dashboard?source=pwa /app/ standalone 2 3"
for ic in $(python3 -c 'import json,sys; m=json.load(open(sys.argv[1])); print(" ".join(i["src"] for i in m["icons"]))' $W/manifest.json); do
    check "Ikon $ic tersedia" "$(curl -s -o /dev/null -w '%{http_code}' $B$ic)" 200; done
H=$(curl -s -D - -o $W/sw.js $B/app/sw.js)
echo "$H" | grep -qi "^service-worker-allowed: /app/" && echo "$H" | grep -qi "^content-type: application/javascript" && ok "Service worker /app/sw.js (scope /app/)" || bad "sw header"
node -e "new Function(require('fs').readFileSync(process.argv[1],'utf8'))" $W/sw.js 2>/dev/null && ok "Service worker JS valid" || bad "sw js"
grep -q "/app/sales/" $W/sw.js && ok "POS dilayani service worker POS (tidak tumpang tindih)" || bad "sw overlap"
H=$(curl -s -D - -o $W/out.html $B/app/offline)
echo "$H" | grep -qi "set-cookie" && bad "halaman offline membuat sesi" || ok "Halaman offline tanpa sesi"
grep -q "Buka POS offline" $W/out.html && ok "Halaman offline: tautan POS" || bad "halaman offline"; noerr "Halaman offline tanpa error"
get h /app/dashboard >/dev/null; grep -q 'rel="manifest" href="/app/manifest.webmanifest"' $W/out.html && grep -q 'id="pwa-install"' $W/out.html && ok "Layout: manifest & tombol pasang" || bad "layout pwa"
curl -s $B/app/login -o $W/out.html; grep -q 'rel="manifest"' $W/out.html && ok "Halaman login: manifest" || bad "login manifest"

echo "== Invarian"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
echo "---- $fail gagal"
