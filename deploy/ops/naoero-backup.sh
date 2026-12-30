#!/bin/bash
# Nightly backup of the Naoero backend: both databases (pg_dump custom format)
# and the uploaded files. Every dump is checked by reading it back, and on
# Sundays the backend database is restored into a scratch database and its
# tables counted (a real restore test). Keeps 14 days.
# Installed at /root/naoero-backup.sh, run by /etc/cron.d/naoero-ops.
set -uo pipefail
DEST=/root/backups/naoero
KEEP_DAYS=14
TS=$(date +%Y%m%d-%H%M)
DB_CONTAINER=naoero-proxy-postgres
DB_USER=naoero_proxy
LOG=/var/log/naoero-backup.log
mkdir -p "$DEST/db" "$DEST/storage"
chmod 700 /root/backups "$DEST"

fail() { echo "$(date -Is) FAIL $*" >> "$LOG"; /root/naoero-alert.sh error "Backup failed: $*"; exit 1; }

for DB in naoero_laravel naoero_proxy; do
  OUT="$DEST/db/${DB}-${TS}.dump"
  docker exec "$DB_CONTAINER" pg_dump -U "$DB_USER" -d "$DB" -Fc -Z 6 > "$OUT.part" || fail "pg_dump $DB"
  docker exec -i "$DB_CONTAINER" pg_restore --list < "$OUT.part" > /dev/null || fail "dump of $DB cannot be read back"
  mv "$OUT.part" "$OUT"; chmod 600 "$OUT"
  echo "$(date -Is) ok $DB $(du -h "$OUT" | cut -f1)" >> "$LOG"
done

# Uploaded files: a mirror (fast, only changes are copied).
rsync -a --delete /var/www/naoero-laravel/storage/app/ "$DEST/storage/app/" || fail "rsync of uploads"
cp -p /var/www/naoero-laravel/.env "$DEST/env-$(date +%Y%m%d)" && chmod 600 "$DEST/env-$(date +%Y%m%d)"

# Weekly restore test (Sunday): restore into a scratch database, count tables, drop it.
if [ "$(date +%u)" = 7 ]; then
  T=naoero_restore_test
  docker exec "$DB_CONTAINER" psql -U "$DB_USER" -d postgres -qc "drop database if exists $T" -c "create database $T" >/dev/null || fail "restore test: create database"
  docker exec -i "$DB_CONTAINER" pg_restore -U "$DB_USER" -d "$T" --no-owner < "$DEST/db/naoero_laravel-${TS}.dump" 2>>"$LOG" || fail "restore test: pg_restore"
  N=$(docker exec "$DB_CONTAINER" psql -U "$DB_USER" -d "$T" -tAc "select count(*) from information_schema.tables where table_schema='public'")
  U=$(docker exec "$DB_CONTAINER" psql -U "$DB_USER" -d "$T" -tAc "select count(*) from users")
  docker exec "$DB_CONTAINER" psql -U "$DB_USER" -d postgres -qc "drop database $T" >/dev/null
  [ "${N:-0}" -gt 20 ] && [ "${U:-0}" -gt 0 ] || fail "restore test: only ${N:-0} tables / ${U:-0} users"
  echo "$(date -Is) restore test ok: $N tables, $U users" >> "$LOG"
fi

find "$DEST/db" -name "*.dump" -mtime +$KEEP_DAYS -delete
find "$DEST" -maxdepth 1 -name "env-*" -mtime +$KEEP_DAYS -delete
