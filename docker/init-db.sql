-- Two database logins, on purpose:
--   accounts_owner  creates and changes tables (migrations only)
--   accounts_app    what the website uses. It cannot switch off the company rules.
-- These passwords are for local work and automatic tests only.
CREATE ROLE accounts_owner LOGIN PASSWORD 'local-only' NOSUPERUSER NOBYPASSRLS;
CREATE ROLE accounts_app   LOGIN PASSWORD 'local-only' NOSUPERUSER NOBYPASSRLS;
CREATE DATABASE accounts      OWNER accounts_owner;
CREATE DATABASE accounts_test OWNER accounts_owner;
CREATE DATABASE accounts_browser OWNER accounts_owner;
\connect accounts
GRANT USAGE ON SCHEMA public TO accounts_app;
ALTER SCHEMA public OWNER TO accounts_owner;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO accounts_app;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO accounts_app;
\connect accounts_test
GRANT USAGE ON SCHEMA public TO accounts_app;
ALTER SCHEMA public OWNER TO accounts_owner;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO accounts_app;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO accounts_app;
\connect accounts_browser
GRANT USAGE ON SCHEMA public TO accounts_app;
ALTER SCHEMA public OWNER TO accounts_owner;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO accounts_app;
ALTER DEFAULT PRIVILEGES FOR ROLE accounts_owner IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO accounts_app;
