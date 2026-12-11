-- Run as ag_owner after 03_views.sql.
-- All write operations used by the application live here. PHP never writes
-- business tables directly.

\set ON_ERROR_STOP on
SET ROLE ag_owner;

-- ---------------------------------------------------------------------------
-- Authentication helpers (ag_auth only)
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_login_lookup(p_username text)
RETURNS TABLE (
  akun_id int,
  password_hash text,
  status_akun text,
  status_karyawan text,
  nama_role text
)
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
  SELECT a.akun_id,
         a.password_hash::text,
         a.status_akun::text,
         k.status_karyawan::text,
         r.nama_role::text
  FROM app.akun_pengguna a
  JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
  JOIN app.role r ON r.role_id = a.role_id
  WHERE a.username = lower(trim(p_username));
$$;

CREATE OR REPLACE FUNCTION app.fn_auth_rehash_password(
  p_akun_id int,
  p_password_hash text
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
BEGIN
  IF p_password_hash IS NULL
     OR length(p_password_hash) > 255
     OR (p_password_hash NOT LIKE '$argon2id$%'
         AND p_password_hash NOT LIKE '$2y$%') THEN
    RAISE EXCEPTION 'HASH_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.akun_pengguna
     SET password_hash = p_password_hash
   WHERE akun_id = p_akun_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_login_terblokir(p_username text, p_alamat_ip inet)
RETURNS boolean
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_username text := lower(trim(p_username));
  v_last_success timestamptz;
  v_user_15 int;
  v_user_60 int;
  v_ip_60 int;
  v_pair_15 int;
BEGIN
  IF v_username !~ '^[a-z0-9_.-]{3,50}$' THEN
    v_username := '';
  END IF;

  SELECT max(waktu_aktivitas)
    INTO v_last_success
  FROM app.audit_log
  WHERE jenis_aksi = 'LOGIN'
    AND (detail_aktivitas::jsonb ->> 'username') = v_username;

  SELECT count(*) INTO v_user_15
  FROM app.audit_log
  WHERE jenis_aksi = 'LOGIN_GAGAL'
    AND waktu_aktivitas >= now() - interval '15 minutes'
    AND waktu_aktivitas > COALESCE(v_last_success, '-infinity'::timestamptz)
    AND (detail_aktivitas::jsonb ->> 'username') = v_username;

  SELECT count(*) INTO v_user_60
  FROM app.audit_log
  WHERE jenis_aksi = 'LOGIN_GAGAL'
    AND waktu_aktivitas >= now() - interval '60 minutes'
    AND waktu_aktivitas > COALESCE(v_last_success, '-infinity'::timestamptz)
    AND (detail_aktivitas::jsonb ->> 'username') = v_username;

  SELECT count(*) INTO v_ip_60
  FROM app.audit_log
  WHERE jenis_aksi = 'LOGIN_GAGAL'
    AND waktu_aktivitas >= now() - interval '60 minutes'
    AND p_alamat_ip IS NOT NULL
    AND alamat_ip = p_alamat_ip;

  SELECT count(*) INTO v_pair_15
  FROM app.audit_log
  WHERE jenis_aksi = 'LOGIN_GAGAL'
    AND waktu_aktivitas >= now() - interval '15 minutes'
    AND waktu_aktivitas > COALESCE(v_last_success, '-infinity'::timestamptz)
    AND p_alamat_ip IS NOT NULL
    AND alamat_ip = p_alamat_ip
    AND (detail_aktivitas::jsonb ->> 'username') = v_username;

  RETURN v_user_15 >= 5
      OR v_user_60 >= 10
      OR v_ip_60 >= 30
      OR v_pair_15 >= 5;
END;
$$;

-- ---------------------------------------------------------------------------
-- Audit events (login, logout, denied access, CSRF failure)
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_catat_auth(
  p_jenis_aksi text,
  p_username text,
  p_akun_id int,
  p_hasil_aksi text,
  p_alamat_ip inet,
  p_user_agent text,
  p_detail jsonb
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_username text := lower(trim(COALESCE(p_username, '')));
  v_detail jsonb;
  v_detail_text text;
BEGIN
  IF p_jenis_aksi NOT IN ('LOGIN', 'LOGIN_GAGAL', 'LOGIN_DIBLOKIR', 'LOGOUT') THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;

  IF p_hasil_aksi NOT IN ('SUKSES', 'GAGAL') THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;

  IF session_user = 'ag_auth' THEN
    IF p_jenis_aksi NOT IN ('LOGIN', 'LOGIN_GAGAL', 'LOGIN_DIBLOKIR') THEN
      RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = '42501';
    END IF;
  ELSE
    IF p_jenis_aksi <> 'LOGOUT' THEN
      RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = '42501';
    END IF;
    IF p_akun_id IS DISTINCT FROM app.fn_current_akun_id() THEN
      RAISE EXCEPTION 'SESSION_TIDAK_VALID' USING ERRCODE = '42501';
    END IF;
  END IF;

  IF v_username !~ '^[a-z0-9_.-]{3,50}$' THEN
    v_username := NULL;
  END IF;

  v_detail := COALESCE(p_detail, '{}'::jsonb)
    || jsonb_build_object(
         'username', v_username,
         'user_agent', left(regexp_replace(COALESCE(p_user_agent, ''), '[\x00-\x1F\x7F]', ' ', 'g'), 255)
       );

  v_detail_text := left(
    regexp_replace(v_detail::text, '[\x00-\x1F\x7F]', ' ', 'g'),
    4096
  );

  INSERT INTO app.audit_log
    (akun_id, jenis_aksi, nama_tabel, id_record, hasil_aksi,
     detail_aktivitas, alamat_ip)
  VALUES
    (p_akun_id, p_jenis_aksi, NULL, NULL, p_hasil_aksi,
     v_detail_text, p_alamat_ip);

  IF p_jenis_aksi = 'LOGIN' AND p_akun_id IS NOT NULL THEN
    UPDATE app.akun_pengguna
       SET terakhir_login = now()
     WHERE akun_id = p_akun_id;
  END IF;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_catat_event(p_jenis_aksi text, p_detail jsonb)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int;
  v_ip inet;
  v_detail_text text;
BEGIN
  IF p_jenis_aksi NOT IN ('AKSES_DITOLAK', 'CSRF_GAGAL', 'LOGOUT') THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;

  v_akun := NULLIF(current_setting('app.akun_id', true), '')::int;

  BEGIN
    v_ip := NULLIF(current_setting('app.ip', true), '')::inet;
  EXCEPTION WHEN others THEN
    v_ip := NULL;
  END;

  v_detail_text := left(
    regexp_replace(COALESCE(p_detail, '{}'::jsonb)::text, '[\x00-\x1F\x7F]', ' ', 'g'),
    4096
  );

  INSERT INTO app.audit_log
    (akun_id, jenis_aksi, nama_tabel, id_record, hasil_aksi,
     detail_aktivitas, alamat_ip)
  VALUES
    (v_akun, p_jenis_aksi, NULL, NULL, 'GAGAL', v_detail_text, v_ip);
END;
$$;

-- ---------------------------------------------------------------------------
-- Admin operasional
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_admin_buat_keberangkatan(
  p_jadwal_layanan_id int,
  p_tanggal_berangkat date,
  p_armada_id int,
  p_sopir_akun_id int
)
RETURNS int
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_jadwal app.jadwal_layanan%ROWTYPE;
  v_durasi int;
  v_status_armada text;
  v_status_akun text;
  v_status_karyawan text;
  v_nama_role text;
  v_start timestamptz;
  v_end timestamptz;
  v_id int;
BEGIN
  PERFORM app.fn_assert_role('admin_operasional');

  IF p_tanggal_berangkat IS NULL
     OR p_tanggal_berangkat < (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::date
     OR p_tanggal_berangkat > (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::date + 365 THEN
    RAISE EXCEPTION 'TANGGAL_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT j.* INTO v_jadwal
  FROM app.jadwal_layanan j
  WHERE j.jadwal_layanan_id = p_jadwal_layanan_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'JADWAL_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_jadwal.status_layanan <> 'AKTIF'
     OR p_tanggal_berangkat < v_jadwal.tanggal_mulai
     OR (v_jadwal.tanggal_akhir IS NOT NULL AND p_tanggal_berangkat > v_jadwal.tanggal_akhir)
     OR EXTRACT(ISODOW FROM p_tanggal_berangkat) <> v_jadwal.hari_operasi THEN
    RAISE EXCEPTION 'JADWAL_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT r.estimasi_durasi_menit INTO v_durasi
  FROM app.rute r
  WHERE r.rute_id = v_jadwal.rute_id;

  SELECT a.status_operasional INTO v_status_armada
  FROM app.armada a
  WHERE a.armada_id = p_armada_id
  FOR UPDATE;

  IF NOT FOUND OR v_status_armada = 'INACTIVE' THEN
    RAISE EXCEPTION 'ARMADA_TIDAK_TERSEDIA' USING ERRCODE = 'P0001';
  END IF;

  SELECT a.status_akun, k.status_karyawan, r.nama_role
    INTO v_status_akun, v_status_karyawan, v_nama_role
  FROM app.akun_pengguna a
  JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
  JOIN app.role r ON r.role_id = a.role_id
  WHERE a.akun_id = p_sopir_akun_id
  FOR UPDATE OF a;

  IF NOT FOUND
     OR v_nama_role <> 'sopir'
     OR v_status_akun <> 'AKTIF'
     OR v_status_karyawan <> 'AKTIF' THEN
    RAISE EXCEPTION 'SOPIR_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  v_start := (p_tanggal_berangkat + v_jadwal.jam_berangkat) AT TIME ZONE 'Asia/Jakarta';
  v_end := v_start + make_interval(mins => COALESCE(v_durasi, 480));

  IF app.fn_ada_overlap(NULL, p_armada_id, p_sopir_akun_id, v_start, v_end) THEN
    RAISE EXCEPTION 'OVERLAP_JADWAL' USING ERRCODE = 'P0001';
  END IF;

  BEGIN
    INSERT INTO app.keberangkatan
      (jadwal_layanan_id, tanggal_berangkat, armada_id, sopir_akun_id,
       status_perjalanan, dibuat_oleh)
    VALUES
      (p_jadwal_layanan_id, p_tanggal_berangkat, p_armada_id, p_sopir_akun_id,
       'DIJADWALKAN', v_akun)
    RETURNING keberangkatan_id INTO v_id;
  EXCEPTION WHEN unique_violation THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END;

  RETURN v_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_admin_ubah_keberangkatan(
  p_keberangkatan_id int,
  p_armada_id int,
  p_sopir_akun_id int
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_k app.keberangkatan%ROWTYPE;
  v_jam time;
  v_durasi int;
  v_status_armada text;
  v_kapasitas smallint;
  v_status_akun text;
  v_status_karyawan text;
  v_nama_role text;
  v_kursi_terjual int;
  v_start timestamptz;
  v_end timestamptz;
BEGIN
  PERFORM app.fn_assert_role('admin_operasional');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
  FOR UPDATE;

  IF NOT FOUND OR v_k.status_perjalanan <> 'DIJADWALKAN' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT j.jam_berangkat, COALESCE(r.estimasi_durasi_menit, 480)
    INTO v_jam, v_durasi
  FROM app.jadwal_layanan j
  JOIN app.rute r ON r.rute_id = j.rute_id
  WHERE j.jadwal_layanan_id = v_k.jadwal_layanan_id;

  SELECT a.status_operasional, a.kapasitas
    INTO v_status_armada, v_kapasitas
  FROM app.armada a
  WHERE a.armada_id = p_armada_id
  FOR UPDATE;

  IF NOT FOUND OR v_status_armada = 'INACTIVE' THEN
    RAISE EXCEPTION 'ARMADA_TIDAK_TERSEDIA' USING ERRCODE = 'P0001';
  END IF;

  SELECT a.status_akun, k.status_karyawan, r.nama_role
    INTO v_status_akun, v_status_karyawan, v_nama_role
  FROM app.akun_pengguna a
  JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
  JOIN app.role r ON r.role_id = a.role_id
  WHERE a.akun_id = p_sopir_akun_id
  FOR UPDATE OF a;

  IF NOT FOUND
     OR v_nama_role <> 'sopir'
     OR v_status_akun <> 'AKTIF'
     OR v_status_karyawan <> 'AKTIF' THEN
    RAISE EXCEPTION 'SOPIR_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT count(*)::int INTO v_kursi_terjual
  FROM app.tiket t
  WHERE t.keberangkatan_id = p_keberangkatan_id
    AND t.status_tiket = 'TERBIT';

  IF v_kapasitas < v_kursi_terjual THEN
    RAISE EXCEPTION 'KAPASITAS_TIDAK_CUKUP' USING ERRCODE = 'P0001';
  END IF;

  v_start := (v_k.tanggal_berangkat + v_jam) AT TIME ZONE 'Asia/Jakarta';
  v_end := v_start + make_interval(mins => v_durasi);

  IF app.fn_ada_overlap(p_keberangkatan_id, p_armada_id, p_sopir_akun_id,
                        v_start, v_end) THEN
    RAISE EXCEPTION 'OVERLAP_JADWAL' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.keberangkatan
     SET armada_id = p_armada_id,
         sopir_akun_id = p_sopir_akun_id
   WHERE keberangkatan_id = p_keberangkatan_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_admin_batalkan_keberangkatan(p_keberangkatan_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_k app.keberangkatan%ROWTYPE;
  v_tiket int;
BEGIN
  PERFORM app.fn_assert_role('admin_operasional');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_k.status_perjalanan = 'BATAL' THEN
    RETURN;
  END IF;

  IF v_k.status_perjalanan <> 'DIJADWALKAN' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT count(*)::int INTO v_tiket
  FROM app.tiket t
  WHERE t.keberangkatan_id = p_keberangkatan_id
    AND t.status_tiket = 'TERBIT';

  IF v_tiket > 0 THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.keberangkatan
     SET status_perjalanan = 'BATAL'
   WHERE keberangkatan_id = p_keberangkatan_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_superadmin_batalkan_keberangkatan(p_keberangkatan_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_k app.keberangkatan%ROWTYPE;
BEGIN
  PERFORM app.fn_assert_role('superadmin');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_k.status_perjalanan = 'BATAL' THEN
    RETURN;
  END IF;

  IF v_k.status_perjalanan <> 'DIJADWALKAN' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.tiket
     SET status_tiket = 'BATAL'
   WHERE keberangkatan_id = p_keberangkatan_id
     AND status_tiket = 'TERBIT';

  UPDATE app.keberangkatan
     SET status_perjalanan = 'BATAL'
   WHERE keberangkatan_id = p_keberangkatan_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_superadmin_set_password(
  p_akun_id int,
  p_password_hash text
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
BEGIN
  PERFORM app.fn_assert_role('superadmin');

  IF p_password_hash IS NULL
     OR length(p_password_hash) > 255
     OR (p_password_hash NOT LIKE '$argon2id$%'
         AND p_password_hash NOT LIKE '$2y$%') THEN
    RAISE EXCEPTION 'HASH_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.akun_pengguna
     SET password_hash = p_password_hash
   WHERE akun_id = p_akun_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_superadmin_batalkan_tiket(p_tiket_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_status text;
BEGIN
  PERFORM app.fn_assert_role('superadmin');

  SELECT t.status_tiket INTO v_status
  FROM app.tiket t
  WHERE t.tiket_id = p_tiket_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_status = 'BATAL' THEN
    RETURN;
  END IF;

  UPDATE app.tiket
     SET status_tiket = 'BATAL'
   WHERE tiket_id = p_tiket_id;
END;
$$;

-- ---------------------------------------------------------------------------
-- Sopir
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_sopir_mulai_perjalanan(p_keberangkatan_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_k app.keberangkatan%ROWTYPE;
  v_status_armada text;
BEGIN
  PERFORM app.fn_assert_role('sopir');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
    AND k.sopir_akun_id = v_akun
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_k.status_perjalanan = 'BERANGKAT' THEN
    RETURN;
  END IF;

  IF v_k.status_perjalanan <> 'DIJADWALKAN'
     OR v_k.tanggal_berangkat <> (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Jakarta')::date THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT a.status_operasional INTO v_status_armada
  FROM app.armada a
  WHERE a.armada_id = v_k.armada_id
  FOR UPDATE;

  IF NOT FOUND OR v_status_armada = 'INACTIVE' THEN
    RAISE EXCEPTION 'ARMADA_TIDAK_TERSEDIA' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.keberangkatan
     SET status_perjalanan = 'BERANGKAT',
         waktu_berangkat_aktual = now()
   WHERE keberangkatan_id = p_keberangkatan_id;

  UPDATE app.armada
     SET status_operasional = 'ACTIVE'
   WHERE armada_id = v_k.armada_id
     AND status_operasional IN ('IDLE', 'ACTIVE');
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_sopir_selesai_perjalanan(p_keberangkatan_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_k app.keberangkatan%ROWTYPE;
BEGIN
  PERFORM app.fn_assert_role('sopir');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
    AND k.sopir_akun_id = v_akun
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_k.status_perjalanan = 'SELESAI' THEN
    RETURN;
  END IF;

  IF v_k.status_perjalanan <> 'BERANGKAT' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.keberangkatan
     SET status_perjalanan = 'SELESAI',
         waktu_tiba_aktual = now()
   WHERE keberangkatan_id = p_keberangkatan_id;

  UPDATE app.armada
     SET status_operasional = 'IDLE'
   WHERE armada_id = v_k.armada_id
     AND status_operasional = 'ACTIVE';
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_sopir_tandai_inactive(p_keberangkatan_id int)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_k app.keberangkatan%ROWTYPE;
  v_status text;
BEGIN
  PERFORM app.fn_assert_role('sopir');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
    AND k.sopir_akun_id = v_akun
  FOR UPDATE;

  IF NOT FOUND OR v_k.status_perjalanan = 'BATAL' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT a.status_operasional INTO v_status
  FROM app.armada a
  WHERE a.armada_id = v_k.armada_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_status = 'INACTIVE' THEN
    RETURN;
  END IF;

  UPDATE app.armada
     SET status_operasional = 'INACTIVE'
   WHERE armada_id = v_k.armada_id
     AND status_operasional IN ('IDLE', 'ACTIVE');
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_sopir_ping_maintenance(p_keberangkatan_id int)
RETURNS int
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_k app.keberangkatan%ROWTYPE;
  v_laporan int;
BEGIN
  PERFORM app.fn_assert_role('sopir');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
    AND k.sopir_akun_id = v_akun
  FOR UPDATE;

  IF NOT FOUND OR v_k.status_perjalanan = 'BATAL' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT l.laporan_id INTO v_laporan
  FROM app.laporan_maintenance l
  WHERE l.armada_id = v_k.armada_id
    AND l.status_laporan IN ('BARU', 'DIPROSES')
  LIMIT 1;

  IF v_laporan IS NOT NULL THEN
    RETURN v_laporan;
  END IF;

  BEGIN
    INSERT INTO app.laporan_maintenance
      (armada_id, keberangkatan_id, dilaporkan_oleh, status_laporan)
    VALUES
      (v_k.armada_id, p_keberangkatan_id, v_akun, 'BARU')
    RETURNING laporan_id INTO v_laporan;
  EXCEPTION WHEN unique_violation THEN
    SELECT l.laporan_id INTO v_laporan
    FROM app.laporan_maintenance l
    WHERE l.armada_id = v_k.armada_id
      AND l.status_laporan IN ('BARU', 'DIPROSES')
    LIMIT 1;

    IF v_laporan IS NULL THEN
      RAISE;
    END IF;
  END;

  RETURN v_laporan;
END;
$$;

-- ---------------------------------------------------------------------------
-- Maintenance
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_maintenance_proses(
  p_laporan_id int,
  p_kategori_masalah text,
  p_deskripsi_masalah text
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_l app.laporan_maintenance%ROWTYPE;
BEGIN
  PERFORM app.fn_assert_role('staff_maintenance');

  SELECT l.* INTO v_l
  FROM app.laporan_maintenance l
  WHERE l.laporan_id = p_laporan_id
  FOR UPDATE;

  IF NOT FOUND OR v_l.status_laporan <> 'BARU' THEN
    RAISE EXCEPTION 'LAPORAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF p_kategori_masalah IS NULL
     OR p_kategori_masalah NOT IN ('Mesin', 'Rem', 'Ban', 'Kelistrikan', 'Body', 'Lainnya') THEN
    RAISE EXCEPTION 'LAPORAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF p_deskripsi_masalah IS NOT NULL AND length(p_deskripsi_masalah) > 2000 THEN
    RAISE EXCEPTION 'LAPORAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  UPDATE app.laporan_maintenance
     SET status_laporan = 'DIPROSES',
         diperiksa_oleh = v_akun,
         kategori_masalah = p_kategori_masalah,
         deskripsi_masalah = p_deskripsi_masalah
   WHERE laporan_id = p_laporan_id;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_maintenance_selesai(
  p_laporan_id int,
  p_tindakan_perbaikan text,
  p_hasil_pemeriksaan text,
  p_status_kelayakan text
)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_l app.laporan_maintenance%ROWTYPE;
BEGIN
  PERFORM app.fn_assert_role('staff_maintenance');

  SELECT l.* INTO v_l
  FROM app.laporan_maintenance l
  WHERE l.laporan_id = p_laporan_id
  FOR UPDATE;

  IF NOT FOUND OR v_l.status_laporan <> 'DIPROSES' THEN
    RAISE EXCEPTION 'LAPORAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF p_status_kelayakan IS NULL
     OR p_status_kelayakan NOT IN ('LAYAK', 'TIDAK_LAYAK') THEN
    RAISE EXCEPTION 'KELAYAKAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF (p_tindakan_perbaikan IS NOT NULL AND length(p_tindakan_perbaikan) > 2000)
     OR (p_hasil_pemeriksaan IS NOT NULL AND length(p_hasil_pemeriksaan) > 2000) THEN
    RAISE EXCEPTION 'LAPORAN_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_l.dilaporkan_oleh = v_akun THEN
    RAISE EXCEPTION 'AKSES_DITOLAK' USING ERRCODE = '42501';
  END IF;

  UPDATE app.laporan_maintenance
     SET status_laporan = 'SELESAI',
         tindakan_perbaikan = p_tindakan_perbaikan,
         hasil_pemeriksaan = p_hasil_pemeriksaan,
         status_kelayakan = p_status_kelayakan,
         waktu_selesai = now()
   WHERE laporan_id = p_laporan_id;

  IF p_status_kelayakan = 'LAYAK' THEN
    UPDATE app.armada
       SET status_operasional = 'IDLE'
     WHERE armada_id = v_l.armada_id
       AND status_operasional = 'INACTIVE';
  ELSE
    UPDATE app.armada
       SET status_operasional = 'INACTIVE'
     WHERE armada_id = v_l.armada_id;
  END IF;
END;
$$;

-- ---------------------------------------------------------------------------
-- Tiket
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app.fn_terbitkan_tiket(
  p_keberangkatan_id int,
  p_nomor_kursi int,
  p_tarif_dibayar numeric
)
RETURNS TABLE (kode_tiket text, tiket_id int)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := app.fn_current_akun_id();
  v_k app.keberangkatan%ROWTYPE;
  v_tarif numeric(12,2);
  v_kapasitas smallint;
  v_kode text;
  v_id int;
  v_constraint text;
  v_i int;
BEGIN
  PERFORM app.fn_assert_role('staff_tiket');

  SELECT k.* INTO v_k
  FROM app.keberangkatan k
  WHERE k.keberangkatan_id = p_keberangkatan_id
  FOR UPDATE;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF v_k.status_perjalanan <> 'DIJADWALKAN' THEN
    RAISE EXCEPTION 'AKSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  SELECT j.tarif_default INTO v_tarif
  FROM app.jadwal_layanan j
  WHERE j.jadwal_layanan_id = v_k.jadwal_layanan_id;

  SELECT a.kapasitas INTO v_kapasitas
  FROM app.armada a
  WHERE a.armada_id = v_k.armada_id;

  IF p_nomor_kursi IS NULL
     OR p_nomor_kursi < 1
     OR p_nomor_kursi > v_kapasitas THEN
    RAISE EXCEPTION 'KURSI_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  IF p_tarif_dibayar IS NULL
     OR p_tarif_dibayar <= 0
     OR p_tarif_dibayar <> v_tarif THEN
    RAISE EXCEPTION 'TARIF_TIDAK_VALID' USING ERRCODE = 'P0001';
  END IF;

  FOR v_i IN 1..3 LOOP
    v_kode := 'TKT-'
      || to_char((now() AT TIME ZONE 'Asia/Jakarta')::date, 'YYYYMMDD')
      || '-'
      || encode(app.gen_random_bytes(12), 'hex');

    BEGIN
      INSERT INTO app.tiket
        (kode_tiket, keberangkatan_id, nomor_kursi, tarif_dibayar,
         status_tiket, dibuat_oleh)
      VALUES
        (v_kode, p_keberangkatan_id, p_nomor_kursi, p_tarif_dibayar,
         'TERBIT', v_akun)
      RETURNING app.tiket.tiket_id INTO v_id;

      RETURN QUERY SELECT v_kode, v_id;
      RETURN;
    EXCEPTION WHEN unique_violation THEN
      GET STACKED DIAGNOSTICS v_constraint = CONSTRAINT_NAME;
      IF v_constraint = 'tiket_kode_tiket_key' THEN
        CONTINUE;
      ELSE
        RAISE EXCEPTION 'TIKET_SUDAH_ADA' USING ERRCODE = 'P0001';
      END IF;
    END;
  END LOOP;

  RAISE EXCEPTION 'TIKET_SUDAH_ADA' USING ERRCODE = 'P0001';
END;
$$;

-- ---------------------------------------------------------------------------
-- Grants for business functions
-- ---------------------------------------------------------------------------

REVOKE ALL ON FUNCTION app.fn_login_lookup(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_login_lookup(text) TO ag_auth;

REVOKE ALL ON FUNCTION app.fn_auth_rehash_password(int, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_auth_rehash_password(int, text) TO ag_auth;

REVOKE ALL ON FUNCTION app.fn_login_terblokir(text, inet) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_login_terblokir(text, inet) TO ag_auth;

REVOKE ALL ON FUNCTION app.fn_catat_auth(text, text, int, text, inet, text, jsonb) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_catat_auth(text, text, int, text, inet, text, jsonb)
  TO ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

REVOKE ALL ON FUNCTION app.fn_catat_event(text, jsonb) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_catat_event(text, jsonb)
  TO ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

REVOKE ALL ON FUNCTION app.fn_admin_buat_keberangkatan(int, date, int, int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_admin_buat_keberangkatan(int, date, int, int) TO ag_admin;

REVOKE ALL ON FUNCTION app.fn_admin_ubah_keberangkatan(int, int, int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_admin_ubah_keberangkatan(int, int, int) TO ag_admin;

REVOKE ALL ON FUNCTION app.fn_admin_batalkan_keberangkatan(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_admin_batalkan_keberangkatan(int) TO ag_admin;

REVOKE ALL ON FUNCTION app.fn_superadmin_batalkan_keberangkatan(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_superadmin_batalkan_keberangkatan(int) TO ag_super;

REVOKE ALL ON FUNCTION app.fn_superadmin_set_password(int, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_superadmin_set_password(int, text) TO ag_super;

REVOKE ALL ON FUNCTION app.fn_superadmin_batalkan_tiket(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_superadmin_batalkan_tiket(int) TO ag_super;

REVOKE ALL ON FUNCTION app.fn_sopir_mulai_perjalanan(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_sopir_mulai_perjalanan(int) TO ag_sopir;

REVOKE ALL ON FUNCTION app.fn_sopir_selesai_perjalanan(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_sopir_selesai_perjalanan(int) TO ag_sopir;

REVOKE ALL ON FUNCTION app.fn_sopir_tandai_inactive(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_sopir_tandai_inactive(int) TO ag_sopir;

REVOKE ALL ON FUNCTION app.fn_sopir_ping_maintenance(int) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_sopir_ping_maintenance(int) TO ag_sopir;

REVOKE ALL ON FUNCTION app.fn_maintenance_proses(int, text, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_maintenance_proses(int, text, text) TO ag_maint;

REVOKE ALL ON FUNCTION app.fn_maintenance_selesai(int, text, text, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_maintenance_selesai(int, text, text, text) TO ag_maint;

REVOKE ALL ON FUNCTION app.fn_terbitkan_tiket(int, int, numeric) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app.fn_terbitkan_tiket(int, int, numeric) TO ag_tiket;

RESET ROLE;
