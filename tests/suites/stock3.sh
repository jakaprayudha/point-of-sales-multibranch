#!/bin/bash
# Uji Fase 3: PO → GRN (panjang aktual per roll) → putaway → transfer (picking, in-transit, terima, selisih) → opname → aksi roll.
source "$(dirname "$0")/../lib.sh"
flashmsg() { grep -o 'class="notice [a-z]*"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
errmsg() { grep -o 'class="notice error"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
CO=$(q "SELECT id FROM companies WHERE code='KAIN-NUSA'")
GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
NVY=$(q "SELECT id FROM product_variants WHERE sku='KT-001-NVY'"); BTK=$(q "SELECT id FROM product_variants WHERE sku='AK-018-NAT'"); BLK=$(q "SELECT id FROM product_variants WHERE sku='KT-001-BLK'")
consist() {
  local bad; bad=$(q "SELECT COUNT(*) FROM rolls r WHERE r.status <> 'in_transit' AND r.remaining_length <> (SELECT COALESCE(SUM(qty),0) FROM inventory_movements m WHERE m.roll_id = r.id)")
  local badu; badu=$(q "SELECT COUNT(*) FROM inventory_balances b WHERE b.qty <> (SELECT COALESCE(SUM(qty),0) FROM inventory_movements m WHERE m.branch_id=b.branch_id AND m.variant_id=b.variant_id AND m.roll_id IS NULL)")
  echo "roll≠ledger: $bad, pcs≠ledger: $badu"
}

login h andi.w 'AndiHO#20261'
login w wawan.gdg 'WawanGdg#2026'
login r rina.bdg 'RinaCab#2026'
post r /app/account/password 'current_password=RinaCab#2026' 'password=RinaBaru#2026' 'password_confirmation=RinaBaru#2026' >/dev/null

echo "== SUPPLIER & PO =="
t "1. supplier (HO)";                      post h /app/purchasing/suppliers/new action=save code=SUP-01 'name=PT Tekstil Jaya' 'contact_name=Pak Hendra' phone=0221111222 payment_terms=30 'bank_name=BCA' bank_account=1234567890; echo
SUP=$(q "SELECT id FROM suppliers WHERE code='SUP-01'")
t "2. kode supplier ganda";                post h /app/purchasing/suppliers/new action=save code=SUP-01 'name=X' payment_terms=0; echo
t "3. PO gudang (di bawah batas)";         post w /app/purchasing/orders/new supplier_id=$SUP branch_id=$GDG tax_pct=11 "lines[0][variant_id]=$NVY" "lines[0][qty]=100" "lines[0][unit_cost]=25000" "lines[0][discount_pct]=0" "lines[1][variant_id]=$BTK" "lines[1][qty]=500" "lines[1][unit_cost]=1200" "lines[1][discount_pct]=10" >/dev/null; flashmsg
PO1=$(q "SELECT id FROM purchase_orders ORDER BY id DESC LIMIT 1")
t "   total / status";                     q "SELECT CONCAT(subtotal,' + ',tax_amount,' = ',total,' / ',status) FROM purchase_orders WHERE id=$PO1"
t "4. PO besar (25 jt) → approval";        post w /app/purchasing/orders/new supplier_id=$SUP branch_id=$GDG tax_pct=0 "lines[0][variant_id]=$BLK" "lines[0][qty]=1000" "lines[0][unit_cost]=25000" >/dev/null; PO2=$(q "SELECT id FROM purchase_orders ORDER BY id DESC LIMIT 1"); echo "$(q "SELECT status FROM purchase_orders WHERE id=$PO2")"
t "5. gudang setujui PO sendiri";          post w /app/purchasing/orders/$PO2 action=approve >/dev/null; get w /app/purchasing/orders/$PO2 >/dev/null; echo "$(flashmsg) | $(q "SELECT status FROM purchase_orders WHERE id=$PO2")"
t "6. HO setujui";                         post h /app/purchasing/orders/$PO2 action=approve >/dev/null; q "SELECT status FROM purchase_orders WHERE id=$PO2"
t "7. GRN dari PO pending? (PO2 batal)";   post h /app/purchasing/orders/$PO2 action=cancel 'reason=Salah jumlah pesanan' >/dev/null; q "SELECT status FROM purchase_orders WHERE id=$PO2"

echo "== GRN =="
L1=$(q "SELECT id FROM purchase_order_lines WHERE po_id=$PO1 AND variant_id=$NVY"); L2=$(q "SELECT id FROM purchase_order_lines WHERE po_id=$PO1 AND variant_id=$BTK")
RB=$(q "SELECT COUNT(*) FROM rolls")
t "8. GRN parsial (2 roll baik + 1 rusak)"; post w "/app/warehouse/receiving/new?po=$PO1" po_id=$PO1 supplier_ref=SJ-778 "lines[0][variant_id]=$NVY" "lines[0][po_line_id]=$L1" "lines[0][batch]=LOT-A1" $'lines[0][rolls]=50,25\n48' "lines[0][damaged_rolls]=3" "lines[1][variant_id]=$BTK" "lines[1][po_line_id]=$L2" "lines[1][qty]=300" "lines[1][damaged_qty]=10" >/dev/null; get w "$(q "SELECT CONCAT('/app/warehouse/receiving/',id) FROM goods_receipts ORDER BY id DESC LIMIT 1")" >/dev/null; flashmsg
GRN=$(q "SELECT id FROM goods_receipts ORDER BY id DESC LIMIT 1")
t "   roll baru";                          q "SELECT GROUP_CONCAT(CONCAT(roll_code,'=',initial_length,' ',status) SEPARATOR ', ') FROM rolls WHERE grn_id=$GRN"
t "   PO diterima / status";               q "SELECT CONCAT(GROUP_CONCAT(received_qty ORDER BY id), ' / ', (SELECT status FROM purchase_orders WHERE id=$PO1)) FROM purchase_order_lines WHERE po_id=$PO1"
t "   hutang (baik × harga net × PPN)";    echo "$(q "SELECT CONCAT(amount,' jatuh tempo ',due_date) FROM payables WHERE grn_id=$GRN") vs $(php -r "echo round((98.25*25000 + 300*1080)*1.11);")"
t "   HPP rata-rata NVY";                  q "SELECT CONCAT(cost_price,' / last ',last_cost) FROM product_variants WHERE id=$NVY"
t "   stok BTK GDG (1000+300)";            q "SELECT qty FROM inventory_balances WHERE branch_id=$GDG AND variant_id=$BTK"
t "9. terima melebihi sisa PO + 5%";       post w "/app/warehouse/receiving/new?po=$PO1" po_id=$PO1 "lines[0][variant_id]=$NVY" "lines[0][po_line_id]=$L1" $'lines[0][rolls]=10' >/dev/null; errmsg
t "10. GRN tanpa PO (tanpa supplier)";     post w /app/warehouse/receiving/new "lines[0][variant_id]=$BLK" "lines[0][unit_cost]=20000" "lines[0][rolls]=30" >/dev/null; echo "$(q "SELECT CONCAT(grn_no,' po=',COALESCE(po_id,'-'),' hutang=',(SELECT COUNT(*) FROM payables p WHERE p.grn_id=g.id)) FROM goods_receipts g ORDER BY id DESC LIMIT 1")"
t "11. Admin Cabang buka form GRN";        get r /app/warehouse/receiving/new; echo
t "    konsistensi ledger";                consist

echo "== PUTAWAY =="
NEWROLL=$(q "SELECT roll_code FROM rolls WHERE grn_id=$GRN AND status='available' ORDER BY id LIMIT 1")
t "12. putaway $NEWROLL → A-01-02";        post w /app/warehouse/putaway roll_code=$NEWROLL bin=a-01-02 >/dev/null; echo "$(q "SELECT bin_location FROM rolls WHERE roll_code='$NEWROLL'") / event $(q "SELECT COUNT(*) FROM roll_events e JOIN rolls r ON r.id=e.roll_id WHERE r.roll_code='$NEWROLL' AND e.event='putaway'")"
t "13. roll lokasi lain";                  post w /app/warehouse/putaway roll_code=$(q "SELECT roll_code FROM rolls WHERE branch_id=$BDG LIMIT 1") bin=A-01 >/dev/null; get w /app/warehouse/putaway >/dev/null; errmsg

echo "== TRANSFER GDG → BDG =="
t "14. cabang minta 60 m + 50 pcs";        post r /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG 'note=Stok display' "lines[0][variant_id]=$NVY" "lines[0][qty]=60" "lines[1][variant_id]=$BTK" "lines[1][qty]=50" >/dev/null; TR=$(q "SELECT id FROM transfers ORDER BY id DESC LIMIT 1"); q "SELECT CONCAT(transfer_no,' ',status) FROM transfers WHERE id=$TR"
t "15. cabang setujui sendiri";            post r /app/transfers/requests/$TR action=approve >/dev/null; get r /app/transfers/requests/$TR >/dev/null; errmsg
t "16. gudang setujui";                    post w /app/transfers/requests/$TR action=approve >/dev/null; q "SELECT status FROM transfers WHERE id=$TR"
read P1 P2 <<< "$(q "SELECT GROUP_CONCAT(id ORDER BY received_at, id SEPARATOR ' ') FROM (SELECT id, received_at FROM rolls WHERE branch_id=$GDG AND variant_id=$NVY AND status IN ('available','partial') ORDER BY received_at, id LIMIT 2) x")"
TL1=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$TR AND variant_id=$NVY"); TL2=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$TR AND variant_id=$BTK")
t "17. picking pcs melebihi stok";         post w /app/transfers/requests/$TR action=pick "rolls[$TL1][]=$P1" "pcs[$TL2]=99999" >/dev/null; get w /app/transfers/requests/$TR >/dev/null; errmsg
t "18. picking 2 roll FIFO + 50 pcs";      post w /app/transfers/requests/$TR action=pick "rolls[$TL1][]=$P1" "rolls[$TL1][]=$P2" "pcs[$TL2]=50" >/dev/null; echo "$(q "SELECT status FROM transfers WHERE id=$TR") / roll: $(q "SELECT GROUP_CONCAT(status) FROM rolls WHERE id IN ($P1,$P2)") / dikirim $(q "SELECT sent_qty FROM transfer_lines WHERE id=$TL1") m"
t "19. reservasi tampil";                  get h /app/inventory/reservations; echo " $(grep -c "$(q "SELECT transfer_no FROM transfers WHERE id=$TR")" $W/out.html) baris"
t "20. dispatch";                          post w /app/transfers/requests/$TR action=dispatch 'shipping_ref=D 1234 AB · Pak Udin' >/dev/null; echo "$(q "SELECT status FROM transfers WHERE id=$TR") / roll $(q "SELECT GROUP_CONCAT(status) FROM rolls WHERE id IN ($P1,$P2)") / BTK GDG $(q "SELECT qty FROM inventory_balances WHERE branch_id=$GDG AND variant_id=$BTK")"
t "21. in-transit (cabang)";               get r /app/transfers/in-transit; echo " $(grep -c '/app/transfers/requests/'$TR'"' $W/out.html) baris"
t "22. stok BDG belum bertambah";          q "SELECT COUNT(*) FROM rolls WHERE id IN ($P1,$P2) AND branch_id=$BDG"
t "23. cetak surat jalan";                 get w "/app/transfers/requests/$TR/print?doc=delivery"; echo " $(grep -c 'SURAT JALAN' $W/out.html)"
LEN1=$(q "SELECT remaining_length FROM rolls WHERE id=$P1"); SHORT=$(php -r "echo bcsub('$LEN1','0.5',3);")
t "24. terima tanpa alasan selisih";       post r /app/transfers/requests/$TR action=receive "roll_len[$P1]=$SHORT" "pcs[$TL2]=48" >/dev/null; get r /app/transfers/requests/$TR >/dev/null; errmsg
t "25. terima dengan selisih + alasan";    post r /app/transfers/requests/$TR action=receive "roll_len[$P1]=$SHORT" "pcs[$TL2]=48" "reason[$TL1]=Ujung roll sobek 50 cm" "reason[$TL2]=2 pcs hilang di jalan" >/dev/null; echo "$(q "SELECT status FROM transfers WHERE id=$TR") / roll di BDG: $(q "SELECT GROUP_CONCAT(CONCAT(remaining_length,' ',status)) FROM rolls WHERE id IN ($P1,$P2) AND branch_id=$BDG") / BTK BDG $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")"
t "26. cabang tutup selisih";              post r /app/transfers/requests/$TR action=close 'note=Disetujui cabang' >/dev/null; get r /app/transfers/requests/$TR >/dev/null; errmsg
t "27. HO setujui selisih";                post h /app/transfers/requests/$TR action=close 'note=Klaim ke ekspedisi' >/dev/null; q "SELECT status FROM transfers WHERE id=$TR"
t "    konsistensi ledger";                consist
t "28. roll transfer bisa dijual di BDG";   curl -s -b "$(jar r)" "$B/app/sales/pos/variant/$NVY" | python3 -c "import json,sys; v=json.load(sys.stdin)['variant']; print([r['code'] for r in v['rolls'] if r['id'] in ($P1,$P2)])"
t "29. batal transfer setelah picking";    post r /app/transfers/requests/new from_branch_id=$GDG to_branch_id=$BDG "lines[0][variant_id]=$NVY" "lines[0][qty]=10" >/dev/null; TR2=$(q "SELECT id FROM transfers ORDER BY id DESC LIMIT 1"); post w /app/transfers/requests/$TR2 action=approve >/dev/null
P3=$(q "SELECT id FROM rolls WHERE branch_id=$GDG AND variant_id=$NVY AND status IN ('available','partial') ORDER BY id LIMIT 1"); TL3=$(q "SELECT id FROM transfer_lines WHERE transfer_id=$TR2")
post w /app/transfers/requests/$TR2 action=pick "rolls[$TL3][]=$P3" >/dev/null; post w /app/transfers/requests/$TR2 action=cancel 'reason=Tidak jadi dikirim' >/dev/null; echo "$(q "SELECT status FROM transfers WHERE id=$TR2") / roll $(q "SELECT CONCAT(status,' transfer=',COALESCE(transfer_id,'-')) FROM rolls WHERE id=$P3")"

echo "== OPNAME DI BDG =="
t "30. buat opname partial tanpa kategori"; post r /app/inventory/opname/new scope=partial >/dev/null; errmsg
t "31. buat opname full";                  post r /app/inventory/opname/new scope=full 'note=Akhir bulan' >/dev/null; OP=$(q "SELECT id FROM stock_opnames ORDER BY id DESC LIMIT 1"); echo "$(q "SELECT CONCAT(opname_no,' ',status,' ',(SELECT COUNT(*) FROM stock_opname_lines WHERE opname_id=$OP),' baris') FROM stock_opnames WHERE id=$OP")"
t "32. opname kedua di lokasi sama";       post r /app/inventory/opname/new scope=full >/dev/null; errmsg
read OL1 OS1 <<< "$(q "SELECT id, system_qty FROM stock_opname_lines WHERE opname_id=$OP AND roll_id=$P2")"
read OL2 OS2 <<< "$(q "SELECT id, system_qty FROM stock_opname_lines WHERE opname_id=$OP AND variant_id=$BTK AND roll_id IS NULL")"
C1=$(php -r "echo bcsub('$OS1','1',3);"); C2=$(php -r "echo bcadd('$OS2','2',0);")
q "UPDATE rolls SET remaining_length = remaining_length WHERE id=$P2"
t "33. ajukan tanpa alasan";               post r /app/inventory/opname/$OP action=submit "count[$OL1]=$C1" "count[$OL2]=$C2" >/dev/null; get r /app/inventory/opname/$OP >/dev/null; errmsg
t "34. ajukan dengan alasan";              post r /app/inventory/opname/$OP action=submit "count[$OL1]=$C1" "reason[$OL1]=Roll terpotong sampel" "count[$OL2]=$C2" "reason[$OL2]=Ditemukan di laci" >/dev/null; q "SELECT status FROM stock_opnames WHERE id=$OP"
t "35. cabang posting sendiri";            post r /app/inventory/opname/$OP action=post >/dev/null; get r /app/inventory/opname/$OP >/dev/null; echo "$(errmsg) | $(q "SELECT status FROM stock_opnames WHERE id=$OP")"
BTKB=$(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")
t "36. HO posting";                        post h /app/inventory/opname/$OP action=post >/dev/null; echo "$(q "SELECT status FROM stock_opnames WHERE id=$OP") / roll $(q "SELECT remaining_length FROM rolls WHERE id=$P2") (sistem $OS1) / BTK $BTKB → $(q "SELECT qty FROM inventory_balances WHERE branch_id=$BDG AND variant_id=$BTK")"
t "    ledger opname";                     q "SELECT GROUP_CONCAT(CONCAT(uom,' ',qty)) FROM inventory_movements WHERE type='opname_adjustment' AND ref_id=$OP"

echo "== AKSI ROLL =="
RR=$(q "SELECT id FROM rolls WHERE grn_id=$GRN AND status='available' ORDER BY id DESC LIMIT 1")
t "37. tandai rusak tanpa alasan";         post w /app/inventory/rolls/$RR action=damaged >/dev/null; get w /app/inventory/rolls/$RR >/dev/null; errmsg
t "38. karantina → lepas";                 post w /app/inventory/rolls/$RR action=quarantine 'reason=Warna belang' >/dev/null; A=$(q "SELECT status FROM rolls WHERE id=$RR"); post w /app/inventory/rolls/$RR action=release >/dev/null; echo "$A → $(q "SELECT status FROM rolls WHERE id=$RR")"
t "39. koreksi panjang";                   post w /app/inventory/rolls/$RR action=adjust length=47,5 'reason=Ukur ulang' >/dev/null; q "SELECT CONCAT(remaining_length,' ',status) FROM rolls WHERE id=$RR"
t "40. write-off";                         post w /app/inventory/rolls/$RR action=write_off 'reason=Terkena air' >/dev/null; q "SELECT CONCAT(remaining_length,' ',status) FROM rolls WHERE id=$RR"
t "41. koreksi pcs (ledger)";              post w /app/inventory/ledger action=adjust_unit variant_id=$BTK qty=1500 'reason=Hitung ulang rak' >/dev/null; q "SELECT qty FROM inventory_balances WHERE branch_id=$GDG AND variant_id=$BTK"
t "    konsistensi ledger";                consist

echo "== OVERVIEW =="
t "42. stok minimum BTK di GDG";           post w /app/inventory/overview action=rule variant_id=$BTK min_qty=2000 target_qty=3000 >/dev/null; get w '/app/inventory/overview?filter=low' >/dev/null; echo "$(grep -c 'AK-018-NAT' $W/out.html) baris low · saran: $(grep -o 'saran isi [^<]*' $W/out.html | head -1)"
t "43. kartu stok NVY GDG";                get w "/app/inventory/ledger?variant=$NVY" >/dev/null; echo "$(grep -c 'Transfer keluar' $W/out.html) transfer keluar, $(grep -c 'Penerimaan pembelian' $W/out.html) penerimaan"
t "44. HO overview semua lokasi";          get h /app/inventory/overview >/dev/null; grep -o 'Nilai stok[^<]*</small><strong>[^<]*' $W/out.html | sed 's/.*<strong>//'
