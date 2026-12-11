-- Run as ag_owner (or superuser with SET ROLE ag_owner).
-- Identity helpers used by views, SECURITY DEFINER functions, and the app guard.

\set ON_ERROR_STOP on
SET ROLE ag_owner;

CREATE OR REPLACE FUNCTION app.fn_current_akun_id()
RETURNS int
LANGUAGE plpgsql
STABLE
SET search_path = ''
AS $$
DECLARE
  v text := current_setting('app.akun_id', true);
BEGIN
  IF v IS NULL OR v = '' THEN
    RAISE EXCEPTION 'SESSION_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;
  RETURN v::int;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_current_karyawan_id()
RETURNS int
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
  SELECT a.karyawan_id
  FROM app.akun_pengguna a
  WHERE a.akun_id = app.fn_current_akun_id();
$$;

CREATE OR REPLACE FUNCTION app.fn_assert_session()
RETURNS TABLE (akun_id int, nama_role text, nama_karyawan text)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_akun int := NULLIF(current_setting('app.akun_id', true), '')::int;
  v_role text;
BEGIN
  IF v_akun IS NULL THEN
    RAISE EXCEPTION 'SESSION_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;

  v_role := CASE session_user
              WHEN 'ag_sopir' THEN 'sopir'
              WHEN 'ag_maint' THEN 'staff_maintenance'
              WHEN 'ag_tiket' THEN 'staff_tiket'
              WHEN 'ag_admin' THEN 'admin_operasional'
              WHEN 'ag_super' THEN 'superadmin'
              ELSE NULL
            END;

  IF v_role IS NULL THEN
    RAISE EXCEPTION 'ROLE_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;

  RETURN QUERY
  SELECT a.akun_id, r.nama_role::text, k.nama_karyawan::text
  FROM app.akun_pengguna a
  JOIN app.role r ON r.role_id = a.role_id
  JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
  WHERE a.akun_id = v_akun
    AND a.status_akun = 'AKTIF'
    AND k.status_karyawan = 'AKTIF'
    AND r.nama_role = v_role;

  IF NOT FOUND THEN
    RAISE EXCEPTION 'SESSION_TIDAK_VALID' USING ERRCODE = '42501';
  END IF;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_assert_role(p_expected text)
RETURNS void
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_role text;
BEGIN
  SELECT s.nama_role INTO v_role FROM app.fn_assert_session() s;
  IF v_role IS NULL OR v_role <> p_expected THEN
    RAISE EXCEPTION 'AKSES_DITOLAK' USING ERRCODE = '42501';
  END IF;
END;
$$;

CREATE OR REPLACE FUNCTION app.fn_sopir_akses_armada(p_armada_id int)
RETURNS boolean
LANGUAGE sql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
  SELECT EXISTS (
    SELECT 1
    FROM app.keberangkatan k
    WHERE k.sopir_akun_id = app.fn_current_akun_id()
      AND k.armada_id = p_armada_id
      AND k.status_perjalanan IN ('DIJADWALKAN', 'BERANGKAT')
  );
$$;

-- Returns true when an armada or driver already has a non-cancelled trip
-- overlapping this time window. Callers hold row locks on armada and driver.
CREATE OR REPLACE FUNCTION app.fn_ada_overlap(
  p_exclude_keberangkatan_id int,
  p_armada_id int,
  p_sopir_akun_id int,
  p_start timestamptz,
  p_end timestamptz
)
RETURNS boolean
LANGUAGE sql
STABLE
SET search_path = ''
AS $$
  SELECT EXISTS (
    SELECT 1
    FROM app.keberangkatan k
    JOIN app.jadwal_layanan j ON j.jadwal_layanan_id = k.jadwal_layanan_id
    JOIN app.rute r ON r.rute_id = j.rute_id
    WHERE k.status_perjalanan <> 'BATAL'
      AND (p_exclude_keberangkatan_id IS NULL
           OR k.keberangkatan_id <> p_exclude_keberangkatan_id)
      AND (k.armada_id = p_armada_id OR k.sopir_akun_id = p_sopir_akun_id)
      AND tstzrange(p_start, p_end, '[)') &&
          tstzrange(
            ((k.tanggal_berangkat + j.jam_berangkat) AT TIME ZONE 'Asia/Jakarta'),
            ((k.tanggal_berangkat + j.jam_berangkat) AT TIME ZONE 'Asia/Jakarta')
              + make_interval(mins => COALESCE(r.estimasi_durasi_menit, 480)),
            '[)'
          )
  );
$$;

REVOKE ALL ON FUNCTION app.fn_current_akun_id() FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_current_karyawan_id() FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_assert_session() FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_assert_role(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_sopir_akses_armada(int) FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_ada_overlap(int, int, int, timestamptz, timestamptz) FROM PUBLIC;

GRANT EXECUTE ON FUNCTION app.fn_assert_session()
  TO ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super;

RESET ROLE;
