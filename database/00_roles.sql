-- Run as the PostgreSQL superuser, once, on a fresh cluster.
-- Passwords are supplied by deploy-vm/vm3-db/40-schema.sh from db.env as psql variables.
-- Pass the raw value without surrounding SQL quotes; :'auth_pw' adds them.
-- Example:
--   psql -v auth_pw='...' ... -f database/00_roles.sql

\set ON_ERROR_STOP on

CREATE ROLE ag_owner NOLOGIN;
CREATE ROLE ag_auth   LOGIN PASSWORD :'auth_pw'   NOINHERIT;
CREATE ROLE ag_sopir  LOGIN PASSWORD :'sopir_pw'  NOINHERIT;
CREATE ROLE ag_maint  LOGIN PASSWORD :'maint_pw'  NOINHERIT;
CREATE ROLE ag_tiket  LOGIN PASSWORD :'tiket_pw'  NOINHERIT;
CREATE ROLE ag_admin  LOGIN PASSWORD :'admin_pw'  NOINHERIT;
CREATE ROLE ag_super  LOGIN PASSWORD :'super_pw'  NOINHERIT;
CREATE ROLE ag_backup LOGIN PASSWORD :'backup_pw' NOINHERIT;

-- No application role is a member of another role.
-- No role inherits privileges.
