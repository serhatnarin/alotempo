-- Database roles for local development and CI (ADR-0005). Deployed
-- environments create the same roles with `php artisan db:bootstrap-roles`
-- (IAM sign-in, no passwords); the passwords below are for throwaway
-- databases only.
--   alotempo_owner: owns the schema and runs migrations, nothing else.
--   alotempo_app:   what the application connects as; NOBYPASSRLS and owns
--                   nothing, so forced row-level security binds every query.
--   alotempo_call_control: the call-control service (ADR-0042); NOBYPASSRLS,
--                   only the grants its migrations give it.
-- Usage: psql -v owner_password=... -v app_password=... -v call_control_password=... -f local-and-ci.sql
CREATE ROLE alotempo_owner LOGIN PASSWORD :'owner_password';
CREATE ROLE alotempo_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'app_password';
CREATE ROLE alotempo_call_control LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD :'call_control_password';
CREATE DATABASE alotempo OWNER alotempo_owner;
CREATE DATABASE alotempo_test OWNER alotempo_owner;
\connect alotempo_test
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO alotempo_owner;
GRANT USAGE ON SCHEMA public TO alotempo_app, alotempo_call_control;
