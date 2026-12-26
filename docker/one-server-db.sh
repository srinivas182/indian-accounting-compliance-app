#!/bin/sh
# Runs once, when the database is new. The same two logins as docker/init-db.sql, with the passwords of this server.
set -eu
psql -v ON_ERROR_STOP=1 -U postgres -v owner="$DB_OWNER_PASSWORD" -v app="$DB_PASSWORD" <<'SQL'
CREATE ROLE accounts_owner LOGIN PASSWORD :'owner' NOSUPERUSER NOBYPASSRLS;
CREATE ROLE accounts_app   LOGIN PASSWORD :'app'   NOSUPERUSER NOBYPASSRLS;
CREATE DATABASE accounts OWNER accounts_owner;
\connect accounts
ALTER SCHEMA public OWNER TO accounts_owner;
GRANT USAGE ON SCHEMA public TO accounts_app;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO accounts_app;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO accounts_app;
SQL
