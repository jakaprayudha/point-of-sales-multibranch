# Helper uji Joinner POS. Dimuat oleh setiap suite: source "$(dirname "$0")/../lib.sh"
# Semua uji memakai database terpisah dari config/config.test.php (wajib *_test), tidak pernah database utama.
T=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$T/.." && pwd)
W="$T/.work"
mkdir -p "$W"
export JOINNER_CONFIG="$ROOT/config/config.test.php"
B="http://localhost:${TEST_PORT:-8099}"
TEST_DB=$(php -r '$c = require getenv("JOINNER_CONFIG"); preg_match("/dbname=([^;]+)/", $c["db"]["dsn"] ?? "", $m); echo $m[1] ?? "";' 2>/dev/null)
case "$TEST_DB" in *_test) ;; *) echo "Berhenti: database uji di config.test.php harus berakhiran _test (sekarang: '$TEST_DB')." >&2; exit 2 ;; esac
MYSQL="mysql ${TEST_MYSQL_ARGS:--uroot}"
q() { $MYSQL "$TEST_DB" -N -e "$1"; }
jar() { echo "$W/jar-$1"; }
tok() { curl -s -c "$(jar $1)" -b "$(jar $1)" "$B$2" | sed -n 's/.*name="csrf" value="\([a-f0-9]*\)".*/\1/p' | head -1; }
login() { rm -f "$(jar $1)"; local T; T=$(tok $1 /app/login); curl -s -c "$(jar $1)" -b "$(jar $1)" -o /dev/null "$B/app/login" -d csrf=$T --data-urlencode "login=$2" --data-urlencode "password=$3"; }
# post <user> <path> key=value ...  -> mencetak kode HTTP
post() { local u=$1 p=$2; shift 2; local T; T=$(tok $u "$p"); local args=(-d "csrf=$T"); for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    curl -s -c "$(jar $u)" -b "$(jar $u)" -o "$W/out.html" -w '%{http_code}' "$B$p" "${args[@]}"; }
get() { curl -s -c "$(jar $1)" -b "$(jar $1)" -o "$W/out.html" -w '%{http_code}' "$B$2"; }
poscsrf() { curl -s -c "$(jar $1)" -b "$(jar $1)" "$B/app/sales/pos" | sed -n 's/.*data-csrf="\([a-f0-9]*\)".*/\1/p' | head -1; }
key() { uuidgen | tr 'A-Z' 'a-z'; }
co() { curl -s -c "$(jar $1)" -b "$(jar $1)" -H 'Content-Type: application/json' -H "X-CSRF-Token: $2" -d "$3" "$B/app/sales/pos/checkout"; }
t() { printf '%-50s' "$1"; }
# Portabel macOS (BSD) dan Linux (GNU, CI): ubah file di tempat, dan tanggal relatif ("-29 days", "+3 days").
sedi() { if sed --version >/dev/null 2>&1; then sed -i "$@"; else sed -i '' "$@"; fi; }
dshift() { php -r 'echo date("Y-m-d", strtotime($argv[1]));' -- "$1"; }
