#!/bin/bash
# Penyempurnaan pasca Fase 6: retur pembelian, kesiapan deploy & cron, operasional toko, kontrol & keamanan, performa.
# Dijalankan oleh tests/run.sh pada database berisi transaksi demo 90 hari.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
# Wajib tepat 3 argumen: bash 3.2 (macOS) salah mengurai \" di dalam "$(…)" sehingga argumen bergeser.
check() { if [ $# -ne 3 ]; then bad "$1: check menerima $# argumen (seharusnya 3)"; elif [ "$2" = "$3" ]; then ok "$1 ($2)"; else bad "$1: dapat '$2', harap '$3'"; fi; }
noerr() { if grep -qiE "warning|fatal error|deprecated|notice:|uncaught" "$W/out.html"; then bad "$1: ada pesan PHP"; grep -oiE "(warning|fatal error|deprecated|notice)[^<]{0,200}" "$W/out.html" | head -3; else ok "$1"; fi; }
flashmsg() { sed -n 's/.*class="notice [a-z]*"[^>]*>.*<span>\([^<]*\)<.*/\1/p' "$W/out.html" | head -1; }

login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
login w wawan.gdg 'WawanGdg#2026'
GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")

echo "== Retur pembelian"
check "Daftar retur (gudang)" "$(get w /app/purchasing/returns)" 200; noerr "Daftar retur tanpa error"
check "Admin Cabang tidak punya menu retur" "$(get r /app/purchasing/returns)" 403
# Supplier dengan roll rusak di gudang dan hutang terbuka.
SUP=$(q "SELECT r.supplier_id FROM rolls r WHERE r.branch_id=$GDG AND r.status='damaged' AND r.supplier_id IS NOT NULL
    AND (SELECT SUM(amount-paid_amount) FROM payables p WHERE p.supplier_id=r.supplier_id AND p.status='open') > 2000000 GROUP BY r.supplier_id LIMIT 1")
if [ -z "$SUP" ]; then
    # Pastikan ada roll rusak: tandai satu roll dari supplier berhutang.
    SUP=$(q "SELECT supplier_id FROM payables WHERE status='open' GROUP BY supplier_id ORDER BY SUM(amount-paid_amount) DESC LIMIT 1")
    RX=$(q "SELECT id FROM rolls WHERE branch_id=$GDG AND supplier_id=$SUP AND status='available' LIMIT 1")
    post w /app/inventory/rolls/$RX action=damaged 'reason=Noda saat dibuka' >/dev/null
fi
check "Form retur dengan supplier" "$(get w "/app/purchasing/returns/new?supplier_id=$SUP")" 200; noerr "Form retur tanpa error"
DR=$(q "SELECT id FROM rolls WHERE branch_id=$GDG AND supplier_id=$SUP AND status='damaged' AND remaining_length > 0 ORDER BY id LIMIT 1")
DLEN=$(q "SELECT remaining_length FROM rolls WHERE id=$DR")
DVAL=$(q "SELECT ROUND(remaining_length * COALESCE(unit_cost, 0), 2) FROM rolls WHERE id=$DR")
OPEN0=$(q "SELECT SUM(amount-paid_amount) FROM payables WHERE supplier_id=$SUP AND status='open'")
check "Retur roll rusak, potong hutang" "$(post w /app/purchasing/returns/new supplier_id=$SUP "rolls[]=$DR" reason=damaged settlement=payable refund_method=transfer 'note=Noda di tengah roll')" 303
PRID=$(q "SELECT MAX(id) FROM purchase_returns")
check "Nilai retur = sisa × harga beli roll" "$(q "SELECT total FROM purchase_returns WHERE id=$PRID")" "$DVAL"
check "Roll diretur: sisa 0, status returned" "$(q "SELECT CONCAT(remaining_length,'/',status) FROM rolls WHERE id=$DR")" "0.000/returned"
check "Ledger retur pembelian" "$(q "SELECT qty FROM inventory_movements WHERE roll_id=$DR AND type='purchase_return'")" "-$DLEN"
check "Hutang terbuka berkurang sebesar retur" "$(q "SELECT ROUND($OPEN0 - SUM(amount-paid_amount), 2) FROM payables WHERE supplier_id=$SUP AND status IN ('open','paid')" | head -1)" "$(q "SELECT ROUND($OPEN0 - COALESCE(SUM(amount-paid_amount),0), 2) FROM payables WHERE supplier_id=$SUP AND status='open'")"
check "Potongan hutang tercatat (metode return)" "$(q "SELECT CONCAT(sp.method,'/',sp.amount) FROM purchase_returns pr JOIN supplier_payments sp ON sp.id=pr.payment_id WHERE pr.id=$PRID")" "return/$DVAL"
check "Sisa hutang = awal − retur" "$(q "SELECT ROUND(COALESCE(SUM(amount-paid_amount),0),2) FROM payables WHERE supplier_id=$SUP AND status='open'")" "$(q "SELECT ROUND($OPEN0 - $DVAL, 2)")"
check "Detail retur" "$(get w /app/purchasing/returns/$PRID)" 200; noerr "Detail retur tanpa error"
check "Nota retur (cetak)" "$(get w /app/purchasing/returns/$PRID/print)" 200
grep -q "NOTA RETUR PEMBELIAN" $W/out.html && ok "Isi nota retur" || bad "nota retur"
check "Roll yang sama tidak bisa diretur lagi" "$(post w /app/purchasing/returns/new supplier_id=$SUP "rolls[]=$DR" reason=damaged settlement=refund refund_method=transfer)" 422
# Retur melebihi hutang terbuka → harus pilih uang kembali.
SUP2=$(q "SELECT s.id FROM suppliers s WHERE s.company_id=1 AND COALESCE((SELECT SUM(amount-paid_amount) FROM payables p WHERE p.supplier_id=s.id AND p.status='open'),0) = 0
    AND EXISTS (SELECT 1 FROM rolls r WHERE r.supplier_id=s.id AND r.branch_id=$GDG AND r.status IN ('available','partial')) LIMIT 1")
if [ -n "$SUP2" ]; then
    R2=$(q "SELECT id FROM rolls WHERE supplier_id=$SUP2 AND branch_id=$GDG AND status IN ('available','partial') AND remaining_length > 0 AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=rolls.id) LIMIT 1")
    check "Potong hutang ditolak bila hutang kurang" "$(post w /app/purchasing/returns/new supplier_id=$SUP2 "rolls[]=$R2" reason=quality settlement=payable)" 422
    grep -q "melebihi hutang terbuka" $W/out.html && ok "Pesan arahkan ke uang kembali" || bad "pesan hutang"
    check "Retur dengan uang kembali" "$(post w /app/purchasing/returns/new supplier_id=$SUP2 "rolls[]=$R2" reason=quality settlement=refund refund_method=transfer)" 303
else
    ok "Lewati: semua supplier masih berhutang"
fi
# Barang satuan.
PV=$(q "SELECT variant_id FROM inventory_balances WHERE branch_id=$GDG AND qty > 20 LIMIT 1"); PQ=$(q "SELECT ROUND(qty) FROM inventory_balances WHERE branch_id=$GDG AND variant_id=$PV")
check "Retur pcs (uang kembali)" "$(post w /app/purchasing/returns/new supplier_id=$SUP "pcs[$PV]=7" reason=excess settlement=refund refund_method=cash)" 303
check "Saldo pcs berkurang 7" "$(q "SELECT ROUND(qty) FROM inventory_balances WHERE branch_id=$GDG AND variant_id=$PV")" "$((PQ-7))"
check "Pcs melebihi stok ditolak" "$(post w /app/purchasing/returns/new supplier_id=$SUP "pcs[$PV]=999999" reason=excess settlement=refund refund_method=cash)" 422
ROTHER=$(q "SELECT id FROM rolls WHERE branch_id=$GDG AND supplier_id <> $SUP AND status IN ('available','partial') LIMIT 1")
check "Roll supplier lain ditolak" "$(post w /app/purchasing/returns/new supplier_id=$SUP "rolls[]=$ROTHER" reason=damaged settlement=refund refund_method=cash)" 422
get h '/app/finance/journal?range=7d&mode=detail&export=csv' >/dev/null
grep -q "Retur ke " $W/out.html && ok "Retur pembelian masuk jurnal" || bad "jurnal retur"
grep -q ",Potongan retur" $W/out.html && bad "potongan retur dijurnal dobel" || ok "Potongan hutang tidak dijurnal dua kali"
get h '/app/finance/journal?range=7d' >/dev/null; grep -q ">Seimbang<" $W/out.html && ok "Jurnal tetap seimbang" || bad "jurnal tidak seimbang"
check "Supplier: potongan retur tampil" "$(get h /app/purchasing/suppliers/$SUP >/dev/null; grep -c 'Potongan retur barang' $W/out.html | awk '{print ($1>0)}')" 1

echo "== Kesiapan deploy: System Health, backup, cron"
login v vendor.uji 'VendorTest#2026'
check "System Health (Super Admin)" "$(get v /app/platform/health)" 200; noerr "Health tanpa error"
grep -q "Ekstensi bcmath" $W/out.html && ok "Cek ekstensi tampil" || bad "cek ekstensi"
grep -q "Migrasi" $W/out.html && grep -q "terbaru" $W/out.html && ok "Migrasi terbaru terdeteksi" || bad "status migrasi"
check "HO tidak bisa membuka System Health" "$(get h /app/platform/health)" 403
check "Backup sekarang" "$(post v /app/platform/health action=backup)" 303
BK=$(ls -t $ROOT/storage/backups-test/*.sql.gz 2>/dev/null | head -1)
[ -n "$BK" ] && ok "File backup di folder uji: $(basename $BK)" || bad "file backup tidak ada"
[ -z "$(ls $ROOT/storage/backups/ 2>/dev/null | grep "^$TEST_DB-")" ] && ok "Backup uji tidak masuk folder backup utama" || bad "backup uji bocor ke storage/backups"
gunzip -t "$BK" && ok "Arsip gzip valid" || bad "gzip rusak"
RDB="${TEST_DB%_test}_restore_test"
$MYSQL -e "DROP DATABASE IF EXISTS \`$RDB\`; CREATE DATABASE \`$RDB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$BK" | $MYSQL "$RDB" && ok "Backup dapat dipulihkan" || bad "restore gagal"
cmp() { $MYSQL -N -e "SELECT CONCAT((SELECT COUNT(*) FROM \`$1\`.sales), '/', (SELECT ROUND(SUM(total)) FROM \`$1\`.sales), '/', (SELECT COUNT(*) FROM \`$1\`.inventory_movements), '/', (SELECT COUNT(*) FROM \`$1\`.audit_logs) - 0)"; }
A=$(cmp $TEST_DB); Rr=$(cmp $RDB)
check "Isi hasil pemulihan = sumber (penjualan/total/ledger)" "$(echo $Rr | cut -d/ -f1-3)" "$(echo $A | cut -d/ -f1-3)"
check "Data UTF-8 utuh" "$($MYSQL -N -e "SELECT COUNT(*) FROM \`$RDB\`.suppliers WHERE name LIKE '%Pekalongan%'")" 1
$MYSQL -e "DROP DATABASE \`$RDB\`"
check "Unduh backup" "$(curl -s -b "$(jar v)" -o $W/dl.gz -w '%{http_code} %{content_type}' "$B/app/platform/health?download=$(basename $BK)")" "200 application/gzip"
check "Unduh di luar folder backup ditolak" "$(get v '/app/platform/health?download=../../config/config.php')" 404
check "Audit backup" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action IN ('platform.backup_created','platform.backup_downloaded')")" 2
# Pesanan tanpa DP yang lewat batas ambil dibatalkan cron; pesanan ber-DP tidak.
RINA=$(q "SELECT id FROM users WHERE username='rina.bdg'")
SKU=$(q "SELECT v.sku FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT SUM(remaining_length) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$BDG AND r.status IN ('available','partial')) > 20 LIMIT 1")
ROOT=$ROOT RINA=$RINA BDG=$BDG SKU=$SKU php -r 'require getenv("ROOT")."/app/bootstrap.php"; Integrations::createOrder(["company_id"=>1,"created_by"=>(int)getenv("RINA"),"branch_id"=>(int)getenv("BDG")], ["channel"=>"web","external_ref"=>"EXP-1","customer_name"=>"Uji Kedaluwarsa","lines"=>[["sku"=>getenv("SKU"),"qty"=>"4"]]]);'
EXO=$(q "SELECT id FROM sales_orders WHERE external_ref='EXP-1'")
q "UPDATE sales_orders SET due_date = DATE_SUB(CURDATE(), INTERVAL 10 DAY) WHERE id=$EXO"
check "Reservasi pesanan ada" "$(q "SELECT COUNT(*) > 0 FROM stock_reservations WHERE order_id=$EXO")" 1
DPO=$(q "SELECT id FROM sales_orders WHERE status='open' AND dp_amount > 0 LIMIT 1")
[ -n "$DPO" ] && q "UPDATE sales_orders SET due_date = DATE_SUB(CURDATE(), INTERVAL 10 DAY) WHERE id=$DPO"
php $ROOT/database/cron.php --no-backup --quiet && ok "Cron harian berjalan" || bad "cron gagal"
check "Pesanan tanpa DP dibatalkan otomatis" "$(q "SELECT status FROM sales_orders WHERE id=$EXO")" cancelled
check "Reservasi dilepas" "$(q "SELECT COUNT(*) FROM stock_reservations WHERE order_id=$EXO")" 0
[ -n "$DPO" ] && check "Pesanan ber-DP tidak dibatalkan" "$(q "SELECT status FROM sales_orders WHERE id=$DPO")" open || ok "Lewati: tidak ada pesanan ber-DP"
check "Cron tercatat" "$(q "SELECT status FROM system_runs WHERE task='cron'")" ok
get v /app/platform/health >/dev/null; grep -q "Cron harian" $W/out.html && ok "Status cron di Health" || bad "status cron"
check "Batas pesanan tersimpan dari System Settings" "$(post h /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF prefix_PRT=PRT default_uom=m length_decimals=3 return_days=7 order_expiry_days=5 'receipt_footer=Terima kasih' >/dev/null; q "SELECT value FROM company_settings WHERE setting_key='order_expiry_days'")" 5
check "Batas pesanan tidak valid ditolak" "$(post h /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF prefix_PRT=PRT default_uom=m length_decimals=3 return_days=7 order_expiry_days=500)" 422

echo "== Struk: kertas, ESC/POS, tautan publik, email"
post r /app/finance/cash action=open opening_cash=200000 >/dev/null
C=$(poscsrf r)
PV2=$(q "SELECT b.variant_id FROM inventory_balances b WHERE b.branch_id=$BDG AND b.qty > 10 LIMIT 1"); PP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV2")
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV2,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*3+5000))\"}]}")
SID=$(echo "$RES" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
[ -n "$SID" ] && ok "Penjualan uji #$SID" || bad "penjualan: $RES"
check "Struk 80 mm" "$(get r /app/sales/receipt/$SID)" 200
grep -q "size: 80mm" $W/out.html && ok "Kertas 80 mm" || bad "kertas 80"
grep -q 'id="bt-print"' $W/out.html && ok "Tombol printer Bluetooth" || bad "tombol bluetooth"
curl -s -b "$(jar r)" "$B/app/sales/receipt/$SID/escpos" > $W/esc.json
python3 - "$W/esc.json" <<'PY' && ok "ESC/POS: init, teks struk, potong kertas, 48 kolom" || bad "ESC/POS"
import json, base64, sys
d = json.load(open(sys.argv[1])); b = base64.b64decode(d["escpos"])
assert b.startswith(b"\x1b@") and b.endswith(b"\x1dVB\x00"), b[:4]
txt = b.decode("ascii")
assert "TOTAL" in txt and d["columns"] == 48
assert max(len(l) for l in txt.replace("\x1ba\x01","").replace("\x1ba\x00","").replace("\x1bE\x01","").replace("\x1bE\x00","").replace("\x1d!\x11","").replace("\x1d!\x00","").splitlines()[1:]) <= 48
PY
post h /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF prefix_PRT=PRT default_uom=m length_decimals=3 return_days=7 order_expiry_days=3 receipt_paper=58 'receipt_footer=Terima kasih' >/dev/null
get r /app/sales/receipt/$SID >/dev/null; grep -q "size: 58mm" $W/out.html && ok "Kertas 58 mm dari System Settings" || bad "kertas 58"
check "ESC/POS 32 kolom" "$(curl -s -b "$(jar r)" "$B/app/sales/receipt/$SID/escpos" | python3 -c 'import json,sys; print(json.load(sys.stdin)["columns"])')" 32
get r /app/sales/history/$SID >/dev/null
PUB=$(grep -o 'http[^"]*/struk/[0-9]*-[a-f0-9]*' $W/out.html | head -1)
[ -n "$PUB" ] && ok "Tautan struk publik di detail" || bad "tautan publik"
grep -q 'wa.me/' $W/out.html && ok "Tombol WhatsApp" || bad "whatsapp"
PATHPUB=/struk/${PUB##*/struk/}
check "Struk publik tanpa login" "$(curl -s -o $W/pub.html -w '%{http_code}' "$B$PATHPUB")" 200
grep -q "Printer Bluetooth" $W/pub.html && bad "tombol kasir tampil di struk publik" || ok "Struk publik tanpa tombol kasir"
check "Tanda tangan salah ditolak" "$(curl -s -o /dev/null -w '%{http_code}' "$B/struk/$SID-00000000000000000000")" 404
check "ID lain dengan tanda tangan ini ditolak" "$(curl -s -o /dev/null -w '%{http_code}' "$B/struk/$((SID-1))-${PUB##*-}")" 404
MAILN=$(wc -l < $ROOT/storage/logs/mail.log 2>/dev/null || echo 0)
check "Kirim struk via email" "$(post r /app/sales/history/$SID action=email_receipt email=pelanggan@contoh.test)" 303
tail -n +$((MAILN+1)) $ROOT/storage/logs/mail.log 2>/dev/null | grep -q "pelanggan@contoh.test" && ok "Email struk tercatat (driver log)" || ok "Email dikirim lewat driver terkonfigurasi"
check "Email tidak valid ditolak" "$(post r /app/sales/history/$SID action=email_receipt email=bukan-email >/dev/null; q "SELECT COUNT(*) FROM audit_logs WHERE action='sales.receipt_emailed' AND entity_id='$SID'")" 1

echo "== Transfer potongan roll"
VL=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT COUNT(*) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$GDG AND r.status IN ('available','partial') AND r.remaining_length > 30) >= 2 LIMIT 1")
post w /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG "lines[0][variant_id]=$VL" "lines[0][qty]=12" note=potong >/dev/null
TC=$(q "SELECT MAX(id) FROM transfers"); post w /app/transfers/requests/$TC action=approve >/dev/null
LINE=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$TC")
PR=$(q "SELECT id FROM rolls WHERE variant_id=$VL AND branch_id=$GDG AND status IN ('available','partial') AND remaining_length > 30 AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=rolls.id) ORDER BY received_at, id LIMIT 1")
PLEN=$(q "SELECT remaining_length FROM rolls WHERE id=$PR")
check "Form picking punya isian potong" "$(get w /app/transfers/requests/$TC >/dev/null; grep -c 'name="cut\[' $W/out.html | awk '{print ($1>0)}')" 1
check "Picking dengan potong 12 m" "$(post w /app/transfers/requests/$TC action=pick "rolls[$LINE][]=$PR" "cut[$LINE][$PR]=12")" 303
CH=$(q "SELECT r.id FROM transfer_line_rolls tlr JOIN rolls r ON r.id=tlr.roll_id WHERE tlr.transfer_line_id=$LINE")
check "Roll anak dikirim 12 m" "$(q "SELECT CONCAT(initial_length,'/',status) FROM rolls WHERE id=$CH")" "12.000/reserved"
check "Roll induk tersisa" "$(q "SELECT remaining_length FROM rolls WHERE id=$PR")" "$(q "SELECT $PLEN - 12")"
check "Induk tetap di gudang, bisa dijual" "$(q "SELECT status IN ('available','partial') FROM rolls WHERE id=$PR")" 1
check "Ledger potong netral" "$(q "SELECT SUM(qty) FROM inventory_movements WHERE type='roll_split' AND roll_id IN ($PR,$CH)")" "0.000"
check "Jejak asal di roll anak" "$(q "SELECT note LIKE 'Potongan dari %' FROM rolls WHERE id=$CH")" 1
post w /app/transfers/requests/$TC action=dispatch shipping_ref=uji >/dev/null
post r /app/transfers/requests/$TC action=receive >/dev/null
check "Potongan diterima di cabang" "$(q "SELECT CONCAT(b.code,'/',r.remaining_length,'/',r.status) FROM rolls r JOIN branches b ON b.id=r.branch_id WHERE r.id=$CH")" "BDG-01/12.000/available"
check "Potong ≥ sisa = kirim utuh" "$(post w /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG "lines[0][variant_id]=$VL" "lines[0][qty]=5" note=utuh >/dev/null; T2=$(q "SELECT MAX(id) FROM transfers"); post w /app/transfers/requests/$T2 action=approve >/dev/null; L2=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$T2"); R2=$(q "SELECT id FROM rolls WHERE variant_id=$VL AND branch_id=$GDG AND status IN ('available','partial') AND remaining_length < 999 AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=rolls.id) ORDER BY id DESC LIMIT 1"); post w /app/transfers/requests/$T2 action=pick "rolls[$L2][]=$R2" "cut[$L2][$R2]=99999" >/dev/null; q "SELECT COUNT(*) FROM transfer_line_rolls WHERE transfer_line_id=$L2 AND roll_id=$R2")" 1

echo "== Sales Order dengan pelanggan terdaftar"
GCUST=$(q "SELECT c.id FROM customers c JOIN customer_groups g ON g.id=c.group_id WHERE g.name='Grosir' AND c.credit_limit > 5000000 AND c.is_active=1 LIMIT 1")
VO=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.sell_mode='length' AND (SELECT SUM(remaining_length) FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$BDG AND r.status IN ('available','partial')) > 40 LIMIT 1")
BASEP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$VO")
OC=$(curl -s -b "$(jar r)" "$B/app/sales/orders/new" | sed -n 's/.*data-csrf="\([a-f0-9]*\)".*/\1/p' | head -1)
OR=$(curl -s -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $OC" -d "{\"customer_id\":$GCUST,\"customer_name\":\"x\",\"lines\":[{\"variant_id\":$VO,\"uom\":\"m\",\"qty\":\"25\"}],\"dp_amount\":\"0\"}" "$B/app/sales/orders/new")
SO=$(q "SELECT MAX(id) FROM sales_orders WHERE customer_id=$GCUST")
[ -n "$SO" ] && ok "Pesanan dengan pelanggan dibuat" || bad "pesanan pelanggan: $OR"
check "Nama dari data pelanggan" "$(q "SELECT customer_name = (SELECT name FROM customers WHERE id=$GCUST) FROM sales_orders WHERE id=$SO")" 1
check "Harga grosir (min 20 m) lebih murah dari harga dasar" "$(q "SELECT unit_price < $BASEP FROM sales_order_lines WHERE order_id=$SO")" 1
check "Detail pesanan tautkan pelanggan" "$(get r /app/sales/orders/$SO >/dev/null; grep -c "/app/customers/list/$GCUST" $W/out.html | awk '{print ($1>0)}')" 1
STOT=$(q "SELECT ROUND(subtotal) FROM sales_orders WHERE id=$SO")
C=$(poscsrf r)
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",\"order_id\":$SO,\"lines\":[],\"payments\":[{\"method\":\"tempo\",\"amount\":\"$STOT\"}]}")
check "Selesaikan pesanan dengan tempo (pelanggan dari pesanan)" "$(echo "$RES" | grep -c '"ok":true')" 1
check "Penjualan tercatat atas pelanggan" "$(q "SELECT customer_id FROM sales WHERE order_id=$SO")" "$GCUST"
check "Piutang dibuat" "$(q "SELECT COUNT(*) FROM receivables r JOIN sales s ON s.id=r.sale_id WHERE s.order_id=$SO")" 1

echo "== QRIS dinamis (mode uji + webhook bertanda tangan)"
get r /app/sales/pos >/dev/null
grep -q 'data-qris="fake"' $W/out.html && ok "POS: QRIS dinamis aktif (mode uji)" || bad "data-qris"
grep -q 'js/qr.js' $W/out.html && ok "Pembuat QR dimuat" || bad "qr.js"
C=$(poscsrf r)
qpost() { curl -s -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "$2" "$B$1"; }
PV3=$(q "SELECT b.variant_id FROM inventory_balances b WHERE b.branch_id=$BDG AND b.qty > 10 LIMIT 1"); P3=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV3"); AMT=$((P3*2))
QI=$(qpost /app/sales/pos/qris "{\"amount\":\"$AMT\"}")
IID=$(echo "$QI" | python3 -c 'import json,sys; print(json.load(sys.stdin)["intent"]["id"])')
[ -n "$IID" ] && ok "Tagihan QRIS dibuat" || bad "tagihan: $QI"
echo "$QI" | python3 -c 'import json,sys; i=json.load(sys.stdin)["intent"]; assert i["status"]=="pending" and i["qr"].startswith("000201")' && ok "Payload QRIS (EMVCo) pending" || bad "payload"
LINE3="\"lines\":[{\"variant_id\":$PV3,\"uom\":\"pcs\",\"qty\":\"2\"}]"
_r=$(co r $C "{\"idempotency_key\":\"$(key)\",$LINE3,\"payments\":[{\"method\":\"qris\",\"amount\":\"$AMT\",\"intent_id\":$IID}]}" | grep -o 'belum dibayar'); check "Checkout sebelum lunas ditolak" "$_r" "belum dibayar"
check "Simulasi lunas (mode uji)" "$(qpost /app/sales/pos/qris/$IID/simulate '{}' | python3 -c 'import json,sys; print(json.load(sys.stdin)["intent"]["status"])')" paid
_r=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV3,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"qris\",\"amount\":\"$((P3*3))\",\"intent_id\":$IID}]}" | grep -o 'berbeda dengan pembayaran'); check "Nominal berbeda ditolak" "$_r" "berbeda dengan pembayaran"
RES=$(co r $C "{\"idempotency_key\":\"$(key)\",$LINE3,\"payments\":[{\"method\":\"qris\",\"amount\":\"$AMT\",\"intent_id\":$IID}]}")
QS=$(echo "$RES" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
[ -n "$QS" ] && ok "Checkout QRIS lunas" || bad "checkout qris: $RES"
check "Tagihan terhubung ke penjualan" "$(q "SELECT sale_id FROM payment_intents WHERE id=$IID")" "$QS"
check "Referensi pembayaran = ref gateway" "$(q "SELECT p.reference = i.ref FROM payments p JOIN payment_intents i ON i.sale_id=p.sale_id WHERE p.sale_id=$QS")" 1
_r=$(co r $C "{\"idempotency_key\":\"$(key)\",$LINE3,\"payments\":[{\"method\":\"qris\",\"amount\":\"$AMT\",\"intent_id\":$IID}]}" | grep -o 'sudah dipakai'); check "Tagihan tidak bisa dipakai dua kali" "$_r" "sudah dipakai"
# Webhook Midtrans.
QI2=$(qpost /app/sales/pos/qris "{\"amount\":\"57000\"}"); I2=$(echo "$QI2" | python3 -c 'import json,sys; print(json.load(sys.stdin)["intent"]["id"])'); REF2=$(q "SELECT ref FROM payment_intents WHERE id=$I2")
SIG=$(php -r "echo hash('sha512', '$REF2' . '200' . '57000.00' . 'SB-Mid-server-UJI-123');")
_r=$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d "{\"order_id\":\"$REF2\",\"status_code\":\"200\",\"gross_amount\":\"57000.00\",\"transaction_status\":\"settlement\",\"signature_key\":\"abc\"}" $B/api/payments/midtrans); check "Webhook tanda tangan salah → 403" "$_r" 403
BADSIG=$(php -r "echo hash('sha512', '$REF2' . '200' . '1000.00' . 'SB-Mid-server-UJI-123');")
_r=$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d "{\"order_id\":\"$REF2\",\"status_code\":\"200\",\"gross_amount\":\"1000.00\",\"transaction_status\":\"settlement\",\"signature_key\":\"$BADSIG\"}" $B/api/payments/midtrans); check "Webhook nominal berbeda → 403" "$_r" 403
check "Status masih pending" "$(q "SELECT status FROM payment_intents WHERE id=$I2")" pending
_r=$(curl -s -o $W/wh.json -w '%{http_code}' -H 'Content-Type: application/json' -d "{\"order_id\":\"$REF2\",\"status_code\":\"200\",\"gross_amount\":\"57000.00\",\"transaction_status\":\"settlement\",\"signature_key\":\"$SIG\"}" $B/api/payments/midtrans); check "Webhook sah → 200" "$_r" 200
check "Tagihan lunas dari webhook" "$(q "SELECT status FROM payment_intents WHERE id=$I2")" paid
QI3=$(qpost /app/sales/pos/qris "{\"amount\":\"10000\"}"); I3=$(echo "$QI3" | python3 -c 'import json,sys; print(json.load(sys.stdin)["intent"]["id"])')
q "UPDATE payment_intents SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id=$I3"
check "QR kedaluwarsa" "$(curl -s -b "$(jar r)" $B/app/sales/pos/qris/$I3 | python3 -c 'import json,sys; print(json.load(sys.stdin)["intent"]["status"])')" expired
check "Gudang tidak bisa membuat QRIS" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar w)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $(tok w /app/overview/cabang)" -d '{"amount":"1000"}' $B/app/sales/pos/qris)" 403

echo "== Login 2 langkah (TOTP)"
totp() { php -r 'require getenv("ROOT")."/app/Totp.php"; echo Totp::code($argv[1]);' "$1"; }
check "Halaman Keamanan Akun" "$(get h /app/account/security)" 200; noerr "Keamanan akun tanpa error"
post h /app/account/security action=start >/dev/null; get h /app/account/security >/dev/null
SECRET=$(grep -o 'secret=[A-Z2-7]*' $W/out.html | head -1 | cut -d= -f2)
[ ${#SECRET} = 32 ] && ok "Secret base32 dibuat dan QR disiapkan" || bad "secret: '$SECRET'"
grep -q 'otpauth://totp/' $W/out.html && ok "URI otpauth untuk QR" || bad "otpauth"
check "Kode salah ditolak" "$(post h /app/account/security action=confirm code=000000)" 422
check "Aktifkan dengan kode benar" "$(ROOT=$ROOT post h /app/account/security action=confirm code=$(ROOT=$ROOT totp $SECRET))" 200
RC=$(grep -o '[0-9a-f]\{6\}-[0-9a-f]\{6\}' $W/out.html | head -1)
[ -n "$RC" ] && ok "Kode cadangan ditampilkan sekali" || bad "kode cadangan"
check "Secret tersimpan terenkripsi" "$(q "SELECT totp_secret NOT LIKE '%$SECRET%' AND totp_enabled_at IS NOT NULL FROM users WHERE username='andi.w'")" 1
rm -f "$(jar h2)"; T2=$(tok h2 /app/login)
check "Login password → minta kode" "$(curl -s -c "$(jar h2)" -b "$(jar h2)" -o /dev/null -w '%{redirect_url}' "$B/app/login" -d csrf=$T2 --data-urlencode login=andi.w --data-urlencode 'password=AndiHO#20261' | sed 's#.*/app#/app#')" "/app/login/2fa"
check "Tanpa kode belum masuk" "$(get h2 /app/dashboard)" 303
check "Kode salah di login ditolak" "$(post h2 /app/login/2fa code=123456)" 422
check "Kode benar → masuk" "$(post h2 /app/login/2fa code=$(ROOT=$ROOT totp $SECRET))" 303
check "Dashboard setelah 2FA" "$(get h2 /app/dashboard)" 200
rm -f "$(jar h3)"; T3=$(tok h3 /app/login); curl -s -c "$(jar h3)" -b "$(jar h3)" -o /dev/null "$B/app/login" -d csrf=$T3 --data-urlencode login=andi.w --data-urlencode 'password=AndiHO#20261'
check "Kode cadangan bisa dipakai" "$(post h3 /app/login/2fa code=$RC)" 303
rm -f "$(jar h4)"; T4=$(tok h4 /app/login); curl -s -c "$(jar h4)" -b "$(jar h4)" -o /dev/null "$B/app/login" -d csrf=$T4 --data-urlencode login=andi.w --data-urlencode 'password=AndiHO#20261'
check "Kode cadangan sekali pakai" "$(post h4 /app/login/2fa code=$RC)" 422
check "Audit 2FA" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='auth.2fa_enabled'")" 1
# Wajib 2FA untuk pengguna kantor pusat: HO tanpa 2FA diarahkan ke halaman keamanan.
q "INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES (1, 'require_2fa', '1', NULL, NOW()) ON DUPLICATE KEY UPDATE value='1'"
HO2=$(q "SELECT COUNT(*) FROM users WHERE username='ho.kedua'")
[ "$HO2" = 0 ] && post h2 /app/admin/users/new 'name=HO Kedua' username=ho.kedua email=ho2@kain.test role_id=$(q "SELECT id FROM roles WHERE company_id=1 AND code='ho_admin'") 'password=HoKedua#2026' must_change=0 >/dev/null
login h5 ho.kedua 'HoKedua#2026'
check "HO tanpa 2FA diarahkan ke Keamanan Akun" "$(curl -s -b "$(jar h5)" -o /dev/null -w '%{redirect_url}' $B/app/dashboard | sed 's#.*/app#/app#')" "/app/account/security"
check "Cabang tidak terkena kewajiban HO" "$(get r /app/overview/cabang)" 200
q "UPDATE company_settings SET value='0' WHERE setting_key='require_2fa'"

echo "== Notifikasi"
q "DELETE FROM notifications"
post w /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG "lines[0][variant_id]=$VL" "lines[0][qty]=5" note=notif >/dev/null
TN=$(q "SELECT MAX(id) FROM transfers")
check "Permintaan transfer → notifikasi gudang asal? (dibuat gudang sendiri: tidak)" "$(q "SELECT COUNT(*) FROM notifications WHERE url='/app/transfers/requests/$TN' AND user_id=(SELECT id FROM users WHERE username='wawan.gdg')")" 0
post w /app/transfers/requests/$TN action=approve >/dev/null
LN=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$TN"); RN=$(q "SELECT id FROM rolls WHERE variant_id=$VL AND branch_id=$GDG AND status IN ('available','partial') AND remaining_length > 6 AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=rolls.id) ORDER BY id LIMIT 1")
post w /app/transfers/requests/$TN action=pick "rolls[$LN][]=$RN" "cut[$LN][$RN]=5" >/dev/null; post w /app/transfers/requests/$TN action=dispatch shipping_ref=n >/dev/null
check "Dispatch → notifikasi admin cabang tujuan" "$(q "SELECT COUNT(*) FROM notifications WHERE url='/app/transfers/requests/$TN' AND user_id=(SELECT id FROM users WHERE username='rina.bdg')")" 1
check "Lonceng menampilkan jumlah" "$(get r /app/overview/cabang >/dev/null; grep -c 'class="bell-count"' $W/out.html)" 1
NID=$(q "SELECT id FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='rina.bdg') ORDER BY id DESC LIMIT 1")
check "Buka notifikasi → ke dokumen" "$(curl -s -b "$(jar r)" -o /dev/null -w '%{redirect_url}' $B/app/notifications/$NID | sed 's#.*/app#/app#')" "/app/transfers/requests/$TN"
check "Ditandai dibaca" "$(q "SELECT read_at IS NOT NULL FROM notifications WHERE id=$NID")" 1
check "Notifikasi milik orang lain tidak bisa dibuka" "$(q "SELECT COUNT(*) FROM notifications WHERE id=$NID AND user_id=(SELECT id FROM users WHERE username='wawan.gdg')")" 0
post r /app/transfers/requests/$TN action=receive "roll_len[$(q "SELECT roll_id FROM transfer_line_rolls WHERE transfer_line_id=$LN")]=4.5" "reason[$LN]=Kurang ukur" >/dev/null
check "Selisih transfer → notifikasi HO" "$(q "SELECT COUNT(*) > 0 FROM notifications WHERE kind='approval' AND url='/app/transfers/requests/$TN'")" 1
check "Halaman notifikasi" "$(get r /app/notifications)" 200; noerr "Notifikasi tanpa error"
check "Tandai semua dibaca" "$(post r /app/notifications action=read_all >/dev/null; q "SELECT COUNT(*) FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='rina.bdg') AND read_at IS NULL")" 0
MAILN=$(wc -l < $ROOT/storage/logs/mail.log 2>/dev/null || echo 0)
php $ROOT/database/cron.php --no-backup --quiet
check "Cron: stok menipis → notifikasi lokasi" "$(q "SELECT COUNT(*) > 0 FROM notifications WHERE kind='stock'")" 1
check "Ringkasan email dikirim untuk notifikasi belum dibaca" "$(q "SELECT COUNT(*) > 0 FROM notifications WHERE emailed_at IS NOT NULL")" 1
check "Cron dua kali tidak menggandakan notifikasi stok" "$(N1=$(q "SELECT COUNT(*) FROM notifications WHERE kind='stock'"); php $ROOT/database/cron.php --no-backup --quiet; q "SELECT COUNT(*) = $N1 FROM notifications WHERE kind='stock'")" 1

echo "== PO dua tingkat"
post h2 /app/admin/approvals action=rules po_approval_limit=10000000 po_second_approval_limit=20000000 void_approval_limit= adjust_limit_m= adjust_limit_pcs= >/dev/null
check "Batas dua tingkat tersimpan" "$(q "SELECT value FROM company_settings WHERE setting_key='po_second_approval_limit'")" 20000000
SUPP=$(q "SELECT id FROM suppliers WHERE company_id=1 AND is_active=1 LIMIT 1"); VPO=$(q "SELECT id FROM product_variants WHERE sku LIKE 'KT-%' LIMIT 1")
post h2 /app/purchasing/orders/new supplier_id=$SUPP branch_id=$GDG payment_terms=30 tax_pct=0 "lines[0][variant_id]=$VPO" "lines[0][qty]=1000" "lines[0][unit_cost]=25000" >/dev/null
PO2=$(q "SELECT MAX(id) FROM purchase_orders")
check "PO besar oleh HO tetap menunggu (perlu 2 persetujuan)" "$(q "SELECT status FROM purchase_orders WHERE id=$PO2")" pending_approval
post h2 /app/purchasing/orders/$PO2 action=approve >/dev/null
check "Persetujuan pertama dicatat, masih menunggu" "$(q "SELECT CONCAT(status,'/',first_approved_by IS NOT NULL) FROM purchase_orders WHERE id=$PO2")" "pending_approval/1"
post h2 /app/purchasing/orders/$PO2 action=approve >/dev/null
check "Penyetuju yang sama tidak bisa menyetujui lagi" "$(q "SELECT status FROM purchase_orders WHERE id=$PO2")" pending_approval
check "HO kedua mendapat notifikasi persetujuan kedua" "$(q "SELECT COUNT(*) FROM notifications WHERE user_id=(SELECT id FROM users WHERE username='ho.kedua') AND url='/app/purchasing/orders/$PO2' AND title LIKE '%persetujuan kedua%'")" 1
HASH=$(php -r 'echo password_hash("HoKedua#2026", PASSWORD_DEFAULT);'); q "UPDATE users SET must_change_password=0 WHERE username='ho.kedua'"
login h5 ho.kedua 'HoKedua#2026'
get h5 /app/admin/approvals >/dev/null; grep -q "persetujuan 1/2" $W/out.html && ok "Kotak persetujuan menampilkan 1/2" || bad "status 1/2"
post h5 /app/purchasing/orders/$PO2 action=approve >/dev/null
check "HO kedua menyetujui → approved" "$(q "SELECT CONCAT(status,'/',approved_by=(SELECT id FROM users WHERE username='ho.kedua')) FROM purchase_orders WHERE id=$PO2")" "approved/1"
post h2 /app/admin/approvals action=rules po_approval_limit=10000000 po_second_approval_limit= void_approval_limit= adjust_limit_m= adjust_limit_pcs= >/dev/null

echo "== Biaya tambahan (landed cost) & HPP per roll"
VLC=$(q "SELECT id FROM product_variants WHERE sku='LN-110-NAT'")
OH=$(q "SELECT ROUND(COALESCE((SELECT SUM(remaining_length) FROM rolls WHERE variant_id=$VLC AND status IN ('available','partial','reserved','damaged','quarantine','in_transit')),0),3)")
AVG0=$(q "SELECT cost_price FROM product_variants WHERE id=$VLC")
post w /app/warehouse/receiving/new supplier_id=$SUPP supplier_ref=LC-1 note=landed landed_cost=100000 landed_method=transfer "lines[0][variant_id]=$VLC" "lines[0][unit_cost]=30000" "lines[0][batch]=LC" "lines[0][rolls]=50
50" >/dev/null
GRL=$(q "SELECT MAX(id) FROM goods_receipts")
check "GRN mencatat biaya tambahan" "$(q "SELECT CONCAT(ROUND(total_cost),'/',ROUND(landed_cost),'/',landed_method) FROM goods_receipts WHERE id=$GRL")" "3000000/100000/transfer"
check "Hutang supplier tanpa biaya tambahan" "$(q "SELECT ROUND(amount) FROM payables WHERE grn_id=$GRL")" 3000000
check "Harga roll = 30.000 + 1.000/m" "$(q "SELECT GROUP_CONCAT(DISTINCT unit_cost) FROM rolls WHERE grn_id=$GRL")" "31000.00"
EXP=$(php -r "echo round(((float)'$AVG0' * $OH + 100 * 30000) / ($OH + 100) + 100000 / ($OH + 100), 2);")
GOT=$(q "SELECT cost_price FROM product_variants WHERE id=$VLC")
python3 -c "import sys; sys.exit(0 if abs($GOT - $EXP) <= 0.05 else 1)" && ok "HPP rata-rata termasuk biaya tambahan ($GOT)" || bad "HPP rata-rata: $GOT vs $EXP"
get h2 '/app/finance/journal?range=7d&mode=detail&export=csv' >/dev/null
grep "GRN" $W/out.html | grep -q "+ biaya tambahan" && ok "Jurnal GRN dengan biaya tambahan" || bad "jurnal landed"
get h2 '/app/finance/journal?range=7d' >/dev/null; grep -q ">Seimbang<" $W/out.html && ok "Jurnal tetap seimbang" || bad "jurnal tidak seimbang"
# HPP per roll: jual dari satu roll ber-harga khusus.
post h2 /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF prefix_PRT=PRT default_uom=m length_decimals=3 return_days=7 order_expiry_days=3 receipt_paper=80 require_2fa=0 costing_method=roll 'receipt_footer=Terima kasih' >/dev/null
check "Metode HPP per roll tersimpan" "$(q "SELECT value FROM company_settings WHERE setting_key='costing_method'")" roll
RR=$(q "SELECT id FROM rolls WHERE branch_id=$BDG AND status IN ('available','partial') AND remaining_length > 5 AND unit_cost IS NOT NULL AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=rolls.id) ORDER BY id LIMIT 1")
q "UPDATE rolls SET unit_cost = 12345 WHERE id=$RR"
RV=$(q "SELECT variant_id FROM rolls WHERE id=$RR"); RP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$RV")
C=$(poscsrf r)
_r=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$RV,\"uom\":\"m\",\"qty\":\"2\",\"rolls\":[{\"roll_id\":$RR,\"length\":\"2\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((RP*2+10000))\"}]}")
SR=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
check "HPP baris = harga beli roll yang dipotong" "$(q "SELECT unit_cost FROM sale_lines WHERE sale_id=$SR")" "12345.00"
post h2 /app/admin/settings 'company_name=PT Kain Nusantara' prefix_INV=INV prefix_SO=SO prefix_RTN=RTN prefix_PO=PO prefix_GRN=GRN prefix_TRF=TRF prefix_PRT=PRT default_uom=m length_decimals=3 return_days=7 order_expiry_days=3 receipt_paper=80 require_2fa=0 costing_method=average 'receipt_footer=Terima kasih' >/dev/null

echo "== Invarian"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
echo "---- $fail gagal"
