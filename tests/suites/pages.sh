#!/bin/bash
# Buka semua halaman untuk tiap peran (termasuk Super Admin platform): tidak boleh ada 500 atau pesan error PHP.
source "$(dirname "$0")/../lib.sh"
fail=0
ok() { echo "OK   $1"; }
bad() { echo "FAIL $1"; fail=$((fail+1)); }
K=$(q "SELECT username FROM users WHERE username LIKE 'kasir1.%bdg01'")
HASH=$(php -r 'echo password_hash("KasirUji#2026", PASSWORD_DEFAULT);')
q "UPDATE users SET password_hash='$HASH', must_change_password=0 WHERE username='$K'"
python3 "$T/pages-crawl.py" "$B" "vendor.uji:VendorTest#2026" "andi.w:AndiHO#20261" "rina.bdg:RinaCab#2026" "wawan.gdg:WawanGdg#2026" "$K:KasirUji#2026" > "$W/pages.txt" || bad "perayap berhenti"
while read -r kind user rest; do
    case "$kind" in
        ERR) bad "$user: $rest" ;;
        HAL) [ "$rest" -ge 8 ] && ok "$user: $rest halaman dibuka" || bad "$user: hanya $rest halaman terjangkau" ;;
    esac
done < "$W/pages.txt"
# Audit platform: halaman pertama berisi, nomor halaman berlebih kembali ke halaman terakhir.
login v vendor.uji 'VendorTest#2026'
for u in "" "?page=2" "?page=999" "?q=tidak-ada-hasil"; do
    c=$(get v "/app/platform/audit$u"); [ "$c" = 200 ] && ok "audit platform$u ($c)" || bad "audit platform$u: $c"
done
echo "---- $fail gagal"
