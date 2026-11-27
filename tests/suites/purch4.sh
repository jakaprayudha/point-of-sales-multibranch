#!/bin/bash
# Uji Fase 4: PR → PO, pelanggan & kelompok, price list (cabang/kelompok/min qty/kategori), voucher, tempo & piutang, retur potong piutang, hutang supplier.
source "$(dirname "$0")/../lib.sh"
flashmsg() { grep -o 'class="notice [a-z]*"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
errmsg() { grep -o 'class="notice error"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
res() { python3 -c 'import json,sys; d=json.load(sys.stdin); print(d.get("sale_no") or d.get("error"), ("total "+d["total"]) if d.get("total") else "")'; }
CO=$(q "SELECT id FROM companies WHERE code='KAIN-NUSA'")
GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
NVY=$(q "SELECT id FROM product_variants WHERE sku='KT-001-NVY'"); BTK=$(q "SELECT id FROM product_variants WHERE sku='AK-018-NAT'")
CAT=$(q "SELECT p.category_id FROM products p JOIN product_variants v ON v.product_id=p.id WHERE v.id=$BTK")
login h andi.w 'AndiHO#20261'
login w wawan.gdg 'WawanGdg#2026'
login r rina.bdg 'RinaCab#2026'
post r /app/account/password 'current_password=RinaCab#2026' 'password=RinaBaru#2026' 'password_confirmation=RinaBaru#2026' >/dev/null
post h /app/purchasing/suppliers/new action=save code=SUP-01 'name=PT Tekstil Jaya' payment_terms=30 >/dev/null
SUP=$(q "SELECT id FROM suppliers WHERE code='SUP-01'")

echo "== PURCHASE REQUEST =="
t "1. cabang buat PR";                     post r /app/purchasing/requests/new needed_by=2026-12-15 'note=Stok menipis' "lines[0][variant_id]=$NVY" "lines[0][qty]=150" "lines[1][variant_id]=$BTK" "lines[1][qty]=1000" >/dev/null; PR=$(q "SELECT id FROM purchase_requests ORDER BY id DESC LIMIT 1"); q "SELECT CONCAT(pr_no,' ',status) FROM purchase_requests WHERE id=$PR"
t "2. pcs pecahan ditolak";                post r /app/purchasing/requests/new "lines[0][variant_id]=$BTK" "lines[0][qty]=1.5" >/dev/null; errmsg
t "3. cabang setujui sendiri";             post r /app/purchasing/requests/$PR action=approve >/dev/null; get r /app/purchasing/requests/$PR >/dev/null; errmsg
t "4. HO setujui";                         post h /app/purchasing/requests/$PR action=approve >/dev/null; q "SELECT status FROM purchase_requests WHERE id=$PR"
t "5. PO dari PR (form terisi)";           get h "/app/purchasing/orders/new?pr=$PR"; echo " $(grep -c 'name="lines\[[0-9]*\]\[variant_id\]"' $W/out.html) baris"
t "6. buat PO dari PR (HO, 50 jt)";        post h "/app/purchasing/orders/new?pr=$PR" pr_id=$PR supplier_id=$SUP branch_id=$BDG tax_pct=0 "lines[0][variant_id]=$NVY" "lines[0][qty]=150" "lines[0][unit_cost]=300000" "lines[1][variant_id]=$BTK" "lines[1][qty]=1000" "lines[1][unit_cost]=1000" >/dev/null; PO=$(q "SELECT id FROM purchase_orders ORDER BY id DESC LIMIT 1"); echo "$(q "SELECT CONCAT(total,' ',status) FROM purchase_orders WHERE id=$PO") / PR $(q "SELECT status FROM purchase_requests WHERE id=$PR")"
t "7. PR yang sudah dipakai";              post h "/app/purchasing/orders/new?pr=$PR" pr_id=$PR supplier_id=$SUP branch_id=$BDG "lines[0][variant_id]=$NVY" "lines[0][qty]=1" "lines[0][unit_cost]=1" >/dev/null; errmsg
t "8. cetak PO";                           get h "/app/purchasing/orders/$PO/print"; echo " $(grep -c 'PURCHASE ORDER' $W/out.html)"

echo "== HUTANG SUPPLIER =="
post w /app/purchasing/orders/new supplier_id=$SUP branch_id=$GDG "lines[0][variant_id]=$BTK" "lines[0][qty]=100" "lines[0][unit_cost]=2000" >/dev/null; PO2=$(q "SELECT id FROM purchase_orders ORDER BY id DESC LIMIT 1"); PL=$(q "SELECT id FROM purchase_order_lines WHERE po_id=$PO2")
post w "/app/warehouse/receiving/new?po=$PO2" po_id=$PO2 "lines[0][variant_id]=$BTK" "lines[0][po_line_id]=$PL" "lines[0][qty]=100" >/dev/null
t "9. hutang dari GRN";                    q "SELECT CONCAT(amount,' / ',status) FROM payables WHERE po_id=$PO2"
t "10. bayar melebihi hutang";             post h /app/purchasing/suppliers/$SUP action=pay amount=999999 method=transfer >/dev/null; get h /app/purchasing/suppliers/$SUP >/dev/null; errmsg
t "11. bayar sebagian 150.000";            post h /app/purchasing/suppliers/$SUP action=pay amount=150.000 method=transfer reference=TRX-1 >/dev/null; q "SELECT CONCAT(paid_amount,' / ',status) FROM payables WHERE po_id=$PO2"
t "12. lunasi 50.000";                     post h /app/purchasing/suppliers/$SUP action=pay amount=50000 method=cash >/dev/null; echo "$(q "SELECT CONCAT(paid_amount,' / ',status) FROM payables WHERE po_id=$PO2") / alokasi $(q "SELECT COUNT(*) FROM payable_allocations")"
t "13. gudang bayar hutang (tanpa izin)";  post w /app/purchasing/suppliers/$SUP action=pay amount=1 method=cash >/dev/null; get w /app/purchasing/suppliers/$SUP >/dev/null; echo "$(errmsg)"

echo "== PELANGGAN & HARGA =="
t "14. kelompok Grosir diskon 10%";        post h /app/customers/groups action=save name=Grosir discount_pct=10 'description=Pembeli partai' >/dev/null; GR=$(q "SELECT id FROM customer_groups WHERE name='Grosir'"); echo "$GR"
t "15. pelanggan Toko Maju (limit 500rb)"; post h /app/customers/list/new action=save 'name=Toko Maju' type=wholesale group_id=$GR phone=0812345678 credit_limit=500000 payment_terms=14 >/dev/null; CU=$(q "SELECT id FROM customers WHERE name='Toko Maju'"); q "SELECT CONCAT(code,' ',credit_limit,' ',payment_terms) FROM customers WHERE id=$CU"
t "16. cabang ubah limit kredit";          post r /app/customers/list/$CU action=save 'name=Toko Maju' type=wholesale group_id=$GR credit_limit=99000000 payment_terms=90 >/dev/null; q "SELECT CONCAT(credit_limit,' ',payment_terms) FROM customers WHERE id=$CU"
t "17. pelanggan umum (kode otomatis)";    post r /app/customers/list/new action=save 'name=Bu Ani' type=retail credit_limit=0 payment_terms=0 >/dev/null; q "SELECT code FROM customers WHERE name='Bu Ani'"
t "18. cari pelanggan di POS";             post r /app/finance/cash action=open opening_cash=500000 >/dev/null; curl -s -b "$(jar r)" "$B/app/sales/pos/customers?q=maju" | python3 -c "import json,sys; c=json.load(sys.stdin)['results'][0]; print(c['name'], c['group'], 'limit', c['credit_available'])"
t "19. harga NVY: umum vs Grosir";         echo "$(curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$NVY" | python3 -c "import json,sys; print(json.load(sys.stdin)['variant']['tiers'])") | $(curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$NVY?group=$GR" | python3 -c "import json,sys; print([ (t['min'],t['price']) for t in json.load(sys.stdin)['variant']['tiers']])")"
t "20. price list BDG: NVY ≥10 m Rp35.000 + diskon 20% kategori aksesori"; post h /app/admin/pricing/new 'name=Promo Bandung' branch_id=$BDG is_active=1 "items[0][target]=v$NVY" "items[0][min_qty]=10" "items[0][price]=35000" "items[1][target]=c$CAT" "items[1][min_qty]=0" "items[1][discount_pct]=20" >/dev/null; echo " $(q "SELECT COUNT(*) FROM price_list_items")"
t "21. tiers NVY umum di BDG";             curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$NVY" | python3 -c "import json,sys; print([(t['min'],t['price'],t['source']) for t in json.load(sys.stdin)['variant']['tiers']])"
C=$(poscsrf r)
read R1 <<< "$(q "SELECT id FROM rolls WHERE variant_id=$NVY AND branch_id=$BDG AND status IN ('available','partial') AND remaining_length > 30 ORDER BY id LIMIT 1")"
t "22. jual 12 m (≥10 m) + 10 pcs aksesori"; co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"12\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"12\"}]},{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}" | res
t "    harga tersimpan (snapshot)";        q "SELECT GROUP_CONCAT(CONCAT(sku,' @',unit_price,' cost ',COALESCE(unit_cost,'-')) SEPARATOR ' | ') FROM sale_lines WHERE sale_id=(SELECT MAX(id) FROM sales)"
t "23. jual 5 m (di bawah min qty)";       co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"5\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"5\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}" | res
t "24. pelanggan Grosir 5 m (diskon 10%)"; co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CU,\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"5\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"5\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}" | res
t "    nama & id pelanggan tersimpan";     q "SELECT CONCAT(customer_name,' #',customer_id) FROM sales ORDER BY id DESC LIMIT 1"

echo "== VOUCHER =="
t "25. voucher HEMAT10 (10%, maks 15rb, min 100rb, kuota 1)"; post h /app/admin/pricing action=voucher code=hemat10 kind=percent value=10 max_discount=15000 min_purchase=100000 usage_limit=1 >/dev/null; q "SELECT CONCAT(code,' ',kind,' ',value) FROM vouchers"
t "26. cek voucher subtotal 50rb";         curl -s -b "$(jar r)" "$B/app/sales/pos/voucher?code=HEMAT10&subtotal=50000"; echo
t "27. cek voucher subtotal 400rb";        curl -s -b "$(jar r)" "$B/app/sales/pos/voucher?code=HEMAT10&subtotal=400000"; echo
t "28. checkout dengan voucher (12 m)";    co r $C "{\"idempotency_key\":\"$(key)\",\"voucher_code\":\"hemat10\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"12\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"12\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}" | res
VS=$(q "SELECT MAX(id) FROM sales")
t "    tersimpan / kuota";                 echo "$(q "SELECT CONCAT(voucher_code,' -',voucher_amount,' total ',total) FROM sales WHERE id=$VS") / dipakai $(q "SELECT used_count FROM vouchers WHERE code='HEMAT10'")"
t "29. voucher kuota habis";               co r $C "{\"idempotency_key\":\"$(key)\",\"voucher_code\":\"HEMAT10\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"12\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"12\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"500000\"}]}" | res
t "30. void → kuota kembali";               post r /app/sales/history/$VS action=void 'reason=Salah voucher' >/dev/null; q "SELECT CONCAT((SELECT status FROM sales WHERE id=$VS),' / dipakai ',used_count) FROM vouchers WHERE code='HEMAT10'"
t "31. struk menampilkan voucher";         get r /app/sales/receipt/$VS; echo " $(grep -c 'Voucher HEMAT10' $W/out.html)"

echo "== TEMPO & PIUTANG =="
t "32. tempo tanpa pelanggan";             co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"tempo\",\"amount\":\"12000\"}]}" | res
t "32b. kartu kredit tanpa pelanggan";       co r $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"credit\",\"amount\":\"12000\"}]}" | res; echo "    piutang dari kartu kredit: $(q "SELECT COUNT(*) FROM receivables r JOIN sales s ON s.id=r.sale_id WHERE s.id=(SELECT MAX(id) FROM sales)")"
t "33. tempo pelanggan tanpa limit (Bu Ani)"; ANI=$(q "SELECT id FROM customers WHERE name='Bu Ani'"); co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$ANI,\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"10\"}],\"payments\":[{\"method\":\"tempo\",\"amount\":\"12000\"}]}" | res
t "34. tempo Toko Maju 10 m (Grosir)";       co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CU,\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"10\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"10\"}]}],\"payments\":[{\"method\":\"tempo\",\"amount\":\"350000\"}]}" | res
CS=$(q "SELECT MAX(id) FROM sales")
t "    piutang";                            q "SELECT CONCAT(amount,' jatuh tempo ',due_date,' ',status) FROM receivables WHERE sale_id=$CS"
t "35. melebihi sisa limit (150rb)";        co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CU,\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"5\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"5\"}]}],\"payments\":[{\"method\":\"tempo\",\"amount\":\"175000\"}]}" | res
t "36. split tempo + tunai";                co r $C "{\"idempotency_key\":\"$(key)\",\"customer_id\":$CU,\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"5\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"5\"}]}],\"payments\":[{\"method\":\"tempo\",\"amount\":\"100000\"},{\"method\":\"cash\",\"amount\":\"100000\"}]}" | res
CS2=$(q "SELECT MAX(id) FROM sales")
t "37. kas shift tidak termasuk tempo";     get r /app/finance/cash >/dev/null; echo "Tempo di ringkasan: $(grep -c 'Tempo' $W/out.html)"
t "38. retur potong piutang (2 m)";         SL=$(q "SELECT id FROM sale_lines WHERE sale_id=$CS"); post r "/app/sales/returns/new?sale=$CS" sale_id=$CS "qty[$SL]=2" reason=wrong_item condition=good refund_method=tempo >/dev/null; echo "$(q "SELECT CONCAT(refund_amount,' ',refund_method) FROM sales_returns ORDER BY id DESC LIMIT 1") / piutang $(q "SELECT amount FROM receivables WHERE sale_id=$CS")"
t "39. halaman Receivables";               get h /app/finance/receivables; echo " $(grep -c 'Toko Maju' $W/out.html)"
t "40. terima bayar 300.000 (FIFO)";        post r /app/customers/list/$CU action=receive amount=300.000 method=transfer reference=BCA-1 >/dev/null; q "SELECT GROUP_CONCAT(CONCAT(sale_id,':',paid_amount,'/',amount,' ',status) ORDER BY due_date, id) FROM receivables WHERE customer_id=$CU"
t "41. bayar melebihi sisa";                post r /app/customers/list/$CU action=receive amount=9999999 method=cash >/dev/null; get r /app/customers/list/$CU >/dev/null; errmsg
t "42. void penjualan tempo yang sudah dibayar"; post r /app/sales/history/$CS action=void 'reason=Coba void tempo' >/dev/null; get r /app/sales/history/$CS >/dev/null; errmsg
t "43. void tempo belum dibayar";           post r /app/sales/history/$CS2 action=void 'reason=Salah pelanggan' >/dev/null; q "SELECT CONCAT((SELECT status FROM sales WHERE id=$CS2),' / piutang ',status) FROM receivables WHERE sale_id=$CS2"
t "44. riwayat pelanggan";                  get h /app/customers/list/$CU; echo " $(grep -c '/app/sales/history/' $W/out.html) transaksi"
t "45. hak: kasir buat price list";         echo "$(post r /app/admin/pricing/new name=X)"
t "46. ledger tetap konsisten";             echo "roll≠ledger: $(q "SELECT COUNT(*) FROM rolls r WHERE r.status <> 'in_transit' AND r.remaining_length <> (SELECT COALESCE(SUM(qty),0) FROM inventory_movements m WHERE m.roll_id = r.id)"), pcs≠ledger: $(q "SELECT COUNT(*) FROM inventory_balances b WHERE b.qty <> (SELECT COALESCE(SUM(qty),0) FROM inventory_movements m WHERE m.branch_id=b.branch_id AND m.variant_id=b.variant_id AND m.roll_id IS NULL)")"
