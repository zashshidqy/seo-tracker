#!/usr/bin/env bash
set -euo pipefail

# SEO TRACKER V2 — Safe Non-Destructive Database Backup & Integrity Verification
# Reads DB_* variables from environment or .env without ever echoing passwords.

if [ -f ".env" ]; then
  set -a
  # shellcheck disable=SC1091
  source <(grep -E '^(DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD)=' .env | tr -d '\r')
  set +a
fi

BACKUP_DIR="${BACKUP_DIR:-storage/backups}"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

OUT_FILE="${BACKUP_DIR}/${DB_DATABASE:-seo_tracker}_${TIMESTAMP}.sql.gz"

echo "[1/3] Creating consistent transactional MySQL dump..."
MYSQL_PWD="${DB_PASSWORD:-}" mysqldump \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  -h "${DB_HOST:-127.0.0.1}" \
  -P "${DB_PORT:-3306}" \
  -u "${DB_USERNAME:-root}" \
  "${DB_DATABASE:-seo_tracker}" | gzip -9 > "${OUT_FILE}"

echo "[2/3] Verifying gzip archive integrity and writing SHA-256 checksum..."
gzip -t "${OUT_FILE}"
sha256sum "${OUT_FILE}" > "${OUT_FILE}.sha256"

echo "[3/3] Backup verified successfully: ${OUT_FILE} ($(du -h "${OUT_FILE}" | cut -f1))"
echo "Restore test procedure (staging DB ONLY): gunzip -c ${OUT_FILE} | mysql -u USER -p STAGING_DB"
