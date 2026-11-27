#!/bin/bash
# Bangun database uji dari nol: migrasi, Super Admin, perusahaan, Admin HO, 3 lokasi, admin lokasi, dan data demo produk.
# Dipanggil run.sh (server uji harus sudah jalan). Hasilnya disimpan sebagai snapshot $W/base.sql.
set -e
source "$(dirname "$0")/lib.sh"
$MYSQL -e "DROP DATABASE IF EXISTS \`$TEST_DB\`; CREATE DATABASE \`$TEST_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php "$ROOT/database/migrate.php" > /dev/null
printf 'VendorTest#2026\nVendorTest#2026\n' | php "$ROOT/database/create-super-admin.php" --name="Vendor Uji" --username=vendor.uji --email=vendor@uji.test > /dev/null 2>&1
rm -rf "$ROOT/storage/uploads-test"
login v vendor.uji 'VendorTest#2026'
post v /app/platform/companies action=create code=KAIN-NUSA 'name=PT Kain Nusantara' >/dev/null
CID=$(q "SELECT id FROM companies WHERE code='KAIN-NUSA'")
post v /app/platform/admins action=create company_id=$CID 'name=Andi Wijaya' username=andi.w email=andi@kain.test 'password=AndiHO#20261' >/dev/null
login h andi.w 'AndiHO#20261'
post h /app/admin/branches action=create type=central_warehouse 'name=Gudang Pusat Cimahi' code=GDG-PUSAT >/dev/null
post h /app/admin/branches action=create type=branch 'name=Cabang Bandung' code=BDG-01 'address=Jl. Otista 12, Bandung' phone=0221234567 >/dev/null
post h /app/admin/branches action=create type=branch 'name=Cabang Jakarta' code=JKT-01 >/dev/null
GDG=$(q "SELECT id FROM branches WHERE code='GDG-PUSAT'"); BDG=$(q "SELECT id FROM branches WHERE code='BDG-01'")
post h /app/admin/branches/$BDG action=create 'name=Rina Lestari' username=rina.bdg email=rina@kain.test 'password=RinaCab#2026' >/dev/null
post h /app/admin/branches/$BDG action=create 'name=Dedi Kurnia' username=dedi.bdg email=dedi@kain.test 'password=DediCab#2026' >/dev/null
post h /app/admin/branches/$GDG action=create 'name=Wawan Setiawan' username=wawan.gdg email=wawan@kain.test 'password=WawanGdg#2026' >/dev/null
post h /app/products/catalog action=seed_demo >/dev/null
mysqldump ${TEST_MYSQL_ARGS:--uroot} --set-gtid-purged=OFF "$TEST_DB" > "$W/base.sql"
echo "setup: $(q "SELECT COUNT(*) FROM users") pengguna, $(q "SELECT COUNT(*) FROM branches") lokasi, $(q "SELECT COUNT(*) FROM rolls") roll"
