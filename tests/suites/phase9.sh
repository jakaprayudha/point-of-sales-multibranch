#!/bin/bash
# Penyempurnaan tahap 3: kas & setoran bank, kain sisa, label QR, piutang, WhatsApp, data ganda, pajak, laporan keuangan,
# saran pembelian, konsinyasi, sesi login, log & arsip, ringkasan pemilik, katalog publik.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
check() { if [ $# -ne 3 ]; then bad "$1: check menerima $# argumen (seharusnya 3)"; elif [ "$2" = "$3" ]; then ok "$1 ($2)"; else bad "$1: dapat '$2', harap '$3'"; fi; }
noerr() { if grep -qiE "warning|fatal error|deprecated|notice:|uncaught" "$W/out.html"; then bad "$1: ada pesan PHP"; grep -oiE "(warning|fatal error|deprecated|notice)[^<]{0,200}" "$W/out.html" | head -3; else ok "$1"; fi; }
flashmsg() { sed -n 's/.*class="notice [a-z]*"[^>]*>.*<span>\([^<]*\)<.*/\1/p' "$W/out.html" | head -1; }
php_eval() { php -r 'require getenv("ROOT")."/app/bootstrap.php"; '"$1"; }
export ROOT
expected() { php_eval '$s = db()->query("SELECT * FROM cashier_shifts WHERE id='"$1"'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];'; }
TODAY=$(php_eval 'echo today();'); YDAY=$(php_eval 'echo date("Y-m-d", clock() - 86400);')

login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
login w wawan.gdg 'WawanGdg#2026'
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);')
q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
login k "$K" 'KasirUji#2026'
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'"); GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); JKT=$(q "SELECT id FROM branches WHERE code='JKT-01'")
C1=$(q "SELECT company_id FROM branches WHERE id=$BDG")
RINA=$(q "SELECT id FROM users WHERE username='rina.bdg'")
co() { curl -s -c "$(jar $1)" -b "$(jar $1)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $2" -d "$3" "$B/app/sales/pos/checkout"; }

echo "== Hitung pecahan & setoran bank"
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE user_id=$RINA AND status='open'"
post r /app/finance/cash action=open opening_cash=200000 >/dev/null
SH=$(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")
PV=$(q "SELECT b.variant_id FROM inventory_balances b WHERE b.branch_id=$BDG AND b.qty > 20 ORDER BY b.variant_id LIMIT 1"); PP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV")
co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*10))\"}]}" >/dev/null
EXP=$(expected $SH)
check "Halaman kas: pecahan & kas belum disetor" "$(get r /app/finance/cash; grep -c 'data-denom=' $W/out.html)" "20010"
grep -q "belum disetor" $W/out.html && ok "Kas belum disetor tampil" || bad "kas belum disetor"
# Pecahan dari kas seharusnya (ribuan): 100rb, 50rb, ..., sisanya receh 100-an.
DEN=$(python3 -c '
import sys
v=int(sys.argv[1]); out=[]
for d in [100000,50000,20000,10000,5000,2000,1000,500,200,100]:
    n=v//d; v-=n*d
    if n: out.append("denom[%d]=%d" % (d,n))
print(" ".join(out))' "$EXP")
post r /app/finance/cash action=close closing_cash=$((EXP+5000)) $DEN >/dev/null
check "Kas ≠ total pecahan ditolak (shift tetap berjalan)" "$(q "SELECT status FROM cashier_shifts WHERE id=$SH")" open
post r /app/finance/cash action=close closing_cash= $DEN >/dev/null
check "Tutup dengan pecahan: kas = total pecahan, selisih 0" "$(q "SELECT CONCAT(status, '/', ROUND(closing_cash), '/', ROUND(difference)) FROM cashier_shifts WHERE id=$SH")" "closed/$EXP/0"
check "Rincian pecahan tersimpan" "$(q "SELECT JSON_EXTRACT(denominations, '$.\"100000\"') = FLOOR($EXP/100000) FROM cashier_shifts WHERE id=$SH")" 1
UND=$(php_eval "echo (int) Deposits::undeposited($C1, $BDG);")
UND_SQL=$(q "SELECT ROUND((SELECT COALESCE(SUM(closing_cash-opening_cash),0) FROM cashier_shifts WHERE branch_id=$BDG AND status='closed') - (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE branch_id=$BDG AND method='cash' AND voided_at IS NULL) - (SELECT COALESCE(SUM(amount),0) FROM cash_deposits WHERE branch_id=$BDG AND status<>'void'))")
check "Kas belum disetor = Σ(kas − saldo awal) − kas kecil − setoran" "$UND" "$UND_SQL"
check "Halaman setoran (cabang)" "$(get r /app/finance/deposits)" 200; noerr "Setoran tanpa error"
check "Kasir tidak bisa membuka setoran" "$(get k /app/finance/deposits)" 403
N0=$(q "SELECT COUNT(*) FROM cash_deposits")
post r /app/finance/deposits action=create amount=$((UND+1000)) 'bank_account=BCA 1234567890' reference=SLIP-1 deposit_date=$TODAY >/dev/null
check "Setoran melebihi kas belum disetor ditolak" "$(q "SELECT COUNT(*) FROM cash_deposits")" "$N0"
post r /app/finance/deposits action=create amount=1.500.000 'bank_account=BCA 1234567890' reference=SLIP-1 deposit_date=$TODAY >/dev/null
D1=$(q "SELECT id FROM cash_deposits ORDER BY id DESC LIMIT 1")
check "Setoran dicatat menunggu verifikasi" "$(q "SELECT CONCAT(ROUND(amount), '/', status, '/', deposit_no LIKE 'DEP/BDG-01/%') FROM cash_deposits WHERE id=$D1")" "1500000/pending/1"
check "Kas belum disetor berkurang" "$(php_eval "echo (int) Deposits::undeposited($C1, $BDG);")" "$((UND-1500000))"
check "HO mendapat notifikasi setoran" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='dep:$D1'")" 1
post r /app/finance/deposits action=verify id=$D1 >/dev/null
check "Cabang tidak bisa memverifikasi" "$(q "SELECT status FROM cash_deposits WHERE id=$D1")" pending
post h /app/finance/deposits action=verify id=$D1 'verify_note=Mutasi BCA 27/11' >/dev/null
check "HO memverifikasi" "$(q "SELECT CONCAT(status, '/', verify_note) FROM cash_deposits WHERE id=$D1")" "verified/Mutasi BCA 27/11"
post r /app/finance/deposits action=create amount=100000 'bank_account=BCA 1234567890' deposit_date=$TODAY >/dev/null
D2=$(q "SELECT id FROM cash_deposits ORDER BY id DESC LIMIT 1")
post r /app/finance/deposits action=void id=$D2 verify_note=x >/dev/null
check "Batal tanpa alasan ditolak" "$(q "SELECT status FROM cash_deposits WHERE id=$D2")" pending
post r /app/finance/deposits action=void id=$D2 'verify_note=Salah nominal' >/dev/null
check "Batal dengan alasan" "$(q "SELECT status FROM cash_deposits WHERE id=$D2")" void
get h "/app/finance/journal?from=$TODAY&to=$TODAY&mode=detail" >/dev/null
grep -q "Setoran ke BCA 1234567890" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal: setoran Dr Bank / Cr Kas, seimbang" || bad "jurnal setoran"
get r "/app/finance/closing?date=$TODAY" >/dev/null; grep -q "Kas belum disetor sekarang" $W/out.html && grep -q "$(q "SELECT deposit_no FROM cash_deposits WHERE id=$D1")" $W/out.html && ok "Tutup harian: setoran & kas belum disetor" || bad "closing setoran"
check "Audit setoran" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'finance.deposit_%'")" 4

echo "== Kain sisa & susut potong"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
read RL RV <<< "$(q "SELECT r.id, r.variant_id FROM rolls r WHERE r.branch_id=$BDG AND r.status IN ('available','partial') AND r.remaining_length > 5
    AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=r.id) ORDER BY r.remaining_length DESC LIMIT 1")"
REM=$(q "SELECT remaining_length FROM rolls WHERE id=$RL"); RP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$RV")
CUT=$(php -r 'echo bcsub("'"$REM"'", "1.2", 3);')
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$RV,\"uom\":\"m\",\"qty\":\"$CUT\",\"rolls\":[{\"roll_id\":$RL,\"length\":\"$CUT\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$(php -r 'echo ceil('"$RP"' * '"$CUT"') + 1000;')\"}]}")
check "Roll tersisa 1,2 m" "$(q "SELECT remaining_length FROM rolls WHERE id=$RL")" "1.200"
_v=$(curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$RV" | python3 -c 'import json,sys; v=json.load(sys.stdin)["variant"]; r=[x for x in v["rolls"] if x["id"]=='$RL'][0]; print(r["remnant"], v.get("remnant_pct"))')
check "POS: roll ditandai kain sisa (diskon 30%)" "$_v" "True 30"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$RV,\"uom\":\"m\",\"qty\":\"1\",\"rolls\":[{\"roll_id\":$RL,\"length\":\"1\"}],\"remnant\":true}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$RP\"}]}")
echo "$_r" | grep -q "tidak dijual seluruhnya" && ok "Harga kain sisa untuk sebagian roll ditolak" || bad "kain sisa sebagian: $_r"
read RL2 RV2 <<< "$(q "SELECT r.id, r.variant_id FROM rolls r WHERE r.branch_id=$BDG AND r.status IN ('available','partial') AND r.remaining_length > 5 AND r.id<>$RL
    AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=r.id) LIMIT 1")"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$RV2,\"uom\":\"m\",\"qty\":\"2\",\"rolls\":[{\"roll_id\":$RL2,\"length\":\"2\"}],\"remnant\":true}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}")
echo "$_r" | grep -q "bukan kain sisa" && ok "Roll panjang tidak bisa dijual harga kain sisa" || bad "kain sisa roll panjang: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$RV,\"uom\":\"m\",\"qty\":\"1.2\",\"rolls\":[{\"roll_id\":$RL,\"length\":\"1.2\"}],\"remnant\":true}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$RP\"}]}")
SR=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
check "Jual seluruh sisa: harga −30%, ditandai kain sisa" "$(q "SELECT CONCAT(ROUND(unit_price), '/', description LIKE '%kain sisa') FROM sale_lines WHERE sale_id=$SR")" "$(php -r 'echo round('"$RP"' * 0.7);')/1"
check "Roll habis" "$(q "SELECT CONCAT(remaining_length, '/', status) FROM rolls WHERE id=$RL")" "0.000/empty"
check "Halaman kain sisa" "$(get r /app/inventory/remnants)" 200; noerr "Kain sisa tanpa error"
LISTED=$(q "SELECT COUNT(*) FROM rolls WHERE branch_id=$BDG AND status IN ('available','partial') AND remaining_length > 0 AND remaining_length <= 1.5")
check "Jumlah roll kain sisa di halaman = data" "$(grep -o 'href="/app/inventory/rolls/[0-9]*"' $W/out.html | wc -l | tr -d ' ')" "$LISTED"
SH_P=$(q "SELECT p.id FROM rolls r JOIN product_variants v ON v.id=r.variant_id JOIN products p ON p.id=v.product_id WHERE r.id=$RL")
check "Susut potong: panjang terjual = ledger" "$(php_eval '$r = array_values(array_filter(Remnants::shrinkage('$C1', ['$BDG'], date("Y-m-d", clock() - 29*86400), today()), fn ($x) => (int) $x["id"] === '$SH_P')); echo $r ? $r[0]["sold"] : "-";')" "$(q "SELECT -SUM(m.qty) FROM inventory_movements m JOIN product_variants v ON v.id=m.variant_id WHERE v.product_id=$SH_P AND m.branch_id=$BDG AND m.roll_id IS NOT NULL AND m.type IN ('sales_issue','sales_void','sales_return') AND m.created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)")"
check "Cabang tidak bisa mengubah pengaturan" "$(post r /app/inventory/remnants remnant_max_length=3 remnant_discount_pct=50)" 403
post h /app/inventory/remnants remnant_max_length=2,5 remnant_discount_pct=25 >/dev/null
check "HO mengubah batas & diskon" "$(q "SELECT GROUP_CONCAT(value ORDER BY setting_key) FROM company_settings WHERE setting_key LIKE 'remnant_%'")" "25,2.5"
post h /app/inventory/remnants remnant_max_length=50 remnant_discount_pct=25 >/dev/null
check "Batas tidak wajar ditolak" "$(q "SELECT value FROM company_settings WHERE setting_key='remnant_max_length'")" "2.5"
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== Label QR roll & rak, pindai"
post w /app/warehouse/bins action=generate zone=Q racks=2 levels=2 capacity= >/dev/null
BIN=$(q "SELECT code FROM warehouse_bins WHERE branch_id=$GDG AND zone='Q' ORDER BY code LIMIT 1"); BINID=$(q "SELECT id FROM warehouse_bins WHERE branch_id=$GDG AND code='$BIN'")
[ -n "$BIN" ] && ok "Rak uji dibuat ($BIN)" || bad "rak uji"
check "Tab label rak" "$(get w '/app/products/barcode?tab=bin')" 200; noerr "Label rak tanpa error"
grep -q "value=\"$BINID\"" $W/out.html && ok "Rak tampil untuk dipilih" || bad "rak tidak tampil"
post w /app/products/barcode/print kind=bin "bin[]=$BINID" size=50x30 >/dev/null
grep -q "data-qr=\"http://localhost:8099/app/scan/$BIN\"" $W/out.html && grep -q "labels-qr.js" $W/out.html && grep -q ">RAK<" $W/out.html && ok "Label rak: QR berisi tautan pindai" || bad "label rak qr"
RC=$(q "SELECT roll_code FROM rolls WHERE branch_id=$GDG AND status IN ('available','partial') ORDER BY id LIMIT 1"); RID=$(q "SELECT id FROM rolls WHERE roll_code='$RC'")
post w /app/products/barcode/print kind=roll "roll[]=$RID" size=50x30 format=qr >/dev/null
grep -q "data-qr=\"http://localhost:8099/app/scan/$RC\"" $W/out.html && ok "Label roll format QR" || bad "label roll qr"
post w /app/products/barcode/print kind=roll "roll[]=$RID" size=50x30 format=barcode >/dev/null
grep -q "data-qr" $W/out.html && bad "barcode memuat QR" || ok "Label roll format barcode tetap Code 128"
scan() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$(jar $1)" "$B/app/scan/$2"; }
check "Pindai roll (gudang) → detail roll" "$(scan w $RC)" "303 http://localhost:8099/app/inventory/rolls/$RID"
q "UPDATE rolls SET bin_location='$BIN' WHERE id=$RID"
check "Pindai rak → isi rak" "$(get w /app/scan/$BIN)" 200; noerr "Halaman rak tanpa error"
grep -q "$RC" $W/out.html && ok "Rak menampilkan roll di dalamnya" || bad "isi rak"
SKU=$(q "SELECT sku FROM product_variants WHERE id=(SELECT variant_id FROM rolls WHERE id=$RID)")
check "Pindai SKU → kartu stok" "$(scan w $SKU | cut -d' ' -f1)" 303
check "Kode tidak dikenal → 404" "$(get w /app/scan/TIDAK-ADA-123)" 404
RB=$(q "SELECT roll_code FROM rolls WHERE branch_id=$BDG AND status IN ('available','partial') AND remaining_length > 0 LIMIT 1")
check "Kasir memindai roll cabang → POS" "$(scan k $RB)" "303 http://localhost:8099/app/sales/pos?q=$RB"
check "Roll lokasi lain tidak terbuka untuk kasir cabang" "$(get k /app/scan/$RC)" 404
check "Form pindai (?c=)" "$(get w "/app/scan?c=$BIN")" 200
rm -f "$(jar z)"
check "Tanpa login → login" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -c "$(jar z)" -b "$(jar z)" $B/app/scan/$RC)" "303 http://localhost:8099/app/login"
TK=$(curl -s -c "$(jar z)" -b "$(jar z)" "$B/app/login" | sed -n 's/.*name="csrf" value="\([a-f0-9]*\)".*/\1/p' | head -1)
check "Setelah login kembali ke kode yang dipindai" "$(curl -s -o /dev/null -w '%{redirect_url}' -c "$(jar z)" -b "$(jar z)" $B/app/login -d csrf=$TK --data-urlencode login=wawan.gdg --data-urlencode 'password=WawanGdg#2026')" "http://localhost:8099/app/scan/$RC"

echo "== Piutang: rekening koran, tagihan publik, pengingat"
CU=$(q "SELECT customer_id FROM receivables WHERE company_id=$C1 AND status='open' GROUP BY customer_id ORDER BY COUNT(*) DESC LIMIT 1")
q "UPDATE customers SET email='tagih@pelanggan.test', phone='081200001111' WHERE id=$CU"
check "Rekening koran" "$(get h /app/customers/list/$CU/statement)" 200; noerr "Rekening koran tanpa error"
grep -q "REKENING KORAN PIUTANG" $W/out.html && ok "Judul rekening koran" || bad "judul rekening koran"
FROM=$(php_eval 'echo date("Y-m-01", strtotime("-2 months", clock()));')
EXP_CL=$(q "SELECT ROUND((SELECT COALESCE(SUM(amount),0) FROM receivables WHERE customer_id=$CU AND status<>'void') - (SELECT COALESCE(SUM(amount),0) FROM customer_receipts WHERE customer_id=$CU))")
check "Saldo akhir = total tagihan − total bayar" "$(php_eval "echo (int) Statements::build($C1, $CU, '$FROM', today())['closing'];")" "$EXP_CL"
check "Total terbuka = piutang terbuka" "$(php_eval "echo (int) Statements::build($C1, $CU, '$FROM', today())['outstanding'];")" "$(q "SELECT ROUND(SUM(amount-paid_amount)) FROM receivables WHERE customer_id=$CU AND status='open'")"
M0=$(grep -c "Subject: Tagihan PT Kain" "$ROOT/storage/logs/mail.log" 2>/dev/null); M0=${M0:-0}
TK=$(tok h /app/customers/list/$CU); curl -s -o /dev/null -b "$(jar h)" -c "$(jar h)" -d "csrf=$TK" $B/app/customers/list/$CU/statement
check "Kirim rekening koran via email" "$(grep -c "Subject: Tagihan PT Kain" "$ROOT/storage/logs/mail.log")" "$((M0+1))"
SIG=$(php_eval "echo Statements::signature($CU);")
H=$(curl -s -D - -o $W/out.html $B/tagihan/$CU-$SIG)
echo "$H" | head -1 | grep -q 200 && grep -q ">TAGIHAN<" $W/out.html && ! grep -q "REKENING KORAN" $W/out.html && ok "Tagihan publik tanpa login (hanya tagihan terbuka)" || bad "tagihan publik"
echo "$H" | grep -qi "set-cookie" && bad "tagihan publik membuat sesi" || ok "Tagihan publik tanpa sesi"
check "Tanda tangan salah ditolak" "$(curl -s -o /dev/null -w '%{http_code}' $B/tagihan/$CU-00000000000000000000)" 404
check "Halaman piutang" "$(get h /app/finance/receivables)" 200; noerr "Piutang tanpa error"
grep -q "/app/customers/list/$CU/statement" $W/out.html && grep -q "wa.me/6281200001111" $W/out.html && ok "Tombol rekening koran & WhatsApp" || bad "tombol piutang"
get h /app/customers/list/$CU >/dev/null; grep -q "Kirim email" $W/out.html && ok "Halaman pelanggan: rekening koran & email" || bad "tombol pelanggan"
# Pengingat: tiga tagihan pada tahap berbeda.
read R1 R2 R3 <<< "$(q "SELECT GROUP_CONCAT(id ORDER BY id SEPARATOR ' ') FROM (SELECT id FROM receivables WHERE customer_id=$CU AND status='open' ORDER BY id LIMIT 3) x")"
q "UPDATE receivables SET due_date=DATE_ADD(CURDATE(), INTERVAL 3 DAY) WHERE id=$R1; UPDATE receivables SET due_date=CURDATE() WHERE id=$R2; UPDATE receivables SET due_date=DATE_SUB(CURDATE(), INTERVAL 7 DAY) WHERE id=$R3"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Pengingat nonaktif: tidak ada kiriman" "$(q "SELECT COUNT(*) FROM receivable_reminders")" 0
check "Admin cabang tidak bisa mengubah pengingat" "$(post r /app/finance/receivables ar_reminder_enabled=1 ar_reminder_days_before=3)" 403
post h /app/finance/receivables ar_reminder_enabled=1 ar_reminder_days_before=3 >/dev/null
check "Pengingat diaktifkan" "$(q "SELECT value FROM company_settings WHERE setting_key='ar_reminder_enabled'")" 1
M1=$(grep -c "Subject: Pengingat tagihan" "$ROOT/storage/logs/mail.log" 2>/dev/null); M1=${M1:-0}
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Tahap H-3, jatuh tempo, lewat 7 hari tercatat" "$(q "SELECT GROUP_CONCAT(stage ORDER BY stage) FROM receivable_reminders WHERE customer_id=$CU AND receivable_id IN ($R1,$R2,$R3)")" "before,due,late7"
check "Satu email per pelanggan" "$(( $(grep -c "Subject: Pengingat tagihan" "$ROOT/storage/logs/mail.log") - M1 ))" "$(q "SELECT COUNT(DISTINCT customer_id) FROM receivable_reminders")"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron kedua tidak mengirim ulang" "$(grep -c "Subject: Pengingat tagihan" "$ROOT/storage/logs/mail.log")" "$(( M1 + $(q "SELECT COUNT(DISTINCT customer_id) FROM receivable_reminders") ))"

echo "== WhatsApp ke pelanggan"
check "Normalisasi nomor" "$(php_eval 'echo Messaging::normalize("0812-3456-7890"), ",", Messaging::normalize("+62 812 3456 7890"), ",", var_export(Messaging::normalize("12345"), true);')" "6281234567890,6281234567890,NULL"
check "Halaman integrasi" "$(get h /app/admin/integrations)" 200; noerr "Integrasi tanpa error"
grep -q "Mode uji (tidak terkirim)" $W/out.html && ok "Status gateway tampil" || bad "status gateway"
post h /app/admin/integrations action=whatsapp "wa[]=receipt" "wa[]=order_ready" "wa[]=birthday" "wa[]=reminder" >/dev/null
check "Jenis pesan diaktifkan" "$(q "SELECT GROUP_CONCAT(setting_key ORDER BY setting_key) FROM company_settings WHERE setting_key LIKE 'wa\_%' AND value='1'")" "wa_birthday,wa_order_ready,wa_receipt,wa_reminder"
waitwa() { for i in 1 2 3 4 5 6 7 8 9 10; do [ "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE $1")" -gt 0 ] && return 0; sleep 0.3; done; return 1; }
CW=$(q "SELECT id FROM customers WHERE company_id=$C1 AND is_active=1 AND id<>$CU ORDER BY id LIMIT 1")
q "UPDATE customers SET phone='0812 7777 8888' WHERE id=$CW"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CW,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$PP\"}]}")
SW=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); SWNO=$(q "SELECT sale_no FROM sales WHERE id=$SW")
waitwa "kind='receipt' AND status='sent'" && ok "Struk WhatsApp terkirim setelah transaksi" || bad "struk wa: $(q "SELECT CONCAT(status,' ',COALESCE(error,'')) FROM whatsapp_messages ORDER BY id DESC LIMIT 1")"
check "Isi struk: nomor transaksi, tautan struk, nomor 62" "$(q "SELECT CONCAT(phone, '/', body LIKE '%$SWNO%', '/', body LIKE '%/struk/$SW-%') FROM whatsapp_messages WHERE kind='receipt' ORDER BY id DESC LIMIT 1")" "6281277778888/1/1"
N=$(q "SELECT COUNT(*) FROM whatsapp_messages")
co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$PP\"}]}" >/dev/null; sleep 0.5
check "Tanpa pelanggan: tidak ada pesan" "$(q "SELECT COUNT(*) FROM whatsapp_messages")" "$N"
OR=$(q "SELECT id FROM sales_orders WHERE branch_id=$BDG AND status='open' ORDER BY id LIMIT 1")
if [ -n "$OR" ]; then
    q "UPDATE sales_orders SET customer_phone='081299990000' WHERE id=$OR"
    post r /app/sales/orders/$OR action=ready >/dev/null
    check "Pesanan ditandai siap" "$(q "SELECT ready_at IS NOT NULL FROM sales_orders WHERE id=$OR")" 1
    waitwa "kind='order_ready' AND phone='6281299990000'" && ok "Kabar pesanan siap via WhatsApp" || bad "wa pesanan siap"
    check "Isi pesan: nomor pesanan" "$(q "SELECT body LIKE CONCAT('%', (SELECT order_no FROM sales_orders WHERE id=$OR), '%siap diambil%') FROM whatsapp_messages WHERE kind='order_ready' ORDER BY id DESC LIMIT 1")" 1
else ok "Lewati: tidak ada pesanan terbuka"; fi
post h /app/admin/integrations action=whatsapp_test phone=081211112222 >/dev/null
check "Pesan uji" "$(q "SELECT status FROM whatsapp_messages WHERE kind='test' ORDER BY id DESC LIMIT 1")" sent
q "INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES ($C1, 'loyalty_enabled', '1', $RINA, NOW()) ON DUPLICATE KEY UPDATE value='1'"
q "UPDATE customers SET birth_date=CONCAT('1991-', DATE_FORMAT(CURDATE(), '%m-%d')) WHERE id=$CW"
[ "$(date +%m-%d)" = "02-29" ] && q "UPDATE customers SET birth_date='1992-02-29' WHERE id=$CW"
q "DELETE FROM receivable_reminders"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Voucher ulang tahun via WhatsApp" "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='birthday' AND phone='6281277778888' AND status='sent' AND body LIKE '%HBD%'")" 1
check "Pengingat tagihan via WhatsApp tercatat per tagihan" "$(q "SELECT COUNT(*) > 0 FROM receivable_reminders WHERE channel='wa'")" 1
[ "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='reminder' AND status='sent'")" -gt 0 ] && ok "Pengingat tagihan WhatsApp terkirim" || bad "pengingat wa"
post h /app/admin/integrations action=whatsapp "wa[]=order_ready" >/dev/null
N=$(q "SELECT COUNT(*) FROM whatsapp_messages")
co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CW,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$PP\"}]}" >/dev/null; sleep 0.5
check "Struk WA dimatikan: tidak dikirim" "$(q "SELECT COUNT(*) FROM whatsapp_messages")" "$N"
get h /app/admin/integrations >/dev/null; grep -q "Terkirim" $W/out.html && ! grep -q "6281277778888" $W/out.html && ok "Riwayat pesan (nomor disamarkan)" || bad "riwayat wa"
# Format HTTP gateway (webhook & Wablas) ke server tiruan.
: > $W/wa-requests.log
(cd "$ROOT" && php -S localhost:8096 tests/fake-wa.php > /dev/null 2>&1) & WAPID=$!
for i in $(seq 1 30); do curl -s -o /dev/null localhost:8096 && break; sleep 0.2; done
: > $W/wa-requests.log
wacfg() { printf "<?php\n\$c = require '%s/config/config.test.php';\n\$c['whatsapp'] = ['provider' => '%s', 'token' => 'TOKENX', 'url' => '%s'];\nreturn \$c;\n" "$ROOT" "$1" "$2" > $W/config.wa.php; }
waflush() { JOINNER_CONFIG=$W/config.wa.php php -r 'require getenv("ROOT")."/app/bootstrap.php"; Messaging::send('$C1', "081233334444", "'"$1"'", "test"); Messaging::flush(5);'; }
wacfg webhook http://localhost:8096/hook; waflush "Halo webhook"
check "Webhook: POST JSON + Bearer" "$(python3 -c 'import json,sys; r=json.loads(open(sys.argv[1]).readlines()[-1]); print(r["path"], r["auth"], r["fields"]["phone"], r["fields"]["message"])' $W/wa-requests.log)" "/hook Bearer TOKENX 6281233334444 Halo webhook"
wacfg wablas http://localhost:8096; waflush "Halo wablas"
check "Wablas: /api/send-message + token" "$(python3 -c 'import json,sys; r=json.loads(open(sys.argv[1]).readlines()[-1]); print(r["path"], r["auth"], r["fields"]["phone"])' $W/wa-requests.log)" "/api/send-message TOKENX 6281233334444"
waflush "TOLAK ini"; for i in 1 2; do JOINNER_CONFIG=$W/config.wa.php php -r 'require getenv("ROOT")."/app/bootstrap.php"; Messaging::flush(5);'; done
check "Ditolak gateway: 3 percobaan lalu gagal" "$(q "SELECT CONCAT(status, '/', attempts, '/', error LIKE '%nomor tidak terdaftar%') FROM whatsapp_messages ORDER BY id DESC LIMIT 1")" "failed/3/1"
kill $WAPID 2>/dev/null; wait $WAPID 2>/dev/null
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== Gabung data ganda"
HO=$(q "SELECT id FROM users WHERE username='andi.w'")
q "INSERT INTO customers (company_id, code, name, type, phone, email, credit_limit, payment_terms, is_active, created_by, created_at, updated_at)
   VALUES ($C1, 'CUST-DUP01', 'Pelanggan Ganda', 'retail', '+62 812-7777-8888', 'ganda@contoh.test', 0, 0, 1, $HO, NOW(), NOW())"
DUP=$(q "SELECT id FROM customers WHERE code='CUST-DUP01'")
q "UPDATE customers SET email=NULL WHERE id=$CW"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"customer_id\":$DUP,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*10))\"}]}" >/dev/null
SD=$(q "SELECT COUNT(*) FROM sales WHERE customer_id=$DUP"); SCW=$(q "SELECT COUNT(*) FROM sales WHERE customer_id=$CW")
check "Halaman gabung pelanggan" "$(get h /app/customers/merge)" 200; noerr "Gabung pelanggan tanpa error"
grep -q "CUST-DUP01" $W/out.html && grep -q "Telepon sama" $W/out.html && ok "Dugaan ganda (telepon sama) terdeteksi" || bad "dugaan ganda"
check "Admin cabang tidak bisa menggabung" "$(get r /app/customers/merge)" 403
post h /app/customers/merge source_id=$CW target_id=$CW >/dev/null
check "Sumber = tujuan ditolak" "$(q "SELECT is_active FROM customers WHERE id=$CW")" 1
post h /app/customers/merge source=CUST-DUP01 target=$(q "SELECT code FROM customers WHERE id=$CW") >/dev/null
check "Transaksi pindah ke tujuan" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM sales WHERE customer_id=$DUP), '/', (SELECT COUNT(*) FROM sales WHERE customer_id=$CW))")" "0/$((SCW+SD))"
check "Poin tujuan = buku poin" "$(q "SELECT points_balance = (SELECT COALESCE(SUM(points),0) FROM loyalty_ledger WHERE customer_id=$CW) FROM customers WHERE id=$CW")" 1
check "Email kosong diisi dari sumber" "$(q "SELECT email FROM customers WHERE id=$CW")" "ganda@contoh.test"
check "Sumber nonaktif dengan catatan" "$(q "SELECT CONCAT(is_active, '/', note LIKE 'Digabung ke %', '/', points_balance) FROM customers WHERE id=$DUP")" "0/1/0"
check "Audit gabung pelanggan" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='customers.merged'")" 1
# Varian ganda dari impor: produk lain dengan nama & warna sama, plus stok awal.
read TV TSKU TNAME TCOLOR <<< "$(q "SELECT v.id, v.sku, REPLACE(p.name, ' ', '_'), REPLACE(v.color_name, ' ', '_') FROM product_variants v JOIN products p ON p.id=v.product_id WHERE v.id=$PV")"
TNAME=${TNAME//_/ }; TCOLOR=${TCOLOR//_/ }
printf 'product_code,product_name,sell_mode,sku,color,price\nDUP-IMPOR,%s,pcs,DUP-IMPOR-1,%s,%s\n' "$TNAME" "$TCOLOR" "$PP" > $W/dupprod.csv
printf 'location_code,sku,qty,unit_cost\nBDG-01,DUP-IMPOR-1,20,1000\n' > $W/dupstock.csv
php_eval '$u = Auth::profile('$HO'); foreach (["products" => "'$W/dupprod.csv'", "stock" => "'$W/dupstock.csv'"] as $t => $f) { $r = Import::run($u, $t, Import::read($f, "x.csv"), "x.csv", true); echo $r["ok"] ? "ok " : json_encode($r["errors"]); }' > $W/imp.txt
check "Varian ganda dibuat lewat impor" "$(cat $W/imp.txt)" "ok ok "
DV=$(q "SELECT id FROM product_variants WHERE sku='DUP-IMPOR-1'")
B0=$(q "SELECT qty FROM inventory_balances WHERE variant_id=$TV AND branch_id=$BDG")
check "Halaman gabung varian" "$(get h /app/products/merge)" 200; noerr "Gabung varian tanpa error"
grep -q "DUP-IMPOR-1" $W/out.html && ok "Dugaan varian ganda terdeteksi" || bad "dugaan varian ganda"
post h /app/products/merge source=DUP-IMPOR-1 target=$TSKU >/dev/null
check "Stok pcs dijumlahkan" "$(q "SELECT qty FROM inventory_balances WHERE variant_id=$TV AND branch_id=$BDG")" "$(php -r 'echo bcadd("'"$B0"'", "20", 3);')"
check "Ledger & saldo sumber pindah" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM inventory_movements WHERE variant_id=$DV), '/', (SELECT COUNT(*) FROM inventory_balances WHERE variant_id=$DV))")" "0/0"
check "Varian sumber nonaktif" "$(q "SELECT is_active FROM product_variants WHERE id=$DV")" 0
read RA RB2 <<< "$(q "SELECT r.variant_id, (SELECT r2.variant_id FROM rolls r2 JOIN product_variants v2 ON v2.id=r2.variant_id JOIN products p2 ON p2.id=v2.product_id WHERE p2.sell_mode='length' AND r2.variant_id<>r.variant_id LIMIT 1) FROM rolls r LIMIT 1")"
check "Mode jual berbeda ditolak" "$(php_eval 'try { Merge::variants(Auth::profile('$HO'), '$TV', '$RA'); echo "digabung"; } catch (PosError $e) { echo $e->getMessage(); }')" "Mode jual berbeda (kain per meter vs pcs): tidak dapat digabung."
check "Audit gabung varian" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='products.variants_merged'")" 1
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== PPN & faktur pajak"
check "Halaman pajak (belum PKP)" "$(get h /app/finance/tax)" 200; noerr "Pajak tanpa error"
grep -q "Bukan PKP" $W/out.html && ok "Status bukan PKP" || bad "status pkp"
check "Admin cabang tidak punya menu pajak" "$(get r /app/finance/tax)" 403
check "DPP/PPN harga termasuk PPN (12% × 11/12)" "$(php_eval 'echo json_encode(Tax::split('$C1', "111000"));')" '{"dpp":"100000.00","dpp_other":"91667.00","ppn":"11000.00"}'
check "NPWP 15 digit → 16 digit" "$(php_eval 'echo Tax::tin("01.234.567.8-901.000"), ",", var_export(Tax::tin("123"), true);')" "0012345678901000,NULL"
post h /app/finance/tax action=settings vat_pkp=1 vat_rate=12 vat_dpp_other=1 vat_price_includes=1 vat_unit_m=UM.0013 vat_unit_pcs=UM.0018 >/dev/null
check "PKP diaktifkan" "$(q "SELECT value FROM company_settings WHERE setting_key='vat_pkp'")" 1
q "INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES ($C1, 'tax_id', '01.111.222.3-444.000', $HO, NOW()) ON DUPLICATE KEY UPDATE value=VALUES(value)"
q "UPDATE customers SET tax_id='02.345.678.9-012.000', address='Jl. Pajak 1' WHERE id=$CW"
SX=$(q "SELECT id FROM sales WHERE customer_id=$CW AND status='completed' AND DATE_FORMAT(created_at,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m') ORDER BY id DESC LIMIT 1")
get h /app/finance/tax >/dev/null
grep -q "value=\"$SX\"" $W/out.html && ok "Penjualan ber-NPWP tampil" || bad "penjualan npwp"
post h /app/finance/tax action=create "sale[]=$SX" >/dev/null
TX=$(q "SELECT id FROM tax_invoices WHERE sale_id=$SX")
TOT=$(q "SELECT ROUND(total) FROM sales WHERE id=$SX")
check "Draf faktur: DPP/PPN dari total" "$(q "SELECT CONCAT(buyer_tin, '/', ROUND(dpp), '/', ROUND(ppn), '/', status) FROM tax_invoices WHERE id=$TX")" "0023456789012000/$(php_eval 'echo (int) Tax::split('$C1', "'$TOT'")["dpp"], "/", (int) Tax::split('$C1', "'$TOT'")["ppn"];')/draft"
post h /app/finance/tax action=create "sale[]=$SX" >/dev/null
check "Faktur tidak dibuat dua kali" "$(q "SELECT COUNT(*) FROM tax_invoices WHERE sale_id=$SX")" 1
TK=$(tok h /app/finance/tax)
curl -s -b "$(jar h)" -D $W/xh.txt -o $W/coretax.xml $B/app/finance/tax -d csrf=$TK -d action=export -d "inv[]=$TX"
grep -qi "content-type: application/xml" $W/xh.txt && ok "Ekspor XML Coretax (unduhan)" || bad "header xml"
_x=$(python3 - "$W/coretax.xml" <<'PY'
import sys, xml.etree.ElementTree as ET
r = ET.parse(sys.argv[1]).getroot()
ti = r.find("ListOfTaxInvoice/TaxInvoice")
gs = ti.findall("ListOfGoodService/GoodService")
print(r.tag, r.findtext("TIN"), ti.findtext("TrxCode"), ti.findtext("BuyerTin"), round(sum(float(g.findtext("TaxBase")) for g in gs)), round(sum(float(g.findtext("VAT")) for g in gs)), gs[0].findtext("VATRate"))
PY
)
check "XML: penjual, kode 04, pembeli, Σ DPP & Σ PPN = faktur" "$_x" "TaxInvoiceBulk 0011112223444000 04 0023456789012000 $(q "SELECT CONCAT(ROUND(dpp), ' ', ROUND(ppn)) FROM tax_invoices WHERE id=$TX") 12"
check "Status diekspor" "$(q "SELECT status FROM tax_invoices WHERE id=$TX")" exported
post h /app/finance/tax action=nsfp id=$TX nsfp=x >/dev/null
check "NSFP tidak valid ditolak" "$(q "SELECT status FROM tax_invoices WHERE id=$TX")" exported
post h /app/finance/tax action=nsfp id=$TX nsfp=04002500000123456 >/dev/null
check "NSFP dicatat → terunggah" "$(q "SELECT CONCAT(status, '/', nsfp) FROM tax_invoices WHERE id=$TX")" "uploaded/04002500000123456"
check "Cetak faktur" "$(get h /app/finance/tax/$TX)" 200
grep -q "FAKTUR PAJAK" $W/out.html && grep -q "04002500000123456" $W/out.html && ok "Isi cetak faktur" || bad "cetak faktur"
get h "/app/finance/journal?from=$TODAY&to=$TODAY" >/dev/null
grep -q ">2103<" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal PKP: PPN Keluaran terpisah, seimbang" || bad "jurnal ppn"
PPN_SUM=$(php_eval '$s = Tax::summary('$C1', date("Y-m-01", clock()), today()); echo (int) bcadd($s["npwp"]["ppn"], $s["retail"]["ppn"], 2);')
PPN_SQL=$(php_eval '$t = "0"; foreach (db()->query("SELECT total FROM sales WHERE company_id='$C1' AND status=\"completed\" AND created_at >= \"".date("Y-m-01", clock())."\"")->fetchAll(PDO::FETCH_COLUMN) as $x) { $t = bcadd($t, Tax::split('$C1', (string) $x)["ppn"], 2); } echo (int) $t;')
check "Ringkasan PPN = Σ PPN per transaksi" "$PPN_SUM" "$PPN_SQL"
post h /app/finance/tax action=settings vat_pkp=0 vat_rate=12 vat_dpp_other=1 vat_price_includes=1 vat_unit_m=UM.0013 vat_unit_pcs=UM.0018 >/dev/null

echo "== Laba rugi & neraca"
check "Laba rugi (HO)" "$(get h /app/reports/financials)" 200; noerr "Laba rugi tanpa error"
grep -q "Laba bersih" $W/out.html && grep -q "Laba kotor" $W/out.html && ok "Baris laba kotor & bersih" || bad "laba rugi"
check "Admin cabang tidak punya laporan keuangan" "$(get r /app/reports/financials)" 403
MF=$(php_eval 'echo date("Y-m-01", clock());')
REV=$(php_eval '$p = Financials::profitLoss('$C1', array_map("intval", array_keys(Auth::profile('$HO')["branches"])), "'$MF'", today()); echo (int) round(array_sum($p["totals"]["4"]));')
REV_SQL=$(q "SELECT ROUND((SELECT SUM(subtotal - discount_total - promo_total - voucher_amount) FROM sales WHERE company_id=$C1 AND status='completed' AND created_at >= '$MF') - (SELECT COALESCE(SUM(refund_amount),0) FROM sales_returns WHERE company_id=$C1 AND created_at >= '$MF'))")
check "Pendapatan bulan ini = penjualan bersih − retur" "$REV" "$REV_SQL"
_c=$(php_eval '$b = array_map("intval", array_keys(Auth::profile('$HO')["branches"])); $p = Financials::profitLoss('$C1', $b, date("Y-01-01", clock()), today()); $s = Financials::balanceSheet('$C1', $b, today()); echo (int) round(array_sum($p["totals"]["net"])), " ", (int) round($s["earnings"]), " ", (int) round($s["assets"] - $s["liabilities"] - $s["equity"] - $s["earnings"] - $s["opening"]);')
check "Laba ditahan neraca = Σ laba bersih tahun ini; neraca seimbang" "$(echo $_c | awk '{print ($1==$2) "/" $3}')" "1/0"
check "Neraca" "$(get h '/app/reports/financials?view=balance')" 200; noerr "Neraca tanpa error"
grep -q "Total aset" $W/out.html && grep -q "Ekuitas awal" $W/out.html && ok "Neraca: aset, ekuitas awal" || bad "neraca"
curl -s -b "$(jar h)" "$B/app/reports/financials?range=mtd&export=csv" -o $W/pl.csv
grep -q "Laba bersih" $W/pl.csv && grep -q "Total pendapatan" $W/pl.csv && ok "Ekspor CSV laba rugi" || bad "csv laba rugi"
check "Per cabang" "$(get h "/app/reports/financials?branch=$BDG")" 200

echo "== Saran pembelian otomatis"
post h /app/branch/switch branch_id=$GDG >/dev/null
check "Forecast gudang (HO)" "$(get h /app/inventory/forecast)" 200; noerr "Forecast tanpa error"
grep -q 'name="auto_pr_enabled"' $W/out.html && ok "Pengaturan PR otomatis tampil" || bad "pengaturan pr otomatis"
check "Nonaktif: tidak membuat PR" "$(php_eval 'echo Forecast::autoRequests('$C1', true);')" 0
OTHER=$(( $(php_eval 'echo date("N", clock());') % 7 + 1 ))
post h /app/inventory/forecast action=auto_pr auto_pr_enabled=1 auto_pr_weekday=$OTHER >/dev/null
check "Diaktifkan (hari lain)" "$(q "SELECT GROUP_CONCAT(value ORDER BY setting_key) FROM company_settings WHERE setting_key LIKE 'auto_pr_%'")" "1,$OTHER"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron di luar hari terpilih: tidak ada PR" "$(q "SELECT COUNT(*) FROM purchase_requests WHERE note LIKE 'Saran otomatis%'")" 0
EXPL=$(php_eval '$b = Company::findBranch('$C1', '$GDG'); echo count(array_filter(Forecast::forBranch('$C1', $b, 14)["rows"], fn ($r) => $r["status"] === "order" && $r["suggest"] > 0));')
TODAYN=$(php_eval 'echo date("N", clock());')
post h /app/inventory/forecast action=auto_pr auto_pr_enabled=1 auto_pr_weekday=$TODAYN >/dev/null
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
APR=$(q "SELECT id FROM purchase_requests WHERE branch_id=$GDG AND note LIKE 'Saran otomatis%' ORDER BY id DESC LIMIT 1")
if [ "$EXPL" -gt 0 ]; then
    check "Cron hari terpilih: PR gudang dibuat, isi = saran forecast" "$(q "SELECT CONCAT(status, '/', (SELECT COUNT(*) FROM purchase_request_lines WHERE pr_id=$APR)) FROM purchase_requests WHERE id=$APR")" "submitted/$(( EXPL > 100 ? 100 : EXPL ))"
    check "HO diberi tahu" "$(q "SELECT COUNT(*) > 0 FROM notifications WHERE dedupe_key='auto-pr:$APR'")" 1
    check "Tidak dibuat lagi selama PR sebelumnya menunggu" "$(php_eval 'echo Forecast::autoRequests('$C1', true);')" 0
else ok "Lewati: forecast gudang tanpa saran pesan"; fi
check "Admin gudang tidak bisa mengubah pengaturan" "$(post w /app/inventory/forecast action=auto_pr auto_pr_enabled=0 auto_pr_weekday=1)" 403
post h /app/branch/switch branch_id=0 >/dev/null

echo "== Konsinyasi (barang titipan)"
SUP=$(q "SELECT id FROM suppliers WHERE company_id=$C1 ORDER BY id LIMIT 1"); SUPN=$(q "SELECT name FROM suppliers WHERE id=$SUP")
PROD=$(q "SELECT product_id FROM product_variants WHERE id=$PV")
get h /app/products/catalog/$PROD >/dev/null; grep -q 'name="consignment_supplier_id"' $W/out.html && ok "Form produk: pilihan barang titipan" || bad "form konsinyasi"
q "UPDATE products SET consignment_supplier_id=$SUP WHERE id=$PROD"
PCODE=$(q "SELECT code FROM products WHERE id=$PROD"); PNAME=$(q "SELECT name FROM products WHERE id=$PROD")
printf 'product_code,product_name,sku,price\n%s,%s,%s,%s\n' "$PCODE" "$PNAME" "$(q "SELECT sku FROM product_variants WHERE id=$PV")" "$PP" > $W/cons.csv
php_eval '$r = Import::run(Auth::profile('$HO'), "products", Import::read("'$W/cons.csv'", "x.csv"), "x.csv", true); echo $r["ok"] ? "" : json_encode($r["errors"]);' >/dev/null
check "Impor produk tidak menghapus tanda titipan" "$(q "SELECT consignment_supplier_id FROM products WHERE id=$PROD")" "$SUP"
WID=$(q "SELECT id FROM users WHERE username='wawan.gdg'")
PAY0=$(q "SELECT COUNT(*) FROM payables WHERE supplier_id=$SUP")
GR=$(php_eval '$u = Auth::profile('$WID', '$GDG'); $r = Purchasing::receive($u, Company::findBranch('$C1', '$GDG'), ["supplier_id" => '$SUP', "lines" => [["variant_id" => '$PV', "unit_cost" => "1000", "qty" => "10"]]]); echo $r["grn_id"];')
check "Terima barang titipan: tanpa hutang supplier" "$(q "SELECT CONCAT(ROUND(total_cost), '/', (SELECT COUNT(*) FROM payables WHERE supplier_id=$SUP) - $PAY0) FROM goods_receipts WHERE id=$GR")" "0/0"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"5\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*5))\"}]}")
SC=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); LC=$(q "SELECT id FROM sale_lines WHERE sale_id=$SC")
post r "/app/sales/returns/new?sale=$SC" sale_id=$SC "qty[$LC]=1" reason=wrong_item condition=good refund_method=cash >/dev/null
EXPV=$(q "SELECT ROUND(SUM(l.base_qty*l.unit_cost)) FROM sale_lines l JOIN sales s ON s.id=l.sale_id JOIN product_variants v ON v.id=l.variant_id WHERE v.product_id=$PROD AND s.status='completed' AND l.consignment_settlement_id IS NULL")
EXPR=$(q "SELECT ROUND(COALESCE(SUM(rl.base_qty*l.unit_cost),0)) FROM sales_return_lines rl JOIN sale_lines l ON l.id=rl.sale_line_id JOIN product_variants v ON v.id=l.variant_id WHERE v.product_id=$PROD")
EXPA=$(php_eval '$p = Consignment::pending('$C1', '$SUP', today()); echo (int) round((float) $p["amount"]);')
check "Halaman konsinyasi" "$(get h "/app/purchasing/consignment?supplier=$SUP")" 200; noerr "Konsinyasi tanpa error"
check "Tagihan = pokok terjual − retur" "$(php_eval '$p = Consignment::pending('$C1', '$SUP', today()); echo (int) round((float) $p["sold_value"]), "/", (int) round((float) $p["return_value"]);')" "$EXPV/$EXPR"
get h "/app/finance/journal?from=$TODAY&to=$TODAY" >/dev/null
grep -q ">2104<" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal: HPP titipan ke Hutang konsinyasi, seimbang" || bad "jurnal konsinyasi"
check "Gudang melihat tanpa tombol tagihan" "$(get w "/app/purchasing/consignment?supplier=$SUP"; grep -c 'Buat tagihan konsinyasi' $W/out.html)" "2000"
post h /app/purchasing/consignment supplier=$SUP to=$TODAY >/dev/null
CS=$(q "SELECT id FROM consignment_settlements WHERE supplier_id=$SUP ORDER BY id DESC LIMIT 1")
check "Tagihan konsinyasi dibuat & menjadi hutang" "$(q "SELECT CONCAT(ROUND(cs.amount), '/', ROUND(p.amount), '/', p.status) FROM consignment_settlements cs JOIN payables p ON p.consignment_settlement_id=cs.id WHERE cs.id=$CS")" "$EXPA/$EXPA/open"
check "Baris terjual ditandai" "$(q "SELECT COUNT(*) FROM sale_lines l JOIN product_variants v ON v.id=l.variant_id JOIN sales s ON s.id=l.sale_id WHERE v.product_id=$PROD AND s.status='completed' AND l.consignment_settlement_id IS NULL")" 0
check "Tidak ada lagi yang belum ditagih" "$(php_eval 'echo (int) Consignment::pending('$C1', '$SUP', today())["amount"];')" 0
get h /app/purchasing/suppliers/$SUP >/dev/null; grep -q "$(q "SELECT settlement_no FROM consignment_settlements WHERE id=$CS")" $W/out.html && ok "Hutang tagihan tampil di supplier" || bad "hutang konsinyasi supplier"
get h "/app/finance/journal?from=$TODAY&to=$TODAY&mode=detail" >/dev/null; grep -q "Tagihan konsinyasi" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal tagihan konsinyasi" || bad "jurnal tagihan konsinyasi"
q "UPDATE products SET consignment_supplier_id=NULL WHERE id=$PROD"
post r /app/finance/cash action=close closing_cash=$(expected $(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")) >/dev/null

echo "== Sesi login & pembatasan IP"
login h2 andi.w 'AndiHO#20261'; login h3 andi.w 'AndiHO#20261'
check "Halaman perangkat & sesi" "$(get h3 /app/account/sessions)" 200; noerr "Sesi tanpa error"
grep -q "Perangkat ini" $W/out.html && ok "Sesi saat ini ditandai" || bad "sesi saat ini"
N=$(q "SELECT COUNT(*) FROM user_sessions WHERE user_id=$HO AND revoked_at IS NULL")
[ "$N" -ge 3 ] && ok "Sesi tercatat per login ($N)" || bad "sesi tercatat: $N"
SID2=$(q "SELECT id FROM user_sessions WHERE user_id=$HO AND revoked_at IS NULL ORDER BY id DESC LIMIT 1 OFFSET 1")
post h3 /app/account/sessions action=revoke id=$SID2 >/dev/null
check "Satu sesi dikeluarkan → perangkat itu harus login lagi" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$(jar h2)" $B/app/dashboard)" "303 http://localhost:8099/app/login"
post h3 /app/account/sessions action=revoke_all >/dev/null
check "Keluarkan semua perangkat lain" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar h)" $B/app/dashboard)/$(get h3 /app/dashboard)" "303/200"
check "Sesi saat ini tetap aktif" "$(q "SELECT COUNT(*) FROM user_sessions WHERE user_id=$HO AND revoked_at IS NULL")" 1
check "Audit pencabutan sesi" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='auth.sessions_revoked'")" 2
check "Aturan IP (CIDR)" "$(php_eval 'echo (int) Sessions::ipMatches("198.51.100.7", "198.51.100.0/24"), (int) Sessions::ipMatches("198.51.101.7", "198.51.100.0/24"), (int) Sessions::ipMatches("127.0.0.1", "127.0.0.1");')" "101"
post h3 /app/account/sessions action=ip security_ip_allowlist=10.0.0.0/8 >/dev/null
check "Daftar tanpa IP sendiri ditolak (anti terkunci)" "$(q "SELECT COUNT(*) FROM company_settings WHERE setting_key='security_ip_allowlist' AND value<>''")" 0
MYIP=$(get h3 /app/account/sessions >/dev/null; sed -n 's/.*IP Anda sekarang: <b class="mono">\([^<]*\)<.*/\1/p' $W/out.html | head -1)
post h3 /app/account/sessions action=ip "security_ip_allowlist=$MYIP, 10.0.0.0/8" >/dev/null
check "Daftar IP disimpan" "$(q "SELECT REPLACE(value, CHAR(10), '|') FROM company_settings WHERE setting_key='security_ip_allowlist'")" "$MYIP|10.0.0.0/8"
check "HO dari IP diizinkan tetap bisa" "$(get h3 /app/dashboard)" 200
q "UPDATE company_settings SET value='10.0.0.1' WHERE setting_key='security_ip_allowlist'"
check "IP tidak diizinkan: sesi HO berakhir" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$(jar h3)" -c "$(jar h3)" $B/app/dashboard)" "303 http://localhost:8099/app/login"
login h4 andi.w 'AndiHO#20261'
check "IP tidak diizinkan: login HO ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar h4)" $B/app/dashboard)" 303
check "Login diblokir diaudit" "$(q "SELECT COUNT(*) > 0 FROM audit_logs WHERE action='auth.login_ip_blocked'")" 1
login r rina.bdg 'RinaCab#2026'
check "Pengguna cabang tidak dibatasi IP" "$(get r /app/finance/cash)" 200
check "Admin cabang tanpa form IP" "$(get r /app/account/sessions; grep -c 'security_ip_allowlist' $W/out.html)" "2000"
q "UPDATE company_settings SET value='' WHERE setting_key='security_ip_allowlist'"
login h andi.w 'AndiHO#20261'
TK=$(tok h /app/dashboard); curl -s -o /dev/null -b "$(jar h)" -c "$(jar h)" -d "csrf=$TK" $B/app/logout
check "Logout mencabut sesi" "$(q "SELECT revoked_at IS NOT NULL FROM user_sessions WHERE user_id=$HO ORDER BY id DESC LIMIT 1")" 1
login h andi.w 'AndiHO#20261'

echo "== Log error & retensi data"
login v vendor.uji 'VendorTest#2026'
php_eval 'trigger_error("Uji log terkendali 101", E_USER_WARNING); trigger_error("Uji log terkendali 202", E_USER_WARNING);' >/dev/null 2>&1
check "Error tercatat di log uji (bukan log utama)" "$(grep -c 'Uji log terkendali' "$ROOT/storage/logs-test/php-error.log")" 2
check "System Health: log error" "$(get v /app/platform/health)" 200
grep -qE "<b>(Warning|Fatal error|Notice|Deprecated)</b>:" $W/out.html && bad "Health: ada pesan PHP" || ok "Health tanpa error PHP"
grep -q "Uji log terkendali" $W/out.html && ok "Entri log tampil" || bad "entri log"
check "Pesan serupa dikelompokkan" "$(php_eval '$l = System::logTail(); foreach ($l["groups"] as $g) { if (str_contains($g["message"], "Uji log terkendali")) { echo $g["count"]; } }')" 2
check "Unduh log" "$(curl -s -o $W/dl.log -w '%{http_code}' -b "$(jar v)" "$B/app/platform/health?log=1")/$(grep -c 'Uji log terkendali' $W/dl.log)" "200/2"
check "HO tidak bisa membuka log" "$(get h '/app/platform/health?log=1')" 403
post v /app/platform/health action=rotate_log >/dev/null
check "Log diputar" "$(ls "$ROOT/storage/logs-test/" | grep -c 'php-error.log.20')/$(grep -c 'Uji log terkendali' "$ROOT/storage/logs-test/php-error.log" 2>/dev/null || echo 0)" "1/0"
for i in 1 2 3; do q "INSERT INTO audit_logs (company_id, user_id, action, entity_type, entity_id, meta, created_at) VALUES ($C1, $HO, 'uji.retensi', 'x', '$i', '{\"n\":$i}', DATE_SUB(NOW(), INTERVAL 3 YEAR))"; done
q "INSERT INTO notifications (company_id, user_id, kind, title, body, url, dedupe_key, read_at, created_at) VALUES ($C1, $HO, 'info', 'Lama', '', '', 'uji-ret-1', DATE_SUB(NOW(), INTERVAL 1 YEAR), DATE_SUB(NOW(), INTERVAL 1 YEAR))"
q "INSERT INTO whatsapp_messages (company_id, phone, kind, body, status, created_at) VALUES ($C1, '6281200000000', 'test', 'lama', 'sent', DATE_SUB(NOW(), INTERVAL 1 YEAR))"
A0=$(q "SELECT COUNT(*) FROM audit_logs")
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Audit lama diarsipkan & dihapus" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='uji.retensi'")/$(( A0 - $(q "SELECT COUNT(*) FROM audit_logs WHERE action <> 'uji.retensi'") ))" "0/3"
ARC=$(ls -t "$ROOT/storage/backups-test/archive/" 2>/dev/null | head -1)
check "Arsip CSV berisi baris yang dihapus" "$(gunzip -c "$ROOT/storage/backups-test/archive/$ARC" | grep -c 'uji.retensi')" 3
check "Notifikasi & WhatsApp lama dihapus" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM notifications WHERE dedupe_key='uji-ret-1'), '/', (SELECT COUNT(*) FROM whatsapp_messages WHERE body='lama'))")" "0/0"
check "Data baru tidak tersentuh" "$(q "SELECT COUNT(*) > 0 FROM audit_logs WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)")" 1
check "Unduh arsip (Super Admin)" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar v)" "$B/app/platform/health?archive=$ARC")" 200
check "Nama arsip di luar folder ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar v)" "$B/app/platform/health?archive=../../config/config.test.php")" 404

echo "== Ringkasan harian pemilik"
check "Halaman ringkasan harian" "$(get h /app/reports/digest)" 200; noerr "Ringkasan tanpa error"
check "Admin cabang tidak punya ringkasan" "$(get r /app/reports/digest)" 403
check "Penjualan kemarin = data" "$(php_eval 'echo (int) Digest::build('$C1', "'$YDAY'")["total"]["net"];')" "$(q "SELECT ROUND(COALESCE(SUM(s.total),0)) FROM sales s JOIN branches b ON b.id=s.branch_id WHERE s.company_id=$C1 AND b.type='branch' AND s.status='completed' AND DATE(s.created_at)='$YDAY'")"
get h /app/reports/branches >/dev/null; grep -q 'href="/app/reports/digest"' $W/out.html && ok "Tautan dari Branch Performance" || bad "tautan ringkasan"
post h /app/reports/digest digest_enabled=1 digest_emails=bukan-email >/dev/null
check "Email tidak valid ditolak" "$(q "SELECT COUNT(*) FROM company_settings WHERE setting_key='digest_enabled' AND value='1'")" 0
post h /app/reports/digest digest_enabled=1 'digest_emails=pemilik@uji.test' digest_whatsapp=081288887777 >/dev/null
check "Pengaturan disimpan" "$(q "SELECT GROUP_CONCAT(value ORDER BY setting_key SEPARATOR '|') FROM company_settings WHERE setting_key IN ('digest_enabled','digest_emails','digest_whatsapp')")" "pemilik@uji.test|1|081288887777"
M0=$(grep -c "^To: <pemilik@uji.test>" "$ROOT/storage/logs/mail.log" 2>/dev/null); M0=${M0:-0}
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Cron mengirim email ringkasan" "$(grep -c "^To: <pemilik@uji.test>" "$ROOT/storage/logs/mail.log")" "$((M0+1))"
check "Ringkasan via WhatsApp" "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='digest' AND phone='6281288887777' AND body LIKE 'Ringkasan %'")" 1
check "Tanggal terakhir dicatat" "$(q "SELECT value FROM company_settings WHERE setting_key='digest_last'")" "$YDAY"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" --no-backup >/dev/null 2>&1
check "Sekali per hari" "$(grep -c "^To: <pemilik@uji.test>" "$ROOT/storage/logs/mail.log")" "$((M0+1))"
post h /app/reports/digest digest_enabled=1 'digest_emails=pemilik@uji.test' digest_whatsapp= send_now=1 >/dev/null
check "Kirim sekarang (manual)" "$(grep -c "^To: <pemilik@uji.test>" "$ROOT/storage/logs/mail.log")" "$((M0+2))"

echo "== Katalog publik"
SLUG=$(q "SELECT LOWER(code) FROM companies WHERE id=$C1")
check "Katalog nonaktif → 404" "$(curl -s -o /dev/null -w '%{http_code}' $B/katalog/$SLUG)" 404
post h /app/admin/integrations action=catalog catalog_enabled=1 catalog_show_prices=1 catalog_show_stock=level catalog_whatsapp=081266665555 >/dev/null
check "Katalog diaktifkan" "$(q "SELECT value FROM company_settings WHERE setting_key='catalog_enabled'")" 1
H=$(curl -s -D - -o $W/out.html $B/katalog/$SLUG)
echo "$H" | head -1 | grep -q 200 && ok "Katalog publik tanpa login" || bad "katalog publik"
echo "$H" | grep -qi "^x-robots-tag: noindex" && ! echo "$H" | grep -qi "set-cookie" && ok "Tidak diindeks & tanpa sesi" || bad "noindex/sesi"
check "Jumlah produk aktif" "$(grep -o 'class="catalog-card"' $W/out.html | wc -l | tr -d ' ')" "$(q "SELECT COUNT(*) FROM products p WHERE p.company_id=$C1 AND p.is_active=1 AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id AND v.is_active=1)")"
grep -q "mulai Rp" $W/out.html && ok "Harga tampil" || bad "harga katalog"
KPID=$(q "SELECT p.id FROM products p JOIN product_variants v ON v.product_id=p.id JOIN rolls r ON r.variant_id=v.id WHERE p.company_id=$C1 AND p.is_active=1 AND r.branch_id=$BDG AND r.status IN ('available','partial') LIMIT 1")
KNAME=$(q "SELECT name FROM products WHERE id=$KPID")
curl -s "$B/katalog/$SLUG?q=$(python3 -c 'import urllib.parse,sys; print(urllib.parse.quote(sys.argv[1]))' "$KNAME")" -o $W/out.html
grep -q "/katalog/$SLUG/p/$KPID" $W/out.html && ok "Pencarian katalog" || bad "cari katalog"
check "Detail produk" "$(curl -s -o $W/out.html -w '%{http_code}' $B/katalog/$SLUG/p/$KPID)" 200
grep -q "Cabang Bandung" $W/out.html && grep -qE "Tersedia|Terbatas" $W/out.html && grep -q "wa.me/6281266665555" $W/out.html && ok "Ketersediaan per cabang & tombol WhatsApp" || bad "detail katalog"
grep -qE "[0-9]+ m</td>" $W/out.html && bad "jumlah stok bocor di mode level" || ok "Mode level tidak menampilkan jumlah"
post h /app/admin/integrations action=catalog catalog_enabled=1 catalog_show_prices=0 catalog_show_stock=qty catalog_whatsapp= >/dev/null
rm -f "$ROOT"/storage/cache/*.cache
curl -s $B/katalog/$SLUG/p/$KPID -o $W/out.html
grep -qE "[0-9],?[0-9]* m</td>" $W/out.html && ! grep -q "/m</td>" $W/out.html && ok "Mode jumlah: stok persis, harga disembunyikan" || bad "mode qty"
post h /app/admin/integrations action=catalog catalog_enabled=1 catalog_show_prices=1 catalog_show_stock=none catalog_whatsapp= >/dev/null
curl -s $B/katalog/$SLUG/p/$KPID -o $W/out.html
grep -q "Cabang Bandung</th>" $W/out.html && bad "kolom cabang tampil di mode none" || ok "Mode tanpa stok"
q "UPDATE products SET is_active=0 WHERE id=$KPID"
check "Produk nonaktif → 404" "$(curl -s -o /dev/null -w '%{http_code}' $B/katalog/$SLUG/p/$KPID)" 404
q "UPDATE products SET is_active=1 WHERE id=$KPID"
check "Produk perusahaan lain → 404" "$(curl -s -o /dev/null -w '%{http_code}' $B/katalog/$SLUG/p/999999)" 404
check "Foto tanpa file → 404" "$(curl -s -o /dev/null -w '%{http_code}' $B/katalog/$SLUG/foto/$KPID)" 404
post h /app/admin/integrations action=catalog catalog_enabled=1 catalog_show_prices=1 catalog_show_stock=jumlah catalog_whatsapp= >/dev/null
check "Mode stok tidak dikenal ditolak" "$(q "SELECT value FROM company_settings WHERE setting_key='catalog_show_stock'")" none

echo "== Invarian"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
echo "---- $fail gagal"
