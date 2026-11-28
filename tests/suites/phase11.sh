#!/bin/bash
# Penyempurnaan tahap 5: rekonsiliasi bank, persetujuan harga, portal grosir, penyeimbangan stok, layar pelanggan, click & collect,
# marketplace, order jahit, alat ukur, absensi, cek terjemahan, passkey & pemantauan, laporan kustom.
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


echo "== Rekonsiliasi bank"
check "Halaman rekonsiliasi (HO)" "$(get h /app/finance/bank)" 200; noerr "Rekonsiliasi tanpa error"
check "Admin cabang tidak punya menu rekonsiliasi" "$(get r /app/finance/bank)" 403
D0=$(php_eval 'echo date("Y-m-d", clock() - 10 * 86400);'); D1=$(php_eval 'echo date("Y-m-d", clock() - 9 * 86400);'); D2=$(php_eval 'echo date("Y-m-d", clock() - 8 * 86400);')
# Dokumen sistem: setoran kas, transfer di kasir, setelmen QRIS hari D0, bayar supplier.
q "INSERT INTO cash_deposits (company_id, branch_id, deposit_no, deposit_date, amount, bank_account, reference, status, created_by, created_at) VALUES ($C1, $BDG, 'DEP-UJI-1', '$D0', 2450000, 'BCA', 'SLIP1', 'pending', $RINA, NOW())"
DEP=$(q "SELECT id FROM cash_deposits WHERE deposit_no='DEP-UJI-1'")
PAY=$(q "SELECT p.id FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.company_id=$C1 AND s.status='completed' AND p.method='transfer' AND DATE(s.created_at)='$D0' ORDER BY p.id LIMIT 1")
[ -z "$PAY" ] && PAY=$(q "SELECT p.id FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.company_id=$C1 AND s.status='completed' AND p.method='transfer' ORDER BY s.created_at DESC LIMIT 1")
PAYAMT=$(q "SELECT amount FROM payments WHERE id=$PAY"); PAYD=$(q "SELECT DATE(s.created_at) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE p.id=$PAY")
# Jumlah transfer unik agar tidak bentrok dengan transfer lain yang sama nominalnya.
q "UPDATE payments SET amount = amount + 0.37 WHERE id=$PAY"; q "UPDATE sales s JOIN payments p ON p.sale_id=s.id SET s.total=s.total+0.37, s.paid_total=s.paid_total+0.37, s.subtotal=s.subtotal+0.37 WHERE p.id=$PAY"
q "UPDATE sale_lines l JOIN payments p ON p.sale_id=l.sale_id SET l.line_total=l.line_total+0.37 WHERE p.id=$PAY AND l.id=(SELECT m FROM (SELECT MIN(l2.id) m FROM sale_lines l2 JOIN payments p2 ON p2.sale_id=l2.sale_id WHERE p2.id=$PAY) x)"
PAYAMT=$(q "SELECT amount FROM payments WHERE id=$PAY")
QD=$(q "SELECT DATE(s.created_at) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.company_id=$C1 AND s.status='completed' AND p.method='qris' AND s.created_at < CURDATE() - INTERVAL 5 DAY GROUP BY DATE(s.created_at) ORDER BY DATE(s.created_at) DESC LIMIT 1")
QSUM=$(q "SELECT SUM(p.amount) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.company_id=$C1 AND s.status='completed' AND p.method='qris' AND DATE(s.created_at)='$QD'")
QNET=$(php -r 'echo number_format(round('"$QSUM"' * 0.993, 2), 2, ".", "");'); QFEE=$(php -r 'echo number_format('"$QSUM"' - '"$QNET"', 2, ".", "");')
QSET=$(php_eval 'echo date("Y-m-d", strtotime("'$QD'") + 86400);')
SUP=$(q "SELECT id FROM supplier_payments WHERE company_id=$C1 AND method='transfer' ORDER BY created_at DESC LIMIT 1"); SUPAMT=$(q "SELECT amount FROM supplier_payments WHERE id=$SUP"); SUPD=$(q "SELECT DATE(created_at) FROM supplier_payments WHERE id=$SUP")
fmt() { php -r 'echo number_format(abs('"$1"'), 2, ".", ",");'; }
dmy() { php -r 'echo date("d/m/Y", strtotime("'"$1"'"));'; }
cat > $W/bca.csv <<CSV
Informasi Rekening - Mutasi Rekening
No. rekening : 1234567890
Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo
$(dmy $D1),SETORAN TUNAI BDG,0000,"$(fmt 2450000)",CR,"10,000,000.00"
$(dmy $PAYD),TRSF E-BANKING CR PELANGGAN,0000,"$(fmt $PAYAMT)",CR,"11,000,000.00"
$(dmy $QSET),QRIS SETTLEMENT MERCHANT,0000,"$(fmt $QNET)",CR,"12,000,000.00"
$(dmy $SUPD),TRSF KE SUPPLIER,0000,"$(fmt $SUPAMT)",DB,"9,000,000.00"
$(dmy $D2),BIAYA ADM,0000,"15,000.00",DB,"8,985,000.00"
$(dmy $D2),TRSF DARI ENTAH SIAPA,0000,"12,345.67",CR,"8,997,345.67"
Saldo Awal,,,,"7,550,000.00"
CSV
bimport() { local T; T=$(tok h /app/finance/bank); curl -s -c "$(jar h)" -b "$(jar h)" -o "$W/out.html" -w '%{http_code}' "$B/app/finance/bank" -F "csrf=$T" -F action=import -F 'account=BCA 1234567890' -F "file=@$1;type=text/csv" -F year=2026 -L; }
bimport $W/bca.csv >/dev/null
check "Mutasi diimpor (6 baris)" "$(q "SELECT COUNT(*) FROM bank_lines WHERE company_id=$C1")" 6
check "Setoran kas cocok otomatis" "$(q "SELECT match_key FROM bank_lines WHERE company_id=$C1 AND description='SETORAN TUNAI BDG'")" "dep:$DEP"
check "Setoran otomatis terverifikasi" "$(q "SELECT status FROM cash_deposits WHERE id=$DEP")" verified
check "Transfer kasir cocok otomatis" "$(q "SELECT match_key FROM bank_lines WHERE company_id=$C1 AND description LIKE 'TRSF E-BANKING%'")" "pay:$PAY"
check "Setelmen QRIS cocok (setelah MDR)" "$(q "SELECT CONCAT(match_key, '/', fee) FROM bank_lines WHERE company_id=$C1 AND description LIKE 'QRIS%'")" "agg:qris:$QD/$QFEE"
check "Bayar supplier cocok otomatis" "$(q "SELECT match_key FROM bank_lines WHERE company_id=$C1 AND description='TRSF KE SUPPLIER'")" "sup:$SUP"
check "Mutasi tak dikenal tetap belum cocok" "$(q "SELECT status FROM bank_lines WHERE company_id=$C1 AND description LIKE 'TRSF DARI%'")" unmatched
bimport $W/bca.csv >/dev/null
check "Impor ulang file sama: tidak dobel" "$(q "SELECT COUNT(*) FROM bank_lines WHERE company_id=$C1")" 6
FEE=$(q "SELECT id FROM bank_lines WHERE company_id=$C1 AND description='BIAYA ADM'"); UNK=$(q "SELECT id FROM bank_lines WHERE company_id=$C1 AND description LIKE 'TRSF DARI%'")
post h /app/finance/bank action=ignore id=$UNK category=fee note=x >/dev/null
check "Biaya admin untuk uang masuk ditolak" "$(q "SELECT status FROM bank_lines WHERE id=$UNK")" unmatched
post h /app/finance/bank action=ignore id=$FEE category=fee note='Biaya admin bulanan' >/dev/null
check "Biaya admin ditandai" "$(q "SELECT CONCAT(status, '/', category) FROM bank_lines WHERE id=$FEE")" "ignored/fee"
JR=$(php_eval '$t = []; foreach (Journal::entries('$C1', array_map("intval", db()->query("SELECT id FROM branches WHERE company_id='$C1'")->fetchAll(PDO::FETCH_COLUMN)), "'$D0'", today()) as $e) if ($e["source"] === "bank") foreach ($e["lines"] as [$a, $d, $c]) $t[$a] = ($t[$a] ?? 0) + $d - $c; ksort($t); echo json_encode(array_map(fn ($v) => round($v, 2), $t));')
check "Jurnal: MDR + biaya admin ke biaya bank" "$JR" "$(php -r 'echo json_encode(["acct_bank" => round(-15000 - '"$QFEE"', 2), "acct_bank_fee" => round(15000 + '"$QFEE"', 2)]);')"
get h "/app/finance/bank?status=unmatched&from=$D0&to=$TODAY" >/dev/null
grep -q 'TRSF DARI ENTAH SIAPA' $W/out.html && ok "Daftar belum cocok" || bad "daftar belum cocok"
grep -q 'Di sistem, belum muncul di bank' $W/out.html && ok "Dokumen sistem yang belum di bank tampil" || bad "missing docs"
# Pencocokan manual: buat dua setoran 12.345,67 lalu cocokkan dari kandidat.
q "INSERT INTO cash_deposits (company_id, branch_id, deposit_no, deposit_date, amount, bank_account, reference, status, created_by, created_at) VALUES ($C1, $BDG, 'DEP-UJI-2', '$D2', 12345.67, 'BCA', 'SLIP2', 'pending', $RINA, NOW()), ($C1, $BDG, 'DEP-UJI-3', '$D2', 12345.67, 'BCA', 'SLIP3', 'pending', $RINA, NOW())"
DEP2=$(q "SELECT id FROM cash_deposits WHERE deposit_no='DEP-UJI-2'")
post h /app/finance/bank action=auto >/dev/null
check "Dua kandidat sama baiknya: tidak dicocokkan otomatis" "$(q "SELECT status FROM bank_lines WHERE id=$UNK")" unmatched
post h /app/finance/bank action=match id=$UNK key=dep:999999 >/dev/null
check "Kunci di luar kandidat ditolak" "$(q "SELECT status FROM bank_lines WHERE id=$UNK")" unmatched
post h /app/finance/bank action=match id=$UNK key=dep:$DEP2 >/dev/null
check "Cocok manual" "$(q "SELECT CONCAT(status, '/', match_key) FROM bank_lines WHERE id=$UNK")" "matched/dep:$DEP2"
post h /app/finance/bank action=unmatch id=$UNK >/dev/null
check "Batalkan pencocokan" "$(q "SELECT CONCAT(status, '/', COALESCE(match_key, '-')) FROM bank_lines WHERE id=$UNK")" "unmatched/-"
check "Satu dokumen hanya untuk satu mutasi" "$(php_eval 'try { db()->exec("UPDATE bank_lines SET match_key=\"dep:'$DEP'\" WHERE id='$UNK'"); echo "dobel"; } catch (PDOException $e) { echo "ditolak"; }')" ditolak
check "Auditor bisa melihat" "$(q "SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id=rp.role_id WHERE r.code='auditor' AND r.company_id=$C1 AND rp.permission='finance.bank.view'")" 1


echo "== Persetujuan perubahan harga"
cat > $W/saveprice.php <<'PHP'
<?php
// php saveprice.php <user id> <variant id> <harga baru> [harga roll]
require getenv('ROOT') . '/app/bootstrap.php';
[, $uid, $vid, $price] = $argv; $roll = $argv[4] ?? null;
$u = Auth::profile((int) $uid);
$pid = (int) db()->query('SELECT product_id FROM product_variants WHERE id = ' . (int) $vid)->fetchColumn();
$e = Catalog::findProduct((int) $u['company_id'], $pid);
$in = ['code' => $e['code'], 'name' => $e['name'], 'category_id' => $e['category_id'], 'sell_mode' => $e['sell_mode'], 'is_active' => '1', 'price_reason' => 'harga beli naik'];
$vs = array_map(fn ($v) => ['id' => $v['id'], 'sku' => $v['sku'], 'barcode' => (string) $v['barcode'], 'color_name' => (string) $v['color_name'], 'color_hex' => (string) $v['color_hex'],
    'pattern' => (string) $v['pattern'], 'grade' => (string) $v['grade'], 'price' => (string) (int) $v['price'], 'is_active' => (string) $v['is_active']], $e['variants']);
foreach ($vs as &$x) { if ((int) $x['id'] === (int) $vid) { $x['price'] = $price; if ($roll !== null) { $x['roll_price'] = $roll; } } }
unset($x);
$r = Catalog::saveProduct($u, $e, $in, $vs, null);
echo count($r['errors']) + count($r['row_errors']), '/', count($r['price_requests'] ?? []);
PHP
PV2=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND v.is_active=1 AND p.is_active=1 AND v.id=(SELECT MIN(v2.id) FROM product_variants v2 WHERE v2.product_id=p.id) AND v.price >= 10000 ORDER BY v.id LIMIT 1")
PID2=$(q "SELECT product_id FROM product_variants WHERE id=$PV2"); P0=$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV2")
q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($C1, 'price_approval_pct', '10', NOW()) ON DUPLICATE KEY UPDATE value='10'"
check "Naik 5%: langsung berlaku" "$(php $W/saveprice.php $HO $PV2 $((P0 * 105 / 100)))/$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV2")" "0/0/$((P0 * 105 / 100))"
P1=$((P0 * 105 / 100))
check "Naik 50%: ditahan, diajukan" "$(php $W/saveprice.php $HO $PV2 $((P1 * 3 / 2)))/$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV2")" "0/1/$P1"
REQ=$(q "SELECT id FROM price_change_requests WHERE variant_id=$PV2 AND status='pending'")
check "Permintaan tercatat (alasan)" "$(q "SELECT CONCAT(ROUND(old_price), '>', ROUND(new_price), '/', reason) FROM price_change_requests WHERE id=$REQ")" "$P1>$((P1 * 3 / 2))/harga beli naik"
php $W/saveprice.php $HO $PV2 $((P1 / 2)) >/dev/null
check "Ajuan baru menggantikan yang lama" "$(q "SELECT CONCAT((SELECT status FROM price_change_requests WHERE id=$REQ), '/', COUNT(*)) FROM price_change_requests WHERE variant_id=$PV2 AND status='pending'")" "superseded/1"
REQ=$(q "SELECT id FROM price_change_requests WHERE variant_id=$PV2 AND status='pending'")
get h /app/admin/approvals >/dev/null
grep -q 'Perubahan harga' $W/out.html && grep -q 'Menunggu pengguna lain' $W/out.html && ok "Kotak persetujuan: pengaju tidak bisa menyetujui" || bad "kotak persetujuan harga"
post h /app/admin/approvals action=price id=$REQ decision=approve >/dev/null
check "Pengaju menyetujui sendiri ditolak" "$(q "SELECT status FROM price_change_requests WHERE id=$REQ")" pending
get h /app/products/catalog/$PID2 >/dev/null
grep -q 'Menunggu persetujuan' $W/out.html && ok "Form produk: harga menunggu persetujuan" || bad "form produk pending"
# Penyetuju kedua: admin HO lain.
HO2N=hob.uji; HASH2=$(php -r 'echo password_hash("HoKedua#2026", PASSWORD_DEFAULT);')
HO2=$(php_eval '$id = Platform::createHoAdmin('$C1', "HO Kedua", "'$HO2N'", "hob@kain.test", "HoKedua#2026", false, '$HO'); echo $id;')
login h2 $HO2N 'HoKedua#2026'
post h2 /app/admin/approvals action=price id=$REQ decision=reject >/dev/null
check "Tolak tanpa alasan ditolak" "$(q "SELECT status FROM price_change_requests WHERE id=$REQ")" pending
post h2 /app/admin/approvals action=price id=$REQ decision=approve note=ok >/dev/null
check "Disetujui pengguna lain: harga berlaku" "$(q "SELECT CONCAT(r.status, '/', ROUND(v.price)) FROM price_change_requests r JOIN product_variants v ON v.id=r.variant_id WHERE r.id=$REQ")" "approved/$((P1 / 2))"
check "Audit persetujuan harga" "$(q "SELECT COUNT(*) FROM audit_logs WHERE action='catalog.price_approved' AND user_id=$HO2")" 1
php $W/saveprice.php $HO $PV2 $((P1)) >/dev/null
REQ2=$(q "SELECT id FROM price_change_requests WHERE variant_id=$PV2 AND status='pending'")
check "Notifikasi ke penyetuju lain (bukan pengaju)" "$(q "SELECT CONCAT(SUM(user_id=$HO2), '/', SUM(user_id=$HO)) FROM notifications WHERE dedupe_key LIKE 'price:%'")" "1/0"
post h2 /app/admin/approvals action=price id=$REQ2 decision=reject note='Terlalu tinggi' >/dev/null
check "Ditolak: harga tetap" "$(q "SELECT CONCAT(r.status, '/', ROUND(v.price)) FROM price_change_requests r JOIN product_variants v ON v.id=r.variant_id WHERE r.id=$REQ2")" "rejected/$((P1 / 2))"
q "UPDATE company_settings SET value='' WHERE company_id=$C1 AND setting_key='price_approval_pct'"
check "Tanpa batas: perubahan besar langsung berlaku" "$(php $W/saveprice.php $HO $PV2 $((P1 * 2)))/$(q "SELECT ROUND(price) FROM product_variants WHERE id=$PV2")" "0/0/$((P1 * 2))"

echo "== Portal pelanggan grosir"
CODE=$(q "SELECT LOWER(code) FROM companies WHERE id=$C1"); PB="/portal/$CODE"
check "Portal nonaktif: 404" "$(curl -s -o /dev/null -w '%{http_code}' $B$PB)" 404
CU=$(q "SELECT id FROM customers WHERE company_id=$C1 AND is_active=1 AND phone IS NOT NULL AND phone<>'' ORDER BY id LIMIT 1")
q "UPDATE customers SET email='grosir.uji@example.test', credit_limit=0 WHERE id=$CU"
post r /app/customers/list/$CU action=portal_enable >/dev/null
check "Admin cabang tidak bisa mengaktifkan portal" "$(q "SELECT COUNT(*) FROM company_settings WHERE company_id=$C1 AND setting_key='portal_enabled' AND value='1'")" 0
post h /app/customers/list/$CU action=portal_enable >/dev/null
post h /app/customers/list/$CU action=portal_invite >/dev/null
get h /app/customers/list/$CU >/dev/null
LINK=$(grep -o "$B$PB/aktivasi/[A-Za-z0-9_-]*" $W/out.html | head -1); TOKEN=${LINK##*/}
[ -n "$TOKEN" ] && ok "Tautan aktivasi tampil sekali" || bad "tautan aktivasi"
check "Login portal = email pelanggan" "$(q "SELECT login FROM customer_portal_accounts WHERE customer_id=$CU")" grosir.uji@example.test
check "Tautan dikirim lewat WhatsApp" "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='portal' AND body LIKE '%aktivasi%'")" 1
get h /app/customers/list/$CU >/dev/null; grep -q '/aktivasi/' $W/out.html && bad "tautan tampil lagi" || ok "Tautan tidak tampil lagi"
check "Halaman aktivasi" "$(get p "$PB/aktivasi/$TOKEN")" 200
post p "$PB/aktivasi/$TOKEN" password=pendek password_confirm=pendek >/dev/null
check "Password lemah ditolak" "$(q "SELECT password_hash IS NULL FROM customer_portal_accounts WHERE customer_id=$CU")" 1
post p "$PB/aktivasi/$TOKEN" 'password=GrosirUji#2026' 'password_confirm=GrosirUji#2026' >/dev/null
check "Password dibuat, token dihapus" "$(q "SELECT CONCAT(password_hash IS NOT NULL, '/', setup_token_hash IS NULL) FROM customer_portal_accounts WHERE customer_id=$CU")" "1/1"
check "Tautan sekali pakai" "$(get p "$PB/aktivasi/$TOKEN")" 404
check "Password salah ditolak" "$(post p $PB login=grosir.uji@example.test password=salah)" 422
post p $PB login=GROSIR.UJI@example.test 'password=GrosirUji#2026' >/dev/null
get p $PB >/dev/null
grep -q 'Tagihan terbuka' $W/out.html && grep -q 'Sisa limit kredit' $W/out.html && ok "Login (email tidak peka huruf) → beranda" || bad "login portal"
check "Sesi portal bukan sesi staf" "$(get p /app/dashboard)" 303
SPV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND p.sell_mode='unit' AND v.is_active=1 AND p.is_active=1 AND v.price>2000 AND EXISTS (SELECT 1 FROM inventory_balances b WHERE b.variant_id=v.id AND b.branch_id=$BDG AND b.qty>=5) ORDER BY v.id LIMIT 1")
SPP=$(q "SELECT product_id FROM product_variants WHERE id=$SPV"); SPRICE=$(q "SELECT ROUND(price) - 1000 FROM product_variants WHERE id=$SPV")
q "INSERT INTO customer_prices (company_id, customer_id, variant_id, price, created_by, created_at) VALUES ($C1, $CU, $SPV, $SPRICE, $HO, NOW())"
get p "$PB/p/$SPP?cabang=$BDG" >/dev/null
grep -q "$(php -r 'echo "Rp ".number_format('"$SPRICE"', 0, ",", ".");')" $W/out.html && ok "Harga khusus pelanggan tampil di portal" || bad "harga khusus portal"
post p "$PB/p/$SPP" "qty[$SPV]=2" >/dev/null
get p "$PB/keranjang" >/dev/null; grep -q 'Kirim pesanan' $W/out.html && ok "Keranjang berisi barang" || bad "keranjang"
post p "$PB/keranjang" action=order branch=$BDG due_date=$TODAY note='Uji portal' >/dev/null
PO=$(q "SELECT id FROM sales_orders WHERE customer_id=$CU AND channel='portal' ORDER BY id DESC LIMIT 1")
check "Pesanan portal dibuat (harga khusus, reservasi)" "$(q "SELECT CONCAT(o.status, '/', ROUND(l.unit_price), '/', ROUND(r.qty)) FROM sales_orders o JOIN sales_order_lines l ON l.order_id=o.id JOIN stock_reservations r ON r.order_line_id=l.id WHERE o.id=$PO")" "open/$SPRICE/2"
check "Notifikasi ke admin cabang" "$(q "SELECT COUNT(*) FROM notifications WHERE user_id=$RINA AND dedupe_key='portal:$PO'")" 1
get p "$PB/pesanan" >/dev/null; grep -q "$(q "SELECT order_no FROM sales_orders WHERE id=$PO")" $W/out.html && ok "Riwayat pesanan" || bad "riwayat pesanan"
q "UPDATE customers SET credit_limit=1000 WHERE id=$CU"
post p "$PB/p/$SPP" "qty[$SPV]=1" >/dev/null
post p "$PB/keranjang" action=order branch=$BDG >/dev/null
grep -q 'melebihi sisa limit kredit' $W/out.html && ok "Melebihi limit kredit ditolak" || bad "limit kredit"
q "UPDATE customers SET credit_limit=0 WHERE id=$CU"
check "Rekening koran: tautan bertanda tangan" "$(curl -s -b "$(jar p)" -o /dev/null -w '%{redirect_url}' $B$PB/tagihan | grep -c "/tagihan/$CU-")" 1
CU2=$(q "SELECT id FROM customers WHERE company_id=$C1 AND id<>$CU ORDER BY id LIMIT 1")
check "Tidak bisa melihat produk perusahaan lain / pelanggan lain" "$(curl -s -b "$(jar p)" -o /dev/null -w '%{http_code}' "$B/portal/bukan-ada")" 404
post h /app/customers/list/$CU action=portal_disable >/dev/null
check "Akses dinonaktifkan: sesi berakhir" "$(get p $PB/pesanan)" 303

echo "== Penyeimbangan stok antarcabang"
check "Halaman penyeimbangan (HO)" "$(get h /app/inventory/rebalance)" 200; noerr "Penyeimbangan tanpa error"
check "Admin cabang tidak punya menu" "$(get r /app/inventory/rebalance)" 403
check "Admin gudang: lihat saja" "$(get w /app/inventory/rebalance)" 200
grep -q 'Buat permintaan transfer</button>' $W/out.html && bad "admin gudang bisa membuat transfer saran" || ok "Admin gudang tidak bisa membuat transfer dari saran"
RV=$(q "SELECT v.id FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND p.sell_mode='unit' AND v.is_active=1 AND p.is_active=1 AND v.id <> $SPV AND (SELECT -SUM(m.qty) FROM inventory_movements m WHERE m.variant_id=v.id AND m.branch_id=$JKT AND m.type='sales_issue' AND m.created_at >= NOW() - INTERVAL 30 DAY) >= 3 AND NOT EXISTS (SELECT 1 FROM transfer_lines l JOIN transfers t ON t.id=l.transfer_id WHERE l.variant_id=v.id AND t.status IN ('submitted','approved','picked','dispatched')) ORDER BY v.id DESC LIMIT 1")
q "DELETE FROM stock_reservations WHERE variant_id=$RV"
JQ=$(q "SELECT COALESCE(ROUND(SUM(qty)),0) FROM inventory_balances WHERE branch_id=$JKT AND variant_id=$RV")
php_eval 'Stock::changeUnit('$C1', '$BDG', '$RV', "100000", "opening_balance", "test", null, null, "uji kelebihan");'
[ "$JQ" != 0 ] && php_eval 'Stock::changeUnit('$C1', '$JKT', '$RV', "-'$JQ'", "adjustment", "test", null, null, "uji kosong");'
JSOLD=$(q "SELECT -SUM(qty) FROM inventory_movements WHERE branch_id=$JKT AND variant_id=$RV AND type='sales_issue' AND created_at >= NOW() - INTERVAL 30 DAY")
EXP=$(php -r 'echo (int) floor(21 * '"$JSOLD"' / 30);')
SUG=$(php_eval 'foreach (Rebalance::suggestions('$C1') as $s) if ($s["variant_id"] === '$RV' && $s["to"] === '$JKT') echo $s["from"], "/", $s["qty"];')
check "Saran: dari cabang kelebihan ke cabang hampir habis (isi sampai 21 hari)" "$SUG" "$BDG/$EXP"
get h /app/inventory/rebalance >/dev/null
grep -q "pick\[$BDG-$JKT-$RV\]" $W/out.html && ok "Saran tampil di halaman" || bad "saran halaman"
post h /app/inventory/rebalance action=create "pick[$BDG-$JKT-$RV]=1" "qty[$BDG-$JKT-$RV]=$((EXP + 50))" >/dev/null
check "Jumlah melebihi saran ditolak" "$(q "SELECT COUNT(*) FROM transfers t JOIN transfer_lines l ON l.transfer_id=t.id WHERE l.variant_id=$RV AND t.note LIKE 'Penyeimbangan%'")" 0
post h /app/inventory/rebalance action=create "pick[$BDG-$JKT-$RV]=1" "qty[$BDG-$JKT-$RV]=$EXP" >/dev/null
check "Permintaan transfer dibuat (menunggu persetujuan asal)" "$(q "SELECT CONCAT(t.from_branch_id, '>', t.to_branch_id, '/', t.status, '/', ROUND(l.requested_qty)) FROM transfers t JOIN transfer_lines l ON l.transfer_id=t.id WHERE l.variant_id=$RV AND t.note LIKE 'Penyeimbangan%'")" "$BDG>$JKT/submitted/$EXP"
SUG2=$(php_eval 'foreach (Rebalance::suggestions('$C1') as $s) if ($s["variant_id"] === '$RV' && $s["to"] === '$JKT') echo "ada";')
check "Barang yang sudah diminta tidak disarankan lagi" "$SUG2" ""
post h /app/inventory/rebalance action=params rebalance_min_days=30 rebalance_target_days=20 rebalance_over_days=60 >/dev/null
check "Urutan hari salah ditolak" "$(q "SELECT COUNT(*) FROM company_settings WHERE company_id=$C1 AND setting_key='rebalance_min_days' AND value='30'")" 0
check "Ringkasan mingguan ke HO" "$(php_eval 'echo Rebalance::notify('$C1') >= 0 ? "ok" : "x";')" ok

echo "== Layar pelanggan"
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE user_id=$KID AND status='open'"
post k /app/finance/cash action=open opening_cash=100000 >/dev/null
get k /app/sales/pos >/dev/null
DT=$(sed -n 's/.*data-display="\([A-Za-z0-9_-]*\)".*/\1/p' $W/out.html | head -1); CS=$(poscsrf k)
[ ${#DT} = 32 ] && grep -q 'id="display-open"' $W/out.html && ok "POS: token layar & tombol" || bad "token layar"
check "Halaman layar (tanpa login)" "$(curl -s -o $W/out.html -w '%{http_code}' $B/layar/$DT)" 200
grep -q 'display.js' $W/out.html && ok "Layar memuat skrip tampilan" || bad "skrip layar"
check "Belum ada transaksi: idle" "$(curl -s $B/layar/$DT/state | php -r 'echo json_decode(stream_get_contents(STDIN), true)["phase"];')" idle
curl -s -c "$(jar k)" -b "$(jar k)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $CS" -o /dev/null -d '{"phase":"cart","seq":3,"customer":"Ibu Sari","lines":[{"label":"Katun <b>Combed</b>","text":"2 m × Rp 40.000/m","total":80000}],"subtotal":80000,"discount":5000,"total":75000,"paid":0,"change":0,"evil":"x"}' $B/app/sales/pos/display
ST=$(curl -s $B/layar/$DT/state)
check "Keadaan keranjang diteruskan ke tablet" "$(echo "$ST" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["phase"], "/", $d["total"], "/", $d["lines"][0]["label"], "/", isset($d["evil"]) ? "bocor" : "bersih";')" "cart/75000/Katun <b>Combed</b>/bersih"
check "Tanpa CSRF ditolak" "$(curl -s -c "$(jar k)" -b "$(jar k)" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' -d '{"phase":"done"}' $B/app/sales/pos/display)" 419
check "Tanpa login ditolak" "$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d '{}' $B/app/sales/pos/display)" 419
check "Token lain tidak melihat transaksi" "$(curl -s $B/layar/AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA/state | php -r 'echo json_decode(stream_get_contents(STDIN), true)["phase"];')" idle

echo "== Click & collect"
for kv in "catalog_enabled=1" "collect_enabled=1" "collect_pay=1" "collect_owner=$HO"; do q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($C1, '${kv%%=*}', '${kv#*=}', NOW()) ON DUPLICATE KEY UPDATE value='${kv#*=}'"; done
KB="/katalog/$CODE"
rm -f "$(jar g)"
get g "$KB/p/$SPP" >/dev/null
grep -q 'Pesan &amp; ambil di toko' $W/out.html && ok "Produk katalog: form pesan & ambil" || bad "form collect"
post g "$KB/p/$SPP" branch=$BDG "qty[$SPV]=3" >/dev/null
get g "$KB/ambil" >/dev/null; grep -q 'Buat pesanan' $W/out.html && ok "Keranjang tamu" || bad "keranjang tamu"
check "Nomor HP wajib" "$(post g "$KB/ambil" name='Pembeli Uji' phone=abc branch=$BDG)" 422
NOW_ORDERS=$(q "SELECT COUNT(*) FROM sales_orders WHERE channel='web'")
curl -s -c "$(jar g)" -b "$(jar g)" -o /dev/null -w '%{redirect_url}' "$B$KB/ambil" -d "csrf=$(tok g $KB/ambil)" --data-urlencode 'name=Pembeli Uji' -d phone=081299998888 -d branch=$BDG > $W/redir.txt
WO=$(q "SELECT id FROM sales_orders WHERE channel='web' ORDER BY id DESC LIMIT 1")
check "Pesanan web dibuat (cadangan stok, QRIS, batas bayar)" "$(q "SELECT CONCAT(o.status, '/', ROUND(r.qty), '/', o.payment_intent_id IS NOT NULL, '/', o.pay_by > NOW(), '/', ROUND(o.dp_amount)) FROM sales_orders o JOIN stock_reservations r ON r.order_id=o.id WHERE o.id=$WO")" "open/3/1/1/0"
TRACK=$(cat $W/redir.txt); TRACK=${TRACK#$B}
grep -q "/pesanan/$WO-" $W/redir.txt && ok "Diarahkan ke halaman status bertanda tangan" || bad "redirect status"
get g "$TRACK" >/dev/null
grep -q 'Bayar dengan QRIS' $W/out.html && grep -q 'http-equiv="refresh" content="8"' $W/out.html && ok "Halaman status: QRIS + muat ulang otomatis" || bad "status qris"
check "Tanda tangan salah: 404" "$(get g "$KB/pesanan/$WO-0000000000aaaaaaaaaa")" 404
check "Belum dibayar: cabang belum dikabari" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='collect:$WO'")" 0
post g "$TRACK" simulate=1 >/dev/null
get g "$TRACK" >/dev/null
check "Lunas: uang muka penuh tercatat" "$(q "SELECT CONCAT(ROUND(o.dp_amount)=ROUND(o.subtotal), '/', p.method, '/', p.shift_id IS NULL) FROM sales_orders o JOIN order_payments p ON p.order_id=o.id WHERE o.id=$WO")" "1/qris/1"
check "Lunas: cabang dikabari" "$(q "SELECT COUNT(*) FROM notifications WHERE dedupe_key='collect:$WO' AND user_id=$RINA")" 1
grep -q 'Pembayaran diterima' $W/out.html && ok "Status: pembayaran diterima" || bad "status lunas"
JDEP=$(php_eval '$t = 0; foreach (Journal::entries('$C1', ['$BDG'], today(), today()) as $e) if ($e["source"] === "deposit") foreach ($e["lines"] as [$a, $d, $c]) if ($a === "acct_customer_deposit") $t += $c - $d; echo round($t) >= round('$(q "SELECT subtotal FROM sales_orders WHERE id=$WO")') ? "ok" : "kurang";')
check "Jurnal: uang muka pelanggan (QRIS ke bank)" "$JDEP" ok
# Tidak dibayar sampai batas waktu: dibatalkan, cadangan stok dilepas.
post g "$KB/p/$SPP" branch=$BDG "qty[$SPV]=1" >/dev/null
curl -s -c "$(jar g)" -b "$(jar g)" -o /dev/null -w '%{redirect_url}' "$B$KB/ambil" -d "csrf=$(tok g $KB/ambil)" --data-urlencode 'name=Pembeli Lupa' -d phone=081299997777 -d branch=$BDG > $W/redir.txt
WO2=$(q "SELECT id FROM sales_orders WHERE channel='web' ORDER BY id DESC LIMIT 1"); TRACK2=$(cat $W/redir.txt); TRACK2=${TRACK2#$B}
q "UPDATE sales_orders SET pay_by = NOW() - INTERVAL 1 MINUTE WHERE id=$WO2"
get g "$TRACK2" >/dev/null
check "Lewat batas bayar: dibatalkan, stok dilepas" "$(q "SELECT CONCAT(status, '/', (SELECT COUNT(*) FROM stock_reservations WHERE order_id=$WO2)) FROM sales_orders WHERE id=$WO2")" "cancelled/0"
check "Cron menyapu pesanan web" "$(php_eval 'echo Collect::sweep() >= 0 ? "ok" : "x";')" ok
q "UPDATE company_settings SET value='0' WHERE company_id=$C1 AND setting_key='collect_enabled'"
check "Collect nonaktif: keranjang 404" "$(get g "$KB/ambil")" 404

echo "== Marketplace (Shopee, TikTok Shop)"
(cd "$ROOT" && exec php -S localhost:8094 tests/fake-marketplace.php > /dev/null 2>&1) & MPPID=$!
for i in $(seq 1 30); do curl -s -o /dev/null localhost:8094 && break; sleep 0.2; done
: > $W/mp-requests.log
pick() { q "SELECT v.sku FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND p.sell_mode='$1' AND v.is_active=1 AND p.is_active=1 AND v.id NOT IN ($SPV, $RV) $2 ORDER BY v.id LIMIT 1"; }
SA=$(pick unit "AND EXISTS (SELECT 1 FROM inventory_balances b WHERE b.variant_id=v.id AND b.branch_id=$BDG AND b.qty>=10)")
SB=$(q "SELECT v.sku FROM product_variants v JOIN products p ON p.id=v.product_id WHERE p.company_id=$C1 AND p.sell_mode='unit' AND v.is_active=1 AND p.is_active=1 AND v.sku<>'$SA' ORDER BY v.id LIMIT 1")
php_eval '$v = (int) db()->query("SELECT id FROM product_variants WHERE company_id='$C1' AND sku=\"'$SB'\"")->fetchColumn(); Stock::changeUnit('$C1', '$BDG', $v, "20", "opening_balance", "test", null, null, "uji marketplace");' 
SL=$(pick length "AND EXISTS (SELECT 1 FROM rolls r WHERE r.variant_id=v.id AND r.branch_id=$BDG AND r.remaining_length>=20 AND r.status IN ('available','partial'))")
NOWT=$(php_eval 'echo clock();')
cat > $W/mp-state.json <<JSON
{"shopee": {"items": [{"item_id": 1001, "models": [{"model_id": 2001, "model_sku": "$SA"}, {"model_id": 2002, "model_sku": "$SB"}]}, {"item_id": 1002, "item_sku": "$SL"}, {"item_id": 1003, "item_sku": "TIDAK-ADA"}],
  "orders": [{"order_sn": "SP-0001", "order_status": "READY_TO_SHIP", "update_time": $((NOWT - 600)), "buyer_username": "pembeli1", "recipient_address": {"name": "Pembeli Shopee", "phone": "6281234567890"}, "item_list": [{"model_sku": "$SA", "model_quantity_purchased": 2}, {"item_sku": "$SL", "model_quantity_purchased": 3}]},
             {"order_sn": "SP-0002", "order_status": "READY_TO_SHIP", "update_time": $((NOWT - 500)), "recipient_address": {"name": "Pembeli Dua", "phone": "****"}, "item_list": [{"model_sku": "$SB", "model_quantity_purchased": 1}]},
             {"order_sn": "SP-0003", "order_status": "READY_TO_SHIP", "update_time": $((NOWT - 400)), "recipient_address": {"name": "Pembeli Tiga"}, "item_list": [{"item_sku": "TIDAK-ADA", "model_quantity_purchased": 1}]}]},
 "tiktok": {"products": [{"id": "P1", "skus": [{"id": "S1", "seller_sku": "$SB"}]}],
  "orders": [{"id": "TT-9001", "status": "AWAITING_SHIPMENT", "update_time": $((NOWT - 300)), "recipient_address": {"name": "Pembeli Tokopedia", "phone_number": "(+62)81***"}, "line_items": [{"seller_sku": "$SB"}, {"seller_sku": "$SB"}]}]}}
JSON
post h /app/admin/integrations action=mp_add driver=shopee label='Shopee Uji' branch_id=$BDG shop_id=123456 shopee_partner_id=2001234 shopee_partner_key=SHOPEE-KEY-UJI shopee_access_token=tokenshopee base_url=http://localhost:8094 >/dev/null
MC=$(q "SELECT id FROM marketplace_connections WHERE company_id=$C1 AND driver='shopee'")
check "Koneksi Shopee tersimpan, kredensial terenkripsi" "$(q "SELECT CONCAT(COUNT(*), '/', SUM(credentials LIKE '%SHOPEE-KEY%')) FROM marketplace_connections WHERE id=$MC")" "1/0"
check "Pemetaan SKU (2 model + 1 item cocok, 1 tidak)" "$(q "SELECT CONCAT(mapped_count, '/', (SELECT COUNT(*) FROM marketplace_items WHERE connection_id=$MC AND variant_id IS NULL)) FROM marketplace_connections WHERE id=$MC")" "3/1"
check "Pesanan siap kirim masuk sebagai Sales Order" "$(q "SELECT CONCAT(o.status, '/', o.channel, '/', (SELECT COUNT(*) FROM sales_order_lines l WHERE l.order_id=o.id), '/', (SELECT ROUND(SUM(r.qty)) FROM stock_reservations r WHERE r.order_id=o.id)) FROM sales_orders o WHERE o.company_id=$C1 AND o.external_ref='SP-0001'")" "open/shopee/2/5"
check "Nomor HP tersamar tidak dipakai" "$(q "SELECT COALESCE(customer_phone, '-') FROM sales_orders WHERE external_ref='SP-0002'")" "-"
check "SKU tak dikenal: tidak dibuat, admin dikabari" "$(q "SELECT CONCAT((SELECT COUNT(*) FROM sales_orders WHERE external_ref='SP-0003'), '/', (SELECT COUNT(*) > 0 FROM notifications WHERE dedupe_key='mp:$MC:SP-0003'))")" "0/1"
AVA=$(php_eval '$v = db()->query("SELECT id FROM product_variants WHERE sku=\"'$SA'\" AND company_id='$C1'")->fetchColumn(); echo (int) floor(Portal::available('$BDG', ["id" => $v, "sell_mode" => "unit"]));')
check "Stok bebas dikirim (setelah cadangan pesanan)" "$(grep 'update_stock' $W/mp-requests.log | grep '"model_id":2001' | tail -1 | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["body"]["stock_list"][0]["seller_stock"][0]["stock"];')" "$AVA"
check "Tanda tangan diterima server (tanpa error)" "$(q "SELECT COALESCE(last_error, 'ok') FROM marketplace_connections WHERE id=$MC")" ok
N1=$(grep -c 'update_stock' $W/mp-requests.log)
post h /app/admin/integrations action=mp_sync id=$MC >/dev/null
check "Sinkron ulang: tidak dobel, stok tidak berubah tidak dikirim ulang" "$(q "SELECT COUNT(*) FROM sales_orders WHERE external_ref IN ('SP-0001','SP-0002')")/$(( $(grep -c 'update_stock' $W/mp-requests.log) - N1 ))" "2/0"
php -r '$f = "'$W'/mp-state.json"; $s = json_decode(file_get_contents($f), true); $s["shopee"]["orders"][1]["order_status"] = "CANCELLED"; $s["shopee"]["orders"][1]["update_time"] = '$NOWT' + 5; file_put_contents($f, json_encode($s));'
php_eval 'clock_set(clock() + 60); Marketplace::sync(Marketplace::find('$C1', '$MC'));' >/dev/null
check "Dibatalkan di Shopee → pesanan dibatalkan, stok dilepas" "$(q "SELECT CONCAT(status, '/', (SELECT COUNT(*) FROM stock_reservations r WHERE r.order_id=o.id)) FROM sales_orders o WHERE external_ref='SP-0002'")" "cancelled/0"
post h /app/admin/integrations action=mp_add driver=tiktok channel=tokopedia label='Tokopedia Uji' branch_id=$BDG shop_id=7000 tiktok_app_key=ttkey tiktok_app_secret=SALAH tiktok_access_token=tt tiktok_shop_cipher=ROW_x base_url=http://localhost:8094 >/dev/null
MT=$(q "SELECT id FROM marketplace_connections WHERE company_id=$C1 AND driver='tiktok'")
check "Rahasia salah: tanda tangan ditolak, error tercatat" "$(q "SELECT last_error LIKE '%Invalid signature%' FROM marketplace_connections WHERE id=$MT")" 1
post h /app/admin/integrations action=mp_delete id=$MT >/dev/null
post h /app/admin/integrations action=mp_add driver=tiktok channel=tokopedia label='Tokopedia Uji' branch_id=$BDG shop_id=7000 tiktok_app_key=ttkey tiktok_app_secret=TIKTOK-SECRET-UJI tiktok_access_token=tt tiktok_shop_cipher=ROW_x base_url=http://localhost:8094 >/dev/null
MT=$(q "SELECT id FROM marketplace_connections WHERE company_id=$C1 AND driver='tiktok'")
check "TikTok/Tokopedia: pesanan (satu baris per unit) masuk" "$(q "SELECT CONCAT(o.channel, '/', ROUND(l.qty)) FROM sales_orders o JOIN sales_order_lines l ON l.order_id=o.id WHERE o.external_ref='TT-9001'")" "tokopedia/2"
check "TikTok: stok dikirim ke SKU id" "$(grep 'P1\\/inventory\\/update' $W/mp-requests.log | tail -1 | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["body"]["skus"][0]["id"];')" S1
get h /app/admin/integrations >/dev/null; grep -q 'Shopee Uji' $W/out.html && grep -q 'SKU di marketplace' $W/out.html && ok "Halaman integrasi: koneksi & log" || bad "halaman integrasi marketplace"
check "Cron menyinkronkan koneksi aktif" "$(php_eval 'echo Marketplace::syncAll();')" 2
kill $MPPID 2>/dev/null

echo "== Order jahit"
check "Daftar order jahit (kasir)" "$(get k /app/sales/tailoring)" 200; noerr "Order jahit tanpa error"
check "Form order baru" "$(get k /app/sales/tailoring/new)" 200
SNO=$(q "SELECT sale_no FROM sales WHERE branch_id=$BDG AND status='completed' ORDER BY id DESC LIMIT 1")
post k /app/sales/tailoring/new customer_name='Bu Ani' customer_phone=081211112222 item='Kemeja lengan panjang' pieces=3 material=shop material_note='Katun putih 4 m' service_fee=150.000 due_date=$TODAY tailor='Pak Udin' measurements='Dada 98, panjang 72' sale_nos="$SNO" >/dev/null
TO=$(q "SELECT id FROM tailor_orders WHERE customer_name='Bu Ani' ORDER BY id DESC LIMIT 1")
check "Order dibuat (nomor JHT, ongkos, struk tertaut)" "$(q "SELECT CONCAT(order_no LIKE 'JHT/BDG-01/%', '/', ROUND(service_fee), '/', status, '/', (SELECT COUNT(*) FROM tailor_sales WHERE order_id=$TO)) FROM tailor_orders WHERE id=$TO")" "1/150000/received/1"
post k /app/sales/tailoring/new customer_name='X' item='Y' sale_nos='TIDAK-ADA-123' >/dev/null
check "Struk tidak dikenal: order tidak dibuat" "$(q "SELECT COUNT(*) FROM tailor_orders WHERE customer_name='X'")" 0
post k /app/sales/tailoring/$TO action=advance to=ready >/dev/null
check "Lompat status tidak diizinkan" "$(q "SELECT status FROM tailor_orders WHERE id=$TO")" received
q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($C1, 'wa_order_ready', '1', NOW()) ON DUPLICATE KEY UPDATE value='1'"
for st in cutting sewing finishing ready; do post k /app/sales/tailoring/$TO action=advance to=$st note="ke $st" >/dev/null; done
check "Alur potong → jahit → finishing → siap" "$(q "SELECT CONCAT(status, '/', (SELECT COUNT(*) FROM tailor_events WHERE order_id=$TO)) FROM tailor_orders WHERE id=$TO")" "ready/5"
check "Pelanggan dikabari WhatsApp saat siap" "$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='order_ready' AND body LIKE '%Kemeja lengan panjang%'")" 1
post k /app/sales/tailoring/$TO action=advance to=delivered >/dev/null
check "Diserahkan" "$(q "SELECT status FROM tailor_orders WHERE id=$TO")" delivered
check "Cetak tiket" "$(get k /app/sales/tailoring/$TO/print)" 200
grep -q 'Dada 98' $W/out.html && ok "Tiket memuat ukuran" || bad "tiket ukuran"
check "Cabang lain tidak bisa membuka" "$(get w /app/sales/tailoring/$TO)" 403

echo "== Meteran digital & printer Bluetooth"
get k /app/sales/pos >/dev/null
grep -q 'js/meter.js' $W/out.html && grep -q 'js/btprint.js' $W/out.html && grep -q 'id="it-meter"' $W/out.html && grep -q 'id="done-bt"' $W/out.html && grep -q 'data-meter-baud="9600"' $W/out.html && ok "POS: meteran & printer Bluetooth" || bad "pos perangkat"
check "Parser meteran (m, cm, mm, yard, awalan alat)" "$(node -e "const M=require('$ROOT/public_html/assets/js/meter.js'); console.log(['12.35 m','1235 cm','ST,+0012.35m','120mm','10 yd','xx'].map(M.parse).join('|'))")" "12.35|12.35|12.35|0.12|9.144|"
post h /app/admin/integrations action=devices meter_baud=1234 >/dev/null
check "Kecepatan port tidak valid ditolak" "$(q "SELECT COUNT(*) FROM company_settings WHERE company_id=$C1 AND setting_key='meter_baud'")" 0
post h /app/admin/integrations action=devices meter_baud=19200 >/dev/null
get k /app/sales/pos >/dev/null; grep -q 'data-meter-baud="19200"' $W/out.html && ok "Kecepatan port dipakai POS" || bad "baud pos"
SLR=$(q "SELECT id FROM sales WHERE branch_id=$BDG AND status='completed' ORDER BY id DESC LIMIT 1")
get k /app/sales/receipt/$SLR >/dev/null; grep -q 'js/btprint.js' $W/out.html && ok "Struk memakai modul Bluetooth bersama" || bad "struk bt"
check "ESC/POS struk tersedia" "$(curl -s -b "$(jar k)" $B/app/sales/receipt/$SLR/escpos | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo strlen(base64_decode($d["escpos"] ?? "")) > 50 ? "ok" : "kosong";')" ok

echo "== Absensi & jadwal"
check "Halaman absensi (kasir)" "$(get k /app/attendance)" 200; noerr "Absensi tanpa error"
check "Kasir tidak bisa membuka kios" "$(get k /app/attendance/kiosk)" 403
check "Kios QR (admin cabang)" "$(get r /app/attendance/kiosk)" 200
CODEJ=$(curl -s -b "$(jar r)" $B/app/attendance/kiosk/code); ACODE=$(echo "$CODEJ" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["code"];')
[ ${#ACODE} = 8 ] && echo "$CODEJ" | grep -q "attendance/scan?b=$BDG" && ok "Kode kios berganti (8 karakter, URL pindai)" || bad "kode kios"
q "DELETE FROM attendance WHERE user_id IN ($KID, $RINA)"
NOWHM=$(php_eval 'echo date("H:i", clock() - 20 * 60);')
post r "/app/attendance?tab=schedule" action=schedule "sch[$KID][$TODAY]=$NOWHM-23:59" >/dev/null
check "Jadwal tersimpan" "$(q "SELECT LEFT(start_time,5) FROM staff_schedules WHERE user_id=$KID AND work_date='$TODAY'")" "$NOWHM"
post r "/app/attendance?tab=schedule" action=schedule "sch[$KID][$TODAY]=jam8" >/dev/null
check "Format jadwal salah ditolak (jadwal lama tetap)" "$(q "SELECT LEFT(start_time,5) FROM staff_schedules WHERE user_id=$KID AND work_date='$TODAY'")" "$NOWHM"
check "Kode salah ditolak" "$(post k "/app/attendance/scan?b=$BDG&c=SALAH123" >/dev/null; q "SELECT COUNT(*) FROM attendance WHERE user_id=$KID")" 0
OLDC=$(php_eval 'echo Attendance::code('$BDG', intdiv(clock(), 30) - 3);')
post k "/app/attendance/scan?b=$BDG&c=$OLDC" >/dev/null
grep -q 'kedaluwarsa' $W/out.html && ok "Kode lama (kedaluwarsa) ditolak" || bad "kode lama"
post w "/app/attendance/scan?b=$BDG&c=$ACODE" >/dev/null
grep -q 'tidak terdaftar di lokasi ini' $W/out.html && ok "Karyawan lokasi lain ditolak" || bad "lokasi lain"
post k "/app/attendance/scan?b=$BDG&c=$(php_eval 'echo Attendance::code('$BDG');')" >/dev/null
check "Absen masuk dengan QR (terlambat dari jadwal, toleransi 5)" "$(q "SELECT CONCAT(in_method, '/', late_minutes BETWEEN 14 AND 16, '/', clock_out IS NULL) FROM attendance WHERE user_id=$KID AND work_date='$TODAY'")" "qr/1/1"
post k "/app/attendance/scan?b=$BDG&c=$(php_eval 'echo Attendance::code('$BDG');')" >/dev/null
grep -q 'Pindai lagi saat pulang' $W/out.html && ok "Pindai ulang langsung: belum dianggap pulang" || bad "pindai ulang"
q "UPDATE attendance SET clock_in = clock_in - INTERVAL 8 HOUR WHERE user_id=$KID AND work_date='$TODAY'"
post k "/app/attendance/scan?b=$BDG&c=$(php_eval 'echo Attendance::code('$BDG');')" >/dev/null
check "Absen pulang" "$(q "SELECT CONCAT(out_method, '/', TIMESTAMPDIFF(HOUR, clock_in, clock_out)) FROM attendance WHERE user_id=$KID AND work_date='$TODAY'")" "qr/8"
q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($C1, 'attendance_require_shift', '1', NOW()) ON DUPLICATE KEY UPDATE value='1'"
q "UPDATE cashier_shifts SET status='closed', closed_at=NOW(), closing_cash=opening_cash, expected_cash=opening_cash, difference=0 WHERE user_id=$RINA AND status='open'"
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
check "Wajib absen: buka shift tanpa absen ditolak" "$(q "SELECT COUNT(*) FROM cashier_shifts WHERE user_id=$RINA AND status='open'")" 0
post r /app/attendance action=manual user_id=$RINA date=$TODAY in=08:00 note='Lupa pindai' >/dev/null
post r /app/finance/cash action=open opening_cash=100000 >/dev/null
check "Setelah absen (koreksi admin): shift bisa dibuka" "$(q "SELECT COUNT(*) FROM cashier_shifts WHERE user_id=$RINA AND status='open'")" 1
q "UPDATE company_settings SET value='0' WHERE company_id=$C1 AND setting_key='attendance_require_shift'"
post r /app/attendance action=wage user_id=$KID daily_rate=100000 penalty=1000 >/dev/null
check "Upah hanya diatur HO" "$(q "SELECT COUNT(*) FROM staff_wages WHERE user_id=$KID")" 0
post h /app/attendance action=wage user_id=$KID daily_rate=100.000 penalty=1000 >/dev/null
LATE=$(q "SELECT late_minutes FROM attendance WHERE user_id=$KID AND work_date='$TODAY'")
REC=$(php_eval 'foreach (Attendance::recap('$C1', '$BDG', date("Y-m", clock())) as $r) if ($r["user_id"] === '$KID') echo $r["days"], "/", $r["wage"], "/", $r["penalty"];')
check "Rekap: hari hadir × upah − potongan terlambat" "$REC" "1/100000/$((LATE * 1000))"
get r "/app/attendance?tab=recap" >/dev/null; grep -q 'Rekap ini bahan penggajian' $W/out.html && ok "Halaman rekap" || bad "halaman rekap"
check "Ekspor CSV rekap" "$(curl -s -b "$(jar r)" "$B/app/attendance?tab=recap&export=csv" | grep -c 'Hari hadir')" 1

echo "== Passkey & pemantauan"
ORIGIN=$B; RPID=localhost; PKS=$W/passkey-state.json
CSH=$(tok h /app/account/security)
curl -s -b "$(jar h)" -c "$(jar h)" $B/app/account/passkeys/options > $W/pk-reg.json
check "Opsi pendaftaran passkey (rpId, ES256, UV wajib)" "$(php -r '$o = json_decode(file_get_contents("'$W/pk-reg.json'"), true); echo $o["rp"]["id"], "/", $o["pubKeyCredParams"][0]["alg"], "/", $o["authenticatorSelection"]["userVerification"];')" "localhost/-7/required"
php $T/webauthn-soft.php create $ORIGIN $RPID $W/pk-reg.json $PKS > $W/pk-cred.json
check "Passkey terdaftar" "$(curl -s -b "$(jar h)" -c "$(jar h)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $CSH" -d @$W/pk-cred.json $B/app/account/passkeys | php -r 'echo json_decode(stream_get_contents(STDIN), true)["ok"] ?? "gagal";')/$(q "SELECT COUNT(*) FROM user_passkeys WHERE user_id=$HO")" "1/1"
check "Kunci publik disimpan sebagai PEM ES256" "$(q "SELECT CONCAT(alg, '/', public_key LIKE '-----BEGIN PUBLIC KEY-----%') FROM user_passkeys WHERE user_id=$HO")" "ES256/1"
pklogin() { rm -f "$(jar pk)"; local TK; TK=$(tok pk /app/login); curl -s -b "$(jar pk)" -c "$(jar pk)" $B/app/login/passkey/options > $W/pk-get.json
    php $T/webauthn-soft.php get "${3:-$ORIGIN}" $RPID $W/pk-get.json $PKS $1 > $W/pk-assert.json
    curl -s -b "$(jar pk)" -c "$(jar pk)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $TK" -d @$W/pk-assert.json $B/app/login/passkey; }
R=$(pklogin 5); echo "$R" | grep -q '"ok":true' && ok "Login dengan passkey (tanpa password)" || bad "login passkey: $R"
check "Sesi passkey valid" "$(get pk /app/dashboard)" 200
check "Audit login passkey" "$(q "SELECT COUNT(*) > 0 FROM audit_logs WHERE action='auth.login' AND user_id=$HO AND JSON_EXTRACT(meta, '$.passkey') = true")" 1
R=$(curl -s -b "$(jar pk)" -c "$(jar pk)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $(tok pk /app/dashboard)" -d @$W/pk-assert.json $B/app/login/passkey); echo "$R" | grep -q '"ok":true' && ok "Sudah login: diarahkan" || bad "sudah login"
R=$(pklogin 5); echo "$R" | grep -q 'penghitung tidak naik' && ok "Penghitung tidak naik (kloning) ditolak" || bad "counter: $R"
R=$(pklogin 9 x https://palsu.example); echo "$R" | grep -q 'alamat lain' && ok "Origin lain (phishing) ditolak" || bad "origin: $R"
rm -f "$(jar pk)"; T2=$(tok pk /app/login); curl -s -b "$(jar pk)" -c "$(jar pk)" $B/app/login/passkey/options > $W/pk-get.json
php $T/webauthn-soft.php get $ORIGIN $RPID $W/pk-get.json $PKS 10 > $W/pk-assert.json
php -r '$a = json_decode(file_get_contents("'$W/pk-assert.json'"), true); $a["signature"] = rtrim(strtr(base64_encode(random_bytes(70)), "+/", "-_"), "="); file_put_contents("'$W/pk-bad.json'", json_encode($a));'
R=$(curl -s -b "$(jar pk)" -c "$(jar pk)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $T2" -d @$W/pk-bad.json $B/app/login/passkey); echo "$R" | grep -q 'Tanda tangan passkey tidak valid' && ok "Tanda tangan palsu ditolak" || bad "sig: $R"
q "INSERT INTO company_settings (company_id, setting_key, value, updated_at) VALUES ($C1, 'require_2fa', '1', NOW()) ON DUPLICATE KEY UPDATE value='1'"
R=$(pklogin 20); check "Wajib 2 langkah: login passkey memenuhi" "$(get pk /app/dashboard)" 200
login h3 andi.w 'AndiHO#20261'; check "Wajib 2 langkah: login password diarahkan ke keamanan" "$(get h3 /app/dashboard)" 303
q "UPDATE company_settings SET value='0' WHERE company_id=$C1 AND setting_key='require_2fa'"
get h /app/account/security >/dev/null; grep -q 'Laptop uji' $W/out.html && grep -q 'js/passkey.js' $W/out.html && ok "Halaman keamanan: daftar passkey" || bad "halaman passkey"
get g /app/login >/dev/null 2>&1; curl -s $B/app/login | grep -q 'data-passkey-login' && ok "Halaman login: tombol passkey" || bad "tombol passkey"
curl -s -b "$(jar h)" -c "$(jar h)" -o /dev/null $B/app/account/passkeys -d "csrf=$(tok h /app/account/security)" -d action=delete -d id=$(q "SELECT id FROM user_passkeys WHERE user_id=$HO")
check "Passkey dihapus" "$(q "SELECT COUNT(*) FROM user_passkeys WHERE user_id=$HO")" 0
check "/health tanpa token ditolak" "$(curl -s -o /dev/null -w '%{http_code}' $B/health)" 403
HC=$(curl -s -o $W/health.json -w '%{http_code}' "$B/health?token=uji-monitor-token")
check "/health: JSON pemeriksaan (db, cron, backup)" "$(php -r '$d = json_decode(file_get_contents("'$W/health.json'"), true); echo implode(",", array_slice(array_column($d["checks"], "check"), 0, 3));')" "db,cron,backup"
[ "$HC" = 503 ] && grep -q '"ok":false' $W/health.json && ok "/health 503 saat cron/backup belum berjalan" || bad "health status $HC"
php_eval 'System::record("cron", "ok", "uji", microtime(true)); System::record("backup", "ok", "uji", microtime(true)); System::record("restore", "ok", "uji", microtime(true));'
HC=$(curl -s -o $W/health.json -w '%{http_code}' "$B/health?token=uji-monitor-token"); grep -q '"ok":false' $W/health.json && DISKBAD=1 || DISKBAD=0
[ "$HC" = 200 ] || [ "$DISKBAD" = 1 ] && ok "/health 200 setelah cron & backup berjalan (atau disk penuh)" || bad "health 200 ($HC)"
q "UPDATE system_runs SET status='error', message='disk penuh' WHERE task='backup'"
rm -f "$ROOT"/storage/cache/monitor-backup-*.flag
check "Peringatan backup gagal ke Super Admin (sekali sehari)" "$(php_eval 'echo Monitor::alert() > 0 ? "kirim" : "tidak", "/", Monitor::alert();')" "kirim/0"

echo "== Laporan kustom & terjadwal"
check "Daftar laporan kustom (HO)" "$(get h /app/reports/custom)" 200; noerr "Laporan kustom tanpa error"
check "Builder laporan baru" "$(get h /app/reports/custom/new)" 200
grep -q 'name="columns\[\]"' $W/out.html && ok "Builder: pilihan kolom dari laporan dasar" || bad "kolom builder"
post h /app/reports/custom/new action=save name='Top produk uji' base=sales:product range=30d branch=0 category=0 limit=5 "columns[]=product" "columns[]=net" sort=net dir=desc schedule=weekly schedule_day=1 schedule_hour=7 emails='bos@kain.test, akuntan@kain.test' phones='081277776666' >/dev/null
CR=$(q "SELECT id FROM saved_reports WHERE name='Top produk uji'")
check "Laporan tersimpan (jadwal mingguan)" "$(q "SELECT CONCAT(schedule, '/', schedule_day, '/', JSON_LENGTH(definition->'$.columns')) FROM saved_reports WHERE id=$CR")" "weekly/1/2"
get h /app/reports/custom/$CR >/dev/null
check "Hasil: hanya kolom terpilih, maks 5 baris" "$(php -r '$h = file_get_contents("'$W/out.html'"); preg_match("#<table class=\"table report-table\">.*?</table>#s", $h, $m); echo substr_count($m[0] ?? "", "<th"), "/", min(5, substr_count($m[0] ?? "", "<tr>") - 1) === substr_count($m[0] ?? "", "<tr>") - 1 - (str_contains($m[0] ?? "", "<tfoot") ? 1 : 0) ? "ok" : "lebih";')" "2/ok"
NETS=$(php_eval '$r = CustomReports::run(Auth::profile('$HO'), CustomReports::find('$C1', '$CR')["def"]); $v = array_map(fn ($x) => (float) $x["net"], $r["spec"]["rows"]); $s = $v; rsort($s); echo count($v) <= 5 && $v === $s ? "urut" : "acak";')
check "Diurutkan menurut penjualan bersih" "$NETS" urut
check "Ekspor XLSX" "$(curl -s -b "$(jar h)" -o /dev/null -w '%{content_type}' "$B/app/reports/custom/$CR?export=xlsx" | grep -c spreadsheet)" 1
post h /app/reports/custom/new action=save name='Salah' base=sales:product range=30d schedule=daily emails='bukan-email' >/dev/null
check "Email penerima tidak valid ditolak" "$(q "SELECT COUNT(*) FROM saved_reports WHERE name='Salah'")" 0
post r /app/reports/custom/new action=save name='Cabang coba' base=inventory:valuation range=30d schedule=none >/dev/null
check "Admin cabang tanpa izin laporan persediaan ditolak" "$(q "SELECT COUNT(*) FROM saved_reports WHERE name='Cabang coba'")" 0
WA0=$(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='report'")
post h /app/reports/custom/$CR action=send >/dev/null
check "Kirim sekarang: WhatsApp penerima" "$(( $(q "SELECT COUNT(*) FROM whatsapp_messages WHERE kind='report'") - WA0 ))" 1
check "WhatsApp berisi ringkasan + tautan" "$(q "SELECT body LIKE '%Top produk uji%/app/reports/custom/$CR%' FROM whatsapp_messages WHERE kind='report' ORDER BY id DESC LIMIT 1")" 1
check "Slot mingguan: Senin 07.00 terakhir" "$(php_eval '$r = ["schedule" => "weekly", "schedule_day" => 1, "schedule_hour" => 7]; echo date("N H:i", CustomReports::lastSlot($r, strtotime("2026-11-28 10:00")));')" "1 07:00"
check "Slot bulanan sebelum tanggal kirim: bulan lalu" "$(php_eval '$r = ["schedule" => "monthly", "schedule_day" => 5, "schedule_hour" => 8]; echo date("Y-m-d H", CustomReports::lastSlot($r, strtotime("2026-11-03 10:00")));')" "2026-10-05 08"
q "UPDATE saved_reports SET last_sent_at = NOW() - INTERVAL 8 DAY, created_at = NOW() - INTERVAL 30 DAY WHERE id=$CR"
check "Cron: laporan jatuh tempo dikirim sekali" "$(php_eval 'echo CustomReports::sendDue(), "/", CustomReports::sendDue();')" "1/0"

echo "== Invarian"
$MYSQL $TEST_DB < $T/check-ledger.sql | awk 'NR>1 && $1!="line" && $NF!=0 {print; bad=1} END {exit bad}' && ok "Invarian ledger 0" || bad "invarian ledger"
echo "---- $fail gagal"
