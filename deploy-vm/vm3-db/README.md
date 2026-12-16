# VM3 — Database

Fungsi: PostgreSQL 18 dengan TLS, role terpisah, `pg_hba.conf` ketat, dan
`pgaudit`. Hanya menerima koneksi dari VM2 (aplikasi) dan VM4 (backup).

## Urutan

```bash
sudo install -d -m 0750 /etc/travel-app
sudo cp deploy.env.example /etc/travel-app/vm3.env
sudo cp db.env.example /etc/travel-app/db.env
sudoeditor /etc/travel-app/vm3.env /etc/travel-app/db.env
sudo chmod 0600 /etc/travel-app/vm3.env /etc/travel-app/db.env

# Sertifikat: buat vm3.key + vm3.crt di laptop/Windows dengan
# deploy-vm/00-pki/windows/New-TravelCert.ps1, lalu salin vm3.crt, vm3.key,
# dan ca.crt ke /root/pki/. Tidak ada key yang dibuat di VM ini.
# Salin repo ke /root/travel-app (SOURCE_DIR) lebih dulu.
sudo ./10-base.sh
sudo ./20-tls.sh
sudo ./30-postgresql.sh
sudo ./40-schema.sh
sudo ./50-pg-hba.sh
sudo ./60-firewall.sh
sudo ./70-pgaudit.sh
```

## Password

`db.env` berisi password semua role, termasuk `ag_backup` dan
`ag_backup_status`. File ini **hanya** ada di VM3 (dan nilai backup disalin ke
VM4 lewat mekanisme terpisah). Jangan menaruh `ag_backup` di config webapp.

`SEED_*_PW` adalah password awal akun UAT. Nilainya **wajib 12-128 byte**,
karena `AuthController` menolak password di luar rentang itu sebelum hash
dibandingkan; password 5 karakter seperti `lucky` selalu berakhir `401` tanpa
pernah menyentuh hash. `40-schema.sh` sekarang menolak nilai di luar rentang
itu sebelum seed dijalankan, dan `05_seed.sql` memakai `ON CONFLICT DO NOTHING`.

Kalau `SEED_*_PW` diubah setelah `40-schema.sh` selesai, hash di database
**tidak** ikut berubah. Jalankan skrip reset:

```bash
sudo ./45-reset-seed-pw.sh
```

Skrip hanya menulis `password_hash` untuk sembilan akun seed, memakai Argon2id
dengan parameter yang sama seperti seed awal, mengirim hash lewat environment
(`\getenv`) bukan argv, dan mematikan `log_statement`/`pgaudit` per sesi
sehingga hash tidak masuk log. Aman dijalankan berulang.

Catatan: rate limit login dihitung dari `app.audit_log` (5 kegagalan per akun
dalam 15 menit), jadi setelah reset tunggu jendela itu lewat. Akun dengan
`status_akun = 'NONAKTIF'` (seed: `joko`) tetap tidak bisa login.

## Peta akun seed

Satu-satunya sumber kebenaran untuk UAT ada di `database/05_seed.sql`; tabel ini
mencatat hasilnya agar tidak tertukar dengan persona di dokumen desain lama.

| Username | NIK | Nama karyawan | Role | Catatan |
|---|---|---|---|---|
| `lucky` | KRY-001 | Lucky Yono | `sopir` | |
| `dimas` | KRY-002 | Dimas Udin | `sopir` | |
| `fibkodong` | KRY-003 | Raja Ubaid | `sopir` | |
| `auronau` | KRY-004 | Ryan Nabil | `staff_maintenance` | |
| `ljubljana` | KRY-005 | Sabilar Rasyad | `staff_tiket` | |
| `capreskonoha` | KRY-006 | Mikel Zain | `admin_operasional` | |
| `jawirkegelapan` | KRY-007 | Bima Ade | `superadmin` | |
| `joko` | KRY-008 | Joko Susilo | `sopir` | akun `NONAKTIF`, menguji penolakan akun |
| `rina` | KRY-009 | Rina Marlina | `staff_tiket` | karyawan `NONAKTIF`, menguji penolakan karyawan |

Seed awal pernah memasangkan nama karyawan ke akun yang berbeda, sehingga
`jawirkegelapan` tampil sebagai “Lucky Yono” dan `lucky` sebagai “Bima Ade”.
`database/05_seed.sql` sudah dibetulkan, dan database yang terlanjur di-seed
dengan peta lama diperbaiki lewat:

```bash
sudo ./46-sync-seed-nama.sh
```

Skrip itu hanya menulis `app.karyawan.nama_karyawan` (role, username, hash, dan
status tidak disentuh), idempoten, dan menolak berhenti diam-diam kalau ada
baris yang tidak sinkron. Sesi login yang sedang aktif masih menyimpan nama
lama, jadi login ulang setelah menjalankannya.

**Konflik dokumen:** `parts/04-seed-data.md` masih memakai persona desain lama
(`bima.sopir`, `maya.super`, Andi Wijaya admin). Itu referensi desain, bukan
data deploy; `database/05_seed.sql` yang berlaku.

## Verifikasi

```bash
# TLS aktif
sudo -u postgres psql -Atc 'SHOW ssl;'

# pg_hba valid
sudo -u postgres psql -c \
  "SELECT line_number, type, database, user_name, address, auth_method, error \
   FROM pg_hba_file_rules;"

# Role tidak bisa membaca password_hash
PGPASSWORD='...' psql "host=10.10.22.13 dbname=travel_agensi user=ag_super \
  sslmode=verify-full sslrootcert=/etc/ssl/travel-app/ca.crt" \
  -c 'SELECT password_hash FROM app.akun_pengguna LIMIT 1;'
# harus ERROR: permission denied

# Backup object ada
sudo -u postgres psql -d travel_agensi -Atc \
  "SELECT to_regclass('app.backup_log'), to_regclass('app.v_backup_log');"
```

## Catatan urutan

`08_backup.sql` selalu dijalankan **setelah** `99_verify.sql` karena
`99_verify.sql` menghitung 17 view dan 19 function persis seperti baseline.
`08_backup.sql` idempoten (CREATE IF NOT EXISTS / CREATE OR REPLACE) dan punya
asersi sendiri untuk objek backup. Jika nanti `99_verify.sql` diperluas, urutan
ini bisa diubah.
