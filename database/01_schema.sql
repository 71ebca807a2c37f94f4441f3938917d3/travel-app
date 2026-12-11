-- Run as the PostgreSQL superuser after 00_roles.sql, connected to travel_agensi.
-- Creates the app schema, tables, constraints, indexes, and the armada timestamp trigger.

\set ON_ERROR_STOP on

REVOKE ALL ON DATABASE travel_agensi FROM PUBLIC;
GRANT CONNECT ON DATABASE travel_agensi TO
  ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super, ag_backup;

REVOKE ALL ON SCHEMA public FROM PUBLIC;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;

CREATE SCHEMA IF NOT EXISTS app AUTHORIZATION ag_owner;
REVOKE ALL ON SCHEMA app FROM PUBLIC;
REVOKE CREATE ON SCHEMA app FROM PUBLIC;

-- CSPRNG used by fn_terbitkan_tiket. The extension must live in app so that
-- SECURITY DEFINER functions with search_path = '' can call it schema-qualified.
CREATE EXTENSION IF NOT EXISTS pgcrypto SCHEMA app;
GRANT EXECUTE ON FUNCTION app.gen_random_bytes(int) TO ag_owner;

ALTER ROLE ag_auth  SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_sopir SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_maint SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_tiket SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_admin SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_super SET search_path = app, pg_catalog, pg_temp;
ALTER ROLE ag_backup SET search_path = app, pg_catalog, pg_temp;

SET ROLE ag_owner;

-- 1. role
CREATE TABLE app.role (
  role_id    serial PRIMARY KEY,
  nama_role  varchar(50) NOT NULL UNIQUE,
  deskripsi  varchar(255)
);

-- 2. karyawan
CREATE TABLE app.karyawan (
  karyawan_id     serial PRIMARY KEY,
  nomor_induk     varchar(20) NOT NULL UNIQUE,
  nama_karyawan   varchar(100) NOT NULL,
  nomor_telepon   varchar(20),
  alamat          text,
  status_karyawan varchar(20) NOT NULL
    CHECK (status_karyawan IN ('AKTIF', 'NONAKTIF')),
  dibuat_pada     timestamptz NOT NULL DEFAULT now()
);

-- 3. akun_pengguna
CREATE TABLE app.akun_pengguna (
  akun_id        serial PRIMARY KEY,
  karyawan_id    int NOT NULL UNIQUE REFERENCES app.karyawan (karyawan_id),
  role_id        int NOT NULL REFERENCES app.role (role_id),
  username       varchar(50) NOT NULL UNIQUE
    CHECK (username ~ '^[a-z0-9_.-]{3,50}$'),
  password_hash  varchar(255) NOT NULL,
  status_akun    varchar(20) NOT NULL
    CHECK (status_akun IN ('AKTIF', 'NONAKTIF')),
  terakhir_login timestamptz,
  dibuat_pada    timestamptz NOT NULL DEFAULT now()
);

-- 4. armada
CREATE TABLE app.armada (
  armada_id          serial PRIMARY KEY,
  nomor_polisi       varchar(15) NOT NULL UNIQUE
    CHECK (nomor_polisi = upper(nomor_polisi)),
  merek_model        varchar(100) NOT NULL,
  kapasitas          smallint NOT NULL CHECK (kapasitas BETWEEN 1 AND 60),
  status_operasional varchar(20) NOT NULL DEFAULT 'IDLE'
    CHECK (status_operasional IN ('IDLE', 'ACTIVE', 'INACTIVE')),
  dibuat_pada        timestamptz NOT NULL DEFAULT now(),
  diperbarui_pada    timestamptz NOT NULL DEFAULT now()
);

-- 5. rute
CREATE TABLE app.rute (
  rute_id                serial PRIMARY KEY,
  kode_rute              varchar(20) NOT NULL UNIQUE,
  kota_asal              varchar(100) NOT NULL,
  kota_tujuan            varchar(100) NOT NULL,
  jarak_km               decimal(8,2) CHECK (jarak_km > 0),
  estimasi_durasi_menit  int CHECK (estimasi_durasi_menit > 0),
  status_rute            varchar(20) NOT NULL
    CHECK (status_rute IN ('AKTIF', 'NONAKTIF')),
  CHECK (kota_asal <> kota_tujuan)
);

-- 6. jadwal_layanan
CREATE TABLE app.jadwal_layanan (
  jadwal_layanan_id   serial PRIMARY KEY,
  rute_id             int NOT NULL REFERENCES app.rute (rute_id),
  armada_default_id   int REFERENCES app.armada (armada_id),
  hari_operasi        smallint NOT NULL CHECK (hari_operasi BETWEEN 1 AND 7),
  jam_berangkat       time NOT NULL,
  tarif_default       decimal(12,2) NOT NULL CHECK (tarif_default > 0),
  tanggal_mulai       date NOT NULL,
  tanggal_akhir       date,
  status_layanan      varchar(20) NOT NULL
    CHECK (status_layanan IN ('AKTIF', 'NONAKTIF')),
  UNIQUE (rute_id, hari_operasi, jam_berangkat),
  CHECK (tanggal_akhir IS NULL OR tanggal_akhir >= tanggal_mulai)
);

-- 7. keberangkatan
CREATE TABLE app.keberangkatan (
  keberangkatan_id         serial PRIMARY KEY,
  jadwal_layanan_id        int NOT NULL
    REFERENCES app.jadwal_layanan (jadwal_layanan_id),
  tanggal_berangkat        date NOT NULL,
  armada_id                int NOT NULL REFERENCES app.armada (armada_id),
  sopir_akun_id            int NOT NULL REFERENCES app.akun_pengguna (akun_id),
  status_perjalanan        varchar(20) NOT NULL DEFAULT 'DIJADWALKAN'
    CHECK (status_perjalanan IN
      ('DIJADWALKAN', 'BERANGKAT', 'SELESAI', 'BATAL')),
  waktu_berangkat_aktual   timestamptz,
  waktu_tiba_aktual        timestamptz,
  dibuat_oleh              int NOT NULL REFERENCES app.akun_pengguna (akun_id),
  dibuat_pada              timestamptz NOT NULL DEFAULT now(),
  CHECK (
    waktu_tiba_aktual IS NULL
    OR (waktu_berangkat_aktual IS NOT NULL
        AND waktu_tiba_aktual >= waktu_berangkat_aktual)
  )
);

-- 8. tiket
-- Prefix TKT-YYYYMMDD- plus 96-bit random value as 24 hex characters.
CREATE TABLE app.tiket (
  tiket_id         serial PRIMARY KEY,
  kode_tiket       varchar(40) NOT NULL UNIQUE,
  keberangkatan_id int NOT NULL
    REFERENCES app.keberangkatan (keberangkatan_id),
  nomor_kursi      smallint NOT NULL CHECK (nomor_kursi > 0),
  tarif_dibayar    decimal(12,2) NOT NULL CHECK (tarif_dibayar > 0),
  status_tiket     varchar(20) NOT NULL DEFAULT 'TERBIT'
    CHECK (status_tiket IN ('TERBIT', 'BATAL')),
  dibuat_oleh      int NOT NULL REFERENCES app.akun_pengguna (akun_id),
  waktu_terbit     timestamptz NOT NULL DEFAULT now()
);

-- 9. laporan_maintenance
CREATE TABLE app.laporan_maintenance (
  laporan_id           serial PRIMARY KEY,
  armada_id            int NOT NULL REFERENCES app.armada (armada_id),
  keberangkatan_id     int REFERENCES app.keberangkatan (keberangkatan_id),
  dilaporkan_oleh      int NOT NULL REFERENCES app.akun_pengguna (akun_id),
  waktu_laporan        timestamptz NOT NULL DEFAULT now(),
  kategori_masalah     varchar(50),
  deskripsi_masalah    text,
  status_laporan       varchar(20) NOT NULL DEFAULT 'BARU'
    CHECK (status_laporan IN ('BARU', 'DIPROSES', 'SELESAI')),
  diperiksa_oleh       int REFERENCES app.akun_pengguna (akun_id),
  tindakan_perbaikan   text,
  hasil_pemeriksaan    text,
  status_kelayakan     varchar(25) NOT NULL DEFAULT 'BELUM_DIPERIKSA'
    CHECK (status_kelayakan IN
      ('BELUM_DIPERIKSA', 'LAYAK', 'TIDAK_LAYAK')),
  waktu_selesai        timestamptz,
  CHECK (
    status_laporan <> 'SELESAI'
    OR (waktu_selesai IS NOT NULL
        AND diperiksa_oleh IS NOT NULL
        AND status_kelayakan <> 'BELUM_DIPERIKSA')
  )
);

-- 10. audit_log
CREATE TABLE app.audit_log (
  log_id           bigserial PRIMARY KEY,
  akun_id          int REFERENCES app.akun_pengguna (akun_id),
  waktu_aktivitas  timestamptz NOT NULL DEFAULT now(),
  jenis_aksi       varchar(50) NOT NULL
    CHECK (jenis_aksi IN
      ('INSERT', 'UPDATE', 'DELETE', 'LOGIN', 'LOGIN_GAGAL',
       'LOGIN_DIBLOKIR', 'LOGOUT', 'AKSES_DITOLAK', 'CSRF_GAGAL')),
  nama_tabel       varchar(50),
  id_record        varchar(50),
  hasil_aksi       varchar(20) NOT NULL
    CHECK (hasil_aksi IN ('SUKSES', 'GAGAL')),
  detail_aktivitas text,
  alamat_ip        inet
);

-- Indexes: PostgreSQL does not index foreign keys automatically.
CREATE INDEX ix_akun_role
  ON app.akun_pengguna (role_id);
CREATE INDEX ix_jadwal_rute
  ON app.jadwal_layanan (rute_id);
CREATE INDEX ix_jadwal_armada_default
  ON app.jadwal_layanan (armada_default_id);

CREATE UNIQUE INDEX uq_keberangkatan_jadwal_tanggal
  ON app.keberangkatan (jadwal_layanan_id, tanggal_berangkat);
CREATE INDEX ix_keberangkatan_armada_tanggal
  ON app.keberangkatan (armada_id, tanggal_berangkat);
CREATE INDEX ix_keberangkatan_sopir_tanggal
  ON app.keberangkatan (sopir_akun_id, tanggal_berangkat);
CREATE INDEX ix_keberangkatan_tanggal_status
  ON app.keberangkatan (tanggal_berangkat, status_perjalanan);
CREATE INDEX ix_keberangkatan_dibuat_oleh
  ON app.keberangkatan (dibuat_oleh);

CREATE UNIQUE INDEX uq_tiket_kursi_terbit
  ON app.tiket (keberangkatan_id, nomor_kursi)
  WHERE status_tiket = 'TERBIT';
CREATE INDEX ix_tiket_keberangkatan
  ON app.tiket (keberangkatan_id);
CREATE INDEX ix_tiket_dibuat_oleh
  ON app.tiket (dibuat_oleh);

CREATE UNIQUE INDEX uq_laporan_aktif_per_armada
  ON app.laporan_maintenance (armada_id)
  WHERE status_laporan IN ('BARU', 'DIPROSES');
CREATE INDEX ix_laporan_armada
  ON app.laporan_maintenance (armada_id);
CREATE INDEX ix_laporan_keberangkatan
  ON app.laporan_maintenance (keberangkatan_id);
CREATE INDEX ix_laporan_dilaporkan_oleh
  ON app.laporan_maintenance (dilaporkan_oleh);
CREATE INDEX ix_laporan_diperiksa_oleh
  ON app.laporan_maintenance (diperiksa_oleh);
CREATE INDEX ix_laporan_status_waktu
  ON app.laporan_maintenance (status_laporan, waktu_laporan);

CREATE INDEX ix_audit_waktu ON app.audit_log (waktu_aktivitas);
CREATE INDEX ix_audit_akun ON app.audit_log (akun_id);
CREATE INDEX ix_audit_jenis_detail_waktu
  ON app.audit_log (jenis_aksi, detail_aktivitas, waktu_aktivitas);
CREATE INDEX ix_audit_jenis_ip_waktu
  ON app.audit_log (jenis_aksi, alamat_ip, waktu_aktivitas);

-- Keep diperbarui_pada server-derived.
CREATE OR REPLACE FUNCTION app.fn_armada_diperbarui()
RETURNS trigger
LANGUAGE plpgsql
SET search_path = ''
AS $$
BEGIN
  NEW.diperbarui_pada := now();
  RETURN NEW;
END;
$$;

CREATE TRIGGER trg_armada_diperbarui
BEFORE UPDATE ON app.armada
FOR EACH ROW EXECUTE FUNCTION app.fn_armada_diperbarui();

RESET ROLE;
