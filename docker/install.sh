#!/bin/bash
# Puts the app on one Ubuntu server, with its own database and https. Run it again to update, or to add a key.
#
#   sudo bash docker/install.sh
#
# It asks for the web address, the Brevo key and the email addresses. Keys stay in .env.production on this server.
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
say() { printf '\n\033[1m%s\033[0m\n' "$1"; }
stop() { printf '\nSTOP: %s\n' "$1" >&2; exit 1; }
secret() { openssl rand -hex 24; }
[ "$(id -u)" = 0 ] || stop 'Run it as: sudo bash docker/install.sh'

if ! docker compose version >/dev/null 2>&1; then
    say 'Installing Docker'
    apt-get update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq docker.io docker-compose-v2 docker-buildx
fi

# Building needs about 4 GB. A smaller server borrows from its disk.
if [ "$(awk '/MemTotal|SwapTotal/ {s+=$2} END {print int(s/1024)}' /proc/meminfo)" -lt 3800 ] && [ ! -e /swapfile ]; then
    say 'Adding 3 GB of swap'
    fallocate -l 3G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

touch .env .env.production
chmod 600 .env .env.production
has() { grep -qE "^$2=.+" "$1"; }
value() { grep -E "^$2=" "$1" | tail -1 | cut -d= -f2- | sed 's/^"//; s/"$//'; }
put() { # file name value
    local kept; kept=$(grep -vE "^$2=" "$1" || true)
    printf '%s\n%s=%s\n' "$kept" "$2" "$3" | sed '/^$/d' > "$1.new" && cat "$1.new" > "$1" && rm "$1.new"
}
ask() { # name question must|may [hidden]
    local answer=${!1:-}
    if [ -z "$answer" ] && has .env.production "$1"; then return; fi
    while [ -z "$answer" ]; do
        [ -t 0 ] || { [ "$3" = may ] && return; stop "Set $1"; }
        if [ "${4:-}" = hidden ]; then read -rsp "$2: " answer; echo; else read -rp "$2: " answer; fi
        [ "$3" = may ] && break
    done
    answer=$(printf %s "$answer" | tr -d '[:space:]"')
    [ -z "$answer" ] || put .env.production "$1" "$answer"
}

say 'A few questions. Press Enter to keep what is there, or to skip what is optional.'
if ! has .env DOMAIN; then
    domain=${DOMAIN:-}
    [ -n "$domain" ] || read -rp 'Web address, such as app.your-name.in: ' domain
    domain=$(printf %s "$domain" | sed -E 's#^https?://##; s#/.*$##' | tr -d '[:space:]')
    [ -n "$domain" ] || stop 'A web address is needed'
    if [ -z "${SKIP_DNS_CHECK:-}" ] && ! getent hosts "$domain" >/dev/null; then
        stop "$domain points nowhere yet. Add an A record for it with the IP address of this server, wait some minutes, then run this again."
    fi
    put .env DOMAIN "$domain"
fi
domain=$(value .env DOMAIN)
ask BREVO_API_KEY 'Brevo API key (you do not see it while you paste)' must hidden
ask MAIL_FROM_ADDRESS 'Send emails from (verified in Brevo)' must
ask ALERT_EMAIL 'Your own email, for alerts when something fails' must
ask ANTHROPIC_API_KEY 'Claude API key (optional, Enter to skip)' may hidden

# Passwords are made once and never shown.
for name in POSTGRES_PASSWORD DB_OWNER_PASSWORD DB_PASSWORD REDIS_PASSWORD; do has .env $name || put .env $name "$(secret)"; done
put .env COMPOSE_FILE compose.production.yaml:compose.one-server.yaml
put .env COMPOSE_PROJECT_NAME pakkabill
has .env.production APP_KEY || put .env.production APP_KEY "base64:$(openssl rand -base64 32)"
has .env.production HQ_PEOPLE || put .env.production HQ_PEOPLE "$(value .env.production ALERT_EMAIL)"
put .env.production DB_OWNER_PASSWORD "$(value .env DB_OWNER_PASSWORD)"
put .env.production DB_PASSWORD "$(value .env DB_PASSWORD)"
put .env.production REDIS_PASSWORD "$(value .env REDIS_PASSWORD)"
put .env.production APP_URL "https://$domain"
while IFS='=' read -r name fixed; do has .env.production "$name" || put .env.production "$name" "$fixed"; done <<'FIXED'
APP_NAME=PakkaBill
APP_ENV=production
APP_DEBUG=false
LOG_CHANNEL=stderr
LOG_LEVEL=info
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=accounts
DB_USERNAME=accounts_app
DB_OWNER_USERNAME=accounts_owner
REDIS_CLIENT=predis
REDIS_HOST=redis
SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
DOCUMENT_DISK=local
MAIL_MAILER=brevo
MAIL_FROM_NAME=PakkaBill
AI_PROVIDER=anthropic
FIXED
if has .env.production ANTHROPIC_API_KEY; then
    put .env.production BILL_READER ai
    put .env.production BOT_AI true
fi

say 'Building the app. The first time takes several minutes'
docker compose build

say 'Starting the database'
docker compose up -d --wait postgres redis
if [ "$(docker compose exec -T postgres psql -U postgres -d accounts -tAc "select count(*) from pg_tables where schemaname='public'")" != 0 ]; then
    mkdir -p /root/pakkabill-copies
    copy="/root/pakkabill-copies/before-update-$(date +%Y%m%d-%H%M%S).dump"
    docker compose exec -T postgres pg_dump -U postgres -Fc accounts > "$copy"
    echo "Copy of the database before this update: $copy"
    ls -1t /root/pakkabill-copies/*.dump | tail -n +11 | xargs -r rm --
fi

say 'Making the tables'
docker compose run --rm --no-deps -T web php artisan migrate --database=owner --force

say 'Starting the app'
docker compose up -d --remove-orphans
for _ in $(seq 60); do docker compose exec -T web php -r 'exit(0);' 2>/dev/null && break; sleep 2; done
docker compose exec -T web php artisan app:ready || stop 'The app runs, but the lines with STOP above must be fixed. Then run this again.'

say "Done. Open https://$domain and sign in with your email."
echo 'The first visit may take a minute while the https certificate is made.'
echo 'Important: switch on daily backups for this server with your provider. Keep a copy of the APP_KEY in .env.production in a safe place.'
