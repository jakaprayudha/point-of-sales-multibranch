#!/bin/bash
source "$(dirname "$0")/../lib.sh"
ok() { python3 -c 'import json,sys; d=json.load(sys.stdin); print(d.get("sale_no") or d.get("error"), ("total "+d["total"]) if d.get("total") else "")'; }
flashmsg() { grep -o 'class="notice [a-z]*"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }

login r rina.bdg 'RinaCab#2026'
post r /app/account/password 'current_password=RinaCab#2026' 'password=RinaBaru#2026' 'password_confirmation=RinaBaru#2026' >/dev/null
post r /app/finance/cash action=open opening_cash=500000 >/dev/null
C=$(poscsrf r)
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
NVY=$(q "SELECT id FROM product_variants WHERE sku='KT-001-NVY'"); BTK=$(q "SELECT id FROM product_variants WHERE sku='AK-018-NAT'")
read R1 L1 <<< "$(q "SELECT id, remaining_length FROM rolls WHERE variant_id=$NVY AND branch_id=$BDG ORDER BY received_at, id LIMIT 1")"

echo "== VOID =="
SA=$(co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"2.75\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"2.75\"}]},{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"12\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"150000\"}]}")
A=$(echo "$SA" | python3 -c 'import json,sys; print(json.load(sys.stdin)["sale_id"])')
t "1. penjualan A";                       echo "$SA" | ok
t "   roll / kancing setelah jual";       echo "$(q "SELECT remaining_length FROM rolls WHERE id=$R1") / $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")"
t "2. void alasan terlalu pendek";        post r /app/sales/history/$A action=void reason=abc >/dev/null; get r /app/sales/history/$A >/dev/null; flashmsg
t "3. void dengan alasan";                post r /app/sales/history/$A action=void 'reason=Salah pilih warna' >/dev/null; get r /app/sales/history/$A >/dev/null; flashmsg
t "   status / roll / kancing";           echo "$(q "SELECT status FROM sales WHERE id=$A") / $(q "SELECT CONCAT(remaining_length,' ',status) FROM rolls WHERE id=$R1") (awal $L1) / $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")"
t "4. void ulang";                        post r /app/sales/history/$A action=void 'reason=Coba lagi void' >/dev/null; get r /app/sales/history/$A >/dev/null; flashmsg

echo "== RETUR =="
SC=$(co r $C "{\"idempotency_key\":\"$(key)\",\"discount\":\"21500\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"5\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"5\"}]},{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"200000\"}]}")
SCID=$(echo "$SC" | python3 -c 'import json,sys; print(json.load(sys.stdin)["sale_id"])')
LN=$(q "SELECT id FROM sale_lines WHERE sale_id=$SCID AND variant_id=$NVY"); LB=$(q "SELECT id FROM sale_lines WHERE sale_id=$SCID AND variant_id=$BTK")
t "5. penjualan C (diskon 10%)";          echo "$SC" | ok
t "   roll setelah jual";                 q "SELECT remaining_length FROM rolls WHERE id=$R1"
t "6. form retur";                        get r "/app/sales/returns/new?sale=$SCID"; echo " $(grep -c 'name="qty\[' $W/out.html) baris bisa diretur"
t "7. retur 2 m baik, refund tunai";      post r "/app/sales/returns/new?sale=$SCID" sale_id=$SCID "qty[$LN]=2" reason=wrong_item condition=good refund_method=cash; echo " $(q "SELECT CONCAT(return_no,' bruto ',gross_amount,' refund ',refund_amount) FROM sales_returns ORDER BY id DESC LIMIT 1")"
t "   roll kembali +2 m";                 q "SELECT remaining_length FROM rolls WHERE id=$R1"
t "8. retur 4 m (sisa 3 m)";              post r "/app/sales/returns/new?sale=$SCID" sale_id=$SCID "qty[$LN]=4" reason=wrong_item condition=good refund_method=cash; echo " $(grep -o 'melebihi yang bisa diretur[^<]*' $W/out.html | head -1)"
t "9. retur sisa 3 m + 10 pcs rusak";     post r "/app/sales/returns/new?sale=$SCID" sale_id=$SCID "qty[$LN]=3" "qty[$LB]=10" reason=defect condition=damaged refund_method=qris; echo " $(q "SELECT CONCAT(return_no,' bruto ',gross_amount,' refund ',refund_amount) FROM sales_returns ORDER BY id DESC LIMIT 1")"
t "   roll & kancing TIDAK bertambah";    echo "$(q "SELECT remaining_length FROM rolls WHERE id=$R1") / $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")"
t "   total refund = total transaksi";    q "SELECT CONCAT((SELECT SUM(refund_amount) FROM sales_returns WHERE sale_id=$SCID),' = ',total) FROM sales WHERE id=$SCID"
t "10. retur lagi (sudah habis)";         post r "/app/sales/returns/new?sale=$SCID" sale_id=$SCID "qty[$LN]=0.5" reason=other condition=good refund_method=cash; echo " $(grep -o 'melebihi yang bisa diretur[^<]*\|Isi jumlah[^<]*' $W/out.html | head -1)"
t "11. void transaksi yang sudah diretur"; post r /app/sales/history/$SCID action=void 'reason=Coba void setelah retur' >/dev/null; get r /app/sales/history/$SCID >/dev/null; flashmsg
RID=$(q "SELECT MIN(id) FROM sales_returns")
t "12. daftar / detail / cetak retur";    echo "$(get r /app/sales/returns) $(get r /app/sales/returns/$RID) $(get r /app/sales/returns/$RID/print)"

echo "== PESANAN =="
CHP=$(q "SELECT id FROM product_variants WHERE sku='ST-301-CHP'")
J=$(curl -s -c "$(jar r)" -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "{\"customer_name\":\"Bu Ani\",\"customer_phone\":\"0812345678\",\"due_date\":\"$(dshift "+3 days")\",\"dp_amount\":\"50.000\",\"dp_method\":\"cash\",\"lines\":[{\"variant_id\":$CHP,\"uom\":\"m\",\"qty\":\"10\"},{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"20\"}]}" "$B/app/sales/orders/new")
t "13. buat pesanan (10 m + 20 pcs, DP 50rb)"; echo "$J"
O1=$(q "SELECT MAX(id) FROM sales_orders")
t "    reservasi";                         q "SELECT GROUP_CONCAT(CONCAT(IFNULL(roll_id,'pcs'),'=',qty)) FROM stock_reservations WHERE order_id=$O1"
read RR RQ <<< "$(q "SELECT roll_id, qty FROM stock_reservations WHERE order_id=$O1 AND roll_id IS NOT NULL LIMIT 1")"
RL=$(q "SELECT remaining_length FROM rolls WHERE id=$RR")
t "14. stok tampil di POS berkurang";     curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$CHP" | python3 -c "import json,sys; v=json.load(sys.stdin)['variant']; r=[x for x in v['rolls'] if x['id']==$RR][0]; print('roll', r['code'], 'fisik $RL, bisa dijual', r['remaining'], 'reservasi', r['reserved'])"
t "15. kasir jual seluruh sisa fisik roll"; co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$CHP,\"uom\":\"m\",\"qty\":\"$RL\",\"rolls\":[{\"roll_id\":$RR,\"length\":\"$RL\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"9999999\"}]}" | ok
t "16. pesanan melebihi stok";            curl -s -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "{\"customer_name\":\"X\",\"lines\":[{\"variant_id\":$CHP,\"uom\":\"m\",\"qty\":\"9999\"}]}" "$B/app/sales/orders/new"; echo
t "17. DP melebihi total";                curl -s -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "{\"customer_name\":\"X\",\"dp_amount\":\"999999\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"1\"}]}" "$B/app/sales/orders/new"; echo
t "18. POS ?order= (pesanan aktif)";      get r "/app/sales/pos?order=$O1"; echo " $(grep -o 'Memproses pesanan' $W/out.html | head -1)"
OT=$(q "SELECT subtotal - dp_amount FROM sales_orders WHERE id=$O1")
t "19. checkout pesanan (bayar sisa)";    co r $C "{\"idempotency_key\":\"$(key)\",\"order_id\":$O1,\"lines\":[],\"payments\":[{\"method\":\"cash\",\"amount\":\"$OT\"}]}" | ok
SO=$(q "SELECT sale_id FROM sales_orders WHERE id=$O1")
t "    status pesanan / reservasi";        echo "$(q "SELECT status FROM sales_orders WHERE id=$O1") / $(q "SELECT COUNT(*) FROM stock_reservations WHERE order_id=$O1") reservasi"
t "    pembayaran penjualan";              q "SELECT GROUP_CONCAT(CONCAT(method,'=',amount) ORDER BY id) FROM payments WHERE sale_id=$SO"
t "    roll berkurang sesuai reservasi";   q "SELECT CONCAT(remaining_length,' (sebelum $RL)') FROM rolls WHERE id=$RR"
t "20. checkout pesanan yang sama lagi";   co r $C "{\"idempotency_key\":\"$(key)\",\"order_id\":$O1,\"lines\":[],\"payments\":[{\"method\":\"cash\",\"amount\":\"1\"}]}" | ok
t "21. POS ?order= pesanan selesai";      get r "/app/sales/pos?order=$O1"; echo
LIN=$(q "SELECT id FROM product_variants WHERE sku='LN-110-NAT'")
curl -s -b "$(jar r)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $C" -d "{\"customer_name\":\"Pak Budi\",\"dp_amount\":\"20000\",\"dp_method\":\"cash\",\"lines\":[{\"variant_id\":$LIN,\"uom\":\"yd\",\"qty\":\"5\"}]}" "$B/app/sales/orders/new" >/dev/null
O2=$(q "SELECT MAX(id) FROM sales_orders")
t "22. pesanan 2 (5 yd) reservasi";       q "SELECT CONCAT(SUM(qty),' m') FROM stock_reservations WHERE order_id=$O2"
t "23. batalkan pesanan 2 + refund DP";   post r /app/sales/orders/$O2 action=cancel 'reason=Pelanggan batal pesan' refund_method=cash >/dev/null; echo "$(q "SELECT status FROM sales_orders WHERE id=$O2") / $(q "SELECT COUNT(*) FROM stock_reservations WHERE order_id=$O2") reservasi / $(q "SELECT GROUP_CONCAT(CONCAT(kind,'=',amount)) FROM order_payments WHERE order_id=$O2")"
t "24. daftar & detail pesanan";          echo "$(get r /app/sales/orders) $(get r '/app/sales/orders?status=') $(get r /app/sales/orders/$O1) $(get r /app/sales/orders/new)"

echo "== SHIFT & LEDGER =="
SH=$(q "SELECT id FROM cashier_shifts WHERE user_id=(SELECT id FROM users WHERE username='rina.bdg') AND status='open'")
MAN=$(q "SELECT 500000
  + (SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.shift_id=$SH AND s.status='completed' AND p.method='cash')
  - (SELECT COALESCE(SUM(change_amount),0) FROM sales WHERE shift_id=$SH AND status='completed')
  + (SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE shift_id=$SH AND kind='dp' AND method='cash')
  - (SELECT COALESCE(SUM(amount),0) FROM order_payments WHERE shift_id=$SH AND kind='dp_refund' AND method='cash')
  - (SELECT COALESCE(SUM(refund_amount),0) FROM sales_returns WHERE shift_id=$SH AND refund_method='cash')")
PAGE=$(curl -s -b "$(jar r)" "$B/app/finance/cash" | sed -n 's/.*Kas seharusnya di laci<\/dt><dd>Rp \([0-9.]*\).*/\1/p' | tr -d .)
t "25. kas seharusnya (halaman vs manual)"; echo "$PAGE vs $(printf '%.0f' $MAN)"
t "26. sisa roll = ledger";               q "SELECT IF(COUNT(*)=0,'semua cocok',CONCAT(COUNT(*),' tidak cocok')) FROM rolls r WHERE r.remaining_length <> (SELECT SUM(m.qty) FROM inventory_movements m WHERE m.roll_id=r.id)"
t "27. stok pcs = ledger";                q "SELECT IF(COUNT(*)=0,'semua cocok',CONCAT(COUNT(*),' tidak cocok')) FROM inventory_balances b WHERE b.qty <> (SELECT SUM(m.qty) FROM inventory_movements m WHERE m.variant_id=b.variant_id AND m.branch_id=b.branch_id AND m.roll_id IS NULL)"
t "28. jenis ledger";                     q "SELECT GROUP_CONCAT(CONCAT(type,':',n) ORDER BY type) FROM (SELECT type, COUNT(*) n FROM inventory_movements GROUP BY type) x"
post r /app/finance/cash action=close closing_cash=$PAGE >/dev/null
LAST=$(q "SELECT MAX(id) FROM sales WHERE status='completed' AND order_id IS NULL")
t "29. void setelah shift ditutup";       post r /app/sales/history/$LAST action=void 'reason=Coba setelah tutup' >/dev/null; get r /app/sales/history/$LAST >/dev/null; flashmsg
t "30. retur tanpa shift terbuka";        get r "/app/sales/returns/new?sale=$LAST" >/dev/null; grep -o 'Buka shift kasir terlebih dahulu[^<]*' $W/out.html | head -1
login h andi.w 'AndiHO#20261'
t "31. HO semua lokasi: pesanan / retur / riwayat"; echo "$(get h /app/sales/orders) $(get h /app/sales/returns) $(get h /app/sales/history) $(get h /app/sales/history/$A)"
grep -iE 'warning|fatal|deprecated|exception' $W/server.log | head -5
