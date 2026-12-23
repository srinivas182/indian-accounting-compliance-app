# Working rules

- Plan and specs live in the claude.ai Project "Product Development", under `expense-app/`.
- One sub-sprint per pull request. Share PNG previews before building screens, and real screenshots after.
- Plain words on owner and staff screens. No debit, credit, ledger or reconciliation.
- Every screen passes the ten checks in the sprint spec, on a 360 px phone and a computer.
- Money is stored in paise as whole numbers. Tax and totals use fixed rules, never AI.
- Every table with `company_id` uses `CompanyTable::protect()` and `BelongsToCompany`.
- Controllers stay thin. Work happens in `app/Modules/*/Actions`.
- This repo is public for now. No real customer data, no keys, no passwords.
- Migrations: `php artisan migrate --database=owner`.
- Before a pull request: `composer check`, then `pnpm types && pnpm lint && pnpm test && pnpm build && pnpm browser`.
- Build screens from `resources/js/kit`. See them at `/design-kit`. Add each new page to `e2e/every-page.spec.ts`.
