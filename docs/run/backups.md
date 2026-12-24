# Backups

| What | How often | Kept |
|---|---|---|
| Managed PostgreSQL, by the provider | Daily, and any minute of the last days | As the provider says |
| Our own encrypted copy, with another provider or account | Daily | 30 days, and one a month for a year |
| Files | Versions in the file space | 90 days |

Two places, because one account can be closed, hacked or deleted.

## Our own copy

The normal logins cannot make a copy: the company rules hide the rows. So there is a third login that can only read.

```sql
create role accounts_backup login password '...' bypassrls;
grant pg_read_all_data to accounts_backup;
```

Some managed databases do not allow `bypassrls`. Then use the provider's admin login for this script only, and never in the app.

```sh
BACKUP_DATABASE_URL='postgresql://accounts_backup:...@host/accounts?sslmode=require' \
BACKUP_PASSPHRASE='...' BACKUP_DIR=/backups docker/backup.sh
```

Keep the passphrase and `APP_KEY` in a password manager, not beside the copies. Without them a copy cannot be used.

## Open one every month

```sh
createdb restore_check
BACKUP_PASSPHRASE='...' docker/restore-check.sh /backups/accounts-....dump.enc postgresql://.../restore_check
```

It must show the same numbers as the live system, and `tables without a row rule: 0`. Then delete the test database.

Tested on 24 December 2026 with made-up data: made, encrypted, opened, counted. A wrong passphrase and a database that is not empty are both refused.
