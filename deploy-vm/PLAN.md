# Rencana Deploy — Runbook Eksekusi

Dokumen ini adalah urutan eksekusi yang dipakai saat membangun lab. Rancangan
arsitektur tetap di `arch-plan.md`; peta VM dan lokasi file rahasia ada di
`README.md`; perintah rinci ada di komentar setiap skrip.

Aturan umum:

- Skrip deploy dijalankan sebagai **root**. Jika sudah login root, hilangkan
  `sudo`; paket `sudo` tidak wajib ada di VM.
- SSH lab ini memakai port **6767**, bukan 22. Port server diatur di Fase 1;
  nilai `SSH_PORT` pada `vmN.env` dipakai firewall dan `/root/.ssh/config` VM4.
  Jangan hardcode port 22 di aturan ufw atau config SSH.
- Satu fase selesai dan diverifikasi sebelum fase berikutnya.
- Snapshot VM sebelum setiap fase yang mengubah firewall/TLS.
- Jangan menyalin `ca.key`, `backup.env`, atau `db.env` ke VM yang tidak
  membutuhkannya.
- Jika skrip gagal, buka file skrip dan ketik blok `Manual:` yang setara. Jangan
  menambal dengan perintah yang tidak tercatat.

## Fase 0 — Persiapan offline (Windows)

Seluruh PKI dikerjakan di laptop/PC Windows dengan PowerShell + `openssl.exe`,
terpisah dari VM. VM tidak pernah membuat key atau menjalankan langkah PKI.
Jalankan dari `deploy-vm\00-pki\windows`.

| Langkah | Perintah | Bukti selesai |
|---|---|---|
| 0.1 Buat CA | `powershell -NoProfile -ExecutionPolicy Bypass -File .\New-TravelCA.ps1` | `ca.crt` ada, fingerprint dicatat |
| 0.2 Buat sertifikat VM1 | `powershell ... -File .\New-TravelCert.ps1 vm1` | `vm1.key`, `vm1.csr`, `vm1.crt` ada |
| 0.3 Buat sertifikat VM3 | `powershell ... -File .\New-TravelCert.ps1 vm3` | `vm3.key`, `vm3.csr`, `vm3.crt` ada |
| 0.4 Verifikasi | `openssl verify -CAfile ca.crt vm1.crt` dan `... vm3.crt` | `OK` |
| 0.5 Siapkan kunci age | `age-keygen -o age.key` di laptop | public key dicatat, private key disimpan offline |
| 0.6 Simpan salinan | `ca.key`, `vm1.key`, `vm3.key`, `age.key` | media offline/terenkripsi, bukan di VM/repo |

Gate: `ca.crt` bisa diverifikasi, SAN VM1 memuat IP eksternal `192.168.18.24`, SAN
VM3 memuat `10.10.22.13` dan `10.10.33.13`, dan public key setiap `.crt` cocok
dengan `.key` di folder PKI Windows. Lab ini tidak memakai DNS; penguji
mengakses `https://192.168.18.24` dari segmen eksternal lab (`192.168.18.0/24`).

Catatan age: mulai age 1.4.0, `age-keygen` menghasilkan kunci post-quantum
(`age1pq1...` / `AGE-SECRET-KEY-PQ-...`) yang hanya dibaca age >= 1.4. Debian
trixie mengemas age lebih lama, jadi samakan versi di VM4 (binary 1.4.0 di
`/usr/local/bin`) atau buat kunci gaya lama. Tanpa itu backup berhenti di
`invalid recipient encoding`.

## Fase 1 — Infrastruktur VMware

1. Buat empat VM Debian 13 di LAN Segment sesuai `arch-plan.md`.
2. Pasang alamat:
   - VM1 `192.168.18.24/24` (eksternal), `10.10.11.11/24`, `10.10.33.11/24`.
   - VM2 `10.10.11.12/24`, `10.10.22.12/24`, `10.10.33.12/24`.
   - VM3 `10.10.22.13/24`, `10.10.33.13/24`.
   - VM4 `10.10.33.14/24`.
3. Pastikan route antar segmen hanya lewat interface yang benar; tidak ada
   gateway default ke internet di VM3.
4. Set port SSH **6767** di keempat VM. Lakukan dari konsol VMware, bukan dari
   sesi SSH port 22, karena koneksi lama bisa terputus:
   ```bash
   install -d -m 0755 /etc/ssh/sshd_config.d
   printf 'Port 6767\n' > /etc/ssh/sshd_config.d/00-travel-port.conf
   chmod 0644 /etc/ssh/sshd_config.d/00-travel-port.conf
   sshd -t
   systemctl restart ssh
   ss -lntp | grep ':6767'
   ```
   Jika `ssh.socket` aktif, pastikan `ListenStream` juga 6767 atau matikan
   socket activation sebelum mengandalkan port dari `sshd_config`.
5. Snapshot semua VM (baseline kosong).
6. Catat nama interface tiap VM (`ip -br addr`) untuk file `vmN.env`.

Gate: VM4 bisa `ping` alamat manajemen VM1–VM3; VM1 tidak bisa `ping` VM3;
VM2 tidak bisa `ping` VM1 lewat SEG-DB; setiap VM mendengarkan SSH di 6767.
Internet masih boleh aktif selama paket belum terpasang; `ufw` di fase
masing-masing yang akan memutus egress.

## Fase 2 — CA dan secret di VM

Semua file di tabel berasal dari folder PKI di laptop/Windows
(`C:\Users\<nama>\travel-pki`). Tidak ada key yang dibuat di VM. Salin dengan
jalur aman (scp dari Windows/VM4, bukan chat):

| VM | File wajib sebelum skrip |
|---|---|
| VM1 | `/root/pki/ca.crt`, `vm1.crt`, `vm1.key`; `/etc/travel-app/vm1.env` |
| VM2 | `/root/pki/ca.crt`; `/etc/travel-app/vm2.env`, `db-roles.env` |
| VM3 | `/root/pki/ca.crt`, `vm3.crt`, `vm3.key`; `/etc/travel-app/vm3.env`, `db.env` |
| VM4 | `/root/pki/ca.crt`; `/etc/travel-app/vm4.env`, `backup.env`, `age.key` |

Isi password role yang sama di VM2 (`db-roles.env`) dan VM3 (`db.env`) untuk
`AUTH_PW` … `SUPER_PW`. `BACKUP_PW` dan `BACKUP_STATUS_PW` hanya di VM3 dan VM4.

Gate: semua file `chmod 0600` (kecuali `*.crt` 0644), tidak ada placeholder
`__GANTI__` pada file yang akan dipakai.

## Fase 3 — VM4 dasar (log + waktu)

Tujuan: VM lain punya tujuan log dan sumber waktu sebelum dikonfigurasi.

```bash
cd deploy-vm/vm4-backup
sudo ./10-base.sh
sudo ./20-rsyslog-server.sh
sudo ./30-chrony.sh
```

Gate:

```bash
ss -lntp | grep ':514 '
chronyc tracking
```

## Fase 4 — VM3 database

```bash
cd deploy-vm/vm3-db
sudo ./10-base.sh
sudo ./20-tls.sh
sudo ./30-postgresql.sh
sudo ./40-schema.sh
sudo ./50-pg-hba.sh
sudo ./60-firewall.sh
sudo ./70-pgaudit.sh
```

Gate:

```bash
sudo -u postgres psql -Atc 'SHOW ssl;'                 # on
sudo -u postgres psql -Atc 'SHOW port;'                # 6969
sudo -u postgres psql -Atc 'SHOW password_encryption;' # scram-sha-256
sudo -u postgres psql -c "SELECT * FROM pg_hba_file_rules WHERE error IS NOT NULL;"
```

`40-schema.sh` menjalankan `99_verify.sql` sebelum `08_backup.sql`. Jangan
mengubah urutan itu tanpa menyesuaikan hitungan view di `99_verify.sql`.

`SEED_*_PW` di `db.env` wajib 12-128 byte karena aplikasi menolak password di
luar rentang itu sebelum hash dicek. Kalau nilainya diubah setelah seed
berjalan, `05_seed.sql` tidak menimpa akun yang sudah ada; pakai:

```bash
sudo ./45-reset-seed-pw.sh
```

Skrip itu hanya menulis ulang `password_hash` sembilan akun seed, aman
dijalankan berulang, dan tidak mencetak hash ke layar atau log.

Peta akun seed (username → nama karyawan → role) ada di
`deploy-vm/vm3-db/README.md`. Database yang terlanjur di-seed dengan peta nama
lama diperbaiki dengan:

```bash
sudo ./46-sync-seed-nama.sh
```

Skrip itu hanya menyentuh `app.karyawan.nama_karyawan` dan idempoten; seed baru
dari `database/05_seed.sql` sudah memakai peta yang benar.

## Fase 5 — VM2 aplikasi

```bash
cd deploy-vm/vm2-app
sudo ./10-base.sh
sudo ./20-php-fpm.sh
sudo ./25-tls-ca.sh
sudo ./30-app.sh
sudo ./40-config.sh
sudo ./50-nginx.sh
sudo ./60-firewall.sh
sudo ./70-aide.sh
```

Gate:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/login  # 200/303 dari VM2
sudo -u www-data php -r '...'               # koneksi DB dengan TLS: on
```

Belum ada trafik dari VM1 sampai Fase 6. Jangan menyalakan `60-firewall.sh`
sebelum key SSH VM4 terpasang; jika terkunci, masuk konsol VMware dan
`ufw disable`.

`70-aide.sh` butuh `aide` **dan** `aide-common` (konfigurasi + `aideinit`).
VM2 tidak punya internet setelah `60-firewall.sh`, jadi siapkan `.deb` offline
(`aide`, `aide-common`, `liblockfile1`, `ucf`) sesuai trixie/amd64, lalu
`dpkg -i` sebelum menjalankan skrip. Rincian dan tabel troubleshooting ada di
`deploy-vm/vm2-app/README.md` bagian "AIDE tanpa internet".

Gate tambahan setelah AIDE terpasang:

```bash
sudo aide --config /etc/aide/aide.conf --check   # exit 0
auditctl -l | grep travel                        # tiga watch rule
aa-status | head -3                              # AppArmor aktif
```

## Fase 6 — VM1 reverse proxy

```bash
cd deploy-vm/vm1-proxy
sudo ./10-base.sh
sudo ./20-tls.sh
sudo ./30-nginx.sh
sudo ./40-firewall.sh
sudo ./50-fail2ban.sh
```

Gate:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' http://192.168.18.24/   # 301 ke HTTPS
curl -sS -D - -o /dev/null --cacert ca.crt https://192.168.18.24/login
sudo nginx -t
sudo fail2ban-client status
```

Lab ini tidak memakai DNS. `SERVER_NAME` di `vm1.env` dan `BASE_URL` di
`vm2.env` sama-sama memakai `192.168.18.24`; jangan mencampur hostname dan IP
karena cookie `__Host-` dan pemeriksaan origin CSRF akan gagal. Jalankan gate
dari host yang bisa menjangkau `192.168.18.0/24`; di PowerShell pakai
`curl.exe` dan `-o NUL` (bukan `/dev/null`), karena `curl` adalah alias
`Invoke-WebRequest`.

## Fase 7 — VM4 backup, restore test, monitoring, firewall

```bash
cd deploy-vm/vm4-backup
sudo ./25-tls-ca.sh
sudo ./40-ssh.sh
# pasang public key VM4 ke VM1-3 secara manual, verifikasi fingerprint
sudo ./50-backup.sh
sudo ./60-restore-test.sh
sudo ./70-monitoring.sh
sudo ./80-firewall.sh
```

Gate:

```bash
sudo /usr/local/sbin/travel-backup.sh          # SUKSES
sudo /usr/local/sbin/travel-restore-test.sh    # SUKSES
sudo /usr/local/sbin/travel-monitoring.sh      # OK
systemctl list-timers 'travel-*'
```

`80-firewall.sh` paling akhir supaya SSH setup tidak terputus.

## Fase 8 — Uji terima sebelum pentest

1. **Jalur aplikasi**: login, buka tiap role, pastikan 403 untuk halaman yang
   bukan haknya, POST tanpa CSRF 403, tanpa login 303 ke `/login`.
2. **Jalur jaringan**: dari host di SEG-APP selain VM1, `curl` ke VM2 harus
   timeout; dari host di SEG-DB selain VM2, port 6969 harus timeout dan port
   5432 harus tertutup; VM3 tidak
   bisa keluar internet setelah `60-firewall.sh`.
3. **TLS**: `openssl s_client` memakai `ca.crt`; database hanya `hostssl`;
   `sslmode=verify-full` berhasil dari VM2. Mesin penguji memakai `ca.crt`
   yang sama (impor ke trust store) atau menerima peringatan sertifikat saat
   membuka `https://192.168.18.24`. Peringatan itu tidak mengurangi keamanan
   transport, karena TLS tetap aktif dan sertifikat tetap memuat SAN yang benar.
4. **Log terpusat**: `/var/log/remote/` berisi file per host; baris login dan
   error nginx muncul di VM4.
5. **Backup**: file `.dump.age` ada, checksum cocok, `app.backup_log` mencatat
   SUKSES, restore test lokal berhasil.
6. **Snapshot**: ambil snapshot baru setelah semua gate lolos.

## Matriks rahasia

| Rahasia | VM1 | VM2 | VM3 | VM4 | Laptop |
|---|---|---|---|---|---|
| `ca.key` | tidak | tidak | tidak | tidak | ya |
| `ca.crt` | ya | ya | ya | ya | ya |
| `vm1.key` | ya | tidak | tidak | tidak | ya (salinan lokal) |
| `vm3.key` | tidak | tidak | ya | tidak | ya (salinan lokal) |
| `db-roles.env` (role app + APP_SECRET) | tidak | ya | tidak | tidak | salinan aman |
| `db.env` (semua role DB) | tidak | tidak | ya | tidak | salinan aman |
| `backup.env` (`ag_backup`) | tidak | tidak | tidak | ya | salinan aman |
| `age.key` private | tidak | tidak | tidak | ya | ya |
| `age` public key | tidak | tidak | tidak | ya | ya |

## Reset satu VM

Jika VM harus dibangun ulang:

1. Kembalikan snapshot baseline atau instal ulang Debian.
2. Salin ulang file `/root/pki` dan `/etc/travel-app` dari salinan aman di
   laptop/Windows (`C:\Users\<nama>\travel-pki`).
3. Jalankan ulang skrip VM itu dari awal.
4. Jangan membuat CA baru kecuali seluruh lab memang dirotasi.
5. Jika VM3 dibangun ulang, pulihkan database dari backup VM4 sebelum
   menjalankan `40-schema.sh`. Jika tidak, `40-schema.sh` akan membuat database
   kosong dan seed baru.

## Yang tetap manual

- Membuat CA dan menandatangani sertifikat server di laptop/Windows (offline).
- Menyalin `ca.crt`, `vmN.crt`, dan `vmN.key` ke VM tujuan lewat jalur aman.
- Menyalin public key SSH VM4 ke `authorized_keys` VM1–VM3 setelah fingerprint
  diverifikasi.
- Menyiapkan MikroTik, LAN Segment VMware, snapshot, dan firewall host laptop.
- Me-route jaringan penguji ke segmen eksternal `192.168.18.0/24` (VM1
  `192.168.18.24`) di router/MikroTik. VM1 juga butuh return route/default
  gateway ke jaringan penguji.
- Menjaga SEG-APP `10.10.11.0/24`, SEG-DB `10.10.22.0/24`, dan SEG-MGMT
  `10.10.33.0/24` tetap internal; jangan me-route segmen itu ke lawan.
- Menyalin file rahasia antar-VM lewat jalur aman.
