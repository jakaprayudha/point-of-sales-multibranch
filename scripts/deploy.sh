#!/bin/bash
# Deploy ke server lewat SSH. Pengaturan server ada di scripts/deploy.env (lihat deploy.env.example).
#
#   scripts/deploy.sh             deploy commit terakhir (HEAD)
#   scripts/deploy.sh --dry-run   tampilkan yang akan berubah, tanpa mengubah server
#   scripts/deploy.sh --yes       tanpa pertanyaan konfirmasi
#   scripts/deploy.sh 1a2b3c4     deploy commit tertentu (mis. kembali ke versi sebelumnya)
#
# Yang dikirim hanya isi commit, bukan perubahan yang belum di-commit.
# config/config.php dan isi storage/ di server tidak pernah disentuh.
# Bila ada migrasi baru, database server dibackup dulu ke storage/backups.
set -euo pipefail
cd "$(dirname "$0")/.."

die() { echo "GAGAL: $*" >&2; exit 1; }
step() { echo; echo "==> $*"; }

DRY=0; YES=0; REF=HEAD
for a in "$@"; do
  case "$a" in
    --dry-run) DRY=1 ;;
    --yes|-y) YES=1 ;;
    -h|--help) sed -n '2,12p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
    -*) die "opsi tidak dikenal: $a" ;;
    *) REF="$a" ;;
  esac
done

[ -f scripts/deploy.env ] || die "scripts/deploy.env belum ada. Salin dari scripts/deploy.env.example."
# shellcheck disable=SC1091
. scripts/deploy.env
for v in DEPLOY_URL DEPLOY_HOST DEPLOY_PORT DEPLOY_USER DEPLOY_KEY DEPLOY_PATH DEPLOY_PHP; do
  [ -n "${!v:-}" ] || die "$v belum diisi di scripts/deploy.env"
done
[ -f "$DEPLOY_KEY" ] || die "kunci SSH tidak ditemukan: $DEPLOY_KEY"

COMMIT=$(git rev-parse --verify --quiet "$REF^{commit}") || die "commit tidak ditemukan: $REF"
SHORT=$(git rev-parse --short "$COMMIT")
SSH_OPTS="-i $DEPLOY_KEY -p $DEPLOY_PORT -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=15"
TARGET="$DEPLOY_USER@$DEPLOY_HOST"
# Jalankan perintah di folder aplikasi pada server.
# shellcheck disable=SC2086,SC2029
remote() { ssh $SSH_OPTS "$TARGET" "cd ~/'$DEPLOY_PATH' && $1"; }

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
REL="$TMP/rel"; mkdir "$REL"

step "Menyiapkan $SHORT · $(git log -1 --format=%s "$COMMIT" | cut -c1-70)"
[ -z "$(git status --porcelain)" ] || echo "Catatan: ada perubahan yang belum di-commit; tidak ikut dikirim."
[ -n "$(git branch -r --contains "$COMMIT" 2>/dev/null)" ] || echo "Catatan: commit ini belum di-push ke GitHub."
git archive "$COMMIT" | tar -x -C "$REL"
DIRS="app brand database lang public_html"   # folder kode: disamakan persis dengan commit
for d in $DIRS; do [ -d "$REL/$d" ] || die "folder $d tidak ada di commit $SHORT"; done
[ -f "$REL/.htaccess" ] || die "commit $SHORT belum punya .htaccess root; file aplikasi bisa terbuka ke publik"
echo "$COMMIT" > "$REL/REVISION"
chmod -R u=rwX,go=rX "$REL"
find "$REL" -name '*.php' -print0 | xargs -0 -n1 php -l > "$TMP/lint" 2>&1 \
  || { grep -v '^No syntax errors' "$TMP/lint" | head -10; die "ada kesalahan sintaks PHP"; }

step "Memeriksa server"
remote "test -f config/config.php" || die "tidak bisa terhubung, atau config/config.php belum ada di server"
OLD=$(remote "cat REVISION 2>/dev/null || true")
echo "Versi di server: $(git rev-parse --short "${OLD:-x}" 2>/dev/null || echo 'tidak tercatat')"
cat > "$TMP/applied.php" <<'PHP'
<?php require 'app/bootstrap.php';
foreach (db()->query('SELECT name FROM migrations ORDER BY name') as $r) echo $r['name'], "\n";
PHP
remote "$DEPLOY_PHP" < "$TMP/applied.php" | LC_ALL=C sort > "$TMP/applied" || die "daftar migrasi di server tidak bisa dibaca"
grep -q '\.sql$' "$TMP/applied" || die "daftar migrasi di server kosong atau tidak terbaca"
(cd "$REL/database/migrations" && ls ./*.sql | sed 's|^\./||') | LC_ALL=C sort > "$TMP/files"
PENDING=$(LC_ALL=C comm -13 "$TMP/applied" "$TMP/files")
AHEAD=$(LC_ALL=C comm -23 "$TMP/applied" "$TMP/files")
if [ -n "$PENDING" ]; then echo "Migrasi baru:"; echo "$PENDING" | sed 's/^/  /'; else echo "Migrasi baru: tidak ada"; fi
if [ -n "$AHEAD" ]; then
  echo "PERHATIAN: database server lebih baru daripada commit ini. Migrasi tidak dibatalkan:"
  echo "$AHEAD" | sed 's/^/  /'
fi

# Kirim file. $1 = opsi tambahan rsync (-n untuk simulasi).
upload() {
  local d
  for d in $DIRS; do
    rsync -rlptc $1 --itemize-changes --delete -e "ssh $SSH_OPTS" "$REL/$d/" "$TARGET:$DEPLOY_PATH/$d/" | sed "s|^\([^ ]*\) *|\1 $d/|"
  done
  # Tanpa --delete: config.php dan isi storage/ di server tetap aman.
  rsync -lptc $1 --itemize-changes -e "ssh $SSH_OPTS" "$REL/config/config.example.php" "$TARGET:$DEPLOY_PATH/config/" | sed 's|^\([^ ]*\) *|\1 config/|'
  rsync -lptc $1 --itemize-changes -e "ssh $SSH_OPTS" "$REL/storage/.htaccess" "$TARGET:$DEPLOY_PATH/storage/" | sed 's|^\([^ ]*\) *|\1 storage/|'
  rsync -lptc $1 --itemize-changes -e "ssh $SSH_OPTS" "$REL/.htaccess" "$REL/REVISION" "$TARGET:$DEPLOY_PATH/"
}
upload -n > "$TMP/plan" || die "rsync gagal membaca server"
# Baris yang hanya berbeda waktu/izin tidak ditampilkan.
grep -E '^(\*deleting|[<>]f(\+|c|.s))' "$TMP/plan" > "$TMP/changes" || true
echo "File berubah: $(wc -l < "$TMP/changes" | tr -d ' ')"
head -40 "$TMP/changes" | sed 's/^/  /'
[ "$(wc -l < "$TMP/changes")" -le 40 ] || echo "  … dan lainnya"

if [ "$DRY" = 1 ]; then step "Simulasi selesai. Server tidak diubah."; exit 0; fi
if [ "$YES" = 0 ]; then
  [ -t 0 ] || die "bukan terminal interaktif; pakai --yes"
  echo; read -r -p "Deploy $SHORT ke $DEPLOY_URL? [y/N] " ans
  case "$ans" in y|Y|ya|YA|Ya) ;; *) echo "Dibatalkan."; exit 0 ;; esac
fi

if [ -n "$PENDING" ]; then
  step "Backup database server"
  remote "$DEPLOY_PHP database/backup.php --no-offsite" || die "backup gagal; deploy dihentikan, server belum diubah"
fi

step "Mengunggah"
upload "" > "$TMP/sent" || die "unggahan terputus; jalankan ulang skrip ini"
remote "chmod 700 config storage && chmod 600 config/config.php"
echo "Selesai."

if [ -n "$PENDING" ]; then
  step "Menjalankan migrasi"
  remote "$DEPLOY_PHP database/migrate.php" || die "migrasi gagal. Backup terakhir ada di storage/backups pada server."
fi

step "Memeriksa situs"
BAD=0
check() { # URL status-yang-diharapkan
  local code
  code=$(curl -sS -m 20 -o /dev/null -w '%{http_code}' "$DEPLOY_URL$1?deploy=$SHORT-$RANDOM" || true)
  case " $2 " in *" $code "*) echo "  ok    $1 ($code)" ;; *) echo "  SALAH $1 ($code, seharusnya $2)"; BAD=1 ;; esac
}
check / 200
check /app/login 200
check /assets/css/app.css 200
check /config/config.php "403 404"
check /database/migrations/001_leads.sql "403 404"
check /REVISION "403 404"
if [ "$BAD" = 1 ]; then
  echo "Log: storage/logs/php-error.log di server."
  [ -z "$OLD" ] || echo "Kembali ke versi sebelumnya: scripts/deploy.sh $OLD"
  die "situs bermasalah setelah deploy"
fi
step "Berhasil: $SHORT aktif di $DEPLOY_URL"
