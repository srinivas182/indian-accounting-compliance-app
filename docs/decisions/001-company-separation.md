# 001. Keeping companies apart

**Decided:** 23 December 2026

## Choice

All companies share one application and one database. Each record carries a `company_id`, and access is checked twice:

1. **Laravel:** models with `BelongsToCompany` add the company to every query. With no company chosen they stop with an error.
2. **PostgreSQL:** row rules hide and refuse other companies' rows, even if our code forgets to ask for the company.

## How it works

- The website signs in to the database as `accounts_app`, which cannot switch the rules off. Only migrations use `accounts_owner`.
- `CompanyContext` gives PostgreSQL the current person and company, and clears both after every request and job.
- With no company set, PostgreSQL returns nothing. A mistake shows an empty page, not someone else's data.
- A wrong address answers "not found", so nobody can learn which companies exist.
- History can be added to, never changed or deleted.

## When you add a table with company data

1. Add `company_id` and call `CompanyTable::protect('your_table')` in the migration.
2. Use `BelongsToCompany` on the model.
3. A test fails if you forget step 1.

## Background jobs

A job starts with no company. It carries the company ID and does its work inside `CompanyContext::run()`.

## Other choices considered

| Choice | Why not |
|---|---|
| A database for each company | Safest, but slow and costly to run for thousands of small companies |
| Checks only in Laravel | One forgotten line could show another company's data |

## Limits

- The connection must keep its session. A pooler in transaction mode (such as PgBouncer) would mix up companies. Do not use one without changing this design.
- The `users` table is not company data and has no row rule. Never list users directly; go through `memberships`.
