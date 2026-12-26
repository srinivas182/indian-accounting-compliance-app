# Indian accounting and compliance app

Bills, vouchers, invoices, bank matching and a monthly pack for the CA. Built for small Indian companies.
PakkaBill is a working name.

**Status:** all planned sprints are built. Not used with real data yet.

To try it on your own web address, read [one server](docs/run/one-server.md).

## Run it on your computer

You need PHP 8.3 or newer, Composer, Node 22, pnpm and Docker.

```sh
docker compose up -d
composer setup
php artisan db:seed --database=pgsql   # optional sample people
php artisan db:seed SampleBooksSeeder --database=pgsql   # optional: six made-up months
composer dev
```

## Check your work

```sh
composer check
pnpm types && pnpm lint && pnpm test && pnpm build && pnpm browser
```

## Three rules for this repo

1. **No real data.** Statements, bills, names or numbers from a real company never go here. Use made-up samples.
2. **No passwords or keys.** They live in the server settings. Every change is scanned.
3. **Every table with company data is protected.** See [how companies are kept apart](docs/decisions/001-company-separation.md).

## Where things are

| Folder | Holds |
|---|---|
| `app/Modules` | One folder for each part, such as Expenses, Bank or Invoices |
| `app/Support/Company` | Keeps companies apart |
| `resources/js/kit` | The parts every screen is made from. Open `/design-kit` to see them |
| `resources/js/pages` | The screens |
| `docs/decisions` | Why we chose what we chose |
| `docs/run` | Put it on a server, and backups |
| `docs/whatsapp-setup.md` | Connect WhatsApp |
