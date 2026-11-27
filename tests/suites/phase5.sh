#!/bin/bash
# Uji Fase 5: laporan, ekspor, dashboard, Approval Settings, void dengan persetujuan, batas koreksi, Audit Trail.
# Prasyarat: DB uji berisi transaksi demo (seed-transactions.php) dan server uji di :8099.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
# Wajib tepat 3 argumen: bash 3.2 (macOS) salah mengurai \" di dalam "$(…)" sehingga argumen bergeser.
check() { if [ $# -ne 3 ]; then bad "$1: check menerima $# argumen (seharusnya 3)"; elif [ "$2" = "$3" ]; then ok "$1 ($2)"; else bad "$1: dapat '$2', harap '$3'"; fi; }
noerr() { if grep -qiE "warning|fatal error|deprecated|notice:|uncaught" "$W/out.html"; then bad "$1: ada pesan PHP"; grep -oiE "(warning|fatal error|deprecated|notice)[^<]{0,160}" "$W/out.html" | head -3; else ok "$1"; fi; }

login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
login w wawan.gdg 'WawanGdg#2026'

echo "== Dashboard"
check "Dashboard HO" "$(get h /app/dashboard)" 200; noerr "Dashboard HO tanpa error"
grep -q "Penjualan 30 hari terakhir" $W/out.html && ok "grafik tren tampil" || bad "grafik tren"
grep -q 'class="vc-col"' $W/out.html && ok "kolom grafik ada" || bad "kolom grafik"
grep -q "menunggu persetujuan" $W/out.html && ok "kartu persetujuan" || bad "kartu persetujuan"
check "Dashboard HO wilayah" "$(get h '/app/dashboard?region=Jawa+Barat')" 200; noerr "Dashboard wilayah"
check "Dashboard cabang (Rina)" "$(get r /app/overview/cabang)" 200; noerr "Dashboard cabang tanpa error"
grep -q "Target bulan ini" $W/out.html && ok "target cabang tampil" || bad "target cabang"
grep -q "Kasir &amp; closing" $W/out.html && ok "panel kasir" || bad "panel kasir"
check "Dashboard gudang (Wawan)" "$(get w /app/overview/cabang)" 200; noerr "Dashboard gudang tanpa error"
grep -q "Penerimaan terakhir" $W/out.html && ok "GRN terakhir tampil" || bad "GRN terakhir"

echo "== Laporan: semua tab (HO, 90 hari)"
for tab in summary branch cashier product category payment detail returns shifts customers; do
  code=$(get h "/app/reports/sales?tab=$tab&range=90d"); [ "$code" = 200 ] || bad "sales/$tab HTTP $code"; noerr "sales/$tab"
done
for tab in onhand valuation rolls aging slow opname transfers purchases suppliers; do
  code=$(get h "/app/reports/inventory?tab=$tab&range=90d"); [ "$code" = 200 ] || bad "inventory/$tab HTTP $code"; noerr "inventory/$tab"
done
for tab in category product branch day; do
  code=$(get h "/app/reports/margin?tab=$tab&range=90d"); [ "$code" = 200 ] || bad "margin/$tab HTTP $code"; noerr "margin/$tab"
done
check "Branch Performance" "$(get h '/app/reports/branches?range=mtd')" 200; noerr "branches"
grep -q "Subtotal" $W/out.html && bad "subtotal untuk wilayah 1 cabang" || ok "tanpa subtotal bila 1 cabang per wilayah"
q "UPDATE branches SET region='Jawa Barat' WHERE code='JKT-01'"; q "INSERT INTO branches (company_id, code, name, type, region, is_active, created_at, updated_at) VALUES (1, 'BKS-01', 'Cabang Bekasi', 'branch', 'DKI Jakarta', 1, NOW(), NOW())"
get h '/app/reports/branches?range=mtd' >/dev/null
grep -q "Subtotal Jawa Barat" $W/out.html && ok "subtotal wilayah 2 cabang" || bad "subtotal wilayah"
q "UPDATE branches SET region='DKI Jakarta' WHERE code='JKT-01'"; q "DELETE FROM branches WHERE code='BKS-01'"
grep -q "Target penjualan bulanan" $W/out.html && ok "form target (HO)" || bad "form target"

echo "== Laporan: angka cocok dengan database"
FROM=$(date -v-29d +%Y-%m-%d); TO=$(date +%Y-%m-%d)
get h "/app/reports/sales?tab=summary&from=$FROM&to=$TO&export=csv" >/dev/null
csvnet=$(grep '^TOTAL' $W/out.html | awk -F, '{print $5}')
dbnet=$(q "SELECT ROUND(SUM(total)) FROM sales WHERE status='completed' AND created_at >= '$FROM' AND created_at < DATE_ADD('$TO', INTERVAL 1 DAY)")
check "CSV ringkasan: total bersih = DB" "$csvnet" "$dbnet"
csvtrx=$(grep '^TOTAL' $W/out.html | awk -F, '{print $2}')
dbtrx=$(q "SELECT COUNT(*) FROM sales WHERE status='completed' AND created_at >= '$FROM' AND created_at < DATE_ADD('$TO', INTERVAL 1 DAY)")
check "CSV ringkasan: jumlah transaksi = DB" "$csvtrx" "$dbtrx"
get h "/app/reports/sales?tab=payment&from=$FROM&to=$TO&export=csv" >/dev/null
paytotal=$(grep '^TOTAL' $W/out.html | awk -F, '{print $3}')
check "Metode bayar: total = penjualan bersih" "$paytotal" "$dbnet"
get h "/app/reports/sales?tab=category&from=$FROM&to=$TO&export=csv" >/dev/null
catnet=$(grep '^TOTAL' $W/out.html | awk -F, '{print $5}')
dbafter=$(q "SELECT ROUND(SUM(l.line_total * s.total / s.subtotal) - COALESCE((SELECT SUM(rl.amount) FROM sales_return_lines rl JOIN sale_lines l2 ON l2.id = rl.sale_line_id JOIN sales s2 ON s2.id = l2.sale_id WHERE s2.status='completed' AND s2.created_at >= '$FROM' AND s2.created_at < DATE_ADD('$TO', INTERVAL 1 DAY)), 0)) FROM sale_lines l JOIN sales s ON s.id = l.sale_id WHERE s.status='completed' AND s.created_at >= '$FROM' AND s.created_at < DATE_ADD('$TO', INTERVAL 1 DAY)")
diff=$(( ${catnet:-0} - ${dbafter:-0} )); [ ${diff#-} -le 2 ] && ok "Kategori: bersih setelah retur = DB ($catnet)" || bad "Kategori: $catnet vs $dbafter"
get h "/app/reports/margin?tab=category&from=$FROM&to=$TO&export=csv" >/dev/null
mnet=$(grep '^TOTAL' $W/out.html | awk -F, '{print $2}'); mgp=$(grep '^TOTAL' $W/out.html | awk -F, '{print $4}'); mcov=$(grep '^TOTAL' $W/out.html | awk -F, '{print $6}')
check "Margin: penjualan bersih = laporan kategori" "$mnet" "$catnet"
[ "${mgp:-0}" -gt 0 ] && ok "Margin: gross profit positif ($mgp)" || bad "gross profit $mgp"
check "Margin: cakupan HPP 100%" "$mcov" "100"
get h "/app/reports/inventory?tab=valuation&export=csv" >/dev/null
val=$(grep '^TOTAL' $W/out.html | awk -F, '{print $6}')
dbval=$(q "SELECT ROUND(SUM(q*c)) FROM (SELECT v.id, v.cost_price c, COALESCE((SELECT SUM(remaining_length) FROM rolls r WHERE r.variant_id=v.id AND r.status IN ('available','partial','reserved','damaged','quarantine')),0) + COALESCE((SELECT SUM(qty) FROM inventory_balances b WHERE b.variant_id=v.id),0) q FROM product_variants v) t")
diff=$(( ${val:-0} - ${dbval:-0} )); [ ${diff#-} -le 2 ] && ok "Valuasi = Σ stok × HPP ($val)" || bad "Valuasi $val vs $dbval"

echo "== Ekspor"
curl -s -b "$(jar h)" -o $W/rep.xlsx -w '' "$B/app/reports/sales?tab=branch&range=90d&export=xlsx"
file $W/rep.xlsx | grep -qi "zip\|Microsoft" && ok "XLSX berupa arsip OOXML" || bad "XLSX: $(file $W/rep.xlsx)"
unzip -tq $W/rep.xlsx >/dev/null 2>&1 && ok "XLSX zip valid" || bad "XLSX zip rusak"
unzip -p $W/rep.xlsx xl/worksheets/sheet1.xml | grep -q '<c r="D6" s="2"><v>' && ok "XLSX angka bertipe angka" || bad "XLSX tipe angka"
python3 -c "import zipfile,xml.dom.minidom as m; z=zipfile.ZipFile('$W/rep.xlsx'); [m.parseString(z.read(n)) for n in z.namelist()]" && ok "XLSX XML well-formed" || bad "XLSX XML"
check "PDF (cetak) laporan" "$(get h '/app/reports/inventory?tab=aging&export=pdf')" 200; noerr "PDF tanpa error"
grep -q "window.print" $W/out.html && ok "PDF memicu dialog cetak" || bad "PDF print"
check "Ekspor tercatat di audit" "$(q "SELECT COUNT(*) > 0 FROM audit_logs WHERE action='reports.exported'")" 1

echo "== Hak akses laporan"
check "Admin Cabang: Sales Reports" "$(get r '/app/reports/sales?tab=branch&range=90d')" 200
grep -q "Cabang Jakarta" $W/out.html && bad "Admin Cabang melihat cabang lain" || ok "Admin Cabang hanya cabangnya"
check "Admin Cabang: Margin Reports ditolak" "$(get r /app/reports/margin)" 403
check "Admin Cabang: Approval Settings ditolak" "$(get r /app/admin/approvals)" 403
check "Admin Cabang: Audit Trail ditolak" "$(get r /app/admin/audit)" 403
check "Admin Gudang: Inventory Reports" "$(get w '/app/reports/inventory?tab=onhand')" 200
check "Admin Gudang: Sales Reports ditolak" "$(get w /app/reports/sales)" 403
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);')
q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
login k "$K" 'KasirUji#2026'
check "Kasir: Sales Reports ditolak" "$(get k /app/reports/sales)" 403
check "Kasir: Dashboard cabang" "$(get k /app/overview/cabang)" 200

echo "== Target cabang"
M=$(date +%Y-%m)
BID=$(q "SELECT id FROM branches WHERE code='JKT-01'")
check "Simpan target" "$(post h "/app/reports/branches?range=mtd" action=targets month=$M "target[$BID]=250.000.000")" 303
check "Target tersimpan" "$(q "SELECT ROUND(amount) FROM sales_targets WHERE branch_id=$BID AND period='$M'")" 250000000
check "Admin Cabang tidak bisa simpan target" "$(post r /app/reports/branches action=targets month=$M "target[2]=1")" 403

echo "== Approval Settings"
check "Halaman Approval Settings" "$(get h /app/admin/approvals)" 200; noerr "Approval Settings tanpa error"
grep -q "Menunggu persetujuan" $W/out.html && ok "kotak persetujuan tampil" || bad "kotak"
PEND=$(q "SELECT po_no FROM purchase_orders WHERE status='pending_approval' LIMIT 1")
grep -q "$PEND" $W/out.html && ok "PO $PEND di kotak" || bad "PO pending tidak tampil"
check "Simpan batas (void 500rb, koreksi 2 m / 10 pcs)" "$(post h /app/admin/approvals action=rules po_approval_limit=10.000.000 void_approval_limit=500000 adjust_limit_m=2 adjust_limit_pcs=10)" 303
check "Batas void tersimpan" "$(q "SELECT value FROM company_settings WHERE setting_key='void_approval_limit'")" 500000
check "Batas meter tersimpan" "$(q "SELECT value FROM company_settings WHERE setting_key='adjust_limit_m'")" 2
check "Batas tidak valid ditolak" "$(post h /app/admin/approvals action=rules po_approval_limit=abc void_approval_limit= adjust_limit_m= adjust_limit_pcs=)" 422
check "System Settings tidak menimpa batas" "$(get h /app/admin/settings >/dev/null; q "SELECT value FROM company_settings WHERE setting_key='void_approval_limit'")" 500000
post h /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF default_uom=m length_decimals=3 return_days=7 'receipt_footer=Terima kasih' >/dev/null
check "Setelah simpan System Settings batas tetap" "$(q "SELECT value FROM company_settings WHERE setting_key='void_approval_limit'")" 500000
RID=$(q "SELECT id FROM roles WHERE code='cashier' AND company_id=1")
args=(action=discounts); for id in $(q "SELECT id FROM roles WHERE company_id=1 AND code<>'ho_admin'"); do v=$(q "SELECT ROUND(discount_limit) FROM roles WHERE id=$id"); [ "$id" = "$RID" ] && v=7; args+=("discount[$id]=$v"); done
check "Simpan batas diskon" "$(post h /app/admin/approvals "${args[@]}")" 303
check "Batas diskon kasir 7%" "$(q "SELECT ROUND(discount_limit) FROM roles WHERE id=$RID")" 7

echo "== Void dengan persetujuan HO"
# Buka shift Rina di BDG lalu jual > 500rb dan ajukan void.
post r /app/finance/cash action=open opening_cash=500000 >/dev/null
SH=$(q "SELECT id FROM cashier_shifts WHERE user_id=(SELECT id FROM users WHERE username='rina.bdg') AND status='open'")
[ -n "$SH" ] && ok "shift Rina dibuka" || bad "shift Rina"
VAR=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT SUM(remaining_length) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=2 AND r.status IN ('available','partial')) > 20 LIMIT 1")
ROLL=$(q "SELECT id FROM rolls WHERE variant_id=$VAR AND branch_id=2 AND status IN ('available','partial') AND remaining_length >= 15 ORDER BY id LIMIT 1")
REM0=$(q "SELECT remaining_length FROM rolls WHERE id=$ROLL")
C=$(poscsrf r)
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"15\",\"rolls\":[{\"roll_id\":$ROLL,\"length\":\"15\"}]}],\"payments\":[{\"method\":\"qris\",\"amount\":\"2000000\"}]}")
SALE=$(echo "$RES" | python3 -c "import sys,json; print(json.load(sys.stdin).get('sale_id',''))" 2>/dev/null)
if [ -z "$SALE" ]; then TOTAL=$(echo "$RES"); echo "  checkout: $RES"; fi
TOTAL=$(q "SELECT ROUND(total) FROM sales WHERE id=$SALE")
# QRIS harus pas: ulangi bila nilai salah.
if [ -z "$SALE" ]; then
  PRICE=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$VAR"); AMT=$((PRICE*15))
  RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"15\",\"rolls\":[{\"roll_id\":$ROLL,\"length\":\"15\"}]}],\"payments\":[{\"method\":\"qris\",\"amount\":\"$AMT\"}]}")
  SALE=$(echo "$RES" | python3 -c "import sys,json; print(json.load(sys.stdin).get('sale_id',''))")
fi
[ -n "$SALE" ] && ok "penjualan > 500rb dibuat (#$SALE)" || bad "penjualan: $RES"
check "Void oleh cabang → diajukan" "$(post r /app/sales/history/$SALE action=void 'reason=Salah pilih warna kain')" 303
check "Status tetap completed" "$(q "SELECT status FROM sales WHERE id=$SALE")" completed
check "Permintaan void tercatat" "$(q "SELECT void_requested_at IS NOT NULL FROM sales WHERE id=$SALE")" 1
check "Stok belum kembali" "$(q "SELECT remaining_length FROM rolls WHERE id=$ROLL")" "$(q "SELECT $REM0 - 15")"
check "Ajukan dua kali ditolak (flash)" "$(post r /app/sales/history/$SALE action=void 'reason=Salah pilih warna kain'; q "SELECT COUNT(*) FROM audit_logs WHERE action='sales.void_requested' AND entity_id='$SALE'")" "3031"
check "Cabang tidak bisa menyetujui" "$(post r /app/sales/history/$SALE action=void_approve; q "SELECT status FROM sales WHERE id=$SALE")" "303completed"
get h /app/admin/approvals >/dev/null
SALENO=$(q "SELECT sale_no FROM sales WHERE id=$SALE")
grep -q "$SALENO" $W/out.html && ok "void muncul di kotak HO" || bad "void di kotak"
check "HO setujui dari kotak" "$(post h /app/sales/history/$SALE action=void_approve back=approvals)" 303
check "Transaksi void" "$(q "SELECT status FROM sales WHERE id=$SALE")" void
check "Alasan dari permintaan" "$(q "SELECT void_reason FROM sales WHERE id=$SALE")" "Salah pilih warna kain"
check "Stok kembali ke roll" "$(q "SELECT remaining_length FROM rolls WHERE id=$ROLL")" "$REM0"
# Penjualan kecil (<500rb) tetap void langsung.
PCSV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='unit' AND (SELECT qty FROM inventory_balances b WHERE b.variant_id=v.id AND b.branch_id=2) > 5 LIMIT 1")
PP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PCSV")
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PCSV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}")
S2=$(echo "$RES" | python3 -c "import sys,json; print(json.load(sys.stdin).get('sale_id',''))")
check "Void kecil langsung" "$(post r /app/sales/history/$S2 action=void 'reason=Pelanggan batal beli'; q "SELECT status FROM sales WHERE id=$S2")" "303void"
# Tolak permintaan void.
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$VAR,\"uom\":\"m\",\"qty\":\"15\",\"rolls\":[{\"roll_id\":$ROLL,\"length\":\"15\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"5000000\"}]}")
S3=$(echo "$RES" | python3 -c "import sys,json; print(json.load(sys.stdin).get('sale_id',''))")
post r /app/sales/history/$S3 action=void 'reason=Salah input panjang' >/dev/null
check "HO tolak void" "$(post h /app/sales/history/$S3 action=void_reject; q "SELECT CONCAT(status, '/', void_requested_at IS NULL) FROM sales WHERE id=$S3")" "303completed/1"

echo "== Batas koreksi stok (Admin Gudang, batas 2 m)"
WB=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'")
R2=$(q "SELECT id FROM rolls WHERE branch_id=$WB AND status IN ('available','partial') AND remaining_length > 10 ORDER BY id DESC LIMIT 1")
L2=$(q "SELECT remaining_length FROM rolls WHERE id=$R2")
post w /app/inventory/rolls/$R2 action=adjust "length=$(q "SELECT $L2 - 3")" 'reason=hasil ukur ulang' >/dev/null
check "Gudang: koreksi 3 m ditolak" "$(q "SELECT remaining_length FROM rolls WHERE id=$R2")" "$L2"
get w /app/inventory/rolls/$R2 >/dev/null; grep -q "Ajukan melalui Stock Opname" $W/out.html && ok "pesan arahkan ke opname" || bad "pesan batas"
post w /app/inventory/rolls/$R2 action=adjust "length=$(q "SELECT $L2 - 1.5")" 'reason=hasil ukur ulang' >/dev/null
check "Gudang: koreksi 1,5 m diterima" "$(q "SELECT remaining_length FROM rolls WHERE id=$R2")" "$(q "SELECT $L2 - 1.5")"
post w /app/inventory/rolls/$R2 action=write_off 'reason=rusak terkena air' >/dev/null
check "Gudang: write-off > 2 m ditolak" "$(q "SELECT status <> 'empty' FROM rolls WHERE id=$R2")" 1
post h /app/inventory/rolls/$R2 action=adjust "length=$(q "SELECT $L2 - 5")" 'reason=koreksi kantor pusat' >/dev/null
check "HO: koreksi 3,5 m diterima" "$(q "SELECT remaining_length FROM rolls WHERE id=$R2")" "$(q "SELECT $L2 - 5")"
PV=$(q "SELECT b.variant_id FROM inventory_balances b WHERE b.branch_id=$WB AND b.qty > 50 LIMIT 1"); PQ=$(q "SELECT ROUND(qty) FROM inventory_balances WHERE branch_id=$WB AND variant_id=$PV")
post w /app/inventory/ledger action=adjust_unit variant_id=$PV "qty=$((PQ-11))" 'reason=hitung ulang' "variant=$PV" >/dev/null
check "Gudang: koreksi 11 pcs ditolak (batas 10)" "$(q "SELECT ROUND(qty) FROM inventory_balances WHERE branch_id=$WB AND variant_id=$PV")" "$PQ"

echo "== Audit Trail"
check "Audit Trail" "$(get h /app/admin/audit)" 200; noerr "Audit Trail tanpa error"
grep -q "Void diajukan ke HO" $W/out.html && ok "label void diajukan" || bad "label void"
check "Filter kategori penjualan" "$(get h '/app/admin/audit?cat=sales')" 200
grep -q ">Login</span>" $W/out.html && bad "filter kategori bocor" || ok "filter kategori"
check "Ekspor CSV audit" "$(get h '/app/admin/audit?export=csv')" 200
head -c 3 $W/out.html | xxd -p | grep -q efbbbf && ok "CSV ber-BOM UTF-8" || bad "BOM"
check "Pencarian no. struk" "$(get h "/app/admin/audit?q=$SALE&from=2020-01-01")" 200
grep -q "Transaksi di-void" $W/out.html && ok "hasil pencarian audit" || bad "pencarian audit"

echo "== Invarian ledger"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $NF!=0 {print; bad=1} END {exit bad}' && ok "Semua invarian ledger 0" || bad "invarian ledger"

grep -aiE "PHP (warning|fatal|deprecated|notice)" $W/server.log | tail -5
echo "---- $fail gagal"
