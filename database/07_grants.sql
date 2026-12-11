-- Run as the PostgreSQL superuser after 06_audit.sql.
-- Least privilege: no application role gets direct business-table DML.
-- Reads go through security_barrier views; writes go through SECURITY DEFINER
-- functions; ag_backup is the only role with broad SELECT.

\set ON_ERROR_STOP on

REVOKE ALL ON SCHEMA app FROM PUBLIC;
REVOKE CREATE ON SCHEMA app FROM PUBLIC;

GRANT USAGE ON SCHEMA app TO
  ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super, ag_backup;

-- Remove PostgreSQL's default PUBLIC EXECUTE on every function, including
-- extension helpers created inside app.
REVOKE ALL ON ALL TABLES IN SCHEMA app FROM PUBLIC;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA app FROM PUBLIC;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA app FROM PUBLIC;

ALTER DEFAULT PRIVILEGES FOR ROLE ag_owner IN SCHEMA app
  REVOKE ALL ON TABLES FROM PUBLIC;
ALTER DEFAULT PRIVILEGES FOR ROLE ag_owner IN SCHEMA app
  REVOKE ALL ON SEQUENCES FROM PUBLIC;
ALTER DEFAULT PRIVILEGES FOR ROLE ag_owner IN SCHEMA app
  REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC;

-- ag_backup: dump-only role. It is never used by the web application.
GRANT SELECT ON ALL TABLES IN SCHEMA app TO ag_backup;
GRANT SELECT ON ALL SEQUENCES IN SCHEMA app TO ag_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ag_owner IN SCHEMA app
  GRANT SELECT ON TABLES TO ag_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ag_owner IN SCHEMA app
  GRANT SELECT ON SEQUENCES TO ag_backup;

-- Sopir
GRANT SELECT ON app.v_penugasan_sopir TO ag_sopir;
GRANT SELECT ON app.v_karyawan_sendiri, app.v_akun_sendiri
  TO ag_sopir, ag_maint, ag_tiket;

-- Maintenance
GRANT SELECT ON app.v_ping_maintenance TO ag_maint;

-- Staff tiket
GRANT SELECT ON app.v_keberangkatan_tiket, app.v_kursi_terisi, app.v_tiket_staff
  TO ag_tiket;

-- Admin operasional and superadmin (read-only master and operations views)
GRANT SELECT ON app.v_sopir_aktif, app.v_karyawan_admin,
  app.v_armada_admin, app.v_armada_penugasan,
  app.v_rute_admin, app.v_jadwal_admin,
  app.v_keberangkatan_admin, app.v_tiket_admin
  TO ag_admin, ag_super;

-- Audit views: superadmin only.
GRANT SELECT ON app.v_audit_log, app.v_akun_audit TO ag_super;

-- Re-state the function grants that the application calls directly. These were
-- already issued in 02_helpers.sql and 04_functions.sql; repeating them here
-- makes the final grant matrix auditable in one place.
GRANT EXECUTE ON FUNCTION app.fn_assert_session()
  TO ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

-- Security-barrier views call these identity helpers as the invoking role.
GRANT EXECUTE ON FUNCTION app.fn_current_akun_id()
  TO ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;
GRANT EXECUTE ON FUNCTION app.fn_current_karyawan_id()
  TO ag_sopir, ag_maint, ag_tiket;

GRANT EXECUTE ON FUNCTION app.fn_catat_event(text, jsonb)
  TO ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

GRANT EXECUTE ON FUNCTION app.fn_catat_auth(text, text, int, text, inet, text, jsonb)
  TO ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

GRANT EXECUTE ON FUNCTION app.fn_sopir_mulai_perjalanan(int),
  app.fn_sopir_selesai_perjalanan(int),
  app.fn_sopir_tandai_inactive(int),
  app.fn_sopir_ping_maintenance(int)
  TO ag_sopir;

GRANT EXECUTE ON FUNCTION app.fn_maintenance_proses(int, text, text),
  app.fn_maintenance_selesai(int, text, text, text)
  TO ag_maint;

GRANT EXECUTE ON FUNCTION app.fn_terbitkan_tiket(int, int, numeric)
  TO ag_tiket;

GRANT EXECUTE ON FUNCTION app.fn_admin_buat_keberangkatan(int, date, int, int),
  app.fn_admin_ubah_keberangkatan(int, int, int),
  app.fn_admin_batalkan_keberangkatan(int)
  TO ag_admin;

GRANT EXECUTE ON FUNCTION app.fn_superadmin_batalkan_keberangkatan(int),
  app.fn_superadmin_set_password(int, text),
  app.fn_superadmin_batalkan_tiket(int)
  TO ag_super;

GRANT EXECUTE ON FUNCTION app.fn_login_lookup(text),
  app.fn_auth_rehash_password(int, text),
  app.fn_login_terblokir(text, inet)
  TO ag_auth;
