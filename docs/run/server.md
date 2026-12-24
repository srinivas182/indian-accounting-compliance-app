# Put it on a server

For the trial: one small server, a managed PostgreSQL and a private file space, all in the same region in India. The example uses DigitalOcean Bangalore (BLR1). Any provider with the same three parts works.

## What to make

| Part | Example | Why |
|---|---|---|
| Server | 2 CPU, 4 GB, Ubuntu LTS with Docker | The website and the background work |
| PostgreSQL 16 | Managed, 1 GB, with daily backups | The data is safe when the server is not |
| File space | Private Spaces bucket, versions switched on | Bills, statements and packs |
| Web address | `app.your-name.in` pointing to the server | https is set up by itself |

Open only the ports 80, 443 and SSH with a key. The database accepts only the server.

## The two database logins

This is what keeps companies apart, so do not skip it. Run `docker/init-db.sql` as a guide, with your own long passwords.

- `accounts_owner` makes and changes tables. Only used while updating.
- `accounts_app` is the website. It owns nothing and cannot switch off the rules.

## Settings

Copy `.env.example` to `.env.production` **on the server**. It is never in GitHub and never in a chat. Change at least:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.your-name.in
APP_KEY=            # php artisan key:generate --show. Keep a second copy in a safe place
LOG_CHANNEL=stderr
SESSION_SECURE_COOKIE=true
DB_HOST= DB_PASSWORD= DB_OWNER_PASSWORD=   DB_SSLMODE=require
REDIS_HOST=redis    REDIS_PASSWORD=
DOCUMENT_DISK=s3    AWS_ENDPOINT= AWS_BUCKET= AWS_ACCESS_KEY_ID= AWS_SECRET_ACCESS_KEY= AWS_DEFAULT_REGION=
MAIL_MAILER=brevo   BREVO_API_KEY= MAIL_FROM_ADDRESS=
ALERT_EMAIL=
SIGN_IN_TEST_CODE=  # empty
```

`DOMAIN` and `REDIS_PASSWORD` are also needed by Docker itself: put them in a file named `.env` beside `compose.production.yaml`.

## Start, and each update

```sh
docker compose -f compose.production.yaml build
docker compose -f compose.production.yaml run --rm web php artisan migrate --database=owner --force
docker compose -f compose.production.yaml up -d
docker compose -f compose.production.yaml exec web php artisan app:ready
```

`app:ready` checks 15 things and says in words what to fix. Do not let real people in before it says "Ready."

To go back, start the image from before. Migrations only add things, so the older version still runs.

## Each week

- Read the email alerts. "Some work failed" links to the queue page.
- Install server updates.
- Once a month: open a backup. See [backups](backups.md).
