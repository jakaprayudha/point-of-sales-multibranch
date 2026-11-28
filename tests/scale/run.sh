#!/bin/bash
# Uji skala: salin data demo uji ke database terpisah (*_scale), isi N penjualan sintetis, lalu ukur
# waktu halaman berat dan kueri yang memeriksa baris terbanyak (performance_schema).
#
#   tests/scale/run.sh [jumlah=1000000] [bulan=36]        SKIP_GEN=1 untuk memakai data yang sudah dibuat
#   ARCHIVE=1 tests/scale/run.sh ...                       juga uji arsip (> 24 bulan) dan pastikan neraca tidak berubah
#
# Prasyarat: tests/run.sh pernah dijalankan (tests/.work/seeded.sql ada) dan config/config.test.php.
# Database utama dan database uji tidak disentuh.
set -e
cd "$(dirname "$0")/.."
T=$(pwd); ROOT=$(cd .. && pwd); W="$T/.work"; mkdir -p "$W"
N=${1:-1000000}; MONTHS=${2:-36}
PORT=${SCALE_PORT:-8097}; B="http://localhost:$PORT"
MYSQL="mysql ${TEST_MYSQL_ARGS:--uroot}"
CONF="$ROOT/config/config.scale.php"
[ -f "$ROOT/config/config.test.php" ] || { echo "config/config.test.php belum ada."; exit 2; }
[ -f "$W/seeded.sql" ] || { echo "Jalankan tests/run.sh phase10 dulu agar tests/.work/seeded.sql tersedia."; exit 2; }
sed -e 's/dbname=[A-Za-z0-9_]*/dbname=joinner_pos_scale/' -e "s#http://localhost:[0-9]*#$B#" "$ROOT/config/config.test.php" > "$CONF"
export JOINNER_CONFIG="$CONF"
DB=joinner_pos_scale

if [ -z "$SKIP_GEN" ]; then
    $MYSQL -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    $MYSQL $DB < "$W/seeded.sql"
    php "$ROOT/database/migrate.php" > /dev/null
    php "$T/scale/generate.php" "$N" "$MONTHS"
else
    php "$ROOT/database/migrate.php" > /dev/null
fi
rm -f "$ROOT"/storage/cache/*.cache
ERRLOG="$ROOT/storage/logs-test/php-error.log"; ERR0=$( [ -f "$ERRLOG" ] && wc -l < "$ERRLOG" || echo 0 )
echo "Data: $($MYSQL $DB -N -e "SELECT CONCAT(FORMAT(COUNT(*),0), ' penjualan, ', FORMAT((SELECT COUNT(*) FROM sale_lines),0), ' baris, ', FORMAT((SELECT COUNT(*) FROM inventory_movements),0), ' mutasi stok') FROM sales")"

! lsof -iTCP:$PORT -sTCP:LISTEN >/dev/null 2>&1 || { echo "Port $PORT sudah dipakai; set SCALE_PORT."; exit 2; }
(cd "$ROOT" && exec php -S "localhost:$PORT" -t public_html public_html/index.php > "$W/scale-server.log" 2>&1) &
SRV=$!; trap 'kill $SRV 2>/dev/null' EXIT
for i in $(seq 1 50); do curl -s -o /dev/null "$B/app/login" && break; sleep 0.2; done
JAR="$W/jar-scale"; rm -f "$JAR"
TOK=$(curl -s -c "$JAR" -b "$JAR" "$B/app/login" | sed -n 's/.*name="csrf" value="\([a-f0-9]*\)".*/\1/p' | head -1)
curl -s -c "$JAR" -b "$JAR" -o /dev/null "$B/app/login" -d csrf=$TOK --data-urlencode login=andi.w --data-urlencode 'password=AndiHO#20261'

$MYSQL -e "TRUNCATE performance_schema.events_statements_summary_by_digest" 2>/dev/null || true
Y=$(date +%Y); M1=$(date +%Y-%m-01)
PAGES="/app/dashboard?fresh=1
/app/reports/sales?range=mtd
/app/reports/sales?tab=branch&range=ytd
/app/reports/sales?tab=cashier&range=mtd
/app/reports/sales?tab=product&range=mtd
/app/reports/sales?tab=payment&range=ytd
/app/reports/sales?tab=detail&range=mtd
/app/reports/margin?range=ytd
/app/reports/branches?range=ytd
/app/reports/financials?from=$Y-01-01&to=$(date +%Y-%m-%d)
/app/reports/financials?view=balance
/app/reports/risk
/app/finance/pph
/app/finance/journal?from=$M1&to=$(date +%Y-%m-%d)
/app/sales/history
/app/sales/history?q=SCL
/app/inventory/ledger
/app/customers/list
/app/reports/staff?range=mtd"
printf '%-62s %6s %8s\n' "Halaman" "HTTP" "detik"
SLOW=0
while read -r p; do
    r=$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{time_total}' "$B$p")
    printf '%-62s %6s %8s\n' "$p" ${r% *} ${r#* }
    awk -v t="${r#* }" 'BEGIN{exit !(t > 3)}' && SLOW=$((SLOW+1))
done <<< "$PAGES"

echo
echo "Kueri teratas menurut total waktu (rows examined / rows sent, tanpa indeks):"
$MYSQL -e "SELECT ROUND(SUM_TIMER_WAIT/1e12, 2) AS detik, COUNT_STAR AS n, SUM_ROWS_EXAMINED AS diperiksa, SUM_ROWS_SENT AS dikirim, SUM_NO_INDEX_USED AS tanpa_indeks,
    LEFT(REGEXP_REPLACE(DIGEST_TEXT, '\\\\s+', ' '), 150) AS kueri FROM performance_schema.events_statements_summary_by_digest
    WHERE SCHEMA_NAME = '$DB' ORDER BY SUM_TIMER_WAIT DESC LIMIT 15" 2>/dev/null || echo "(performance_schema tidak tersedia)"
grep -aiE "PHP (warning|fatal)" "$W/scale-server.log" | head -5 || true
if [ -f "$ERRLOG" ] && [ "$(wc -l < "$ERRLOG")" -gt "$ERR0" ]; then echo "Error PHP selama uji:"; tail -n +$((ERR0+1)) "$ERRLOG" | grep -a "PHP" | cut -c1-220 | head -5; SLOW=$((SLOW+100)); fi
if [ -n "$ARCHIVE" ]; then
    BSQ='$c=(int)db()->query("SELECT id FROM companies WHERE code=\"KAIN-NUSA\"")->fetchColumn(); $ids=array_map("intval", db()->query("SELECT id FROM branches WHERE company_id=$c")->fetchAll(PDO::FETCH_COLUMN)); $b=Financials::balanceSheet($c,$ids,today()); printf("%.2f/%.2f/%.2f", $b["assets"], $b["earnings"], $b["liabilities"]);'
    B0=$(php -r 'require "'"$ROOT"'/app/bootstrap.php"; '"$BSQ")
    php "$ROOT/database/archive.php" --company=KAIN-NUSA
    B1=$(php -r 'require "'"$ROOT"'/app/bootstrap.php"; '"$BSQ")
    [ "$B0" = "$B1" ] && echo "Neraca sebelum = sesudah arsip ($B0)" || { echo "NERACA BERUBAH: $B0 -> $B1"; SLOW=$((SLOW+100)); }
fi
echo "==== Halaman > 3 detik: $SLOW"
