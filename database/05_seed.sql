-- Run as the PostgreSQL superuser connected to travel_agensi, after 04_functions.sql.
-- Must run before 06_audit.sql so seed inserts are not audited without a session.
--
-- Required psql variables, generated at install time by deploy-vm/vm3-db/40-schema.sh from db.env:
--   hash_lucky, hash_dimas, hash_fibkodong, hash_auronau, hash_ljubljana,
--   hash_capreskonoha, hash_jawirkegelapan, hash_joko, hash_rina
--
-- Example:
--   psql -v hash_lucky="$HASH_LUCKY" ... -f database/05_seed.sql
--
-- Plain passwords never enter this file. The hashes are Argon2id and are
-- produced on the VM by PHP, not in this repository.

\set ON_ERROR_STOP on
SET ROLE ag_owner;

-- 1. Roles
INSERT INTO app.role (nama_role, deskripsi) VALUES
  ('sopir',             'Level 1 - menjalankan perjalanan'),
  ('staff_maintenance', 'Level 1 - memeriksa armada'),
  ('staff_tiket',       'Level 2 - menerbitkan tiket'),
  ('admin_operasional', 'Level 2 - mengelola keberangkatan'),
  ('superadmin',        'Level 3 - audit dan administrasi')
ON CONFLICT (nama_role) DO NOTHING;

-- 2. Karyawan
INSERT INTO app.karyawan
  (nomor_induk, nama_karyawan, nomor_telepon, alamat, status_karyawan)
VALUES
  ('KRY-001', 'Bima Ade',      '0812-0000-0001', 'Cilacap', 'AKTIF'),
  ('KRY-002', 'Mikel Zain',    '0812-0000-0002', 'Cilacap', 'AKTIF'),
  ('KRY-003', 'Raja Ubaid',    '0812-0000-0003', 'Cilacap', 'AKTIF'),
  ('KRY-004', 'Ryan Nabil',    '0812-0000-0004', 'Cilacap', 'AKTIF'),
  ('KRY-005', 'Sabilar Rasyad', '0812-0000-0005', 'Cilacap', 'AKTIF'),
  ('KRY-006', 'Dimas Udin',   '0812-0000-0006', 'Cilacap', 'AKTIF'),
  ('KRY-007', 'Lucky Yono',   '0812-0000-0007', 'Cilacap', 'AKTIF'),
  ('KRY-008', 'Joko Susilo',   '0812-0000-0008', 'Cilacap', 'AKTIF'),
  ('KRY-009', 'Rina Marlina',  '0812-0000-0009', 'Cilacap', 'NONAKTIF')
ON CONFLICT (nomor_induk) DO NOTHING;

-- 3. Akun. Hash variables must be supplied by psql. If one is missing psql
-- stops before writing a partial row, which is the intended fail-closed result.
INSERT INTO app.akun_pengguna
  (karyawan_id, role_id, username, password_hash, status_akun)
SELECT k.karyawan_id, r.role_id, v.username, v.password_hash, v.status_akun
FROM (VALUES
  ('KRY-001', 'sopir',             'lucky',    :'hash_lucky',    'AKTIF'),
  ('KRY-002', 'sopir',             'dimas',   :'hash_dimas',   'AKTIF'),
  ('KRY-003', 'sopir',             'fibkodong',    :'hash_fibkodong',    'AKTIF'),
  ('KRY-004', 'staff_maintenance', 'auronau',    :'hash_auronau',    'AKTIF'),
  ('KRY-005', 'staff_tiket',       'ljubljana', :'hash_ljubljana', 'AKTIF'),
  ('KRY-006', 'admin_operasional', 'capreskonoha',    :'hash_capreskonoha',    'AKTIF'),
  ('KRY-007', 'superadmin',        'jawirkegelapan',    :'hash_jawirkegelapan',    'AKTIF'),
  ('KRY-008', 'sopir',             'joko', :'hash_joko',    'NONAKTIF'),
  ('KRY-009', 'staff_tiket',       'rina', :'hash_rina',    'AKTIF')
) AS v(nomor_induk, nama_role, username, password_hash, status_akun)
JOIN app.karyawan k ON k.nomor_induk = v.nomor_induk
JOIN app.role r ON r.nama_role = v.nama_role
ON CONFLICT (username) DO NOTHING;

-- 4. Armada
INSERT INTO app.armada (nomor_polisi, merek_model, kapasitas, status_operasional)
VALUES
  ('R 7001 TA', 'Toyota Hiace',           15, 'IDLE'),
  ('R 7002 TA', 'Isuzu Elf NQR',          19, 'IDLE'),
  ('R 7003 TA', 'Mercedes-Benz Sprinter', 16, 'IDLE')
ON CONFLICT (nomor_polisi) DO NOTHING;

-- 5. Rute
INSERT INTO app.rute
  (kode_rute, kota_asal, kota_tujuan, jarak_km, estimasi_durasi_menit, status_rute)
VALUES
  ('RT-01', 'Cilacap', 'Yogyakarta', 185.50, 300, 'AKTIF'),
  ('RT-02', 'Cilacap', 'Purwokerto',  45.00,  90, 'AKTIF'),
  ('RT-03', 'Cilacap', 'Bandung',    320.00, 480, 'AKTIF')
ON CONFLICT (kode_rute) DO NOTHING;

-- 6. Jadwal layanan: 5 jadwal, hanya pada hari operasi yang ditetapkan.
-- RT-01 Senin; RT-02 Selasa dan Rabu; RT-03 Kamis dan Jumat.
-- tanggal_mulai is evergreen so a demo always has a valid schedule.
INSERT INTO app.jadwal_layanan
  (rute_id, armada_default_id, hari_operasi, jam_berangkat, tarif_default,
   tanggal_mulai, tanggal_akhir, status_layanan)
SELECT rt.rute_id, ar.armada_id, v.hari, v.jam::time, v.tarif,
       CURRENT_DATE - 30, NULL, 'AKTIF'
FROM (VALUES
  ('RT-01', 'R 7001 TA', 1, '07:00',  85000.00),
  ('RT-02', 'R 7002 TA', 2, '09:00',  25000.00),
  ('RT-02', 'R 7002 TA', 3, '09:00',  25000.00),
  ('RT-03', 'R 7003 TA', 4, '13:00', 120000.00),
  ('RT-03', 'R 7003 TA', 5, '13:00', 120000.00)
) AS v(kode_rute, nomor_polisi, hari, jam, tarif)
JOIN app.rute rt ON rt.kode_rute = v.kode_rute
JOIN app.armada ar ON ar.nomor_polisi = v.nomor_polisi
ON CONFLICT (rute_id, hari_operasi, jam_berangkat) DO NOTHING;

RESET ROLE;

-- Fail loudly if a hash variable was empty instead of silently storing an
-- unusable account.
DO $$
BEGIN
  IF EXISTS (
    SELECT 1
    FROM app.akun_pengguna
    WHERE password_hash IS NULL
       OR password_hash NOT LIKE '$argon2id$%'
  ) THEN
    RAISE EXCEPTION 'SEED_HASH_TIDAK_VALID';
  END IF;
END;
$$;
