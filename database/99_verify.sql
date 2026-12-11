-- Run as the PostgreSQL superuser after 07_grants.sql.
-- Read-only verification. Any failed assertion aborts the install script.

\set ON_ERROR_STOP on

\echo 'Memeriksa jumlah data seed...'
DO $$
DECLARE
  v int;
BEGIN
  SELECT count(*) INTO v FROM app.role;
  IF v <> 5 THEN RAISE EXCEPTION 'VERIFY_ROLE: expected 5, got %', v; END IF;

  SELECT count(*) INTO v FROM app.karyawan;
  IF v <> 9 THEN RAISE EXCEPTION 'VERIFY_KARYAWAN: expected 9, got %', v; END IF;

  SELECT count(*) INTO v FROM app.akun_pengguna;
  IF v <> 9 THEN RAISE EXCEPTION 'VERIFY_AKUN: expected 9, got %', v; END IF;

  SELECT count(*) INTO v
  FROM app.akun_pengguna WHERE status_akun = 'NONAKTIF';
  IF v <> 1 THEN RAISE EXCEPTION 'VERIFY_AKUN_NONAKTIF: expected 1, got %', v; END IF;

  SELECT count(*) INTO v
  FROM app.karyawan WHERE status_karyawan = 'NONAKTIF';
  IF v <> 1 THEN RAISE EXCEPTION 'VERIFY_KARYAWAN_NONAKTIF: expected 1, got %', v; END IF;

  SELECT count(*) INTO v FROM app.armada;
  IF v <> 3 THEN RAISE EXCEPTION 'VERIFY_ARMADA: expected 3, got %', v; END IF;

  SELECT count(*) INTO v FROM app.rute;
  IF v <> 3 THEN RAISE EXCEPTION 'VERIFY_RUTE: expected 3, got %', v; END IF;

  SELECT count(*) INTO v FROM app.jadwal_layanan;
  IF v <> 5 THEN RAISE EXCEPTION 'VERIFY_JADWAL: expected 5, got %', v; END IF;

  -- Only the documented route/day pairs may exist.
  SELECT count(*) INTO v
  FROM app.jadwal_layanan j
  JOIN app.rute r ON r.rute_id = j.rute_id
  WHERE (r.kode_rute = 'RT-01' AND j.hari_operasi = 1)
     OR (r.kode_rute = 'RT-02' AND j.hari_operasi IN (2, 3))
     OR (r.kode_rute = 'RT-03' AND j.hari_operasi IN (4, 5));
  IF v <> 5 THEN
    RAISE EXCEPTION 'VERIFY_JADWAL_POLA: expected 5 matching rows, got %', v;
  END IF;

  SELECT count(*) INTO v FROM app.keberangkatan;
  IF v <> 0 THEN RAISE EXCEPTION 'VERIFY_KEBERANGKATAN: expected 0, got %', v; END IF;

  SELECT count(*) INTO v FROM app.tiket;
  IF v <> 0 THEN RAISE EXCEPTION 'VERIFY_TIKET: expected 0, got %', v; END IF;
END;
$$;

\echo 'Memeriksa hash dan jadwal hari ini...'
DO $$
DECLARE
  v int;
BEGIN
  SELECT count(*) INTO v
  FROM app.akun_pengguna
  WHERE password_hash NOT LIKE '$argon2id$%' OR length(password_hash) > 255;
  IF v <> 0 THEN
    RAISE EXCEPTION 'VERIFY_HASH: % akun tidak memakai Argon2id', v;
  END IF;

  SELECT count(*) INTO v
  FROM app.jadwal_layanan
  WHERE status_layanan = 'AKTIF'
    AND tanggal_mulai <= CURRENT_DATE
    AND (tanggal_akhir IS NULL OR tanggal_akhir >= CURRENT_DATE)
    AND hari_operasi = EXTRACT(ISODOW FROM CURRENT_DATE);
  IF v <> (CASE WHEN EXTRACT(ISODOW FROM CURRENT_DATE) BETWEEN 1 AND 5
                THEN 1 ELSE 0 END) THEN
    RAISE EXCEPTION 'VERIFY_JADWAL_HARI_INI: expected % for today, got %',
      CASE WHEN EXTRACT(ISODOW FROM CURRENT_DATE) BETWEEN 1 AND 5
           THEN 1 ELSE 0 END, v;
  END IF;

  SELECT count(*) INTO v
  FROM app.role r
  WHERE NOT EXISTS (
    SELECT 1
    FROM app.akun_pengguna a
    JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
    WHERE a.role_id = r.role_id
      AND a.status_akun = 'AKTIF'
      AND k.status_karyawan = 'AKTIF'
  );
  IF v <> 0 THEN
    RAISE EXCEPTION 'VERIFY_ROLE_AKTIF: % role tanpa akun aktif', v;
  END IF;
END;
$$;

\echo 'Memeriksa view, function, trigger, dan grant...'
DO $$
DECLARE
  v int;
BEGIN
  SELECT count(*) INTO v
  FROM pg_views
  WHERE schemaname = 'app'
    AND viewname IN (
      'v_penugasan_sopir', 'v_ping_maintenance', 'v_keberangkatan_tiket',
      'v_kursi_terisi', 'v_tiket_staff', 'v_karyawan_sendiri',
      'v_akun_sendiri', 'v_sopir_aktif', 'v_karyawan_admin',
      'v_armada_admin', 'v_armada_penugasan', 'v_rute_admin',
      'v_jadwal_admin', 'v_keberangkatan_admin', 'v_tiket_admin',
      'v_audit_log', 'v_akun_audit'
    );
  IF v <> 17 THEN RAISE EXCEPTION 'VERIFY_VIEW: expected 17, got %', v; END IF;

  SELECT count(*) INTO v
  FROM pg_proc p
  JOIN pg_namespace n ON n.oid = p.pronamespace
  WHERE n.nspname = 'app'
    AND p.proname IN (
      'fn_login_lookup', 'fn_login_terblokir', 'fn_auth_rehash_password',
      'fn_catat_auth', 'fn_catat_event', 'fn_assert_session',
      'fn_admin_buat_keberangkatan', 'fn_admin_ubah_keberangkatan',
      'fn_admin_batalkan_keberangkatan',
      'fn_superadmin_batalkan_keberangkatan', 'fn_superadmin_set_password',
      'fn_superadmin_batalkan_tiket', 'fn_sopir_mulai_perjalanan',
      'fn_sopir_selesai_perjalanan', 'fn_sopir_tandai_inactive',
      'fn_sopir_ping_maintenance', 'fn_maintenance_proses',
      'fn_maintenance_selesai', 'fn_terbitkan_tiket'
    );
  IF v <> 19 THEN RAISE EXCEPTION 'VERIFY_FUNCTION: expected 19, got %', v; END IF;

  SELECT count(*) INTO v
  FROM pg_trigger
  WHERE NOT tgisinternal
    AND tgname IN (
      'trg_audit_role', 'trg_audit_karyawan', 'trg_audit_akun_pengguna',
      'trg_audit_armada', 'trg_audit_rute', 'trg_audit_jadwal_layanan',
      'trg_audit_keberangkatan', 'trg_audit_tiket',
      'trg_audit_laporan_maintenance',
      'trg_audit_log_immutable', 'trg_audit_log_immutable_truncate'
    );
  IF v <> 11 THEN RAISE EXCEPTION 'VERIFY_TRIGGER: expected 11, got %', v; END IF;

  -- Direct table reads are forbidden for application roles.
  IF has_table_privilege('ag_super', 'app.audit_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_super can SELECT audit_log directly';
  END IF;
  IF has_table_privilege('ag_sopir', 'app.keberangkatan', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_sopir can SELECT keberangkatan directly';
  END IF;
  IF has_table_privilege('ag_admin', 'app.akun_pengguna', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_admin can SELECT akun_pengguna';
  END IF;
  IF NOT has_table_privilege('ag_backup', 'app.akun_pengguna', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_backup cannot SELECT akun_pengguna';
  END IF;

  -- View and function access follows the matrix.
  IF NOT has_table_privilege('ag_super', 'app.v_audit_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_super cannot SELECT v_audit_log';
  END IF;
  IF has_table_privilege('ag_admin', 'app.v_audit_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_admin can SELECT v_audit_log';
  END IF;
  IF NOT EXISTS (
    SELECT 1
    FROM pg_attribute a
    JOIN pg_class c ON c.oid = a.attrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'app'
      AND c.relname = 'v_akun_audit'
      AND a.attname = 'status_karyawan'
      AND NOT a.attisdropped
  ) THEN
    RAISE EXCEPTION 'VERIFY_VIEW: v_akun_audit lacks status_karyawan';
  END IF;
  IF NOT has_function_privilege(
       'ag_admin',
       'app.fn_admin_buat_keberangkatan(integer,date,integer,integer)',
       'EXECUTE') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_admin cannot execute fn_admin_buat_keberangkatan';
  END IF;
  IF has_function_privilege(
       'ag_super',
       'app.fn_admin_buat_keberangkatan(integer,date,integer,integer)',
       'EXECUTE') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_super can execute fn_admin_buat_keberangkatan';
  END IF;
  IF has_function_privilege(
       'ag_tiket',
       'app.fn_sopir_mulai_perjalanan(integer)',
       'EXECUTE') THEN
    RAISE EXCEPTION 'VERIFY_GRANT: ag_tiket can execute sopir function';
  END IF;
END;
$$;

\echo 'Verifikasi database selesai: semua asersi lulus.'
