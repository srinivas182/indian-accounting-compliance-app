#!/bin/sh
# Makes one encrypted copy of the database. Run it every day from outside the app.
#
#   BACKUP_DATABASE_URL  a login that may read everything (accounts_backup, see docs/run/backups.md)
#   BACKUP_PASSPHRASE    a long random word. Without it a copy cannot be opened. Keep it away from the copies
#   BACKUP_DIR           where the copy goes
set -eu
: "${BACKUP_DATABASE_URL:?}" "${BACKUP_PASSPHRASE:?}" "${BACKUP_DIR:?}"
export BACKUP_PASSPHRASE
name="$BACKUP_DIR/accounts-$(date -u +%Y%m%d-%H%M%S).dump.enc"
part="$name.part"
trap 'rm -f "$part" "$part.dump"' EXIT
umask 077
# Two steps, not a pipe: a dump that fails half way must stop here.
pg_dump --format=custom --no-owner --no-privileges --dbname="$BACKUP_DATABASE_URL" --file="$part.dump"
openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass env:BACKUP_PASSPHRASE -in "$part.dump" -out "$part"
mv "$part" "$name"
echo "$name"
