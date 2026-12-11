-- Run as the PostgreSQL superuser after 05_seed.sql.
-- Audit snapshots are whitelisted: password_hash, kode_tiket, free text, and
-- employee contact details never reach audit_log.

\set ON_ERROR_STOP on
SET ROLE ag_owner;

CREATE OR REPLACE FUNCTION app.fn_audit_snapshot(p_table text, p_row jsonb)
RETURNS jsonb
LANGUAGE sql
IMMUTABLE
SET search_path = ''
AS $$
  SELECT CASE p_table
    WHEN 'role' THEN jsonb_build_object(
      'role_id', p_row->'role_id',
      'nama_role', p_row->'nama_role')
    WHEN 'karyawan' THEN jsonb_build_object(
      'karyawan_id', p_row->'karyawan_id',
      'nomor_induk', p_row->'nomor_induk',
      'status_karyawan', p_row->'status_karyawan')
    WHEN 'akun_pengguna' THEN jsonb_build_object(
      'akun_id', p_row->'akun_id',
      'karyawan_id', p_row->'karyawan_id',
      'role_id', p_row->'role_id',
      'username', p_row->'username',
      'status_akun', p_row->'status_akun')
    WHEN 'armada' THEN jsonb_build_object(
      'armada_id', p_row->'armada_id',
      'nomor_polisi', p_row->'nomor_polisi',
      'status_operasional', p_row->'status_operasional')
    WHEN 'rute' THEN jsonb_build_object(
      'rute_id', p_row->'rute_id',
      'kode_rute', p_row->'kode_rute',
      'status_rute', p_row->'status_rute')
    WHEN 'jadwal_layanan' THEN jsonb_build_object(
      'jadwal_layanan_id', p_row->'jadwal_layanan_id',
      'rute_id', p_row->'rute_id',
      'hari_operasi', p_row->'hari_operasi',
      'jam_berangkat', p_row->'jam_berangkat',
      'status_layanan', p_row->'status_layanan')
    WHEN 'keberangkatan' THEN jsonb_build_object(
      'keberangkatan_id', p_row->'keberangkatan_id',
      'jadwal_layanan_id', p_row->'jadwal_layanan_id',
      'tanggal_berangkat', p_row->'tanggal_berangkat',
      'armada_id', p_row->'armada_id',
      'sopir_akun_id', p_row->'sopir_akun_id',
      'status_perjalanan', p_row->'status_perjalanan')
    WHEN 'tiket' THEN jsonb_build_object(
      'tiket_id', p_row->'tiket_id',
      'keberangkatan_id', p_row->'keberangkatan_id',
      'nomor_kursi', p_row->'nomor_kursi',
      'tarif_dibayar', p_row->'tarif_dibayar',
      'status_tiket', p_row->'status_tiket')
    WHEN 'laporan_maintenance' THEN jsonb_build_object(
      'laporan_id', p_row->'laporan_id',
      'armada_id', p_row->'armada_id',
      'keberangkatan_id', p_row->'keberangkatan_id',
      'status_laporan', p_row->'status_laporan',
      'status_kelayakan', p_row->'status_kelayakan')
    ELSE '{}'::jsonb
  END;
$$;

CREATE OR REPLACE FUNCTION app.fn_audit_trigger()
RETURNS trigger
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun   int;
  v_ip     inet;
  v_pk     text;
  v_detail jsonb;
  v_new    jsonb;
  v_old    jsonb;
BEGIN
  v_akun := NULLIF(current_setting('app.akun_id', true), '')::int;
  BEGIN
    v_ip := NULLIF(current_setting('app.ip', true), '')::inet;
  EXCEPTION WHEN others THEN
    v_ip := NULL;
  END;

  IF TG_OP = 'DELETE' THEN
    v_new := NULL;
    v_old := app.fn_audit_snapshot(TG_TABLE_NAME, to_jsonb(OLD));
    v_pk  := to_jsonb(OLD)->>TG_ARGV[0];
  ELSE
    v_new := app.fn_audit_snapshot(TG_TABLE_NAME, to_jsonb(NEW));
    v_old := CASE WHEN TG_OP = 'UPDATE'
                  THEN app.fn_audit_snapshot(TG_TABLE_NAME, to_jsonb(OLD))
                  ELSE NULL END;
    v_pk  := to_jsonb(NEW)->>TG_ARGV[0];
  END IF;

  v_detail := jsonb_build_object(
    'op', TG_OP,
    'old', v_old,
    'new', v_new
  );

  INSERT INTO app.audit_log
    (akun_id, jenis_aksi, nama_tabel, id_record, hasil_aksi,
     detail_aktivitas, alamat_ip)
  VALUES
    (v_akun, TG_OP, TG_TABLE_NAME, v_pk, 'SUKSES',
     left(regexp_replace(v_detail::text, '[\x00-\x1F\x7F]', ' ', 'g'), 4096),
     v_ip);

  RETURN COALESCE(NEW, OLD);
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_tolak_ubah_audit()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = ''
AS $$
BEGIN
  RAISE EXCEPTION 'AUDIT_LOG_APPEND_ONLY' USING ERRCODE = '42501';
END;
$$;

-- Business table triggers. CREATE OR REPLACE TRIGGER requires PostgreSQL 14+,
-- which matches the Ubuntu targets documented in docs/DEPLOY.md.
CREATE OR REPLACE TRIGGER trg_audit_role
AFTER INSERT OR UPDATE OR DELETE ON app.role
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('role_id');

CREATE OR REPLACE TRIGGER trg_audit_karyawan
AFTER INSERT OR UPDATE OR DELETE ON app.karyawan
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('karyawan_id');

CREATE OR REPLACE TRIGGER trg_audit_akun_pengguna
AFTER INSERT OR UPDATE OR DELETE ON app.akun_pengguna
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('akun_id');

CREATE OR REPLACE TRIGGER trg_audit_armada
AFTER INSERT OR UPDATE OR DELETE ON app.armada
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('armada_id');

CREATE OR REPLACE TRIGGER trg_audit_rute
AFTER INSERT OR UPDATE OR DELETE ON app.rute
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('rute_id');

CREATE OR REPLACE TRIGGER trg_audit_jadwal_layanan
AFTER INSERT OR UPDATE OR DELETE ON app.jadwal_layanan
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('jadwal_layanan_id');

CREATE OR REPLACE TRIGGER trg_audit_keberangkatan
AFTER INSERT OR UPDATE OR DELETE ON app.keberangkatan
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('keberangkatan_id');

CREATE OR REPLACE TRIGGER trg_audit_tiket
AFTER INSERT OR UPDATE OR DELETE ON app.tiket
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('tiket_id');

CREATE OR REPLACE TRIGGER trg_audit_laporan_maintenance
AFTER INSERT OR UPDATE OR DELETE ON app.laporan_maintenance
FOR EACH ROW EXECUTE FUNCTION app.fn_audit_trigger('laporan_id');

-- audit_log is append-only even for the owner role at the trigger layer.
CREATE OR REPLACE TRIGGER trg_audit_log_immutable
BEFORE UPDATE OR DELETE ON app.audit_log
FOR EACH ROW EXECUTE FUNCTION app.fn_tolak_ubah_audit();

CREATE OR REPLACE TRIGGER trg_audit_log_immutable_truncate
BEFORE TRUNCATE ON app.audit_log
FOR EACH STATEMENT EXECUTE FUNCTION app.fn_tolak_ubah_audit();

REVOKE UPDATE, DELETE, TRUNCATE ON app.audit_log FROM PUBLIC;
REVOKE ALL ON SEQUENCE app.audit_log_log_id_seq FROM PUBLIC;

RESET ROLE;
