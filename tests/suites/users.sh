#!/bin/bash
# Uji Users & Roles, permission lihat/kelola, batas diskon per peran, dan System Settings.
source "$(dirname "$0")/../lib.sh"
flashmsg() { grep -o 'class="notice [a-z]*"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
err() { grep -o 'class="error"[^>]*>[^<]*' "$W/out.html" | sed 's/.*>//' | head -2 | tr '\n' '|'; }
res() { python3 -c 'import json,sys; d=json.load(sys.stdin); print(d.get("sale_no") or d.get("error"))'; }
CO=$(q "SELECT id FROM companies WHERE code='KAIN-NUSA'")
BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'"); JKT=$(q "SELECT id FROM branches WHERE code='JKT-01'")
BTK=$(q "SELECT id FROM product_variants WHERE sku='AK-018-NAT'"); NVY=$(q "SELECT id FROM product_variants WHERE sku='KT-001-NVY'")
role() { q "SELECT id FROM roles WHERE company_id=$CO AND code='$1'"; }

login h andi.w 'AndiHO#20261'
echo "== DAFTAR =="
t "1. daftar pengguna";                    get h /app/admin/users; echo " $(grep -c 'href="/app/admin/users/[0-9]' $W/out.html) pengguna"
t "2. tab peran (peran bawaan)";           get h '/app/admin/users?tab=roles'; echo " $(q "SELECT GROUP_CONCAT(code ORDER BY id) FROM roles WHERE company_id=$CO")"
t "3. filter peran Admin Cabang";          get h "/app/admin/users?role=$(role branch_admin)"; echo " $(grep -c 'href="/app/admin/users/[0-9]' $W/out.html) pengguna"

echo "== BUAT PENGGUNA =="
KASIR=$(role cashier)
t "4. kasir tanpa lokasi";                 post h /app/admin/users/new 'name=Siti Kasir' username=siti.kasir email=siti@kain.test role_id=$KASIR 'password=SitiKasir#2026'; echo " $(err)"
t "5. username sudah dipakai";             post h /app/admin/users/new 'name=Rina Dua' username=rina.bdg email=rina2@kain.test role_id=$KASIR "branch_ids[]=$BDG" 'password=SitiKasir#2026'; echo " $(err)"
t "6. lokasi perusahaan lain (id 999)";    post h /app/admin/users/new 'name=X' username=x.user email=x@kain.test role_id=$KASIR 'branch_ids[]=999' 'password=SitiKasir#2026'; echo " $(err)"
t "7. kasir Siti di BDG";                  post h /app/admin/users/new 'name=Siti Kasir' username=siti.kasir email=siti@kain.test role_id=$KASIR "branch_ids[]=$BDG" 'password=SitiKasir#2026'; echo
SITI=$(q "SELECT id FROM users WHERE username='siti.kasir'")
t "   tersimpan";                          echo "$(q "SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=$SITI") / lokasi $(q "SELECT GROUP_CONCAT(branch_id) FROM user_branches WHERE user_id=$SITI") / audit $(q "SELECT COUNT(*) FROM audit_logs WHERE action='company.user_created' AND entity_id='$SITI'")"
t "8. auditor (seluruh perusahaan)";       post h /app/admin/users/new 'name=Audi Auditor' username=audi.audit email=audi@kain.test role_id=$(role auditor) "branch_ids[]=$BDG" 'password=AudiAudit#2026'; echo " lokasi tersimpan: $(q "SELECT COUNT(*) FROM user_branches ub JOIN users u ON u.id=ub.user_id WHERE u.username='audi.audit'")"

echo "== KASIR (POS manage, tanpa void/retur) =="
login k siti.kasir 'SitiKasir#2026'
t "9. menu admin users";                   get k /app/admin/users; echo
t "10. buka shift";                        post k /app/finance/cash action=open opening_cash=300000; echo " shift: $(q "SELECT COUNT(*) FROM cashier_shifts WHERE user_id=$SITI AND status='open'")"
C=$(poscsrf k)
t "11. diskon 6% (batas kasir 5%)";        co k $C "{\"idempotency_key\":\"$(key)\",\"discount\":\"1800\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"20\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"30000\"}]}" | res
t "12. diskon 5%";                          co k $C "{\"idempotency_key\":\"$(key)\",\"discount\":\"1500\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"20\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"30000\"}]}" | res
SALE=$(q "SELECT id FROM sales ORDER BY id DESC LIMIT 1")
t "13. kasir coba void";                   post k /app/sales/history/$SALE action=void 'reason=Salah input barang' >/dev/null; get k /app/sales/history/$SALE >/dev/null; echo "$(flashmsg) | status $(q "SELECT status FROM sales WHERE id=$SALE")"
t "    tombol void tampil";                 echo "$(grep -c 'Void Transaksi' $W/out.html)"
t "14. form retur / pesanan baru";         echo "$(get k "/app/sales/returns/new?sale=$SALE") / $(get k /app/sales/orders/new)"
t "15. riwayat & daftar retur (lihat)";    echo "$(get k /app/sales/history) / $(get k /app/sales/returns)"
t "16. katalog (lihat) / produk baru";     echo "$(get k /app/products/catalog) / $(get k /app/products/catalog/new)"
t "17. pindah ke cabang JKT";              post k /app/branch/switch branch_id=$JKT >/dev/null; get k /app/dashboard >/dev/null; flashmsg

echo "== AUDITOR (hanya lihat) =="
login a audi.audit 'AudiAudit#2026'
t "18. riwayat / katalog / users / settings"; echo "$(get a /app/sales/history) / $(get a /app/products/catalog) / $(get a /app/admin/users) / $(get a /app/admin/settings)"
t "19. POS di cabang BDG";                 post a /app/branch/switch branch_id=$BDG >/dev/null; echo "$(get a /app/sales/pos)"
t "20. checkout langsung (JSON)";          co a "$(tok a /app/sales/history)" "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$BTK,\"uom\":\"pcs\",\"qty\":\"1\"}],\"payments\":[{\"method\":\"cash\",\"amount\":\"5000\"}]}" | res
t "21. void";                               post a /app/sales/history/$SALE action=void 'reason=Coba void auditor' >/dev/null; echo "status $(q "SELECT status FROM sales WHERE id=$SALE")"
t "22. buka/tutup shift";                   echo "$(post a /app/finance/cash action=open opening_cash=1000)"
t "23. buat pengguna";                      echo "$(post a /app/admin/users/new 'name=Hacker' username=hack.er email=h@kain.test role_id=$(role ho_admin) 'password=HackHack#2026') / $(q "SELECT COUNT(*) FROM users WHERE username='hack.er'")"
t "24. ubah pengaturan";                    post a /app/admin/settings company_name=Diretas prefix_INV=XX prefix_SO=SO prefix_RTN=RTN default_uom=m length_decimals=3 return_days=7 >/dev/null; echo "nama: $(q "SELECT name FROM companies WHERE id=$CO")"
t "25. ubah produk";                        echo "$(post a /app/products/catalog/1 name=Diretas) / $(q "SELECT name FROM products WHERE id=1")"

echo "== PERAN KUSTOM =="
t "26. peran tanpa menu";                   post h /app/admin/users/roles/new 'name=Kosong' scope=branch discount_limit=0; echo " $(flashmsg)"
t "27. sisipkan platform.* lewat form";     post h /app/admin/users/roles/new 'name=Penyusup' scope=company discount_limit=0 'groups[]=platform' 'perm[platform.companies]=manage'; echo " $(flashmsg)"
t "28. Kepala Cabang (sales.*, diskon 25)"; post h /app/admin/users/roles/new 'name=Kepala Cabang' 'description=Supervisi cabang' scope=branch discount_limit=25 'groups[]=sales' 'perm[finance.cash]=manage' 'perm[overview.cabang]=view' 'perm[products.catalog]=view'; echo
KC=$(q "SELECT id FROM roles WHERE company_id=$CO AND name='Kepala Cabang'")
t "    permission tersimpan";               q "SELECT GROUP_CONCAT(permission ORDER BY permission) FROM role_permissions WHERE role_id=$KC"
t "29. nama peran ganda";                   post h /app/admin/users/roles/new 'name=Kepala Cabang' scope=branch discount_limit=0 'perm[sales.pos]=view'; echo " $(err)"
DEDI=$(q "SELECT id FROM users WHERE username='dedi.bdg'")
login d dedi.bdg 'DediCab#2026'
t "30. dedi → Kepala Cabang (sesi berakhir)"; post h /app/admin/users/$DEDI action=save 'name=Dedi Kurnia' username=dedi.bdg email=dedi@kain.test role_id=$KC "branch_ids[]=$BDG" >/dev/null; echo "dashboard dedi: $(get d /app/dashboard)"
login d dedi.bdg 'DediCab#2026'
post d /app/account/password 'current_password=DediCab#2026' 'password=DediBaru#2026' 'password_confirmation=DediBaru#2026' >/dev/null
get d /app/sales/pos >/dev/null
t "31. batas diskon di POS dedi";           grep -o 'data-discount-limit="[0-9]*"' $W/out.html
t "32. ubah batas kasir 5 → 7 (tanpa relogin)"; post h /app/admin/users/roles/$KASIR action=save name=Kasir 'description=POS dan shift kasir.' scope=branch discount_limit=7 'perm[sales.pos]=manage' 'perm[sales.history]=view' 'perm[finance.cash]=manage'; get k /app/sales/pos >/dev/null; echo " $(grep -o 'data-discount-limit="[0-9]*"' $W/out.html)"
t "33. hapus peran yang dipakai";           post h /app/admin/users/roles/$KC action=delete >/dev/null; get h /app/admin/users/roles/$KC >/dev/null; echo "$(flashmsg)"
post h /app/admin/users/$DEDI action=save 'name=Dedi Kurnia' username=dedi.bdg email=dedi@kain.test role_id=$(role branch_admin) "branch_ids[]=$BDG" >/dev/null
t "34. hapus setelah tidak dipakai";        post h /app/admin/users/roles/$KC action=delete >/dev/null; echo "sisa: $(q "SELECT COUNT(*) FROM roles WHERE id=$KC") / audit $(q "SELECT COUNT(*) FROM audit_logs WHERE action='company.role_deleted'")"
t "35. HO Admin terkunci";                  post h /app/admin/users/roles/$(role ho_admin) action=save name=HO scope=branch discount_limit=0 'perm[sales.pos]=view' >/dev/null; echo "$(q "SELECT CONCAT(name,' / ',scope,' / ',(SELECT COUNT(*) FROM role_permissions WHERE role_id=r.id)) FROM roles r WHERE id=$(role ho_admin)")"

echo "== PENGAMAN AKUN =="
ANDI=$(q "SELECT id FROM users WHERE username='andi.w'")
t "36. HO ubah peran sendiri";              post h /app/admin/users/$ANDI action=save 'name=Andi Wijaya' username=andi.w email=andi@kain.test role_id=$KASIR "branch_ids[]=$BDG" >/dev/null; echo "peran: $(q "SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=$ANDI") / HO masih login: $(get h /app/admin/users)"
t "37. HO nonaktifkan diri";                post h /app/admin/users/$ANDI action=toggle >/dev/null; get h /app/admin/users/$ANDI >/dev/null; echo "$(flashmsg)"
t "38. email sudah dipakai";                post h /app/admin/users/$SITI action=save 'name=Siti Kasir' username=siti.kasir email=rina@kain.test role_id=$KASIR "branch_ids[]=$BDG"; echo " $(err)"
t "39. nonaktifkan Siti";                   post h /app/admin/users/$SITI action=toggle >/dev/null; echo "sesi siti: $(get k /app/dashboard) / login ulang: $(login k siti.kasir 'SitiKasir#2026'; get k /app/dashboard)"
post h /app/admin/users/$SITI action=toggle >/dev/null
t "40. password sementara (lemah)";         post h /app/admin/users/$SITI action=set_password new_password=abc; echo " $(err)"
t "41. password sementara";                 post h /app/admin/users/$SITI action=set_password 'new_password=Sementara#2026' >/dev/null; login k siti.kasir 'Sementara#2026'; get k /app/dashboard; echo " wajib ganti: $(q "SELECT must_change_password FROM users WHERE id=$SITI")"
t "42. pengguna perusahaan lain / vendor";   echo "$(get h /app/admin/users/$(q "SELECT id FROM users WHERE username='vendor.uji'"))"
t "43. Admin Cabang buka Users & Roles";     login r rina.bdg 'RinaCab#2026'; echo "$(get r /app/admin/users) / POST $(post r /app/admin/users/new 'name=Z' username=zz.zz email=z@kain.test role_id=$(role ho_admin) "branch_ids[]=$BDG" 'password=ZzzzZzzz#2026')"

echo "== SYSTEM SETTINGS =="
t "44. awalan ganda";                       post h /app/admin/settings company_name='PT Kain Nusantara' prefix_INV=PJ prefix_SO=PJ prefix_RTN=RTN default_uom=m length_decimals=3 return_days=7; echo " $(err)"
t "45. simpan pengaturan";                  post h /app/admin/settings company_name='PT Kain Nusantara Jaya' tax_id=01.234.567.8-901.000 'receipt_footer=Barang yang sudah dipotong tidak dapat ditukar' prefix_INV=pj prefix_SO=PSN prefix_RTN=RTR default_uom=yd length_decimals=2 return_days=3 address='Jl. Asia Afrika 1' phone=0227654321 email=info@kain.test; echo " $(q "SELECT GROUP_CONCAT(CONCAT(setting_key,'=',value) ORDER BY setting_key) FROM company_settings WHERE company_id=$CO")"
t "    audit";                              q "SELECT JSON_EXTRACT(meta,'$.changed') FROM audit_logs WHERE action='company.settings_updated' ORDER BY id DESC LIMIT 1"
login k siti.kasir 'Sementara#2026'; post k /app/account/password 'current_password=Sementara#2026' 'password=SitiBaru#2026' 'password_confirmation=SitiBaru#2026' >/dev/null
C=$(poscsrf k); get k /app/sales/pos >/dev/null
t "46. POS: presisi & satuan default";      echo "$(grep -o 'data-length-decimals="[0-9]"' $W/out.html) yard default: $(grep -c 'value="yd" checked' $W/out.html)"
read R1 <<< "$(q "SELECT id FROM rolls WHERE variant_id=$NVY AND branch_id=$BDG AND remaining_length > 5 ORDER BY id LIMIT 1")"
t "47. panjang 3 desimal (batas 2)";        co k $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"1.255\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"1.255\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"60000\"}]}" | res
t "48. 1,25 m → nomor awalan baru";         co k $C "{\"idempotency_key\":\"$(key)\",\"lines\":[{\"variant_id\":$NVY,\"uom\":\"m\",\"qty\":\"1.25\",\"rolls\":[{\"roll_id\":$R1,\"length\":\"1.250\"}]}],\"payments\":[{\"method\":\"cash\",\"amount\":\"60000\"}]}" | res
NEW=$(q "SELECT id FROM sales ORDER BY id DESC LIMIT 1")
t "49. struk: nama, NPWP, catatan";         get k /app/sales/receipt/$NEW >/dev/null; echo "$(grep -c 'PT Kain Nusantara Jaya' $W/out.html) $(grep -o 'NPWP [0-9.-]*' $W/out.html) | $(grep -c 'tidak dapat ditukar' $W/out.html)"
q "UPDATE sales SET created_at = NOW() - INTERVAL 5 DAY WHERE id=$NEW"
login r rina.bdg 'RinaCab#2026'
t "50. retur hari ke-5 (batas 3) cabang";   get r "/app/sales/returns/new?sale=$NEW" >/dev/null; echo "$(grep -o 'Batas retur 3 hari sudah lewat[^<]*' $W/out.html | head -1)"
t "51. halaman settings (HO)";              echo "$(get h /app/admin/settings) $(grep -o 'PJ/[A-Z0-9-]*/[0-9]*/0001' $W/out.html | head -1)"
