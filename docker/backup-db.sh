#!/usr/bin/env bash
# Cadangan basis data MySQL dari container compose ke berkas .sql.gz di server.
#
# Pakai (dari folder proyek, mis. lewat cron):
#   bash docker/backup-db.sh
# Atur lewat variabel lingkungan: BACKUP_DIR (bawaan /var/backups/klikabsen), KEEP_DAYS (bawaan 14 hari).
# Kata sandi root dibaca di dalam container (tidak muncul di baris perintah server).
#
# Pulihkan:
#   gunzip -c /var/backups/klikabsen/<berkas>.sql.gz | \
#     docker compose exec -T mysql sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
set -euo pipefail

cd "$(dirname "$0")/.."

dir="${BACKUP_DIR:-/var/backups/klikabsen}"
keep_days="${KEEP_DAYS:-14}"

mkdir -p "$dir"
umask 077

file="$dir/klikabsen_$(date +%Y%m%d_%H%M%S).sql.gz"
trap 'rm -f "$file.tmp"' EXIT

docker compose exec -T mysql sh -c 'exec mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --no-tablespaces "$MYSQL_DATABASE"' \
    | gzip > "$file.tmp"
mv "$file.tmp" "$file"

find "$dir" -name 'klikabsen_*.sql.gz' -mtime +"$keep_days" -delete

echo "Cadangan tersimpan: $file"
