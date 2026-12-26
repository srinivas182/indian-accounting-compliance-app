# Try it on your own web address

One Ubuntu server runs everything: the website, the database and the files. Good for the first trial. For many customers, use [separate parts](server.md).

## Before you start

| What | How |
|---|---|
| Server | Ubuntu 24.04, 2 CPU, 4 GB, in India (for example DigitalOcean Bangalore). Switch on **daily backups** when you make it |
| Web address | An **A record**, such as `app.your-name.in`, with the IP address of the server. If you use Cloudflare, choose "DNS only" |
| Brevo | A free account, a **verified sender or domain**, and an API key. If Brevo limits the IP addresses that may use the key, add the address of the server |
| Claude (optional) | An API key from the Claude Console, with a monthly limit |

Open only the ports 22, 80 and 443.

## Install

```sh
ssh root@THE-IP-ADDRESS
git clone https://github.com/srinivas182/indian-accounting-compliance-app.git /opt/pakkabill
cd /opt/pakkabill
bash docker/install.sh
```

It asks for the web address, the Brevo key and two email addresses. The keys go into `.env.production` on the server and nowhere else. The end says "Ready." Then open your web address and sign in with your email.

## Update, or add the Claude key later

```sh
cd /opt/pakkabill && git pull && bash docker/install.sh
```

It makes a copy of the database first, and keeps the last ten in `/root/pakkabill-copies`.

## When something is wrong

```sh
cd /opt/pakkabill
docker compose ps                    # what runs
docker compose logs --tail 100 web   # what it says
docker compose exec web php artisan app:ready
```

- **No code by email:** look in Brevo under Transactional, Logs. Most often the sender is not verified, or the IP address is not allowed.
- **No https:** the web address must point to the server, and ports 80 and 443 must be open.

## Keep it safe

- Keep a second copy of `APP_KEY` from `.env.production` in a safe place. Without it, encrypted data in a backup cannot be read.
- Copies on the same server do not help when the server is lost. The daily backups of your provider do. See [backups](backups.md) for our own encrypted copy.
