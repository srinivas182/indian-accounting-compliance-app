#!/bin/sh
# Opens a copy in an empty database and counts what is in it. A backup that was never opened is only a hope.
#
#   docker/restore-check.sh FILE EMPTY_DATABASE_URL
#   BACKUP_PASSPHRASE  the same word as when it was made
set -eu
file="${1:?which copy?}"; into="${2:?which empty database?}"
: "${BACKUP_PASSPHRASE:?}"
export BACKUP_PASSPHRASE
there=$(psql "$into" -Atc "select count(*) from information_schema.tables where table_schema = 'public'")
[ "$there" = 0 ] || { echo "This database is not empty. Nothing was done."; exit 1; }
plain=$(mktemp); trap 'rm -f "$plain"' EXIT; chmod 600 "$plain"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -pass env:BACKUP_PASSPHRASE -in "$file" -out "$plain"
pg_restore --no-owner --no-privileges --exit-on-error --dbname="$into" "$plain"
psql "$into" -At <<'SQL'
\pset fieldsep ': '
select 'companies', count(*) from companies union all select 'people', count(*) from users union all select 'expenses', count(*) from expenses
union all select 'invoices', count(*) from invoices union all select 'bank lines', count(*) from bank_lines union all select 'history', count(*) from history;
select 'tables without a row rule', count(*) from pg_class c join pg_namespace n on n.oid = c.relnamespace join pg_attribute a on a.attrelid = c.oid and a.attname = 'company_id' and not a.attisdropped
 where n.nspname = 'public' and c.relkind = 'r' and not (c.relrowsecurity and c.relforcerowsecurity) and c.relname <> 'company_mail_codes'; -- The website has no access to that one
SQL
