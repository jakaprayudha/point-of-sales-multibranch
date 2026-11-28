#!/bin/bash
# Cek terjemahan: rayapi halaman dalam English; gagal bila ada teks UI berbahasa Indonesia yang belum ada di lang/en.php
# (atau di tests/i18n-allow.txt untuk teks yang memang dibiarkan, misalnya nama khas Indonesia).
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);')
q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
q "UPDATE users SET locale='en' WHERE username IN ('andi.w', 'rina.bdg', 'wawan.gdg', '$K')"
# Data pengguna (nama produk, pelanggan, lokasi, dll.) bukan teks UI.
{ for sql in "SELECT name FROM products" "SELECT name FROM customers" "SELECT name FROM suppliers" "SELECT name FROM users" "SELECT name FROM branches" "SELECT name FROM product_categories" \
    "SELECT color_name FROM product_variants" "SELECT name FROM companies" "SELECT region FROM branches" "SELECT name FROM expense_categories" "SELECT name FROM customer_groups" \
    "SELECT name FROM roles" "SELECT DISTINCT description FROM sale_lines" "SELECT DISTINCT note FROM transfers" "SELECT DISTINCT note FROM sales_orders" "SELECT DISTINCT description FROM expenses" \
    "SELECT DISTINCT title FROM notifications" "SELECT DISTINCT body FROM notifications" "SELECT DISTINCT note FROM purchase_orders" "SELECT DISTINCT reason FROM purchase_returns" "SELECT DISTINCT address FROM branches" \
    "SELECT DISTINCT void_reason FROM sales" "SELECT DISTINCT reason FROM sales_returns" "SELECT DISTINCT note FROM stock_opnames" "SELECT DISTINCT name FROM promotions" "SELECT DISTINCT note FROM inventory_movements" "SELECT code FROM branches" "SELECT roll_code FROM rolls" "SELECT sku FROM product_variants" "SELECT username FROM users" \
    "SELECT CONCAT(username, ' · ', email) FROM users" "SELECT CONCAT(code, ' · ', name) FROM branches" "SELECT DISTINCT bin_location FROM rolls" "SELECT DISTINCT cancel_reason FROM sales_orders" "SELECT DISTINCT receive_note FROM transfers"; do
    q "$sql" 2>/dev/null; done; } | sed 's/[[:space:]]\+/ /g' > $W/i18n-data.txt
python3 $T/i18n-crawl.py "$B" $W/i18n.json $W/i18n-data.txt "andi.w:AndiHO#20261" "rina.bdg:RinaCab#2026" "wawan.gdg:WawanGdg#2026" "$K:KasirUji#2026" > $W/i18n-summary.txt
read PAGES LEFT < $W/i18n-summary.txt
[ "$PAGES" -ge 150 ] && ok "Halaman English dirayapi ($PAGES)" || bad "terlalu sedikit halaman dirayapi ($PAGES)"
python3 - "$W/i18n.json" "$T/i18n-allow.txt" <<'PY' > $W/i18n-missing.txt
import json, sys
d = json.load(open(sys.argv[1]))
allow = set(l.rstrip('\n') for l in open(sys.argv[2], encoding='utf-8') if l.strip() and not l.startswith('#'))
for t, n, url in d['left']:
    if t not in allow: print(f"{t}\t{url}")
PY
N=$(wc -l < $W/i18n-missing.txt | tr -d ' ')
if [ "$N" = 0 ]; then ok "Semua teks UI punya terjemahan English"; else bad "$N teks belum diterjemahkan (tambahkan ke lang/en.php):"; head -40 $W/i18n-missing.txt; fi
q "UPDATE users SET locale='id'"
echo "---- $fail gagal"
