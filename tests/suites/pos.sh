#!/bin/bash
source "$(dirname "$0")/../lib.sh"
J() { printf '%s' "$1"; }   # JSON apa adanya

login r rina.bdg 'RinaCab#2026'
post r /app/account/password 'current_password=RinaCab#2026' 'password=RinaBaru#2026' 'password_confirmation=RinaBaru#2026' >/dev/null
t "1. POS sebelum shift";                 get r /app/sales/pos >/dev/null; grep -o 'Buka shift kasir' $W/out.html | head -1
t "2. buka shift 500.000";                post r /app/finance/cash action=open opening_cash=500.000 back=/app/sales/pos; echo
C=$(poscsrf r)
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
NVY=$(q "SELECT id FROM product_variants WHERE sku='KT-001-NVY'"); BTK=$(q "SELECT id FROM product_variants WHERE sku='AK-018-NAT'"); BLK=$(q "SELECT id FROM product_variants WHERE sku='KT-001-BLK'")
read R1 L1 C1 <<< "$(q "SELECT id, remaining_length, roll_code FROM rolls WHERE variant_id=$NVY AND branch_id=$BDG ORDER BY received_at, id LIMIT 1")"
read R2 L2 <<< "$(q "SELECT id, remaining_length FROM rolls WHERE variant_id=$NVY AND branch_id=$BDG ORDER BY received_at, id LIMIT 1 OFFSET 1")"
echo "   roll Navy di BDG: $C1 (#$R1) $L1 m, #$R2 $L2 m"
t "3. scan kode roll $C1";               curl -s -b "$(jar r)" "$B/app/sales/pos/search?q=$C1" | python3 -c 'import json,sys; d=json.load(sys.stdin)["results"]; print(d[0]["sku"], "roll:", d[0].get("scanned_roll_id"))'
t "4. detail varian";                    curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$NVY" | python3 -c 'import json,sys; v=json.load(sys.stdin)["variant"]; print(len(v["rolls"]), "roll,", len(v["siblings"]), "warna")'

K1=$(key)
BODY="{\"idempotency_key\":\"$K1\",\"customer_name\":\"Bu Sari\",\"discount\":\"0\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"2,75\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"2.750\"}]},{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"12\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"150000\"}]}"
t "5. 2,75 m Navy + 12 kancing, tunai 150rb"; co r $C "$BODY"; echo
t "   sisa roll / stok kancing";          echo "$(q "SELECT CONCAT(remaining_length,' m ',status) FROM rolls WHERE id=$R1") / $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK") pcs"
t "6. kirim ulang kunci sama";            co r $C "$BODY"; echo
t "   jumlah penjualan / sisa roll";      echo "$(q "SELECT COUNT(*) FROM sales") / $(q "SELECT remaining_length FROM rolls WHERE id=$R1")"

LEFT1=$(q "SELECT remaining_length FROM rolls WHERE id=$R1"); NEED=$(php -r "echo bcadd('$LEFT1','2.5',3);"); AMT=$(php -r "echo bcadd(bcmul('$NEED','40000',3),'0.5',0);")
t "7. alokasi 2 roll ($NEED m)";          co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"$NEED\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"$LEFT1\"},{\"roll_id\":$R2,\"length\":\"2.500\"}]}],\"payments\":[{\"method\":\"qris\",\"amount\":\"$AMT\"}]}"; echo
t "   roll 1 habis, roll 2 berkurang";    q "SELECT GROUP_CONCAT(CONCAT(roll_code,'=',remaining_length,' ',status) ORDER BY id SEPARATOR ', ') FROM rolls WHERE id IN ($R1,$R2)"
t "8. melebihi sisa roll";                co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"999\",\"rolls\":[{\"roll_id\":$R2,\"length\":\"999\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"99999999\"}]}"; echo
OTHER=$(q "SELECT r.id FROM rolls r JOIN branches b ON b.id=r.branch_id WHERE b.code='JKT-01' AND r.variant_id=$NVY LIMIT 1")
t "9. roll milik cabang lain";            co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"1\",\"rolls\":[{\"roll_id\":$OTHER,\"length\":\"1\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"40000\"}]}"; echo
t "10. roll Navy dipakai untuk Hitam";    co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BLK,\"uom\":\"m\",\"qty\":\"1\",\"rolls\":[{\"roll_id\":$R2,\"length\":\"1\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"40000\"}]}"; echo
t "11. alokasi tidak sama dgn panjang";   co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"2\",\"rolls\":[{\"roll_id\":$R2,\"length\":\"1\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"80000\"}]}"; echo
t "12. 3 yard (= 2,743 m)";               co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"yd\",\"qty\":\"3\",\"rolls\":[{\"roll_id\":$R2,\"length\":\"2.743\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"110000\"}]}"; echo
t "    baris tersimpan";                  q "SELECT CONCAT(qty,' ',uom,' = ',base_qty,' m x ',unit_price,' = ',line_total) FROM sale_lines ORDER BY id DESC LIMIT 1"
t "13. harga dari klien diabaikan";       co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"2\",\"price\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"3000\"}]}"; echo
t "14. diskon 11% (batas 10%)";           co r $C "{\"idempotency_key\":\"$(key)\",\"discount\":\"3300\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"20\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"30000\"}]}"; echo
t "15. diskon tepat 10%";                 co r $C "{\"idempotency_key\":\"$(key)\",\"discount\":\"3000\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"20\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"30000\"}]}"; echo
t "16. QRIS melebihi total";              co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"qris\",\"amount\":\"5000\"}]}"; echo
t "17. bayar kurang";                     co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"1000\"}]}"; echo
t "18. split debit + tunai";              co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"debit\",\"amount\":\"10000\",\"reference\":\"APPR-123\"},{\"method\":\"cash\",\"amount\":\"10000\"}]}"; echo
t "19. pcs pecahan";                      co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"1.5\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"5000\"}]}"; echo
t "20. tanpa token CSRF";                 curl -s -b "$(jar r)" -H 'Content-Type: application/json' -d '{}' -o /dev/null -w '%{http_code}\n' "$B/app/sales/pos/checkout"

# 21. Dua kasir bersamaan menjual satu roll yang sama, masing-masing 70% sisanya.
login d dedi.bdg 'DediCab#2026'
post d /app/account/password 'current_password=DediCab#2026' 'password=DediBaru#2026' 'password_confirmation=DediBaru#2026' >/dev/null
post d /app/finance/cash action=open opening_cash=0 >/dev/null
CD=$(poscsrf d)
SAGE=$(q "SELECT id FROM product_variants WHERE sku='LN-110-SGE'")
read RC LC <<< "$(q "SELECT id, remaining_length FROM rolls WHERE branch_id=$BDG AND variant_id=$SAGE ORDER BY id LIMIT 1")"
PART=$(php -r "echo bcmul('$LC','0.7',3);")
LINE="\"lines\":[{\"variant_id\":$SAGE,\"uom\":\"m\",\"qty\":\"$PART\",\"rolls\":[{\"roll_id\":$RC,\"length\":\"$PART\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"9999999\"}]"
co r $C "{\"idempotency_key\":\"$(key)\",$LINE}" > $W/c1.json & co d $CD "{\"idempotency_key\":\"$(key)\",$LINE}" > $W/c2.json & wait
# Pemenang rebutan tidak tentu; yang diuji: tepat satu berhasil, satu ditolak karena stok.
t "21. dua kasir, roll $LC m, @ $PART m";  echo "berhasil $(cat $W/c1.json $W/c2.json | grep -o '"ok":true' | wc -l | tr -d ' '), ditolak stok $(cat $W/c1.json $W/c2.json | grep -c 'yang tersedia hanya')"
t "    sisa roll";                        q "SELECT remaining_length FROM rolls WHERE id=$RC"

SID=$(q "SELECT MIN(id) FROM sales")
t "22. struk";                            get r /app/sales/receipt/$SID; echo " $(grep -o 'TOTAL\|Kembali\|Bu Sari' $W/out.html | sort -u | tr '\n' ' ')"
t "23. riwayat penjualan";                get r /app/sales/history; echo " $(grep -c 'href="/app/sales/history/' $W/out.html) baris"
t "24. detail penjualan";                 get r /app/sales/history/$SID; echo
t "25. ledger = alokasi roll";            q "SELECT IF(-(SELECT SUM(qty) FROM inventory_movements WHERE type='sales_issue' AND uom='m') = (SELECT SUM(length) FROM sale_line_rolls), 'cocok', 'TIDAK COCOK')"
t "26. sisa setiap roll = jumlah ledger"; q "SELECT IF(COUNT(*)=0,'semua cocok',CONCAT(COUNT(*),' tidak cocok')) FROM rolls r WHERE r.remaining_length <> (SELECT SUM(m.qty) FROM inventory_movements m WHERE m.roll_id=r.id)"
t "27. stok pcs = jumlah ledger";         q "SELECT IF(COUNT(*)=0,'semua cocok',CONCAT(COUNT(*),' tidak cocok')) FROM inventory_balances b WHERE b.qty <> (SELECT SUM(m.qty) FROM inventory_movements m WHERE m.variant_id=b.variant_id AND m.branch_id=b.branch_id AND m.roll_id IS NULL)"
t "28. nomor transaksi";                  q "SELECT GROUP_CONCAT(sale_no ORDER BY id SEPARATOR ', ') FROM sales"
login w wawan.gdg 'WawanGdg#2026'
t "29. Admin Gudang buka POS";            get w /app/sales/pos; echo
EXP=$(curl -s -b "$(jar r)" "$B/app/finance/cash" | sed -n 's/.*Kas seharusnya di laci<\/dt><dd>Rp \([0-9.]*\).*/\1/p' | tr -d .)
t "30. tutup shift (uang kurang 2.000)";  post r /app/finance/cash action=close closing_cash=$((EXP-2000)); echo
t "    tercatat";                         q "SELECT CONCAT('expected = tampilan: ',ROUND(expected_cash)=$EXP,', selisih ',difference) FROM cashier_shifts WHERE user_id=(SELECT id FROM users WHERE username='rina.bdg') ORDER BY id DESC LIMIT 1"
t "31. checkout setelah shift ditutup";   co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"1500\"}]}"; echo
login h andi.w 'AndiHO#20261'
t "32. HO riwayat semua cabang";          get h /app/sales/history; echo " $(grep -c 'href="/app/sales/history/' $W/out.html) baris"
grep -iE 'warning|fatal|deprecated|exception' $W/server.log | head -5
