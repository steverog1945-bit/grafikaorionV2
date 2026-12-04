#!/usr/bin/env bash
# Backup database V2 ke .sql (mysqldump). Dijalankan OLEH USER di mesin sendiri.
# Tidak membaca .env, tidak menyentuh produksi otomatis.
#
#   export DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=nama_db_v2
#   export DB_USERNAME=root DB_PASSWORD=
#   ./tools/backup-v2-database.sh [out_dir] [--izinkan-oriondb]
set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:?set DB_DATABASE}"
DB_USERNAME="${DB_USERNAME:?set DB_USERNAME}"
DB_PASSWORD="${DB_PASSWORD:-}"

OUT_DIR="${1:-backups}"
IZINKAN_ORIONDB="${2:-}"

if [[ "$DB_DATABASE" == "oriondb" && "$IZINKAN_ORIONDB" != "--izinkan-oriondb" ]]; then
  echo "DB 'oriondb' (produksi) ditolak. Backup production hanya Anda jalankan sendiri dengan --izinkan-oriondb." >&2
  exit 1
fi

DUMP_BIN="$(command -v mysqldump || true)"
if [[ -z "$DUMP_BIN" && -x "/c/xampp/mysql/bin/mysqldump" ]]; then DUMP_BIN="/c/xampp/mysql/bin/mysqldump"; fi
if [[ -z "$DUMP_BIN" && -x "C:/xampp/mysql/bin/mysqldump.exe" ]]; then DUMP_BIN="C:/xampp/mysql/bin/mysqldump.exe"; fi
if [[ -z "$DUMP_BIN" ]]; then echo "mysqldump tidak ditemukan." >&2; exit 1; fi

mkdir -p "$OUT_DIR"
STAMP="$(date +%Y%m%d-%H%M%S)"
OUT="$OUT_DIR/${DB_DATABASE}-${STAMP}-backup.sql"

# Password via env MYSQL_PWD agar tidak muncul di command line/log.
MYSQL_PWD="$DB_PASSWORD" "$DUMP_BIN" \
  -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
  --no-tablespaces --single-transaction --routines --triggers \
  "$DB_DATABASE" > "$OUT"

[[ -s "$OUT" ]] || { echo "Backup gagal." >&2; exit 1; }
echo "Backup tersimpan: $OUT ($(wc -c < "$OUT") bytes)"
