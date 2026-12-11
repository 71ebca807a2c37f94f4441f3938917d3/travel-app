-- Run as ag_owner after 02_helpers.sql.
-- Every view is security_barrier and filters by the session identity where the
-- role is only allowed to see its own records.

\set ON_ERROR_STOP on
SET ROLE ag_owner;

CREATE OR REPLACE VIEW app.v_penugasan_sopir
WITH (security_barrier = true) AS
SELECT k.keberangkatan_id,
       k.tanggal_berangkat,
       j.jam_berangkat,
       r.kode_rute,
       r.kota_asal,
       r.kota_tujuan,
       a.nomor_polisi,
       a.merek_model,
       a.kapasitas,
       k.status_perjalanan,
       EXISTS (
         SELECT 1
         FROM app.laporan_maintenance l
         WHERE l.armada_id = k.armada_id
           AND l.status_laporan IN ('BARU', 'DIPROSES')
       ) AS ping_aktif
FROM app.keberangkatan k
JOIN app.jadwal_layanan j ON j.jadwal_layanan_id = k.jadwal_layanan_id
JOIN app.rute r ON r.rute_id = j.rute_id
JOIN app.armada a ON a.armada_id = k.armada_id
WHERE k.sopir_akun_id = app.fn_current_akun_id();

CREATE OR REPLACE VIEW app.v_ping_maintenance
WITH (security_barrier = true) AS
SELECT l.laporan_id,
       l.armada_id,
       a.nomor_polisi,
       a.merek_model,
       ks.nama_karyawan AS nama_sopir,
       l.waktu_laporan,
       l.kategori_masalah,
       l.deskripsi_masalah,
       l.status_laporan,
       l.diperiksa_oleh,
       kp.nama_karyawan AS nama_pemeriksa,
       l.tindakan_perbaikan,
       l.hasil_pemeriksaan,
       l.status_kelayakan,
       l.waktu_selesai,
       l.keberangkatan_id
FROM app.laporan_maintenance l
JOIN app.armada a ON a.armada_id = l.armada_id
JOIN app.akun_pengguna apel ON apel.akun_id = l.dilaporkan_oleh
JOIN app.karyawan ks ON ks.karyawan_id = apel.karyawan_id
LEFT JOIN app.akun_pengguna aper ON aper.akun_id = l.diperiksa_oleh
LEFT JOIN app.karyawan kp ON kp.karyawan_id = aper.karyawan_id
WHERE l.status_laporan IN ('BARU', 'DIPROSES');

CREATE OR REPLACE VIEW app.v_keberangkatan_tiket
WITH (security_barrier = true) AS
SELECT k.keberangkatan_id,
       k.tanggal_berangkat,
       j.jam_berangkat,
       r.kode_rute,
       r.kota_asal,
       r.kota_tujuan,
       a.nomor_polisi,
       a.merek_model,
       a.kapasitas,
       a.status_operasional AS status_armada,
       j.tarif_default,
       k.status_perjalanan,
       (
         SELECT count(*)::int
         FROM app.tiket t
         WHERE t.keberangkatan_id = k.keberangkatan_id
           AND t.status_tiket = 'TERBIT'
       ) AS kursi_terjual
FROM app.keberangkatan k
JOIN app.jadwal_layanan j ON j.jadwal_layanan_id = k.jadwal_layanan_id
JOIN app.rute r ON r.rute_id = j.rute_id
JOIN app.armada a ON a.armada_id = k.armada_id;

CREATE OR REPLACE VIEW app.v_kursi_terisi
WITH (security_barrier = true) AS
SELECT t.keberangkatan_id, t.nomor_kursi
FROM app.tiket t
WHERE t.status_tiket = 'TERBIT';

CREATE OR REPLACE VIEW app.v_tiket_staff
WITH (security_barrier = true) AS
SELECT t.tiket_id,
       t.kode_tiket,
       t.keberangkatan_id,
       k.tanggal_berangkat,
       j.jam_berangkat,
       r.kota_asal,
       r.kota_tujuan,
       t.nomor_kursi,
       t.tarif_dibayar,
       t.status_tiket,
       t.waktu_terbit
FROM app.tiket t
JOIN app.keberangkatan k ON k.keberangkatan_id = t.keberangkatan_id
JOIN app.jadwal_layanan j ON j.jadwal_layanan_id = k.jadwal_layanan_id
JOIN app.rute r ON r.rute_id = j.rute_id
WHERE t.dibuat_oleh = app.fn_current_akun_id();

CREATE OR REPLACE VIEW app.v_karyawan_sendiri
WITH (security_barrier = true) AS
SELECT k.karyawan_id,
       k.nomor_induk,
       k.nama_karyawan,
       k.nomor_telepon,
       k.alamat,
       k.status_karyawan
FROM app.karyawan k
WHERE k.karyawan_id = app.fn_current_karyawan_id();

CREATE OR REPLACE VIEW app.v_akun_sendiri
WITH (security_barrier = true) AS
SELECT a.akun_id,
       a.username,
       r.nama_role,
       a.status_akun,
       a.terakhir_login
FROM app.akun_pengguna a
JOIN app.role r ON r.role_id = a.role_id
WHERE a.akun_id = app.fn_current_akun_id();

CREATE OR REPLACE VIEW app.v_sopir_aktif
WITH (security_barrier = true) AS
SELECT a.akun_id,
       k.nama_karyawan,
       k.nomor_induk
FROM app.akun_pengguna a
JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
JOIN app.role r ON r.role_id = a.role_id
WHERE r.nama_role = 'sopir'
  AND a.status_akun = 'AKTIF'
  AND k.status_karyawan = 'AKTIF';

CREATE OR REPLACE VIEW app.v_karyawan_admin
WITH (security_barrier = true) AS
SELECT k.karyawan_id,
       k.nomor_induk,
       k.nama_karyawan,
       k.nomor_telepon,
       k.alamat,
       k.status_karyawan,
       a.username,
       r.nama_role
FROM app.karyawan k
JOIN app.akun_pengguna a ON a.karyawan_id = k.karyawan_id
JOIN app.role r ON r.role_id = a.role_id;

CREATE OR REPLACE VIEW app.v_armada_admin
WITH (security_barrier = true) AS
SELECT a.armada_id,
       a.nomor_polisi,
       a.merek_model,
       a.kapasitas
FROM app.armada a;

CREATE OR REPLACE VIEW app.v_armada_penugasan
WITH (security_barrier = true) AS
SELECT a.armada_id,
       a.nomor_polisi,
       a.merek_model,
       a.kapasitas,
       a.status_operasional
FROM app.armada a;

CREATE OR REPLACE VIEW app.v_rute_admin
WITH (security_barrier = true) AS
SELECT r.rute_id,
       r.kode_rute,
       r.kota_asal,
       r.kota_tujuan,
       r.jarak_km,
       r.estimasi_durasi_menit,
       r.status_rute
FROM app.rute r;

CREATE OR REPLACE VIEW app.v_jadwal_admin
WITH (security_barrier = true) AS
SELECT j.jadwal_layanan_id,
       j.rute_id,
       r.kode_rute,
       r.kota_asal,
       r.kota_tujuan,
       j.armada_default_id,
       a.nomor_polisi AS nomor_polisi_default,
       j.hari_operasi,
       j.jam_berangkat,
       j.tarif_default,
       j.tanggal_mulai,
       j.tanggal_akhir,
       j.status_layanan
FROM app.jadwal_layanan j
JOIN app.rute r ON r.rute_id = j.rute_id
LEFT JOIN app.armada a ON a.armada_id = j.armada_default_id;

CREATE OR REPLACE VIEW app.v_keberangkatan_admin
WITH (security_barrier = true) AS
SELECT k.keberangkatan_id,
       k.tanggal_berangkat,
       j.jam_berangkat,
       r.kode_rute,
       r.kota_asal,
       r.kota_tujuan,
       k.armada_id,
       a.nomor_polisi,
       a.status_operasional AS status_armada,
       a.kapasitas,
       k.sopir_akun_id,
       ks.nama_karyawan AS nama_sopir,
       k.status_perjalanan,
       (
         SELECT count(*)::int
         FROM app.tiket t
         WHERE t.keberangkatan_id = k.keberangkatan_id
           AND t.status_tiket = 'TERBIT'
       ) AS kursi_terjual
FROM app.keberangkatan k
JOIN app.jadwal_layanan j ON j.jadwal_layanan_id = k.jadwal_layanan_id
JOIN app.rute r ON r.rute_id = j.rute_id
JOIN app.armada a ON a.armada_id = k.armada_id
JOIN app.akun_pengguna asopir ON asopir.akun_id = k.sopir_akun_id
JOIN app.karyawan ks ON ks.karyawan_id = asopir.karyawan_id;

CREATE OR REPLACE VIEW app.v_tiket_admin
WITH (security_barrier = true) AS
SELECT t.tiket_id,
       t.kode_tiket,
       t.keberangkatan_id,
       k.tanggal_berangkat,
       t.nomor_kursi,
       t.tarif_dibayar,
       t.status_tiket,
       t.waktu_terbit,
       a.username AS username_penerbit
FROM app.tiket t
JOIN app.keberangkatan k ON k.keberangkatan_id = t.keberangkatan_id
JOIN app.akun_pengguna a ON a.akun_id = t.dibuat_oleh;

CREATE OR REPLACE VIEW app.v_audit_log
WITH (security_barrier = true) AS
SELECT l.log_id,
       l.akun_id,
       a.username,
       l.waktu_aktivitas,
       l.jenis_aksi,
       l.nama_tabel,
       l.id_record,
       l.hasil_aksi,
       l.detail_aktivitas,
       host(l.alamat_ip) AS alamat_ip
FROM app.audit_log l
LEFT JOIN app.akun_pengguna a ON a.akun_id = l.akun_id;

CREATE OR REPLACE VIEW app.v_akun_audit
WITH (security_barrier = true) AS
SELECT a.akun_id,
       a.username,
       k.nama_karyawan,
       r.nama_role,
       a.status_akun,
       k.status_karyawan
FROM app.akun_pengguna a
JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
JOIN app.role r ON r.role_id = a.role_id;

RESET ROLE;
