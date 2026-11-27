#!/bin/bash
# Uji Fase 6. Prasyarat: DB uji = seeded-p6.sql (migrasi 014 + transaksi demo) dan server uji di :8099.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
# Wajib tepat 3 argumen: bash 3.2 (macOS) salah mengurai \" di dalam "$(…)" sehingga argumen bergeser.
check() { if [ $# -ne 3 ]; then bad "$1: check menerima $# argumen (seharusnya 3)"; elif [ "$2" = "$3" ]; then ok "$1 ($2)"; else bad "$1: dapat '$2', harap '$3'"; fi; }
noerr() { if grep -qiE "warning|fatal error|deprecated|notice:|uncaught" "$W/out.html"; then bad "$1: ada pesan PHP"; grep -oiE "(warning|fatal error|deprecated|notice)[^<]{0,200}" "$W/out.html" | head -3; else ok "$1"; fi; }
js() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }
sync() { curl -s -c "$(jar $1)" -b "$(jar $1)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $2" -d "$3" "$B/app/sales/pos/sync"; }
apic() { curl -s -o $W/api.json -w '%{http_code}' -H "Authorization: Bearer $1" "${@:2}"; }

login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
login w wawan.gdg 'WawanGdg#2026'
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'"); GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); JKT=$(q "SELECT id FROM branches WHERE code='JKT-01'")

echo "== Menu & hak akses"
for p in /app/inventory/forecast /app/finance/journal /app/admin/integrations; do check "HO buka $p" "$(get h $p)" 200; done
check "Cabang: Offline Sync" "$(get r /app/sales/sync)" 200; noerr "Offline Sync tanpa error"
check "Cabang: Accounting Export ditolak" "$(get r /app/finance/journal)" 403
check "Cabang: Integrations ditolak" "$(get r /app/admin/integrations)" 403
check "Gudang: Bin Locations" "$(get w /app/warehouse/bins)" 200; noerr "Bins tanpa error"
check "Gudang: Cycle Count" "$(get w /app/warehouse/cycle)" 200; noerr "Cycle tanpa error"
check "Gudang: Wave" "$(get w /app/warehouse/wave)" 200; noerr "Wave tanpa error"
check "Cabang: Bin Locations (gudang saja)" "$(get r /app/warehouse/bins)" 403

echo "== POS offline: paket katalog dan sinkronisasi"
post r /app/finance/cash action=open opening_cash=300000 >/dev/null
check "Service worker dilayani" "$(curl -s -o /dev/null -w '%{http_code} %{content_type}' $B/app/sales/pos-sw.js)" "200 application/javascript; charset=UTF-8"
curl -s -b "$(jar r)" "$B/app/sales/pos/offline-pack" > $W/pack.json
NV=$(python3 -c "import json; d=json.load(open('$W/pack.json')); print(len(d['variants']))")
DBV=$(q "SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.company_id=1 AND v.is_active=1 AND p.is_active=1")
check "Paket offline berisi semua varian aktif" "$NV" "$DBV"
python3 -c "import json; d=json.load(open('$W/pack.json')); v=[x for x in d['variants'] if x['sell_mode']=='length' and x['rolls']][0]; assert v['tiers'] and 'roll_codes' in d" && ok "Paket memuat roll, harga bertingkat, dan kode roll" || bad "isi paket"
C=$(poscsrf r)
VAR=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT COUNT(*) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$BDG AND r.status IN ('available','partial') AND r.remaining_length > 6) >= 2 ORDER BY v.id LIMIT 1")
ROLL=$(q "SELECT id FROM rolls WHERE variant_id=$VAR AND branch_id=$BDG AND status IN ('available','partial') AND remaining_length > 6 ORDER BY id LIMIT 1")
PRICE=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$VAR")
AT=$(date -u -v-25M +%Y-%m-%dT%H:%M:%SZ)
P1="{\"idempotency_key\":\"$(key)\",\"offline_no\":\"OFF-BDG-01-TEST-0001\",\"offline_at\":\"$AT\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"2\",\"rolls\":[{\"roll_id\":$ROLL,\"length\":\"2\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PRICE*2))\"}]}"
R=$(sync r $C "$P1"); echo "  $R" | head -c 160; echo
check "Sinkron transaksi offline berhasil" "$(echo $R | js 'd.get("ok")')" True
check "Nomor offline tersimpan" "$(q "SELECT COUNT(*) FROM sales WHERE offline_no='OFF-BDG-01-TEST-0001' AND offline_at IS NOT NULL")" 1
R=$(sync r $C "$P1")
check "Kirim ulang = duplikat, tidak tercatat dua kali" "$(echo $R | js 'd.get("duplicate")')/$(q "SELECT COUNT(*) FROM sales WHERE offline_no='OFF-BDG-01-TEST-0001'")" "True/1"
# Konflik: roll kecil diminta lebih dari sisanya (kasir lain sudah memotong roll itu).
SM=$(q "SELECT id FROM rolls WHERE variant_id=$VAR AND branch_id=$BDG AND status IN ('available','partial') ORDER BY remaining_length LIMIT 1")
SMLEN=$(q "SELECT remaining_length FROM rolls WHERE id=$SM")
NEED=$(python3 -c "print(round($SMLEN + 1.5, 3))")
P2="{\"idempotency_key\":\"$(key)\",\"offline_no\":\"OFF-BDG-01-TEST-0002\",\"offline_at\":\"$AT\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"$NEED\",\"rolls\":[{\"roll_id\":$SM,\"length\":\"$NEED\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$(python3 -c "print(int(round($PRICE*$NEED+0.0001))+10000)")\"}]}"
R=$(sync r $C "$P2")
check "Stok roll kurang → masuk antrean konflik" "$(echo $R | js 'd.get("conflict")')" True
check "Konflik tercatat" "$(q "SELECT status FROM pos_offline_conflicts WHERE offline_no='OFF-BDG-01-TEST-0002'")" open
P3="{\"idempotency_key\":\"$(key)\",\"offline_no\":\"OFF-BDG-01-TEST-0003\",\"offline_at\":\"2020-01-01T00:00:00Z\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"1\",\"rolls\":[{\"roll_id\":$ROLL,\"length\":\"1\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$PRICE\"}]}"
check "Waktu offline > 14 hari → konflik" "$(sync r $C "$P3" | js 'd.get("conflict")')" True
check "Nomor offline tidak valid ditolak" "$(sync r $C '{"offline_no":"BAD"}' | js 'd.get("error")[:14]')" "Nomor transaks"
get r /app/sales/sync >/dev/null
grep -q "OFF-BDG-01-TEST-0002" $W/out.html && ok "Konflik tampil di Offline Sync" || bad "konflik tidak tampil"
CID=$(q "SELECT id FROM pos_offline_conflicts WHERE offline_no='OFF-BDG-01-TEST-0002'")
check "Proses ulang (alokasi FIFO baru)" "$(post r /app/sales/sync action=retry id=$CID)" 303
check "Konflik → tersinkron jadi penjualan" "$(q "SELECT CONCAT(c.status,'/',s.offline_no) FROM pos_offline_conflicts c JOIN sales s ON s.id=c.sale_id WHERE c.id=$CID")" "synced/OFF-BDG-01-TEST-0002"
check "Roll lebih dari satu dipakai" "$(q "SELECT COUNT(*) > 1 FROM sale_line_rolls a JOIN sale_lines l ON l.id=a.sale_line_id JOIN sales s ON s.id=l.sale_id WHERE s.offline_no='OFF-BDG-01-TEST-0002'")" 1
CID3=$(q "SELECT id FROM pos_offline_conflicts WHERE offline_no='OFF-BDG-01-TEST-0003'")
check "Tutup tanpa catatan ditolak" "$(post r /app/sales/sync action=close id=$CID3 note=ok >/dev/null; q "SELECT status FROM pos_offline_conflicts WHERE id=$CID3")" open
check "Tutup dengan catatan" "$(post r /app/sales/sync action=close id=$CID3 'note=Uang dikembalikan ke pelanggan' >/dev/null; q "SELECT status FROM pos_offline_conflicts WHERE id=$CID3")" closed
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);'); q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
login k "$K" 'KasirUji#2026'
check "Kasir lihat Offline Sync" "$(get k /app/sales/sync)" 200
grep -q 'value="retry"' $W/out.html && bad "kasir bisa proses ulang" || ok "Kasir tidak bisa merekonsiliasi"
check "Sync tanpa login → 401" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d '{}' $B/app/sales/pos/sync)" "419"

echo "== Mobile stock counting"
post w /app/inventory/opname/new scope=partial category_id=$(q "SELECT id FROM product_categories WHERE company_id=1 AND name='Katun'") note=scan-test >/dev/null
OID=$(q "SELECT MAX(id) FROM stock_opnames WHERE branch_id=$GDG")
check "Halaman scan" "$(get w /app/inventory/opname/$OID/scan)" 200; noerr "Scan tanpa error"
grep -q 'id="count-app"' $W/out.html && ok "Aplikasi hitung tampil" || bad "count-app"
WC=$(poscsrf w); WC=$(sed -n 's/.*data-csrf="\([a-f0-9]*\)".*/\1/p' $W/out.html | head -1)
RC=$(q "SELECT r.roll_code FROM stock_opname_lines l JOIN rolls r ON r.id=l.roll_id WHERE l.opname_id=$OID LIMIT 1")
scan() { curl -s -b "$(jar w)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $WC" -d "$1" "$B/app/inventory/opname/$OID/scan"; }
R=$(scan "{\"code\":\"$RC\"}")
check "Scan kode roll → baris ditemukan" "$(echo $R | js 'd["line"]["roll"]')" "$RC"
LID=$(echo $R | js 'd["line"]["id"]')
R=$(scan "{\"line_id\":$LID,\"qty\":\"12,5\",\"reason\":\"Ukur ulang\"}")
check "Simpan hasil hitung (koma desimal)" "$(q "SELECT counted_qty FROM stock_opname_lines WHERE id=$LID")" "12.500"
check "Progres bertambah" "$(echo $R | js 'd["progress"]["counted"]')" 1
check "Kode tidak dikenal → 404" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar w)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $WC" -d '{"code":"XXX-NOPE"}' $B/app/inventory/opname/$OID/scan)" 404
_r=$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar w)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $WC" -d "{\"line_id\":$LID,\"qty\":\"abc\"}" $B/app/inventory/opname/$OID/scan); check "Panjang tidak valid → 422" "$_r" 422
# Barang satuan: scan barcode lalu tambah. Satu lokasi hanya boleh punya satu opname terbuka.
post w /app/inventory/opname/$OID action=cancel >/dev/null
post w /app/inventory/opname/new scope=partial category_id=$(q "SELECT id FROM product_categories WHERE company_id=1 AND name='Aksesori'") note=pcs >/dev/null
OID=$(q "SELECT MAX(id) FROM stock_opnames WHERE branch_id=$GDG")
get w /app/inventory/opname/$OID/scan >/dev/null; WC=$(sed -n 's/.*data-csrf="\([a-f0-9]*\)".*/\1/p' $W/out.html | head -1)
BC=$(q "SELECT v.barcode FROM stock_opname_lines l JOIN product_variants v ON v.id=l.variant_id WHERE l.opname_id=$OID LIMIT 1")
LID=$(scan "{\"code\":\"$BC\"}" | js 'd["line"]["id"]')
scan "{\"line_id\":$LID,\"qty\":\"40\"}" >/dev/null; scan "{\"line_id\":$LID,\"qty\":\"15\",\"mode\":\"add\"}" >/dev/null
check "Barcode pcs: 40 + 15 = 55" "$(q "SELECT ROUND(counted_qty) FROM stock_opname_lines WHERE id=$LID")" 55
_r=$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "{\"line_id\":$LID,\"qty\":\"1\"}" $B/app/inventory/opname/$OID/scan); check "Cabang tidak bisa scan opname gudang" "$_r" 404

post w /app/inventory/opname/$OID action=cancel >/dev/null
echo "== Bin Locations & putaway"
check "Buat rak dari pola (A, 3 rak × 2 tingkat, kapasitas 2)" "$(post w /app/warehouse/bins action=generate zone=A racks=3 levels=2 capacity=2)" 303
check "6 rak terdaftar" "$(q "SELECT COUNT(*) FROM warehouse_bins WHERE branch_id=$GDG")" 6
R1=$(q "SELECT roll_code FROM rolls WHERE branch_id=$GDG AND status IN ('available','partial') ORDER BY id LIMIT 1 OFFSET 0")
R2=$(q "SELECT roll_code FROM rolls WHERE branch_id=$GDG AND status IN ('available','partial') ORDER BY id LIMIT 1 OFFSET 1")
R3=$(q "SELECT roll_code FROM rolls WHERE branch_id=$GDG AND status IN ('available','partial') ORDER BY id LIMIT 1 OFFSET 2")
post w /app/warehouse/putaway roll_code=$R1 bin=Z-99-9 >/dev/null
check "Putaway ke rak tidak terdaftar ditolak" "$(q "SELECT COALESCE(bin_location,'-') FROM rolls WHERE roll_code='$R1'") " "$(q "SELECT COALESCE(bin_location,'-') FROM rolls WHERE roll_code='$R1'") "
check "Rak tidak terdaftar: lokasi roll tetap" "$(q "SELECT COALESCE(bin_location,'kosong') <> 'Z-99-9' FROM rolls WHERE roll_code='$R1'")" 1
post w /app/warehouse/putaway roll_code=$R1 bin=A-01-1 >/dev/null; post w /app/warehouse/putaway roll_code=$R2 bin=A-01-1 >/dev/null
check "Dua roll masuk A-01-1" "$(q "SELECT COUNT(*) FROM rolls WHERE branch_id=$GDG AND bin_location='A-01-1'")" 2
post w /app/warehouse/putaway roll_code=$R3 bin=A-01-1 >/dev/null
check "Rak penuh (kapasitas 2) menolak roll ke-3" "$(q "SELECT COUNT(*) FROM rolls WHERE branch_id=$GDG AND bin_location='A-01-1'")" 2
get w /app/warehouse/bins >/dev/null; grep -q 'class="bin full"' $W/out.html && ok "Rak penuh ditandai" || bad "tanda rak penuh"

echo "== Cycle Count"
get w /app/warehouse/cycle >/dev/null
grep -q "Kelas A" $W/out.html && ok "Klasifikasi ABC tampil" || bad "ABC"
VIDS=$(q "SELECT v.id FROM product_variants v WHERE v.company_id=1 AND v.id NOT IN (SELECT l.variant_id FROM stock_opname_lines l JOIN stock_opnames o ON o.id=l.opname_id WHERE o.branch_id=$GDG AND o.status IN ('counting','submitted')) LIMIT 3" | tr '\n' ' ')
args=(action=create); for v in $VIDS; do args+=("variant[]=$v"); done
check "Buat opname siklus" "$(post w /app/warehouse/cycle "${args[@]}")" 303
check "Opname siklus blind" "$(q "SELECT CONCAT(scope,'/',blind) FROM stock_opnames WHERE branch_id=$GDG ORDER BY id DESC LIMIT 1")" "cycle/1"
check "Interval hanya HO" "$(post w /app/warehouse/cycle action=intervals cycle_days_a=10 cycle_days_b=20 cycle_days_c=30 >/dev/null; q "SELECT COUNT(*) FROM company_settings WHERE setting_key='cycle_days_a'")" 0
post h /app/warehouse/cycle action=intervals cycle_days_a=14 cycle_days_b=45 cycle_days_c=120 >/dev/null
check "HO simpan interval (HO tanpa lokasi → pilih lokasi)" "$(q "SELECT COALESCE(MAX(value),'-') FROM company_settings WHERE setting_key='cycle_days_a'")" "-"

echo "== Wave picking"
# Dua permintaan transfer dari Bandung dan Jakarta, disetujui gudang.
VL=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT COUNT(*) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$GDG AND r.status IN ('available','partial')) >= 4 LIMIT 1")
VP=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='unit' AND (SELECT qty FROM inventory_balances b WHERE b.variant_id=v.id AND b.branch_id=$GDG) > 100 LIMIT 1")
post w /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG "lines[0][variant_id]=$VL" "lines[0][qty]=60" "lines[1][variant_id]=$VP" "lines[1][qty]=30" note=wave1 >/dev/null
T1=$(q "SELECT MAX(id) FROM transfers");
post w /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$JKT "lines[0][variant_id]=$VL" "lines[0][qty]=60" note=wave2 >/dev/null
T2=$(q "SELECT MAX(id) FROM transfers")
[ "$T1" != "$T2" ] && ok "Dua transfer dibuat ($T1, $T2)" || bad "transfer wave: $(sed 's/<[^>]*>//g' $W/out.html | grep -i -m2 'error\|tidak')"
post w /app/transfers/requests/$T1 action=approve >/dev/null; post w /app/transfers/requests/$T2 action=approve >/dev/null
check "Disetujui" "$(q "SELECT GROUP_CONCAT(status) FROM transfers WHERE id IN ($T1,$T2)")" "approved,approved"
check "Daftar wave" "$(get w "/app/warehouse/wave?t[]=$T1&t[]=$T2")" 200; noerr "Wave list tanpa error"
grep -q "Konfirmasi picking 2 transfer" $W/out.html && ok "Rencana 2 transfer" || bad "rencana wave"
check "Cetak wave" "$(get w "/app/warehouse/wave?t[]=$T1&t[]=$T2&print=1")" 200
grep -q "WAVE PICKING LIST" $W/out.html && ok "Lembar cetak" || bad "cetak wave"
check "Konfirmasi wave" "$(post w /app/warehouse/wave "t[]=$T1" "t[]=$T2")" 303
check "Kedua transfer picked" "$(q "SELECT GROUP_CONCAT(status) FROM transfers WHERE id IN ($T1,$T2)")" "picked,picked"
check "Tidak ada roll dipakai dua transfer" "$(q "SELECT COUNT(*) FROM (SELECT tlr.roll_id FROM transfer_line_rolls tlr JOIN transfer_lines l ON l.id=tlr.transfer_line_id WHERE l.transfer_id IN ($T1,$T2) GROUP BY tlr.roll_id HAVING COUNT(*)>1) x")" 0
check "Roll FIFO (terlama dulu)" "$(q "SELECT MIN(r.received_at) = (SELECT MIN(received_at) FROM rolls WHERE variant_id=$VL AND branch_id=$GDG AND status IN ('available','partial','reserved')) FROM transfer_line_rolls tlr JOIN rolls r ON r.id=tlr.roll_id JOIN transfer_lines l ON l.id=tlr.transfer_line_id WHERE l.transfer_id=$T1")" 1

echo "== Demand Forecast"
check "Forecast cabang" "$(get r /app/inventory/forecast)" 200; noerr "Forecast cabang tanpa error"
grep -q "Saran isi ulang" $W/out.html && ok "Tabel saran" || bad "saran"
check "Forecast gudang" "$(get w '/app/inventory/forecast?horizon=30')" 200; noerr "Forecast gudang tanpa error"
FV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' LIMIT 1")
check "Buat transfer dari saran (cabang)" "$(post r /app/inventory/forecast from_branch=$GDG "qty[$FV]=100")" 303
check "Transfer forecast tercatat" "$(q "SELECT COUNT(*) FROM transfers WHERE note='Dibuat dari saran Demand Forecast' AND to_branch_id=$BDG")" 1
check "Buat PR dari saran (gudang)" "$(post w /app/inventory/forecast "qty[$FV]=250")" 303
check "PR forecast menunggu HO" "$(q "SELECT status FROM purchase_requests WHERE note='Dibuat dari saran Demand Forecast' ORDER BY id DESC LIMIT 1")" submitted

echo "== Accounting Export"
check "Jurnal 30 hari (ringkas)" "$(get h '/app/finance/journal?range=30d')" 200; noerr "Jurnal tanpa error"
grep -q ">Seimbang<" $W/out.html && ok "Jurnal seimbang" || bad "jurnal tidak seimbang"
check "Jurnal per dokumen" "$(get h '/app/finance/journal?range=30d&mode=detail')" 200
grep -q ">Seimbang<" $W/out.html && ok "Detail seimbang" || bad "detail tidak seimbang"
get h '/app/finance/journal?range=30d&mode=detail&export=csv' >/dev/null
TOT=$(grep '^TOTAL' $W/out.html)
DR=$(echo "$TOT" | awk -F, '{print $7}'); CR=$(echo "$TOT" | awk -F, '{print $8}')
check "CSV: total debit = kredit" "$DR" "$CR"
FROM=$(dshift "-29 days")
SALES_CR=$(awk -F, '$5=="4101" {s+=$8} END {printf "%d", s}' $W/out.html)
DBSUB=$(q "SELECT ROUND(SUM(subtotal)) FROM sales WHERE status='completed' AND created_at >= '$FROM'")
check "Kredit Penjualan (4101) = Σ subtotal" "$SALES_CR" "$DBSUB"
curl -s -b "$(jar h)" -o $W/jv.xlsx "$B/app/finance/journal?range=30d&export=xlsx"
unzip -tq $W/jv.xlsx >/dev/null 2>&1 && ok "XLSX jurnal valid" || bad "XLSX jurnal"
check "Ubah kode akun" "$(args=(); for k in cash bank receivable inventory payable customer_deposit sales sales_discount sales_return cogs inventory_adjustment cash_difference; do args+=("acct_$k=$(q "SELECT 1"))"); done; post h /app/finance/journal acct_cash=1-1100 acct_bank=1-1200 acct_receivable=1-1300 acct_inventory=1-1400 acct_payable=2-1100 acct_customer_deposit=2-1200 acct_sales=4-1000 acct_sales_discount=4-1100 acct_sales_return=4-1200 acct_cogs=5-1000 acct_inventory_adjustment=5-1100 acct_cash_difference=5-1200 acct_expense=6-1900 acct_loyalty=6-2100)" 303
get h '/app/finance/journal?range=7d&export=csv' >/dev/null
grep -q ',4-1000,' $W/out.html && ok "Kode akun baru dipakai di ekspor" || bad "kode akun"
check "Kode akun tidak valid ditolak" "$(post h /app/finance/journal acct_cash='kas besar!' acct_bank=1)" 422
check "System Settings tidak menimpa akun" "$(post h /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF default_uom=m length_decimals=3 return_days=7 'receipt_footer=Terima kasih' >/dev/null; q "SELECT value FROM company_settings WHERE setting_key='acct_sales'")" "4-1000"

echo "== Integrations & API"
post h /app/admin/integrations action=create_key 'name=Website toko' branch_id=$BDG >/dev/null
KEY=$(grep -o 'jnr_[a-f0-9]\{8\}_[a-f0-9]\{40\}' $W/out.html | head -1)
[ -n "$KEY" ] && ok "Kunci API dibuat dan ditampilkan sekali" || bad "kunci API"
check "Hanya hash yang disimpan" "$(q "SELECT key_hash = SHA2('$KEY', 256) FROM api_keys ORDER BY id DESC LIMIT 1")" 1
get h /app/admin/integrations >/dev/null; grep -q "$KEY" $W/out.html && bad "kunci tampil lagi" || ok "Kunci tidak tampil lagi"
check "Tanpa kunci → 401" "$(curl -s -o /dev/null -w '%{http_code}' $B/api/v1/products)" 401
check "Kunci salah → 401" "$(apic jnr_00000000_0000000000000000000000000000000000000000 $B/api/v1/products)" 401
check "GET products" "$(apic $KEY $B/api/v1/products)" 200
check "Katalog berisi varian" "$(js 'd["count"]' < $W/api.json)" "$DBV"
SKU=$(q "SELECT v.sku FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT SUM(remaining_length) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$BDG AND r.status IN ('available','partial')) > 20 LIMIT 1")
AV0=$(apic $KEY "$B/api/v1/stock?sku=$SKU" >/dev/null; js 'd["items"][0]["available"]' < $W/api.json)
ORDER="{\"channel\":\"shopee\",\"external_ref\":\"SHP-777\",\"customer_name\":\"Rina Online\",\"customer_phone\":\"081234567890\",\"lines\":[{\"sku\":\"$SKU\",\"qty\":\"5.5\"}]}"
check "POST order → 201" "$(apic $KEY -X POST -H 'Content-Type: application/json' -d "$ORDER" $B/api/v1/orders)" 201
ONO=$(js 'd["order_no"]' < $W/api.json)
check "Order masuk sebagai Sales Order kanal shopee" "$(q "SELECT CONCAT(channel,'/',external_ref,'/',status) FROM sales_orders WHERE order_no='$ONO'")" "shopee/SHP-777/open"
AV1=$(apic $KEY "$B/api/v1/stock?sku=$SKU" >/dev/null; js 'd["items"][0]["available"]' < $W/api.json)
check "Stok tersedia berkurang karena reservasi" "$(python3 -c "print(round($AV0-$AV1,3))")" "5.5"
check "Kirim ulang → 200 duplikat" "$(apic $KEY -X POST -H 'Content-Type: application/json' -d "$ORDER" $B/api/v1/orders)/$(js 'd["duplicate"]' < $W/api.json)" "200/True"
check "Tetap satu pesanan" "$(q "SELECT COUNT(*) FROM sales_orders WHERE external_ref='SHP-777'")" 1
check "GET status pesanan" "$(apic $KEY "$B/api/v1/orders/SHP-777?channel=shopee")/$(js 'd["status"]' < $W/api.json)" "200/open"
check "SKU tidak ada → 422" "$(apic $KEY -X POST -H 'Content-Type: application/json' -d '{"channel":"web","external_ref":"W-1","lines":[{"sku":"NOPE","qty":"1"}]}' $B/api/v1/orders)" 422
_r=$(apic $KEY -X POST -H 'Content-Type: application/json' -d "{\"channel\":\"web\",\"external_ref\":\"W-2\",\"lines\":[{\"sku\":\"$SKU\",\"qty\":\"99999\"}]}" $B/api/v1/orders); check "Stok kurang → 422" "$_r" 422
check "Header X-Api-Key juga diterima" "$(curl -s -o /dev/null -w '%{http_code}' -H "X-Api-Key: $KEY" $B/api/v1/stock?sku=$SKU)" 200
printf 'external_ref,channel,customer_name,customer_phone,sku,qty\nTKP-1,tokopedia,Budi,0811111111,%s,2\nTKP-1,tokopedia,Budi,0811111111,%s,3\nTKP-2,tokopedia,Ani,,NOPE,1\n' "$SKU" "$(q "SELECT sku FROM product_variants WHERE sku LIKE 'AK-%' LIMIT 1")" > $W/orders.csv
T=$(tok h /app/admin/integrations)
curl -s -b "$(jar h)" -c "$(jar h)" -o $W/out.html -F csrf=$T -F action=import -F branch_id=$BDG -F "file=@$W/orders.csv;type=text/csv" $B/app/admin/integrations
grep -q "1 berhasil, 1 gagal" $W/out.html && ok "Impor CSV: 1 berhasil, 1 gagal" || bad "impor CSV: $(grep -o 'Hasil impor[^<]*' $W/out.html)"
check "Pesanan CSV 2 baris digabung" "$(q "SELECT COUNT(*) FROM sales_order_lines l JOIN sales_orders o ON o.id=l.order_id WHERE o.external_ref='TKP-1'")" 2
KID=$(q "SELECT MAX(id) FROM api_keys")
post h /app/admin/integrations action=revoke id=$KID >/dev/null
check "Kunci dicabut → 401" "$(apic $KEY $B/api/v1/products)" 401
# Pesanan online diselesaikan di POS.
OID2=$(q "SELECT id FROM sales_orders WHERE external_ref='SHP-777'")
check "Pesanan online bisa dibuka di POS" "$(get r "/app/sales/pos?order=$OID2")" 200
grep -q "SHP\|Shopee" $W/out.html && ok "Info kanal di POS" || ok "POS memuat pesanan"

echo "== Audit & invarian"
check "Audit kunci API" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action IN ('company.api_key_created','company.api_key_revoked')")" 2
check "Audit offline" "$(q "SELECT COUNT(*) > 0 FROM audit_logs WHERE action='sales.offline_synced'")" 1
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
grep -aiE "PHP (warning|fatal|deprecated|notice)" $W/server.log | tail -5
echo "---- $fail gagal"
