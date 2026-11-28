#!/bin/bash
# Penyempurnaan tahap 4: risiko kasir, uji pulih backup, tukar barang, saldo pelanggan, jasa, harga roll & pelanggan, PPh final,
# persetujuan dari HP, retur titipan, layar gudang, onboarding, bantuan, skala, bahasa Inggris.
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

HO=$(q "SELECT id FROM users WHERE username='andi.w'")
KID=$(q "SELECT id FROM users WHERE username='$K'")

echo "== Risiko kasir"
check "Halaman risiko kasir (HO)" "$(get h /app/reports/risk)" 200; noerr "Risiko tanpa error"
check "Admin cabang tidak punya menu risiko" "$(get r /app/reports/risk)" 403
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE branch_id=$BDG AND status='open'"
post k /app/finance/cash action=open opening_cash=100000 >/dev/null
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
# Barang pcs dengan stok terbanyak di cabang; ditambah lewat ledger (saldo awal) agar cukup untuk semua skenario.
PV=$(q "SELECT b.variant_id FROM inventory_balances b WHERE b.branch_id=$BDG ORDER BY b.qty DESC LIMIT 1"); PP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV")
php_eval 'Stock::changeUnit('$C1', '$BDG', '$PV', "500", "opening_balance", "test", null, null, "Stok uji");'

KS=""
for i in $(seq 1 25); do
    _r=$(co k $(poscsrf k) "{\"idempotency_key\":\"$(key)\",\"discount\":\"$((PP*2*5/100))\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}")
    KS="$KS $(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')"
    co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}" >/dev/null
done
check "25 transaksi kasir uji" "$(echo $KS | wc -w | tr -d ' ')" 25
for sid in $(echo $KS | cut -d' ' -f1-6); do post r /app/sales/history/$sid action=void 'reason=Uji pola void' >/dev/null; done
check "6 transaksi kasir di-void" "$(q "SELECT COUNT(*) FROM sales WHERE cashier_id=$KID AND status='void' AND DATE(created_at)=CURDATE()")" 6
_k=$(php_eval '$rows = Risk::cashiers('$C1', ['$BDG'], today(), today()); foreach ($rows as $x) { if ((int) $x["uid"] === '$KID') { echo $x["level"], " ", implode(",", $x["flags"]); } }')
check "Kasir uji: void & diskon jauh di atas rekan → periksa" "$_k" "high void_rate,discount_rate"
_r2=$(php_eval '$rows = Risk::cashiers('$C1', ['$BDG'], today(), today()); foreach ($rows as $x) { if ((int) $x["uid"] === '$RINA') { echo $x["level"]; } }')
check "Rekan normal tidak ditandai" "$_r2" ok
get h "/app/reports/risk?range=today&user=$KID&branch_id=$BDG" >/dev/null
grep -q "Periksa" $W/out.html && grep -q "Uji pola void" $W/out.html && ok "Halaman: status periksa & rincian void" || bad "rincian risiko"
N0=$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key LIKE 'risk:$KID:%'")
php_eval 'clock_set(time() + 86400); echo Risk::alert('$C1', 1);' >/dev/null
check "Peringatan ke kantor pusat" "$(q "SELECT COUNT(*) > $N0 FROM notifications WHERE dedupe_key LIKE 'risk:$KID:%'")" 1
N1=$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key LIKE 'risk:$KID:%'")
php_eval 'clock_set(time() + 86400); Risk::alert('$C1', 1);' >/dev/null
check "Tidak berulang dalam minggu yang sama" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key LIKE 'risk:$KID:%'")" "$N1"

echo "== Uji pulih backup"
login v vendor.uji 'VendorTest#2026'
q "CREATE TABLE zz_rc_sisa (id INT)"
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/backup.php" >/dev/null
BK=$(ls -t "$ROOT/storage/backups-test/"*.sql.gz | head -1)
gunzip -c "$BK" | grep -q "zz_rc_sisa" && bad "tabel uji ikut di-backup" || ok "Tabel sementara uji tidak ikut di-backup"
q "DROP TABLE zz_rc_sisa"
gunzip -c "$BK" | tail -1 | grep -q '^-- rows: {' && ok "Backup memuat catatan jumlah baris" || bad "catatan jumlah baris"
post v /app/platform/health action=restore_check >/dev/null
check "Uji pulih dari System Health: cocok" "$(q "SELECT CONCAT(status, '/', message LIKE '%cocok%') FROM system_runs WHERE task='restore'")" "ok/1"
check "Tabel sementara dibersihkan" "$(q "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'zz\_rc\_%'")" 0
check "Data asli tidak berubah" "$(q "SELECT COUNT(*) FROM sales")" "$(gunzip -c "$BK" | tail -1 | sed 's/^-- rows: //' | python3 -c 'import json,sys; print(json.load(sys.stdin)["sales"])')"
gunzip -c "$BK" | python3 -c '
import sys, json
lines = sys.stdin.read().split("\n")
for i, l in enumerate(lines):
    if l.startswith("-- rows: "):
        d = json.loads(l[9:]); d["sales"] += 1; lines[i] = "-- rows: " + json.dumps(d)
sys.stdout.write("\n".join(lines))' | gzip > $W/rusak.sql.gz
check "Backup rusak terdeteksi" "$(php_eval '$r = System::verifyBackup("'$W/rusak.sql.gz'"); echo $r["ok"] ? "cocok" : implode(";", $r["mismatch"]);')" "sales: $(q "SELECT COUNT(*) FROM sales") dari $(( $(q "SELECT COUNT(*) FROM sales") + 1 ))"
check "Health menampilkan uji pulih" "$(get v /app/platform/health; grep -c 'Uji pulih backup' $W/out.html | awk '{print ($1>0)}')" "2001"
T0=$(q "SELECT last_run_at FROM system_runs WHERE task='restore'")
JOINNER_CONFIG="$ROOT/config/config.test.php" php "$ROOT/database/cron.php" >/dev/null 2>&1
check "Cron tidak mengulang dalam seminggu" "$(q "SELECT last_run_at FROM system_runs WHERE task='restore'")" "$T0"

echo "== Tukar barang"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"4\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*4))\"}]}")
SX=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); LX=$(q "SELECT id FROM sale_lines WHERE sale_id=$SX")
get r "/app/sales/returns/new?sale=$SX" >/dev/null; grep -q 'value="exchange"' $W/out.html && ok "Form retur: pilihan tukar barang" || bad "opsi tukar"
TK=$(tok r "/app/sales/returns/new?sale=$SX")
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$(jar r)" -c "$(jar r)" "$B/app/sales/returns/new?sale=$SX" -d csrf=$TK -d sale_id=$SX -d "qty[$LX]=2" -d reason=wrong_item -d condition=good -d refund_method=exchange)
RX=$(q "SELECT id FROM sales_returns WHERE sale_id=$SX")
check "Retur tukar → lanjut ke POS" "$LOC" "http://localhost:8099/app/sales/pos?exchange=$RX"
RV=$(q "SELECT ROUND(refund_amount) FROM sales_returns WHERE id=$RX")
check "Kredit tukar di POS" "$(curl -s -b "$(jar r)" $B/app/sales/pos/exchange/$RX | python3 -c 'import json,sys; d=json.load(sys.stdin); print(d["amount"])')" "$RV"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"exchange\",\"amount\":\"$((RV-1000))\",\"return_id\":$RX},{\"method\":\"cash\",\"amount\":\"$((PP*3))\"}]}")
echo "$_r" | grep -q "dipakai penuh" && ok "Kredit harus dipakai penuh" || bad "kredit sebagian: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"exchange\",\"amount\":\"$RV\",\"return_id\":$RX}]}")
echo "$_r" | grep -q "melebihi total" && ok "Barang pengganti lebih murah dari kredit ditolak" || bad "pengganti murah: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"exchange\",\"amount\":\"$RV\",\"return_id\":$RX},{\"method\":\"cash\",\"amount\":\"$((PP*3-RV))\"}]}")
SN=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
[ -n "$SN" ] && ok "Transaksi pengganti: kredit + tambah tunai" || bad "tukar: $_r"
check "Retur terhubung ke transaksi pengganti" "$(q "SELECT exchange_sale_id FROM sales_returns WHERE id=$RX")" "$SN"
check "Pembayaran tukar mereferensikan retur" "$(q "SELECT CONCAT(ROUND(amount), '/', reference) FROM payments WHERE sale_id=$SN AND method='exchange'")" "$RV/$(q "SELECT return_no FROM sales_returns WHERE id=$RX")"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"exchange\",\"amount\":\"$RV\",\"return_id\":$RX},{\"method\":\"cash\",\"amount\":\"$((PP*3-RV))\"}]}")
echo "$_r" | grep -q "sudah dipakai" && ok "Kredit tidak bisa dipakai dua kali" || bad "dipakai dua kali: $_r"
check "Akun kliring tukar netral" "$(php_eval '$s = 0.0; foreach (Journal::entries('$C1', ['$BDG'], today(), today()) as $e) { foreach ($e["lines"] as [$a, $d, $c]) { if ($a === "acct_exchange") { $s += $d - $c; } } } echo round($s);')" 0
get r /app/sales/returns/$RX >/dev/null; grep -q "transaksi pengganti" $W/out.html && ok "Detail retur: dipakai di transaksi pengganti" || bad "detail tukar"
# Batal tukar: kredit dicairkan tunai dari shift berjalan.
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}")
SY=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); LY=$(q "SELECT id FROM sale_lines WHERE sale_id=$SY")
post r "/app/sales/returns/new?sale=$SY" sale_id=$SY "qty[$LY]=1" reason=wrong_item condition=good refund_method=exchange >/dev/null
RY=$(q "SELECT id FROM sales_returns WHERE sale_id=$SY"); RYV=$(q "SELECT ROUND(refund_amount) FROM sales_returns WHERE id=$RY")
SHR=$(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")
E0=$(php_eval '$s = db()->query("SELECT * FROM cashier_shifts WHERE id='$SHR'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];')
get r /app/sales/returns/$RY >/dev/null; grep -q "Batal tukar, kembalikan tunai" $W/out.html && ok "Tombol batal tukar" || bad "tombol batal tukar"
post r /app/sales/returns/$RY action=exchange_cash >/dev/null
check "Kredit dicairkan tunai" "$(q "SELECT CONCAT(refund_method, '/', exchange_closed_at IS NOT NULL, '/', shift_id) FROM sales_returns WHERE id=$RY")" "cash/1/$SHR"
check "Kas seharusnya shift berkurang" "$(php_eval '$s = db()->query("SELECT * FROM cashier_shifts WHERE id='$SHR'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];')" "$((E0-RYV))"
check "Kredit yang dicairkan tidak bisa dipakai" "$(curl -s -o /dev/null -w '%{http_code}' -b "$(jar r)" $B/app/sales/pos/exchange/$RY)" 404

echo "== Saldo pelanggan"
CW=$(q "SELECT id FROM customers WHERE company_id=$C1 AND is_active=1 ORDER BY id LIMIT 1")
q "UPDATE customers SET phone='081211113333' WHERE id=$CW"
SHR=$(q "SELECT id FROM cashier_shifts WHERE user_id=$RINA AND status='open'")
E0=$(php_eval '$s = db()->query("SELECT * FROM cashier_shifts WHERE id='$SHR'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];')
post h /app/customers/list/$CW action=topup topup_amount=50000 topup_method=cash >/dev/null
check "Isi ulang tanpa shift cabang ditolak" "$(q "SELECT credit_balance FROM customers WHERE id=$CW")" "0.00"
post r /app/customers/list/$CW action=topup topup_amount=200.000 topup_method=cash 'topup_note=Deposit konveksi' >/dev/null
check "Isi ulang tunai di kasir" "$(q "SELECT CONCAT(ROUND(credit_balance), '/', (SELECT COUNT(*) FROM customer_credit_ledger WHERE customer_id=$CW AND kind='topup'))  FROM customers WHERE id=$CW")" "200000/1"
check "Kas laci bertambah" "$(php_eval '$s = db()->query("SELECT * FROM cashier_shifts WHERE id='$SHR'")->fetch(); echo (int) Pos::shiftSummary($s)["expected_cash"];')" "$((E0+200000))"
check "POS: saldo pelanggan" "$(curl -s -b "$(jar r)" "$B/app/sales/pos/customers?q=081211113333" | python3 -c 'import json,sys; print(json.load(sys.stdin)["results"][0]["saldo"])')" 200000
CP=",\"customer_id\":$CW"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$CP,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"saldo\",\"amount\":\"$((PP*2))\"}]}")
if [ $((PP*2)) -gt 200000 ]; then echo "$_r" | grep -q "Saldo pelanggan hanya" && ok "Melebihi saldo ditolak" || bad "melebihi saldo: $_r"; else
  SS=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); [ -n "$SS" ] && ok "Bayar penuh dengan saldo" || bad "bayar saldo: $_r"
  check "Saldo berkurang" "$(q "SELECT ROUND(credit_balance) FROM customers WHERE id=$CW")" "$((200000-PP*2))"
  post r /app/sales/history/$SS action=void 'reason=Uji void saldo' >/dev/null
  check "Void mengembalikan saldo" "$(q "SELECT ROUND(credit_balance) FROM customers WHERE id=$CW")" 200000
fi
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$CP,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"200\"}],\"payments\":[{\"method\":\"saldo\",\"amount\":\"200001\"},{\"method\":\"cash\",\"amount\":\"$((PP*200))\"}]}")
echo "$_r" | grep -q "Saldo pelanggan hanya" && ok "Pemakaian melebihi saldo ditolak" || bad "lebih saldo: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"saldo\",\"amount\":\"$PP\"}]}")
echo "$_r" | grep -q "pelanggan terdaftar" && ok "Saldo tanpa pelanggan ditolak" || bad "saldo tanpa pelanggan: $_r"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\"$CP,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"3\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*3))\"}]}")
SR=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); LR=$(q "SELECT id FROM sale_lines WHERE sale_id=$SR")
get r "/app/sales/returns/new?sale=$SR" >/dev/null; grep -q 'value="saldo"' $W/out.html && ok "Retur: pilihan refund ke saldo" || bad "opsi saldo retur"
B0=$(q "SELECT ROUND(credit_balance) FROM customers WHERE id=$CW")
post r "/app/sales/returns/new?sale=$SR" sale_id=$SR "qty[$LR]=1" reason=wrong_item condition=good refund_method=saldo >/dev/null
RF=$(q "SELECT ROUND(refund_amount) FROM sales_returns WHERE sale_id=$SR")
check "Refund retur masuk saldo" "$(q "SELECT ROUND(credit_balance) FROM customers WHERE id=$CW")" "$((B0+RF))"
check "Saldo = buku saldo" "$(q "SELECT ROUND(credit_balance) = (SELECT ROUND(SUM(amount)) FROM customer_credit_ledger WHERE customer_id=$CW) FROM customers WHERE id=$CW")" 1
check "Jurnal: saldo pelanggan (kewajiban) = saldo" "$(php_eval '$s = 0.0; foreach (Journal::entries('$C1', ['$BDG'], today(), today()) as $e) { foreach ($e["lines"] as [$a, $d, $c]) { if ($a === "acct_store_credit") { $s += $c - $d; } } } echo round($s);')" "$(q "SELECT ROUND(credit_balance) FROM customers WHERE id=$CW")"
get h "/app/finance/journal?from=$TODAY&to=$TODAY" >/dev/null; grep -q ">2105<" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal seimbang dengan saldo pelanggan" || bad "jurnal saldo"
get r /app/customers/list/$CW >/dev/null; grep -q "Deposit konveksi\|Isi ulang" $W/out.html && ok "Halaman pelanggan: mutasi saldo" || bad "panel saldo"

echo "== Jasa (tanpa stok)"
printf 'product_code,product_name,sell_mode,sku,color,price,cost_price\nJASA-JAHIT,Ongkos jahit kemeja,jasa,JASA-JAHIT-1,Standar,25000,15000\n' > $W/jasa.csv
check "Impor produk jasa" "$(php_eval '$r = Import::run(Auth::profile('$HO'), "products", Import::read("'$W/jasa.csv'", "x.csv"), "x.csv", true); echo $r["ok"] ? "ok" : json_encode($r["errors"]);')" ok
JV=$(q "SELECT v.id FROM product_variants v WHERE v.sku='JASA-JAHIT-1'")
check "Mode jual jasa" "$(q "SELECT p.sell_mode FROM products p JOIN product_variants v ON v.product_id=p.id WHERE v.id=$JV")" service
check "POS: jasa ditemukan tanpa batas stok" "$(curl -s -b "$(jar r)" "$B/app/sales/pos/search?q=JASA-JAHIT" | python3 -c 'import json,sys; r=json.load(sys.stdin)["results"][0]; print(r["sell_mode"], r["stock"])')" "service 999999"
M0=$(q "SELECT COUNT(*) FROM inventory_movements WHERE variant_id=$JV")
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$JV,\"uom\":\"pcs\",\"qty\":\"3\"},{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((75000+PP))\"}]}")
SJ=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
[ -n "$SJ" ] && ok "Transaksi jasa + barang" || bad "jual jasa: $_r"
check "Baris jasa dengan HPP" "$(q "SELECT CONCAT(ROUND(line_total), '/', ROUND(unit_cost)) FROM sale_lines WHERE sale_id=$SJ AND variant_id=$JV")" "75000/15000"
check "Jasa tanpa ledger stok" "$(q "SELECT COUNT(*) FROM inventory_movements WHERE variant_id=$JV")" "$M0"
check "Jasa tidak membuat saldo stok" "$(q "SELECT COUNT(*) FROM inventory_balances WHERE variant_id=$JV")" 0
LJ=$(q "SELECT id FROM sale_lines WHERE sale_id=$SJ AND variant_id=$JV")
post r "/app/sales/returns/new?sale=$SJ" sale_id=$SJ "qty[$LJ]=1" reason=wrong_item condition=good refund_method=cash >/dev/null
check "Retur jasa: refund tanpa stok kembali" "$(q "SELECT COUNT(*) FROM sales_returns WHERE sale_id=$SJ")/$(q "SELECT COUNT(*) FROM inventory_movements WHERE variant_id=$JV")" "1/$M0"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$JV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"25000\"}]}")
SJ2=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')
check "Void transaksi jasa" "$(post r /app/sales/history/$SJ2 action=void 'reason=Uji void jasa' >/dev/null; q "SELECT status FROM sales WHERE id=$SJ2")" void
check "Jasa ditolak di transfer/PR" "$(php_eval 'try { Transfer::cleanLines('$C1', [["variant_id" => '$JV', "qty" => "1"]]); echo "lolos"; } catch (PosError $e) { echo $e->getMessage(); }')" "Baris 1: jasa tidak punya stok, tidak dapat dipesan/dipindah."
check "Jasa tidak tampil di Stock Overview" "$(php_eval '$o = Stock::overview('$C1', ['$BDG'], []); echo count(array_filter($o["rows"], fn ($r) => (int) $r["id"] === '$JV'));')" 0

echo "== Harga khusus pelanggan & harga roll utuh"
PSKU=$(q "SELECT sku FROM product_variants WHERE id=$PV")
post h /app/customers/list/$CW action=price price_sku=$PSKU price_value=$((PP+1000)) >/dev/null
check "Harga khusus ≥ harga dasar ditolak" "$(q "SELECT COUNT(*) FROM customer_prices WHERE customer_id=$CW")" 0
post r /app/customers/list/$CW action=price price_sku=$PSKU price_value=$((PP-1000)) >/dev/null
check "Admin cabang tidak bisa mengatur harga khusus" "$(q "SELECT COUNT(*) FROM customer_prices WHERE customer_id=$CW")" 0
post h /app/customers/list/$CW action=price price_sku=$PSKU price_value=$((PP-1000)) >/dev/null
check "Harga khusus disimpan" "$(q "SELECT ROUND(price) FROM customer_prices WHERE customer_id=$CW AND variant_id=$PV")" "$((PP-1000))"
check "POS: tingkat harga khusus untuk pelanggan" "$(curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$PV?customer=$CW" | python3 -c 'import json,sys; t=json.load(sys.stdin)["variant"]["tiers"]; print([x["price"] for x in t if x["source"]=="Harga khusus pelanggan"][0])')" "$((PP-1000))"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CW,\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}")
check "Checkout pelanggan: harga khusus" "$(q "SELECT ROUND(unit_price) FROM sale_lines WHERE sale_id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "$((PP-1000))"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"2\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((PP*2))\"}]}")
check "Tanpa pelanggan: harga dasar" "$(q "SELECT ROUND(unit_price) FROM sale_lines WHERE sale_id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "$PP"
get h /app/customers/list/$CW >/dev/null; grep -q "Harga khusus" $W/out.html && grep -q "$PSKU" $W/out.html && ok "Halaman pelanggan: daftar harga khusus" || bad "panel harga khusus"
read WR WV <<< "$(q "SELECT r.id, r.variant_id FROM rolls r WHERE r.branch_id=$BDG AND r.status='available' AND r.remaining_length = r.initial_length AND r.remaining_length < 80
    AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=r.id) AND (SELECT COUNT(*) FROM rolls r2 WHERE r2.variant_id=r.variant_id AND r2.branch_id=$BDG AND r2.status='available' AND r2.remaining_length=r2.initial_length
    AND NOT EXISTS (SELECT 1 FROM stock_reservations s2 WHERE s2.roll_id=r2.id)) >= 2 ORDER BY r.id LIMIT 1")"
WP=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$WV"); WL=$(q "SELECT remaining_length FROM rolls WHERE id=$WR")
q "UPDATE product_variants SET roll_price=$((WP-3000)) WHERE id=$WV"
check "POS: harga roll utuh tersedia" "$(curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$WV" | python3 -c 'import json,sys; print(json.load(sys.stdin)["variant"]["roll_price"])')" "$((WP-3000))"
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$WV,\"uom\":\"m\",\"qty\":\"2\",\"rolls\":[{\"roll_id\":$WR,\"length\":\"2\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$((WP*2))\"}]}")
check "Potong sebagian: harga per meter biasa" "$(q "SELECT ROUND(unit_price) FROM sale_lines WHERE sale_id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "$WP"
read WR2 <<< "$(q "SELECT r.id FROM rolls r WHERE r.variant_id=$WV AND r.branch_id=$BDG AND r.status='available' AND r.remaining_length = r.initial_length AND r.id<>$WR AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id=r.id) LIMIT 1")"
if [ -n "$WR2" ]; then
    WL2=$(q "SELECT remaining_length FROM rolls WHERE id=$WR2")
    _r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$WV,\"uom\":\"m\",\"qty\":\"$WL2\",\"rolls\":[{\"roll_id\":$WR2,\"length\":\"$WL2\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$(php -r 'echo ceil('"$WP"' * '"$WL2"');')\"}]}")
    check "Roll utuh: harga roll" "$(q "SELECT ROUND(unit_price) FROM sale_lines WHERE sale_id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "$((WP-3000))"
else ok "Lewati: tidak ada roll utuh kedua"; fi
WL3=$(q "SELECT remaining_length FROM rolls WHERE id=$WR")
_r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$WV,\"uom\":\"m\",\"qty\":\"$WL3\",\"rolls\":[{\"roll_id\":$WR,\"length\":\"$WL3\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$(php -r 'echo ceil('"$WP"' * '"$WL3"');')\"}]}")
check "Sisa roll yang sudah dipotong: bukan harga roll" "$(q "SELECT ROUND(unit_price) FROM sale_lines WHERE sale_id=$(echo "$_r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p')")" "$WP"
get h /app/products/catalog/$(q "SELECT product_id FROM product_variants WHERE id=$WV") >/dev/null; grep -q 'roll_price\]' $W/out.html && ok "Form produk: kolom harga roll utuh" || bad "kolom harga roll"

echo "== PPh Final UMKM"
check "Halaman PPh final (HO)" "$(get h /app/finance/pph)" 200; noerr "PPh tanpa error"
check "Admin cabang tidak punya menu PPh" "$(get r /app/finance/pph)" 403
MNOW=$(php_eval 'echo date("Y-m", clock());'); MLAST=$(php_eval 'echo date("Y-m", strtotime(date("Y-m-01", clock()) . " -1 month"));'); YEAR=${MLAST:0:4}
OMZ=$(q "SELECT ROUND((SELECT COALESCE(SUM(total),0) FROM sales WHERE company_id=$C1 AND status='completed' AND DATE_FORMAT(created_at,'%Y-%m')='$MLAST') - (SELECT COALESCE(SUM(refund_amount),0) FROM sales_returns WHERE company_id=$C1 AND DATE_FORMAT(created_at,'%Y-%m')='$MLAST'))")
check "Badan: PPh = 0,5% omzet bruto bulan lalu" "$(php_eval '$y = PphFinal::year('$C1', '$YEAR'); $r = $y["rows"]["'$MLAST'"]; echo (int) $r["omzet"], "/", (int) $r["tax"];')" "$OMZ/$(php -r 'echo round('"$OMZ"' * 0.005);')"
post h /app/finance/pph action=settings pph_enabled=1 pph_taxpayer=op pph_rate=0,5 >/dev/null
check "Pengaturan: orang pribadi" "$(q "SELECT GROUP_CONCAT(value ORDER BY setting_key) FROM company_settings WHERE setting_key LIKE 'pph\_%'")" "1,op"
_o=$(php_eval '$y = PphFinal::year('$C1', '$YEAR'); $b = 0; foreach ($y["rows"] as $r) { $b += (float) $r["base"]; } echo round($b), "/", round(max(0, (float) $y["cumulative"] - 500000000));')
check "Orang pribadi: Rp 500 juta pertama setahun bebas" "${_o%/*}" "${_o#*/}"
N0=$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='pph:$MLAST'")
TAXL=$(php_eval '$y = PphFinal::year('$C1', '$YEAR'); echo (int) $y["rows"]["'$MLAST'"]["tax"];')
php_eval 'clock_set(strtotime(date("Y-m-12 09:00:00", time()))); echo PphFinal::remind('$C1');' >/dev/null
if [ "$TAXL" -gt 0 ]; then check "Pengingat setor (tanggal ≥ 10)" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='pph:$MLAST'") > $N0" "$(( N0 + 1 )) > $N0"; else ok "Lewati: PPh bulan lalu nihil (omzet dalam batas bebas)"; fi
post h /app/finance/pph action=settings pph_enabled=1 pph_taxpayer=badan pph_rate=0,5 >/dev/null
TAXB=$(php_eval '$y = PphFinal::year('$C1', '$YEAR'); echo (int) $y["rows"]["'$MLAST'"]["tax"];')
post h /app/finance/pph action=pay period=$MNOW amount=1000 paid_on=$TODAY ntpn= >/dev/null
check "Masa berjalan tidak bisa disetor" "$(q "SELECT COUNT(*) FROM pph_payments WHERE period='$MNOW'")" 0
post h /app/finance/pph action=pay period=$MLAST amount=$TAXB paid_on=$TODAY ntpn=SALAH >/dev/null
check "NTPN tidak valid ditolak" "$(q "SELECT COUNT(*) FROM pph_payments")" 0
post h /app/finance/pph action=pay period=$MLAST amount=$TAXB paid_on=$TODAY ntpn=0123456789ABCDEF >/dev/null
check "Setoran dicatat" "$(q "SELECT CONCAT(ROUND(amount), '/', ntpn) FROM pph_payments WHERE period='$MLAST'")" "$TAXB/0123456789ABCDEF"
get h "/app/finance/pph?year=$YEAR" >/dev/null; grep -q "0123456789ABCDEF" $W/out.html && ok "Status disetor tampil" || bad "status setor"
get h "/app/finance/journal?from=$TODAY&to=$TODAY&mode=detail" >/dev/null
grep -q "PPh Final masa $MLAST" $W/out.html && grep -q ">Seimbang<" $W/out.html && ok "Jurnal setoran PPh final" || bad "jurnal pph"

echo "== Persetujuan dari HP"
post h /app/admin/approvals action=quick quick_approval=1 >/dev/null
check "Persetujuan dari HP diaktifkan" "$(q "SELECT value FROM company_settings WHERE setting_key='quick_approval'")" 1
post h /app/account/sessions action=wa_phone wa_phone=081277776666 >/dev/null
check "Nomor WhatsApp penyetuju" "$(q "SELECT wa_phone FROM users WHERE id=$HO")" 081277776666
post h /app/admin/integrations action=whatsapp "wa[]=approval" >/dev/null
q "INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES ($C1, 'void_approval_limit', '0', $HO, NOW()) ON DUPLICATE KEY UPDATE value='0'"
vreq() { local r; r=$(co r $(poscsrf r) "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$PV,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"$PP\"}]}")
    local sid; sid=$(echo "$r" | sed -n 's/.*"sale_id":\([0-9]*\).*/\1/p'); post r /app/sales/history/$sid action=void "reason=Uji persetujuan HP $sid" >/dev/null; echo $sid; }
token() { sleep 0.5; q "SELECT body FROM whatsapp_messages WHERE kind='approval' AND body LIKE '%$1%' ORDER BY id DESC LIMIT 1" | sed -n 's#.*/setuju/\([A-Za-z0-9_-]*\).*#\1#p' | head -1; }
SV=$(vreq); SVNO=$(q "SELECT sale_no FROM sales WHERE id=$SV")
check "Permintaan void menunggu" "$(q "SELECT void_requested_at IS NOT NULL FROM sales WHERE id=$SV")" 1
check "Tautan dibuat untuk penyetuju" "$(q "SELECT COUNT(*) FROM approval_links WHERE kind='void' AND ref_id=$SV AND user_id=$HO")" 1
TKN=$(token "$SVNO")
[ -n "$TKN" ] && ok "Tautan dikirim lewat WhatsApp" || bad "tautan wa"
H=$(curl -s -D - -o $W/out.html $B/setuju/$TKN)
echo "$H" | head -1 | grep -q 200 && grep -q "$SVNO" $W/out.html && ok "Halaman persetujuan tanpa login" || bad "halaman setuju"
echo "$H" | grep -qi "set-cookie" && bad "halaman setuju membuat sesi" || ok "Tanpa sesi/cookie"
curl -s -o $W/out.html $B/setuju/$TKN -d decision=approve
grep -q "disetujui" $W/out.html && ok "Disetujui dari tautan" || bad "setujui: $(grep -o 'notice[^<]*<[^>]*>[^<]*<span>[^<]*' $W/out.html | head -1)"
check "Transaksi di-void" "$(q "SELECT status FROM sales WHERE id=$SV")" void
check "Audit mencatat lewat tautan" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='sales.void' AND entity_id='$SV' AND user_id=$HO AND JSON_UNQUOTE(JSON_EXTRACT(meta, '$.via'))='quick_link'")" 1
curl -s -o $W/out.html $B/setuju/$TKN
grep -q "sudah diputuskan" $W/out.html && ok "Tautan sekali pakai" || bad "tautan dipakai ulang"
SV2=$(vreq); TKN2=$(token "$(q "SELECT sale_no FROM sales WHERE id=$SV2")")
curl -s -o $W/out.html $B/setuju/$TKN2 -d decision=reject -d 'note=Tidak perlu void'
check "Ditolak dari tautan: transaksi tetap" "$(q "SELECT CONCAT(status, '/', void_requested_at IS NULL) FROM sales WHERE id=$SV2")" "completed/1"
SV3=$(vreq); TKN3=$(token "$(q "SELECT sale_no FROM sales WHERE id=$SV3")")
q "UPDATE approval_links SET expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE kind='void' AND ref_id=$SV3"
curl -s -o $W/out.html $B/setuju/$TKN3 -d decision=approve
grep -q "kedaluwarsa" $W/out.html && [ "$(q "SELECT status FROM sales WHERE id=$SV3")" = completed ] && ok "Tautan kedaluwarsa ditolak" || bad "kedaluwarsa"
check "Token palsu ditolak" "$(curl -s $B/setuju/AAAAAAAAAAAAAAAAAAAAAAAAAAAA | grep -c 'Tautan tidak valid')" 1
post r /app/sales/history/$SV3 action=void_reject >/dev/null
q "UPDATE company_settings SET value='' WHERE setting_key='void_approval_limit'"

echo "== Retur barang titipan & umur"
SUP=$(q "SELECT id FROM suppliers WHERE company_id=$C1 ORDER BY id LIMIT 1")
CV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND p.sell_mode='unit' AND v.is_active=1 AND v.id<>$PV ORDER BY v.id LIMIT 1")
CP=$(q "SELECT product_id FROM product_variants WHERE id=$CV")
q "UPDATE products SET consignment_supplier_id=$SUP WHERE id=$CP"
WID=$(q "SELECT id FROM users WHERE username='wawan.gdg'")
php_eval '$u = Auth::profile('$WID', '$GDG'); Purchasing::receive($u, Company::findBranch('$C1', '$GDG'), ["supplier_id" => '$SUP', "lines" => [["variant_id" => '$CV', "unit_cost" => "2000", "qty" => "20"]]]);' >/dev/null
check "Halaman konsinyasi: umur barang titipan" "$(get h /app/purchasing/consignment)" 200
grep -q "Umur barang titipan" $W/out.html && grep -q "$(q "SELECT name FROM suppliers WHERE id=$SUP")" $W/out.html && ok "Umur per supplier tampil" || bad "umur titipan"
check "Umur: stok baru di kelompok 0–30 hari" "$(php_eval '$a = Consignment::aging('$C1'); $n = 0; foreach ($a["rows"] as $r) { if ($r["sku"] === "'$(q "SELECT sku FROM product_variants WHERE id=$CV")'" && $r["branch"] === "GDG-PUSAT") { $n = $r["bucket"]; } } echo $n;')" "0-30"
retcons() { php_eval '$u = Auth::profile('$WID', '$GDG'); try { $r = Purchasing::createReturn($u, Company::findBranch('$C1', '$GDG'), ["supplier_id" => '$1', "pcs" => ['$2' => "'$3'"], "reason" => "'$(php_eval 'echo array_key_first(Purchasing::RETURN_REASONS);')'", "settlement" => "'$4'", "refund_method" => "transfer"]); echo "ok ", $r["return_id"] ?? ""; } catch (PosError $e) { echo $e->getMessage(); }'; }
BAL0=$(q "SELECT qty FROM inventory_balances WHERE variant_id=$CV AND branch_id=$GDG"); PAY0=$(q "SELECT COALESCE(SUM(amount-paid_amount),0) FROM payables WHERE supplier_id=$SUP AND status='open'")
check "Barang titipan dengan potong hutang ditolak" "$(retcons $SUP $CV 5 payable)" "Barang titipan dikembalikan dengan penyelesaian \"Barang titipan dikembalikan\"."
NCV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id JOIN inventory_balances b ON b.variant_id=v.id WHERE p.sell_mode='unit' AND p.consignment_supplier_id IS NULL AND b.branch_id=$GDG AND b.qty > 5 LIMIT 1")
retcons $SUP $NCV 1 consignment | grep -q "hanya untuk produk titipan" && ok "Penyelesaian titipan untuk barang sendiri ditolak" || bad "titipan barang sendiri"
_r=$(retcons $SUP $CV 5 consignment)
[ "${_r%% *}" = ok ] && ok "Retur barang titipan ke penitip" || bad "retur titipan: $_r"
check "Stok berkurang, hutang tidak berubah" "$(q "SELECT qty FROM inventory_balances WHERE variant_id=$CV AND branch_id=$GDG")/$(q "SELECT COALESCE(SUM(amount-paid_amount),0) FROM payables WHERE supplier_id=$SUP AND status='open'")" "$(php -r 'echo bcsub("'"$BAL0"'", "5", 3);')/$PAY0"
get h "/app/finance/journal?from=$TODAY&to=$TODAY&mode=detail" >/dev/null
grep -q ">Seimbang<" $W/out.html && ! grep -q "$(q "SELECT return_no FROM purchase_returns ORDER BY id DESC LIMIT 1")" $W/out.html && ok "Retur titipan tidak dijurnal (bukan persediaan sendiri)" || bad "jurnal retur titipan"
q "UPDATE products SET consignment_supplier_id=NULL WHERE id=$CP"

echo "== Layar antrean (mode TV)"
WB=$(q "SELECT branch_id FROM user_branches ub JOIN users u ON u.id=ub.user_id WHERE u.username='wawan.gdg' LIMIT 1")
check "Layar antrean gudang" "$(get w /app/board)" 200
grep -q 'http-equiv="refresh" content="30"' $W/out.html && grep -q 'board-body' $W/out.html && ok "Muat ulang otomatis 30 detik, tata letak layar penuh" || bad "layout board"
grep -q '<script' $W/out.html && bad "board memuat skrip" || ok "Tanpa JavaScript"
NPICK=$(q "SELECT COUNT(*) FROM transfers WHERE from_branch_id=$WB AND status IN ('approved','picked')")
check "Kolom picking sesuai data" "$(grep -o 'Picking &amp; kirim <em>[0-9]*' $W/out.html | grep -o '[0-9]*$')" "$NPICK"
check "Layar antrean cabang (pesanan pelanggan)" "$(get r /app/board)" 200
grep -q 'Pesanan pelanggan' $W/out.html && ok "Kolom pesanan pelanggan tampil" || bad "kolom pesanan"
get r /app/transfers/requests >/dev/null; grep -q 'href="/app/board"' $W/out.html && ok "Tautan layar antrean dari daftar transfer" || bad "tautan board"

echo "== Panduan awal"
check "Panduan awal (HO)" "$(get h /app/setup)" 200
check "Admin cabang tidak bisa membuka panduan" "$(get r /app/setup)" 403
NC=$(php_eval '$sa = (int) db()->query("SELECT id FROM users WHERE company_id IS NULL ORDER BY id LIMIT 1")->fetchColumn(); $c = Platform::createCompany("OBT", "Toko Baru Uji", $sa); Platform::createHoAdmin($c, "Owner Baru", "owner.baru", "owner.baru@example.test", "OwnerBaru#2026", false, $sa); echo $c;')
login o owner.baru 'OwnerBaru#2026'
get o /app/dashboard >/dev/null
grep -q 'Panduan awal: 0/6' $W/out.html && ok "Dashboard perusahaan baru: banner panduan 0/6" || bad "banner panduan"
get o /app/setup >/dev/null
grep -q 'aria-current="step"' $W/out.html && grep -q 'Simpan profil' $W/out.html && ok "Wizard mulai dari profil" || bad "wizard profil"
q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($NC, 'prefix_INV', 'JL', NOW())"
check "Alamat wajib/valid: email salah ditolak" "$(post o /app/setup action=profile company_name='Toko Baru Uji' address='Jl. Uji 1' email=bukan-email)" 422
post o /app/setup action=profile company_name='Toko Baru Uji' address='Jl. Uji 1, Medan' phone='061 555123' >/dev/null
check "Profil tersimpan, pengaturan lain tidak tersentuh" "$(q "SELECT CONCAT((SELECT value FROM company_settings WHERE company_id=$NC AND setting_key='address'), '/', (SELECT value FROM company_settings WHERE company_id=$NC AND setting_key='prefix_INV'))")" "Jl. Uji 1, Medan/JL"
get o /app/setup >/dev/null
grep -q 'Langkah 2 dari 6' $W/out.html && grep -q '1/6 selesai' $W/out.html && ok "Lanjut ke langkah cabang (1/6)" || bad "langkah 2"
post o /app/setup action=dismiss >/dev/null
get o /app/dashboard >/dev/null
grep -q 'Panduan awal:' $W/out.html && bad "banner masih tampil" || ok "Panduan disembunyikan dari dashboard"
check "Perusahaan lain tidak terpengaruh" "$(q "SELECT COUNT(*) FROM company_settings WHERE company_id=$C1 AND setting_key='onboarding_dismissed'")" 0

echo "== Bantuan & tur"
check "Pusat bantuan" "$(get k /app/help)" 200
grep -q 'Layar kasir' $W/out.html && ok "Kasir melihat panduan POS" || bad "panduan pos"
grep -q 'Stok opname: hitung' $W/out.html && bad "kasir melihat panduan di luar haknya" || ok "Panduan mengikuti hak akses"
get k '/app/help?q=koneksi+putus' >/dev/null
check "Cari panduan" "$(grep -c 'class="help-card"' $W/out.html)" 1
get h /app/sales/pos >/dev/null
grep -q 'data-help-open' $W/out.html && grep -q 'id="tour-data"' $W/out.html && grep -q 'Mulai tur halaman ini' $W/out.html && ok "POS: tombol bantuan + data tur" || bad "bantuan pos"
get h /app/finance/expenses >/dev/null
grep -q 'data-help-open' $W/out.html && ! grep -q 'id="tour-data"' $W/out.html && ok "Halaman tanpa tur: bantuan dari deskripsi modul" || bad "bantuan fallback"

echo "== Snapshot laporan keuangan"
ALLB=$(q "SELECT GROUP_CONCAT(id) FROM branches WHERE company_id=$C1")
LM1=$(php_eval 'echo date("Y-m-01", strtotime(date("Y-m-01", clock()) . " -1 month"));'); LMT=$(php_eval 'echo date("Y-m-t", strtotime("'$LM1'"));')
pl() { php_eval '$r = Financials::profitLoss('$C1', ['$ALLB'], "'$LM1'", "'$LMT'"); echo round(array_sum($r["totals"]["net"]), 2);'; }
NET1=$(pl)
check "Snapshot bulan lalu tersimpan" "$(q "SELECT COUNT(*) FROM journal_month_cache WHERE company_id=$C1 AND period=LEFT('$LM1',7)")" 1
check "Laba bersih sama dari snapshot" "$(pl)" "$NET1"
q "UPDATE journal_month_cache SET totals='{}' WHERE company_id=$C1 AND period=LEFT('$LM1',7)"
check "Snapshot benar-benar dipakai (bukan hitung ulang)" "$(pl)" "0"
q "DELETE FROM journal_month_cache WHERE company_id=$C1"
check "Hitung ulang = semula" "$(pl)" "$NET1"
ECAT=$(q "SELECT id FROM expense_categories WHERE company_id=$C1 ORDER BY id LIMIT 1")
q "INSERT INTO expenses (company_id, branch_id, category_id, expense_no, expense_date, amount, method, description, created_by, created_at) VALUES ($C1, $BDG, $ECAT, 'EXP-UJI-SNAP', '$LM1', 123456, 'cash', 'uji snapshot', $HO, NOW())"
check "Data bulan itu berubah → snapshot dihitung ulang" "$(php -r 'echo round('"$NET1"' - 123456, 2);')" "$(pl)"
q "DELETE FROM expenses WHERE expense_no='EXP-UJI-SNAP'"

echo "== Arsip transaksi lama"
check "Halaman arsip (HO)" "$(get h /app/admin/archive)" 200
check "Admin cabang tidak punya menu arsip" "$(get r /app/admin/archive)" 403
# Geser 20 penjualan selesai (tanpa piutang/pesanan/faktur/retur) dan 1 penjualan tempo ke 30 bulan lalu.
OLD=$(q "SELECT GROUP_CONCAT(id) FROM (SELECT s.id FROM sales s WHERE s.company_id=$C1 AND s.status='completed' AND NOT EXISTS (SELECT 1 FROM receivables x WHERE x.sale_id=s.id)
    AND NOT EXISTS (SELECT 1 FROM sales_returns x WHERE x.sale_id=s.id OR x.exchange_sale_id=s.id) AND NOT EXISTS (SELECT 1 FROM sales_orders x WHERE x.sale_id=s.id)
    AND NOT EXISTS (SELECT 1 FROM tax_invoices x WHERE x.sale_id=s.id) AND NOT EXISTS (SELECT 1 FROM payments x WHERE x.sale_id=s.id AND x.method IN ('exchange','saldo'))
    AND NOT EXISTS (SELECT 1 FROM sale_lines l JOIN product_variants v ON v.id=l.variant_id JOIN products p ON p.id=v.product_id WHERE l.sale_id=s.id AND p.consignment_supplier_id IS NOT NULL)
    ORDER BY s.id LIMIT 20) x")
TEMPO=$(q "SELECT MIN(sale_id) FROM receivables WHERE company_id=$C1")
q "UPDATE sales SET created_at = DATE_SUB(created_at, INTERVAL 30 MONTH) WHERE id IN ($OLD,$TEMPO); UPDATE payments SET created_at = DATE_SUB(created_at, INTERVAL 30 MONTH) WHERE sale_id IN ($OLD,$TEMPO)"
FIRST=$(q "SELECT DATE_FORMAT(MIN(created_at), '%Y-%m-01') FROM sales WHERE company_id=$C1")
bs() { php_eval '$b = Financials::balanceSheet('$C1', ['$ALLB'], today()); echo round($b["assets"], 2), "/", round($b["earnings"], 2);'; }
plo() { php_eval '$r = Financials::profitLoss('$C1', ['$ALLB'], "'$FIRST'", today()); echo round(array_sum($r["totals"]["4"]), 2), "/", round(array_sum($r["totals"]["net"]), 2);'; }
BS0=$(bs); PL0=$(plo)
get h /app/admin/archive >/dev/null
grep -q 'Bisa diarsip' $W/out.html && ok "Pratinjau arsip" || bad "pratinjau arsip"
post h /app/admin/archive action=run before=$(php_eval 'echo substr(Archive::latestCutoff(), 0, 7);') confirm=x >/dev/null
check "Tanpa konfirmasi ditolak" "$(q "SELECT COUNT(*) FROM sales WHERE id IN ($OLD)")" 20
check "Batas < 24 bulan ditolak" "$(php_eval 'try { Archive::run('$C1', date("Y-m-01", clock()), '$HO'); echo "jalan"; } catch (InvalidArgumentException $e) { echo "tolak"; }')" tolak
post h /app/admin/archive action=run before=$(php_eval 'echo substr(Archive::latestCutoff(), 0, 7);') confirm=ARSIP >/dev/null
check "Penjualan lama pindah ke arsip" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM sales WHERE id IN ($OLD)), '/', (SELECT COUNT(*) FROM arc_sales WHERE id IN ($OLD)), '/', (SELECT COUNT(*) FROM arc_sale_lines WHERE sale_id IN ($OLD)) > 0, '/', (SELECT COUNT(*) FROM arc_payments WHERE sale_id IN ($OLD)) >= 20)")" "0/20/1/1"
check "Penjualan tempo (piutang terbuka) tidak diarsip" "$(q "SELECT COUNT(*) FROM sales WHERE id=$TEMPO")" 1
check "Neraca tidak berubah setelah arsip" "$(bs)" "$BS0"
check "Laba rugi tidak berubah (jurnal ringkasan)" "$(plo)" "$PL0"
check "Jurnal ringkasan arsip seimbang" "$(q "SELECT ROUND(SUM(debit) - SUM(credit), 2) FROM journal_archive WHERE company_id=$C1")" "0.00"
ONO=$(q "SELECT sale_no FROM arc_sales WHERE id IN ($OLD) ORDER BY id LIMIT 1"); OID=$(q "SELECT id FROM arc_sales WHERE sale_no='$ONO'")
get h "/app/sales/history?q=$ONO" >/dev/null
grep -q "history/$OID?arsip=1" $W/out.html && ok "Riwayat: struk lama ditemukan di arsip" || bad "cari arsip"
check "Detail penjualan arsip" "$(get h "/app/sales/history/$OID?arsip=1")" 200
grep -q 'sudah diarsip' $W/out.html && ok "Detail arsip hanya-baca" || bad "detail arsip"
get r "/app/sales/history?q=$ONO" >/dev/null
OBR=$(q "SELECT branch_id FROM arc_sales WHERE id=$OID")
[ "$OBR" = "$BDG" ] && { grep -q "history/$OID?arsip=1" $W/out.html && ok "Admin cabang melihat arsip cabangnya" || bad "arsip cabang"; } || { grep -q "history/$OID?arsip=1" $W/out.html && bad "arsip lintas cabang" || ok "Arsip cabang lain tidak tampil"; }
get h "/app/reports/sales?from=$FIRST&to=$(php_eval 'echo today();')" >/dev/null
grep -q 'sudah diarsip' $W/out.html && ok "Laporan: catatan periode diarsip" || bad "catatan laporan"
check "Arsip ulang idempoten" "$(php_eval '$r = Archive::run('$C1', Archive::latestCutoff(), '$HO'); echo $r["sales"];')" 0
check "Neraca tetap sama" "$(bs)" "$BS0"
check "Audit arsip" "$(q "SELECT COUNT(*) >= 1 FROM audit_logs WHERE action='company.archive_run' AND company_id=$C1")" 1

echo "== Bahasa Inggris"
SL=$(q "SELECT id FROM sales WHERE company_id=$C1 AND branch_id=$BDG AND status='completed' ORDER BY id DESC LIMIT 1")
post h /app/account/locale locale=en back=/app/dashboard >/dev/null
check "Bahasa akun tersimpan" "$(q "SELECT locale FROM users WHERE id=$HO")" en
get h /app/dashboard >/dev/null
grep -q '<html lang="en">' $W/out.html && grep -qE 'Good (morning|afternoon|evening), Andi' $W/out.html && ok "Dashboard berbahasa Inggris (sapaan dinamis)" || bad "dashboard en"
grep -q 'Help for this page' $W/out.html && grep -q 'All locations' $W/out.html && ok "Layout & topbar English" || bad "layout en"
grep -q 'Bahasa Indonesia' $W/out.html && ok "Pilihan kembali ke Bahasa Indonesia" || bad "switch id"
post k /app/account/locale locale=en back=/app/sales/pos >/dev/null
get k /app/sales/pos >/dev/null
grep -q 'id="i18n-js"' $W/out.html && grep -q '"Out of stock"' $W/out.html && grep -q '>Cart<' $W/out.html && ok "POS English + kamus JS" || { cp $W/out.html $W/pos-en.html; bad "pos en"; }
CNAME=$(q "SELECT name FROM customers WHERE company_id=$C1 ORDER BY id LIMIT 1")
check "Data pengguna tidak diterjemahkan" "$(php_eval 'Lang::set("en"); echo Lang::filter("<p>Keranjang</p><td translate=\"no\">Keranjang</td><b>'"$CNAME"'</b>");')" "<p>Cart</p><td translate=\"no\">Keranjang</td><b>$CNAME</b>"
check "Pesan error JSON diterjemahkan" "$(php_eval 'Lang::set("en"); echo t("Kosongkan keranjang?");')" "Clear the cart?"
get h /app/sales/receipt/$SL >/dev/null
grep -q '<html lang="id">' $W/out.html && ok "Struk pelanggan tetap Bahasa Indonesia" || bad "struk id"
check "Form tetap bekerja dalam English" "$(post h /app/setup action=profile company_name='PT Kain Nusantara' address='Jl. Asia Afrika 1' email=bukan)" 422
post h /app/account/locale locale=id back=/app/dashboard >/dev/null
post k /app/account/locale locale=id back=/app/dashboard >/dev/null
get h /app/dashboard >/dev/null
grep -q '<html lang="id">' $W/out.html && grep -q 'Selamat' $W/out.html && ok "Kembali ke Bahasa Indonesia" || bad "kembali id"
rm -f "$(jar g)"; curl -s -c "$(jar g)" -b "$(jar g)" -o $W/out.html "$B/app/login?lang=en"
grep -q 'Sign in to Joinner POS' $W/out.html && ok "Halaman login English untuk tamu" || bad "login en"
curl -s -c "$(jar g)" -b "$(jar g)" -o $W/out.html "$B/app/login?lang=id"

echo "== Invarian"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
echo "---- $fail gagal"
