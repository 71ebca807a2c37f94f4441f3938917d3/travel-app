# deploy-vm — Deployment per VM

Folder ini adalah jalur deployment produksi sesuai `arch-plan.md`. `parts/`
tetap ada sebagai referensi desain, tetapi urutan dan perintah yang dipakai
untuk membangun VM ada di sini.

Semua skrip dijalankan sebagai **root**. Jika Anda sudah login sebagai root,
hilangkan awalan `sudo`; paket `sudo` tidak wajib terpasang di VM. Contoh:
`./40-schema.sh`, bukan `sudo ./40-schema.sh`.

- `PLAN.md` — runbook eksekusi per fase, gate, matriks rahasia, dan reset VM.
- `00-pki/` — CA offline dan sertifikat server, dibuat di laptop/Windows
  (`00-pki/windows/*.ps1`).
- `vmN-*/` — skrip per VM, dijalankan berurutan.

Tujuan:

- Satu folder per VM, dengan urutan skrip yang eksplisit.
- Setiap skrip bisa dijalankan manual; komentar di dalam skrip memuat perintah
  manual yang setara.
- Tidak ada kredensial `ag_backup` di webapp/VM2.
- Tidak ada eksekusi backup dari aplikasi. Backup berjalan di VM4 dan hanya
  mencatat status ke database.

## Peta VM

| VM | Peran | Alamat | Menerima dari | Menghubungi |
|---|---|---|---|---|
| VM1 | nginx reverse proxy + TLS | 192.168.18.24 (eksternal) / 10.10.11.11 / 10.10.33.11 | 192.168.18.0/24 :80/:443, VM4 :6767 | VM2 :80, VM4 :514/:123 |
| VM2 | nginx internal + PHP-FPM | 10.10.11.12 / 10.10.22.12 / 10.10.33.12 | VM1 :80, VM4 :6767 | VM3 :6969 TLS, VM4 :514/:123 |
| VM3 | PostgreSQL 18 + TLS | 10.10.22.13 / 10.10.33.13 | VM2 :6969, VM4 :6969, VM4 :6767 | VM4 :514/:123 |
| VM4 | backup + log + waktu | 10.10.33.14 | VM1-3 :514, :123, operator :6767 | VM1-3 :6767, VM3 :6969 |

Semua firewall memakai `ufw` default deny. IPv6 dimatikan. SSH memakai port
**6767** di keempat VM; port server diatur sebagai prasyarat Fase 1, sedangkan
aturan `ufw` dan `/root/.ssh/config` VM4 membaca `SSH_PORT` dari `vmN.env`.

Jaringan eksternal lab saat ini `192.168.18.0/24`: VM1 statis di
`192.168.18.24`, dan penguji terhubung ke segmen itu. Alamat ini adalah nilai
`SERVER_NAME` di `vm1.env` dan harus sama dengan SAN sertifikat VM1 serta
`BASE_URL` di `vm2.env`. Jika nanti alamatnya berubah, ubah ketiganya lalu
terbitkan ulang sertifikat. Jika memakai MikroTik/router, route jaringan
penguji ke segmen eksternal tersebut; SEG-APP, SEG-DB, dan SEG-MGMT tetap
internal.

## Urutan build yang disarankan

1. **Siapkan CA dan sertifikat sepenuhnya di laptop/Windows.** Buat CA dengan
   `00-pki/windows/New-TravelCA.ps1`, lalu sertifikat VM1 (`vm1.crt` +
   `vm1.key`) dan VM3 (`vm3.crt` + `vm3.key`) dengan
   `00-pki/windows/New-TravelCert.ps1`. Private key CA tidak boleh masuk VM
   mana pun. Private key server dibuat di Windows lalu disalin ke VM tujuan.
   Rincian ada di `00-pki/README.md`.
2. **VM4 dasar**: `10-base.sh`, `20-rsyslog-server.sh`, `30-chrony.sh`.
   Ini memberi tujuan log dan waktu sebelum VM lain dikonfigurasi.
3. **VM3 database**: `10-base.sh` sampai `70-pgaudit.sh`.
4. **VM2 aplikasi**: `10-base.sh` sampai `70-aide.sh`.
5. **VM1 proxy**: `10-base.sh` sampai `50-fail2ban.sh`.
6. **VM4 backup**: `25-tls-ca.sh`, `40-ssh.sh`, `50-backup.sh`,
   `60-restore-test.sh`, `70-monitoring.sh`, `80-firewall.sh`.

VM4 firewall sebaiknya terakhir supaya akses SSH untuk setup tidak terputus.
Semua VM sebaiknya di-snapshot sebelum sesi pentest.

## Lokasi file rahasia

| File | Host | Isi |
|---|---|---|
| `/etc/travel-app/vmN.env` | masing-masing VM | alamat/interface/IP dan nama sertifikat, bukan password |
| `/etc/travel-app/db-roles.env` | VM2 | password `ag_auth` … `ag_super`, `APP_SECRET` |
| `/etc/travel-app/db.env` | VM3 | password semua role + `ag_backup` + `ag_backup_status` |
| `/etc/travel-app/backup.env` | VM4 | kredensial `ag_backup`, `ag_backup_status`, kunci publik age |
| `/etc/travel-app/age.key` | VM4 + salinan offline | private key age untuk restore |
| `C:\Users\<nama>\travel-pki` | laptop/Windows | `ca.key`, `vm1.key`, `vm3.key`, CSR, dan sertifikat; media terenkripsi, tidak masuk repo |
| `/var/www/travel-app/config/config.php` | VM2 | config aplikasi `root:www-data 0640` |

Nilai password role aplikasi harus sama di VM2 dan VM3. Salin `db-roles.env`
dan `db.env` lewat jalur aman (bukan chat/commit). File `backup.env` tidak
pernah disalin ke VM2.

## Perubahan aplikasi yang mendukung arsitektur

Kode di `app/` sudah disesuaikan untuk deployment ini:

- `app/db.php`: DSN PostgreSQL mendukung `sslmode`, `sslrootcert`, `sslcert`,
  `sslkey`. Produksi menolak koneksi TCP tanpa `require`/`verify-ca`/
  `verify-full`.
- `app/security.php`: `client_ip()` hanya memakai `X-Forwarded-For` jika
  `REMOTE_ADDR` ada di `security.trusted_proxies`. Header keamanan dasar
  ditambahkan.
- `app/config.php`: mode produksi fail-closed: wajib HTTPS, cookie `__Host-`,
  `trusted_proxies` array, dan TLS DB untuk host TCP.
- `config/config.example.php`: contoh produksi TCP + TLS + proxy allowlist.

## Verifikasi setelah build

Catatan Windows: di PowerShell, `curl` adalah alias `Invoke-WebRequest`. Pakai
`curl.exe` (bawaan Windows 10/11) dan `NUL` sebagai pengganti `/dev/null`:

```powershell
curl.exe -sS -o NUL -w '%{http_code}\n' http://192.168.18.24/
curl.exe -sS -D - -o NUL --cacert "$env:USERPROFILE\travel-pki\ca.crt" https://192.168.18.24/login
```

`curl.exe` memakai backend schannel, sehingga `--cacert` diabaikan dan di lab
offline muncul `CERT_TRUST_REVOCATION_STATUS_UNKNOWN`. Untuk gate TLS yang
sebenarnya, jalankan curl versi OpenSSL dari Git Bash/WSL, atau impor `ca.crt`
ke Trusted Root lalu tambahkan `--ssl-no-revoke`. Detail di
`00-pki/README.md` bagian "Verifikasi HTTPS dari Windows". Jangan pakai `-k`.

Di Git Bash/WSL, perintah di bawah bisa dipakai apa adanya.

```bash
# 1. HTTPS dan header di VM1 (tanpa DNS, pakai IP eksternal)
curl -sS -D - -o /dev/null --cacert ca.crt https://192.168.18.24/login

# 2. Hanya VM1 yang bisa menjangkau VM2
#    (dari host lain di SEG-APP selain VM1, harus timeout)
curl --max-time 3 http://10.10.11.12/login

# 3. DB hanya TLS
sudo -u postgres psql -Atc 'SHOW ssl;'          # on
sudo -u postgres psql -c \
  "SELECT type, database, user_name, address, auth_method \
   FROM pg_hba_file_rules;"

# 4. Login dan otorisasi
#    - superadmin /akun /audit /backup /operasional = 200
#    - role lain hanya halaman miliknya, sisanya 403
#    - tanpa login = 303 ke /login
#    - POST tanpa CSRF = 403

# 5. Backup
sudo /usr/local/sbin/travel-backup.sh
sudo /usr/local/sbin/travel-restore-test.sh
sudo /usr/local/sbin/travel-monitoring.sh

# 6. Log terpusat
ls -l /var/log/remote/
```

## Hal yang tidak dilakukan skrip ini

- Tidak membuat CA atau menandatangani sertifikat. Itu dilakukan di
  laptop/Windows offline dengan `00-pki/windows/*.ps1`.
- Tidak menyalin public key SSH VM4 ke VM1-3. Itu manual setelah fingerprint
  host diverifikasi.
- Tidak memasang firmware, snapshot, atau konfigurasi MikroTik/VMware.
- Tidak mengatur routing router/MikroTik ke segmen eksternal `192.168.18.0/24`.
  VM1 statis di `192.168.18.24` dan butuh return route ke jaringan penguji;
  SEG-APP/DB/MGMT tidak boleh diekspos ke penguji.
- Tidak mengubah `master-plan.md`, `db-plan.md`, atau `security-plan.md`.

## Manual fallback

Jika satu skrip tidak bisa dijalankan, buka file tersebut. Setiap blok besar
memiliki komentar `Manual:` yang berisi perintah setara. Skrip sengaja memakai
perintah standar Debian (`apt-get`, `install`, `cat >`, `systemctl`, `ufw`,
`psql`) agar bisa diketik ulang dari konsol rescue.

Semua `.sh` sudah mode `0755`. Jika file disalin lewat media yang menghilangkan
mode, jalankan sekali dari root repo:

```bash
find deploy-vm -name '*.sh' -exec chmod 0755 {} +
```

atau panggil skrip dengan `bash ./10-base.sh`.
