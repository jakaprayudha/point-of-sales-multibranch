#!/bin/bash
source "$(dirname "$0")/../lib.sh"
flashmsg() { grep -o 'class="notice [a-z]*"[^<]*<svg[^>]*>.*</svg><span>[^<]*' "$W/out.html" | sed 's/.*<span>//' | head -1; }
# post multipart: mpost <user> <path> -F ... (token diambil dari halaman)
mpost() { local u=$1 p=$2; shift 2; local T; T=$(tok $u "$p"); curl -s -c "$(jar $u)" -b "$(jar $u)" -o "$W/out.html" -w '%{http_code} %{redirect_url}' "$B$p" -F "csrf=$T" "$@"; }

login h andi.w 'AndiHO#20261'
echo "== KATEGORI =="
t "1. katalog (data demo)";                 get h /app/products/catalog; echo " $(grep -c 'href="/app/products/catalog/[0-9]' $W/out.html) produk"
t "2. tambah 'Kain Sintetis'";              post h /app/products/categories action=save 'name=Kain Sintetis'; echo
KS=$(q "SELECT id FROM product_categories WHERE name='Kain Sintetis'")
t "3. subkategori 'Polyester'";             post h /app/products/categories action=save name=Polyester parent_id=$KS; echo
PL=$(q "SELECT id FROM product_categories WHERE name='Polyester'")
t "4. nama ganda";                          post h /app/products/categories action=save name=Polyester; echo " $(grep -o 'Nama kategori sudah dipakai' $W/out.html | head -1)"
t "5. sub dari subkategori (3 tingkat)";    post h /app/products/categories action=save name=Microfiber parent_id=$PL; echo " $(grep -o 'Pilih kategori utama sebagai induk' $W/out.html | head -1)"
t "6. jadikan induk yg punya anak sbg anak"; KT=$(q "SELECT id FROM product_categories WHERE name='Katun'"); post h /app/products/categories action=save id=$KS 'name=Kain Sintetis' parent_id=$KT; echo " $(grep -o 'punya subkategori[^<]*' $W/out.html | head -1)"
t "7. nonaktifkan Polyester";               post h /app/products/categories action=toggle id=$PL >/dev/null; q "SELECT is_active FROM product_categories WHERE id=$PL"; post h /app/products/categories action=toggle id=$PL >/dev/null

echo "== PRODUK =="
t "8. form produk baru";                    get h /app/products/catalog/new; echo
t "9. simpan kosong";                       mpost h /app/products/catalog/new -F name= -F code= -F sell_mode=length; echo " $(grep -o 'Nama produk wajib\|Kode 2–40\|Tambahkan minimal satu varian' $W/out.html | sort -u | tr '\n' ',')"
t "10. produk baru + 2 varian + foto";      mpost h /app/products/catalog/new -F 'name=Polyester Twill' -F code=pl-500 -F category_id=$PL -F brand=Sinar -F 'material=100% polyester' -F width_cm=150 -F gsm=120,5 -F sell_mode=length -F is_active=1 \
    -F 'variants[0][color_name]=Hitam' -F 'variants[0][color_hex]=#111111' -F 'variants[0][sku]=pl-500-blk' -F 'variants[0][price]=28.000' -F 'variants[0][is_active]=1' \
    -F 'variants[1][color_name]=Putih' -F 'variants[1][sku]=PL-500-WHT' -F 'variants[1][barcode]=PLW-0001' -F 'variants[1][grade]=A' -F 'variants[1][price]=27000' -F 'variants[1][is_active]=1' \
    -F "photo=@$T/fixtures/test-photo.png;type=image/png"; echo
PID=$(q "SELECT id FROM products WHERE code='PL-500'")
t "    tersimpan";                           q "SELECT CONCAT(code,' | ',name,' | lebar ',width_cm,' | gsm ',gsm,' | ',sell_mode,'/',base_uom,' | foto ',IF(photo_path IS NULL,'tidak','ada')) FROM products WHERE id=$PID"
t "    varian";                              q "SELECT GROUP_CONCAT(CONCAT(sku,' ',barcode,' ',price,' ',IFNULL(grade,'-')) SEPARATOR ' | ') FROM product_variants WHERE product_id=$PID"
EAN=$(q "SELECT barcode FROM product_variants WHERE sku='PL-500-BLK'")
t "    check digit EAN otomatis";            php -r '$e=$argv[1]; $s=0; foreach (str_split(substr($e,0,12)) as $i=>$d) $s+=$d*($i%2?3:1); echo strlen($e)==13 && ((10-$s%10)%10)==(int)$e[12] ? "valid" : "SALAH", "\n";' "$EAN"
t "    foto (tipe, ukuran diperkecil)";      curl -s -b "$(jar h)" -o "$W/photo.out" -w '%{http_code} %{content_type} ' "$B/app/files/product/$PID"; php -r '$i=getimagesize($argv[1]); echo $i[0],"x",$i[1],"\n";' "$W/photo.out"
t "    file foto di luar public_html";       q "SELECT photo_path REGEXP '^products/[0-9]+/[0-9a-f]{24}[.]png$' FROM products WHERE id=$PID"
t "11. SKU sama dgn produk lain";            mpost h /app/products/catalog/new -F 'name=Uji' -F code=UJ-1 -F sell_mode=length -F 'variants[0][color_name]=Navy' -F 'variants[0][sku]=KT-001-NVY' -F 'variants[0][price]=1000' -F 'variants[0][is_active]=1'; echo " $(grep -o 'SKU KT-001-NVY sudah dipakai produk lain' $W/out.html | head -1)"
t "12. file palsu sebagai foto";             mpost h /app/products/catalog/new -F 'name=Uji' -F code=UJ-2 -F sell_mode=unit -F 'variants[0][color_name]=Putih' -F 'variants[0][sku]=UJ-2-W' -F 'variants[0][price]=1000' -F 'variants[0][is_active]=1' -F "photo=@$T/fixtures/fake.png;type=image/png"; echo " $(grep -o 'Foto harus berformat[^<]*' $W/out.html | head -1)"
V1=$(q "SELECT id FROM product_variants WHERE sku='PL-500-BLK'"); V2=$(q "SELECT id FROM product_variants WHERE sku='PL-500-WHT'")
t "13. ubah harga, tambah & nonaktifkan varian"; mpost h /app/products/catalog/$PID -F 'name=Polyester Twill' -F code=PL-500 -F category_id=$PL -F sell_mode=length -F is_active=1 \
    -F "variants[0][id]=$V1" -F 'variants[0][color_name]=Hitam' -F 'variants[0][sku]=PL-500-BLK' -F 'variants[0][price]=30000' -F 'variants[0][is_active]=1' \
    -F "variants[1][id]=$V2" -F 'variants[1][color_name]=Putih' -F 'variants[1][sku]=PL-500-WHT' -F 'variants[1][barcode]=PLW-0001' -F 'variants[1][price]=27000' -F 'variants[1][is_active]=0' \
    -F 'variants[2][color_name]=Merah Marun' -F 'variants[2][sku]=PL-500-MER' -F 'variants[2][price]=29000' -F 'variants[2][is_active]=1'; echo
t "    hasil";                               q "SELECT GROUP_CONCAT(CONCAT(sku,'=',price,IF(is_active,'',' (nonaktif)')) ORDER BY id SEPARATOR ' | ') FROM product_variants WHERE product_id=$PID"
t "    audit perubahan harga";               q "SELECT meta FROM audit_logs WHERE action='products.price_changed' ORDER BY id DESC LIMIT 1"
t "    barcode lama tetap";                  q "SELECT IF(barcode='$EAN','tetap','BERUBAH') FROM product_variants WHERE id=$V1"
KTP=$(q "SELECT id FROM products WHERE code='KT-001'")
t "14. ubah mode jual produk ber-stok";      get h /app/products/catalog/$KTP >/dev/null; grep -o 'Terkunci karena produk sudah punya stok' $W/out.html | head -1
KV=$(q "SELECT id FROM product_variants WHERE sku='KT-001-WHT'")
mpost h /app/products/catalog/$KTP -F 'name=Katun Premium' -F code=KT-001 -F sell_mode=unit -F is_active=1 -F "variants[0][id]=$KV" -F 'variants[0][color_name]=Putih' -F 'variants[0][sku]=KT-001-WHT' -F 'variants[0][price]=38000' -F 'variants[0][is_active]=1' >/dev/null
t "    ditolak";                             echo "$(grep -o 'Mode jual tidak dapat diubah[^<]*' $W/out.html | head -1) | mode: $(q "SELECT sell_mode FROM products WHERE id=$KTP")"
t "15. hapus foto";                          mpost h /app/products/catalog/$PID -F 'name=Polyester Twill' -F code=PL-500 -F sell_mode=length -F is_active=1 -F remove_photo=1 -F "variants[0][id]=$V1" -F 'variants[0][color_name]=Hitam' -F 'variants[0][sku]=PL-500-BLK' -F 'variants[0][price]=30000' -F 'variants[0][is_active]=1' >/dev/null; echo "$(q "SELECT IFNULL(photo_path,'kosong') FROM products WHERE id=$PID") / file foto: $(ls $ROOT/storage/uploads-test/products/1/ 2>/dev/null | wc -l | tr -d ' ')"
t "16. foto produk tak dikenal";             curl -s -b "$(jar h)" -o /dev/null -w '%{http_code}\n' "$B/app/files/product/999999"
t "17. filter katalog per kategori induk";   get h "/app/products/catalog?category=$KS&status=" >/dev/null; grep -o 'Polyester Twill' $W/out.html | head -1
t "18. halaman varian (stok kosong)";        get h "/app/products/variants?stock=empty" >/dev/null; echo "200 $(grep -o 'PL-500-[A-Z]*' $W/out.html | sort -u | tr '\n' ' ')"

echo "== AKSES ADMIN CABANG =="
login r rina.bdg 'RinaCab#2026'
post r /app/account/password 'current_password=RinaCab#2026' 'password=RinaBaru#2026' 'password_confirmation=RinaBaru#2026' >/dev/null
t "19. katalog (lihat)";                     get r /app/products/catalog; echo " tombol tambah: $(grep -c 'catalog/new' $W/out.html)"
t "20. form produk baru";                    get r /app/products/catalog/new; echo
t "21. coba ubah nama produk";               mpost r /app/products/catalog/$PID -F 'name=DIUBAH CABANG' -F code=PL-500 -F sell_mode=length >/dev/null; q "SELECT name FROM products WHERE id=$PID"
t "22. kategori: tambah";                    post r /app/products/categories action=save name=Hack >/dev/null; q "SELECT COUNT(*) FROM product_categories WHERE name='Hack'"
t "23. barcode (boleh cetak)";               get r /app/products/barcode; echo

echo "== LABEL =="
T=$(tok r /app/products/barcode)
curl -s -b "$(jar r)" -o "$W/labels.html" -w '24. cetak 3+2 label varian               %{http_code}' "$B/app/products/barcode/print" -d csrf=$T -d kind=variant -d size=50x30 -d show_price=1 -d "qty[$V1]=3" -d "qty[$KV]=2"; echo " $(grep -c 'class="label"' $W/labels.html) label"
R2=$(q "SELECT GROUP_CONCAT(id) FROM (SELECT id FROM rolls WHERE branch_id=(SELECT id FROM branches WHERE code='BDG-01') LIMIT 4) x")
curl -s -b "$(jar r)" -o "$W/labels-roll.html" -w '25. cetak 4 label roll (A4)               %{http_code}' "$B/app/products/barcode/print" -d csrf=$T -d kind=roll -d size=a4 $(echo $R2 | tr ',' '\n' | sed 's/^/-d roll[]=/' | tr '\n' ' '); echo " $(grep -c 'class="label"' $W/labels-roll.html) label"
t "26. cetak tanpa pilihan";                 curl -s -b "$(jar r)" -o /dev/null -w '%{http_code} %{redirect_url}\n' "$B/app/products/barcode/print" -d csrf=$T -d kind=variant
grep -iE 'warning|fatal|deprecated|exception' $W/server.log | head -5
