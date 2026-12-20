#!/bin/bash
# Jalankan semua uji end-to-end (atau suite tertentu): tests/run.sh [pos sales ... phase6]
#
# Prasyarat: PHP CLI, MySQL client, curl, python3, dan config/config.test.php yang menunjuk database *_test
# (salinan config.php dengan dbname=joinner_pos_test, base_url http://localhost:8099, upload_dir storage/uploads-test).
# Database utama tidak pernah disentuh. Port bisa diganti: TEST_PORT=8100 tests/run.sh
#
# Suite lama (pos, sales, products, users, stock3, purch4) mencetak hasil yang dibandingkan dengan tests/expected/.
# Suite baru (phase5, phase6, ...) memeriksa sendiri dan mencetak "---- N gagal".
# Perbarui baseline setelah perubahan perilaku yang disengaja: UPDATE_EXPECTED=1 tests/run.sh pos
cd "$(dirname "$0")"
source ./lib.sh
[ -f "$JOINNER_CONFIG" ] || { echo "Buat config/config.test.php terlebih dahulu (lihat README)."; exit 2; }

OLD="pos sales products users stock3 purch4"
NEW="phase5 phase6 phase7 phase8 phase9 phase10 phase11 i18n pages"
SUITES="${*:-$OLD $NEW}"

# Server uji.
STARTED=""
if ! curl -s -o /dev/null "$B/app/login"; then
    (cd "$ROOT" && php -S "localhost:${TEST_PORT:-8099}" -t public_html public_html/index.php > "$W/server.log" 2>&1) &
    STARTED=$!
    for i in $(seq 1 50); do curl -s -o /dev/null "$B/app/login" && break; sleep 0.2; done
fi
trap '[ -n "$STARTED" ] && kill $STARTED 2>/dev/null' EXIT
# Port bisa saja dipakai aplikasi lain: jangan kirim data uji ke sana.
curl -s "$B/app/login" | grep -q 'Joinner POS' || { echo "Port ${TEST_PORT:-8099} dipakai aplikasi lain. Pakai port lain: TEST_PORT=8110 tests/run.sh"; exit 2; }
: > "$W/server.log"

restore() { $MYSQL -e "DROP DATABASE IF EXISTS \`$TEST_DB\`; CREATE DATABASE \`$TEST_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    $MYSQL "$TEST_DB" < "$1"; php "$ROOT/database/migrate.php" > /dev/null; rm -rf "$ROOT/storage/uploads-test" "$ROOT/storage/backups-test" "$ROOT/storage/logs-test" "$W"/jar-*; rm -f "$ROOT"/storage/cache/*.cache; }
# Normalisasi bagian yang bergantung tanggal agar baseline tetap berlaku di bulan lain.
norm() { sed -E -e "s#/$(date +%y%m)/#/YYMM/#g" -e "s#-$(date +%y%m)#-YYMM#g" -e "s#$(date +%Y-%m-%d)#TODAY#g" -e "s#jatuh tempo [0-9]{4}-[0-9]{2}-[0-9]{2}#jatuh tempo DATE#g"; }

bash ./setup.sh || { echo "Setup gagal."; exit 1; }
failed=0
for s in $SUITES; do
    [ -f "suites/$s.sh" ] || continue
    restore "$W/base.sql"
    case " $NEW " in *" $s "*)
        # Bangun ulang data demo bila ada migrasi atau generator yang lebih baru dari snapshot.
        if [ -f "$W/seeded.sql" ] && [ -n "$(find "$ROOT/database" "$ROOT/app/DemoTransactions.php" "$ROOT/app/Company.php" -newer "$W/seeded.sql" \( -name "*.sql" -o -name DemoTransactions.php -o -name Company.php \) | head -1)" ]; then
            rm -f "$W/seeded.sql"
        fi
        # Data demo relatif terhadap hari ini: snapshot dari hari lain dibuat ulang agar "kemarin"/"bulan ini" tetap berisi.
        if [ -f "$W/seeded.sql" ] && [ "$(date -r "$W/seeded.sql" +%Y-%m-%d)" != "$(date +%Y-%m-%d)" ]; then
            rm -f "$W/seeded.sql"
        fi
        if [ ! -f "$W/seeded.sql" ]; then
            q "UPDATE branches SET region='Jawa Barat' WHERE code IN ('BDG-01','GDG-PUSAT'); UPDATE branches SET region='DKI Jakarta' WHERE code='JKT-01'"
            php "$ROOT/database/seed-transactions.php" --company=KAIN-NUSA --days=90 --at=07:00 > /dev/null || { echo "Data demo gagal dibuat."; exit 1; }
            mysqldump ${TEST_MYSQL_ARGS:--uroot} --set-gtid-purged=OFF "$TEST_DB" > "$W/seeded.sql"
        fi
        restore "$W/seeded.sql"
        bash "suites/$s.sh" > "$W/$s.out" 2>&1
        n=$(grep -c '^FAIL' "$W/$s.out")
        tail -1 "$W/$s.out" | grep -q -- '---- 0 gagal' && [ "$n" = 0 ] && printf '%-10s OK   (%s pemeriksaan)\n' "$s" "$(grep -c '^OK' "$W/$s.out")" \
            || { printf '%-10s GAGAL (%s)\n' "$s" "$n"; grep '^FAIL' "$W/$s.out" | head -10; failed=$((failed+1)); }
        ;;
    *)
        bash "suites/$s.sh" 2>&1 | norm > "$W/$s.out"
        if [ -n "$UPDATE_EXPECTED" ]; then cp "$W/$s.out" "expected/$s.txt"; echo "$s: baseline diperbarui"; continue; fi
        if diff -q "expected/$s.txt" "$W/$s.out" > /dev/null; then printf '%-10s OK   (sama dengan baseline)\n' "$s"
        else printf '%-10s GAGAL (beda dari baseline)\n' "$s"; diff "expected/$s.txt" "$W/$s.out" | head -20; failed=$((failed+1)); fi
        ;;
    esac
done
if grep -aiqE "PHP (warning|fatal|deprecated|notice)" "$W/server.log"; then
    echo "Pesan PHP di log server:"; grep -aiE "PHP (warning|fatal|deprecated|notice)" "$W/server.log" | sort | uniq -c | head; failed=$((failed+1))
fi
echo "==== $([ $failed = 0 ] && echo 'SEMUA LOLOS' || echo "$failed suite gagal")"
exit $failed
