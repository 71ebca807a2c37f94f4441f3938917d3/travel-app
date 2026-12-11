-- Run as the PostgreSQL superuser after 07_grants.sql, connected to travel_agensi.
-- Read-only backup monitoring. The backup job runs outside the web application
-- and records its result through app.fn_catat_backup. The web application never
-- executes pg_dump and never reads or writes backup files.

\set ON_ERROR_STOP on

-- The status role is NOLOGIN until a password is supplied. Real deployment runs
-- this file with: psql -v backup_status_pw='...' -f database/08_backup.sql
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'ag_backup_status') THEN
    CREATE ROLE ag_backup_status NOLOGIN NOINHERIT;
  END IF;
END
$$;

\if :{?backup_status_pw}
ALTER ROLE ag_backup_status LOGIN PASSWORD :'backup_status_pw';
\endif

DO $$
BEGIN
  EXECUTE format('REVOKE ALL ON DATABASE %I FROM ag_backup_status', current_database());
  EXECUTE format('GRANT CONNECT ON DATABASE %I TO ag_backup_status', current_database());
END
$$;
GRANT USAGE ON SCHEMA app TO ag_backup_status;
ALTER ROLE ag_backup_status SET search_path = app, pg_catalog, pg_temp;

SET ROLE ag_owner;

CREATE TABLE IF NOT EXISTS app.backup_log (
  backup_id        bigserial PRIMARY KEY,
  waktu_mulai      timestamptz NOT NULL,
  waktu_selesai    timestamptz,
  jenis            varchar(20) NOT NULL
                   CHECK (jenis IN ('BACKUP', 'RESTORE_TEST')),
  status           varchar(20) NOT NULL
                   CHECK (status IN ('SUKSES', 'GAGAL')),
  nama_file        varchar(255)
                   CHECK (nama_file IS NULL OR nama_file ~ '^[A-Za-z0-9._-]{1,255}$'),
  ukuran_byte      bigint
                   CHECK (ukuran_byte IS NULL OR ukuran_byte >= 0),
  checksum_sha256  varchar(64)
                   CHECK (checksum_sha256 IS NULL OR checksum_sha256 ~ '^[0-9a-f]{64}$'),
  pesan            text,
  dicatat_oleh     varchar(100) NOT NULL
                   CHECK (length(dicatat_oleh) BETWEEN 1 AND 100 AND dicatat_oleh !~ '[\r\n]'),
  waktu_catat      timestamptz NOT NULL DEFAULT now(),
  CHECK (waktu_selesai IS NULL OR waktu_selesai >= waktu_mulai)
);

CREATE INDEX IF NOT EXISTS ix_backup_log_waktu
  ON app.backup_log (waktu_catat DESC, backup_id DESC);

CREATE OR REPLACE VIEW app.v_backup_log
WITH (security_barrier = true) AS
SELECT backup_id,
       waktu_mulai,
       waktu_selesai,
       jenis,
       status,
       nama_file,
       ukuran_byte,
       checksum_sha256,
       pesan,
       dicatat_oleh,
       waktu_catat
FROM app.backup_log;

CREATE OR REPLACE FUNCTION app.fn_catat_backup(
  p_waktu_mulai timestamptz,
  p_waktu_selesai timestamptz,
  p_jenis text,
  p_status text,
  p_nama_file text,
  p_ukuran_byte bigint,
  p_checksum_sha256 text,
  p_pesan text,
  p_dicatat_oleh text
) RETURNS bigint
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
  v_id       bigint;
  v_jenis    text := upper(btrim(p_jenis));
  v_status   text := upper(btrim(p_status));
  v_file     text := nullif(btrim(p_nama_file), '');
  v_checksum text := nullif(lower(btrim(p_checksum_sha256)), '');
  v_oleh     text := nullif(btrim(p_dicatat_oleh), '');
  v_pesan    text := nullif(btrim(p_pesan), '');
BEGIN
  IF p_waktu_mulai IS NULL THEN
    RAISE EXCEPTION 'WAKTU_MULAI_WAJIB';
  END IF;

  IF v_jenis IS NULL OR v_jenis NOT IN ('BACKUP', 'RESTORE_TEST') THEN
    RAISE EXCEPTION 'JENIS_BACKUP_TIDAK_VALID';
  END IF;

  IF v_status IS NULL OR v_status NOT IN ('SUKSES', 'GAGAL') THEN
    RAISE EXCEPTION 'STATUS_BACKUP_TIDAK_VALID';
  END IF;

  IF p_waktu_selesai IS NOT NULL AND p_waktu_selesai < p_waktu_mulai THEN
    RAISE EXCEPTION 'WAKTU_SELESAI_TIDAK_VALID';
  END IF;

  IF v_file IS NOT NULL AND v_file !~ '^[A-Za-z0-9._-]{1,255}$' THEN
    RAISE EXCEPTION 'NAMA_FILE_TIDAK_VALID';
  END IF;

  IF p_ukuran_byte IS NOT NULL AND p_ukuran_byte < 0 THEN
    RAISE EXCEPTION 'UKURAN_BACKUP_TIDAK_VALID';
  END IF;

  IF v_checksum IS NOT NULL AND v_checksum !~ '^[0-9a-f]{64}$' THEN
    RAISE EXCEPTION 'CHECKSUM_BACKUP_TIDAK_VALID';
  END IF;

  IF v_oleh IS NULL OR v_oleh ~ '[\r\n]' THEN
    RAISE EXCEPTION 'DICATAT_OLEH_TIDAK_VALID';
  END IF;

  IF v_pesan IS NOT NULL THEN
    v_pesan := left(v_pesan, 2000);
  END IF;

  INSERT INTO app.backup_log (
    waktu_mulai, waktu_selesai, jenis, status, nama_file,
    ukuran_byte, checksum_sha256, pesan, dicatat_oleh
  ) VALUES (
    p_waktu_mulai, p_waktu_selesai, v_jenis, v_status, v_file,
    p_ukuran_byte, v_checksum, v_pesan, v_oleh
  )
  RETURNING backup_id INTO v_id;

  RETURN v_id;
END;
$$;

RESET ROLE;

REVOKE ALL ON app.backup_log FROM PUBLIC;
REVOKE ALL ON app.v_backup_log FROM PUBLIC;
REVOKE ALL ON FUNCTION app.fn_catat_backup(
  timestamptz, timestamptz, text, text, text, bigint, text, text, text
) FROM PUBLIC;

GRANT SELECT ON app.backup_log TO ag_backup;
GRANT SELECT ON SEQUENCE app.backup_log_backup_id_seq TO ag_backup;
GRANT SELECT ON app.v_backup_log TO ag_super;
GRANT EXECUTE ON FUNCTION app.fn_catat_backup(
  timestamptz, timestamptz, text, text, text, bigint, text, text, text
) TO ag_backup_status;

DO $$
BEGIN
  IF NOT has_table_privilege('ag_super', 'app.v_backup_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_super cannot SELECT v_backup_log';
  END IF;
  IF has_table_privilege('ag_super', 'app.backup_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_super can SELECT backup_log directly';
  END IF;
  IF has_table_privilege('ag_admin', 'app.v_backup_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_admin can SELECT v_backup_log';
  END IF;
  IF has_table_privilege('ag_auth', 'app.v_backup_log', 'SELECT')
     OR has_table_privilege('ag_sopir', 'app.v_backup_log', 'SELECT')
     OR has_table_privilege('ag_maint', 'app.v_backup_log', 'SELECT')
     OR has_table_privilege('ag_tiket', 'app.v_backup_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: application role can SELECT v_backup_log';
  END IF;
  IF has_table_privilege('ag_backup_status', 'app.backup_log', 'INSERT')
     OR has_table_privilege('ag_backup_status', 'app.backup_log', 'UPDATE')
     OR has_table_privilege('ag_backup_status', 'app.backup_log', 'DELETE')
     OR has_table_privilege('ag_backup_status', 'app.backup_log', 'TRUNCATE') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_backup_status can write backup_log directly';
  END IF;
  IF has_table_privilege('ag_backup_status', 'app.v_backup_log', 'SELECT') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_backup_status can read v_backup_log';
  END IF;
  IF has_table_privilege('ag_backup', 'app.backup_log', 'INSERT')
     OR has_table_privilege('ag_backup', 'app.backup_log', 'UPDATE')
     OR has_table_privilege('ag_backup', 'app.backup_log', 'DELETE') THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_backup can write backup_log';
  END IF;
  IF has_function_privilege(
    'ag_backup',
    'app.fn_catat_backup(timestamptz,timestamptz,text,text,text,bigint,text,text,text)',
    'EXECUTE'
  ) THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_backup can EXECUTE fn_catat_backup';
  END IF;
  IF NOT has_function_privilege(
    'ag_backup_status',
    'app.fn_catat_backup(timestamptz,timestamptz,text,text,text,bigint,text,text,text)',
    'EXECUTE'
  ) THEN
    RAISE EXCEPTION 'VERIFY_BACKUP: ag_backup_status cannot EXECUTE fn_catat_backup';
  END IF;
END
$$;
