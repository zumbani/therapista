#!/usr/bin/env bash
# Prove that a backup can be restored, into a scratch database. Never touches the live one.
#   restore-test.sh path/to/therapista-....zip
# MySQL access comes from ~/.my.cnf. Set BACKUP_ARCHIVE_PASSWORD if archives are encrypted.
set -euo pipefail

ARCHIVE="${1:?Give the path of a backup archive}"
SCRATCH_DB="therapista_restore_test"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"; mysql -e "DROP DATABASE IF EXISTS $SCRATCH_DB"' EXIT

7z x -y -bd -p"${BACKUP_ARCHIVE_PASSWORD:-}" -o"$WORK" "$ARCHIVE" > /dev/null
DUMP="$(find "$WORK/db-dumps" -type f \( -name '*.sql' -o -name '*.sql.gz' \) | head -1)"
[ -n "$DUMP" ] || { echo "No database dump in this archive"; exit 1; }

mysql -e "DROP DATABASE IF EXISTS $SCRATCH_DB; CREATE DATABASE $SCRATCH_DB CHARACTER SET utf8mb4"
case "$DUMP" in *.gz) gunzip -c "$DUMP" ;; *) cat "$DUMP" ;; esac | mysql "$SCRATCH_DB"

mysql "$SCRATCH_DB" -t -e "
  SELECT (SELECT COUNT(*) FROM users) AS users, (SELECT COUNT(*) FROM therapists) AS therapists,
         (SELECT COUNT(*) FROM bookings) AS bookings, (SELECT COUNT(*) FROM subscription_payments) AS payments,
         (SELECT MAX(created_at) FROM audit_logs) AS newest_audit_entry"
echo "Files in the archive: $(find "$WORK" -type f | wc -l)"
echo "Restore succeeded. Compare the counts with the live site and write the date in your operations log."
