# Catatan Deployment — Travel App

Catatan kerja, bukan dokumen sumber. Sumber resmi tetap `arch-plan.md`,
`deploy-vm/PLAN.md`, `deploy-vm/README.md`, dan `database/*.sql`.

Semua perintah dijalankan sebagai **root**. Di VM ini `sudo` tidak selalu ada,
jadi untuk PostgreSQL pakai `runuser -u postgres -- psql`, bukan
`sudo -u postgres psql`.

---

## 1. Ringkasan status

| Komponen | Status | Catatan |
|---|---|---|
| VM1 nginx + TLS | siap | `https://192.168.18.24` 200, HSTS, CSP, `__Host-` cookie |
| VM2 aplikasi | siap | login 9 role berhasil, firewall aktif |
| VM3 PostgreSQL | siap | TLS, port 6969, seed 9 akun, backup role terpisah |
| VM4 backup/monitoring | siap | backup SUKSES, 3 timer aktif, firewall aktif |
| Gate 403 per role | **belum** | jalankan sebelum pentest |
| AIDE VM2 | **belum** | `.deb` siap di `E:\aide-deb`, lihat §9 |
| Snapshot final | belum | ambil setelah gate hijau |

Penyimpangan yang harus tercatat di laporan:

1. Alamat eksternal VM1 = `192.168.18.24` (bukan `10.10.1.11` pada rencana awal).
2. CA lab bersifat private → mesin penguji harus impor `ca.crt` atau menerima
   peringatan sertifikat.
3. AIDE VM2 tertunda karena VM2 tidak punya internet.
4. Bukti isolasi antar-segmen sebagian berasal dari aturan `ufw`/`pg_hba`,
   bukan trafik dari host lain di segmen tersebut.

---

## 2. Peta alamat dan port

| VM | Manajemen | Segmen lain | Peran |
|---|---|---|---|
| VM1 | `10.10.33.11` | `192.168.18.24` (eksternal), `10.10.11.11` (SEG-APP) | nginx + TLS |
| VM2 | `10.10.33.12` | `10.10.11.12` (SEG-APP), `10.10.22.12` (SEG-DB) | PHP-FPM + nginx internal |
| VM3 | `10.10.33.13` | `10.10.22.13` (SEG-DB) | PostgreSQL 18 + TLS |
| VM4 | `10.10.33.14` | — | backup, rsyslog, chrony |

- SSH semua VM: port **6767**.
- PostgreSQL: port **6969**, hanya TLS (`hostssl`), hanya dari VM2 dan VM4.
- Web: `80` (redirect) dan `443` di VM1 saja.
- Kalau `192.168.18.24` berubah, ikuti prosedur di §13 (sertifikat, `SERVER_NAME`,
  `BASE_URL`).

---

## 3. Kalau `ufw: command not found`

Bukan paket hilang. Shell non-login tidak memuat `/usr/sbin`.

```bash
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
command -v ufw
ufw status verbose
```

Buat permanen untuk root:

```bash
cat >> /root/.bashrc <<'EOF'

# PATH root: pastikan ufw/runuser/systemctl ketemu di shell non-login.
case ":$PATH:" in
  *:/usr/sbin:*) ;;
  *) export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin ;;
esac
EOF
```

Uji:

```bash
bash -c 'command -v ufw && echo ok'
```

Skrip deploy juga sudah diperbaiki: `deploy-vm/lib/common.sh` menambahkan
`/usr/sbin` ke `PATH` sendiri. Sinkronkan file itu ke VM1–VM4 supaya skrip di
VM ikut aman.

---

## 4. SSH antar VM

Dari VM4 (sudah ada `/root/.ssh/config` dengan `Port 6767`):

```bash
ssh vm1 hostname
ssh vm2 hostname
ssh vm3 hostname
```

Eksplisit:

```bash
ssh -p 6767 root@10.10.33.11 hostname
ssh -p 6767 root@10.10.33.12 hostname
ssh -p 6767 root@10.10.33.13 hostname
```

Kalau `ssh vm1` menggantung: cek `ufw status verbose` di VM1 dan pastikan ada
`6767/tcp ALLOW IN 10.10.33.14`, serta `ss -ltnp | grep 6767`.

---

## 5. Cek cepat tiap VM

```bash
# VM1
systemctl is-enabled nginx ssh ufw fail2ban 2>&1
ufw status verbose
curl -sS -o /dev/null -w '%{http_code}\n' http://192.168.18.24/          # 301
curl -sS -o /dev/null -w '%{http_code}\n' \
  --cacert /etc/ssl/travel-app/ca.crt https://192.168.18.24/login        # 200
openssl x509 -in /root/pki/vm1.crt -noout -checkip 192.168.18.24
fail2ban-client status

# VM2
systemctl is-enabled nginx "php$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm" ssh ufw auditd apparmor 2>&1
ufw status verbose
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/login         # 200
grep -n base_url /var/www/travel-app/config/config.php                   # https://192.168.18.24

# VM3
systemctl is-enabled postgresql ssh ufw rsyslog chrony 2>&1
ufw status verbose
runuser -u postgres -- psql -d travel_agensi -Atc "SELECT count(*) FROM app.akun_pengguna;"   # 9
runuser -u postgres -- psql -Atc 'SHOW ssl;'                            # on
runuser -u postgres -- psql -Atc 'SHOW port;'                           # 6969

# VM4
systemctl is-enabled ssh ufw rsyslog chrony 2>&1
systemctl list-timers 'travel-*' --no-pager
ufw status verbose
```

---

## 6. Gate keamanan aplikasi (Fase 8)

Login lalu cek 403:

| Login sebagai | Buka | Harus |
|---|---|---|
| `lucky` (sopir) | `/operasional` | 403 |
| `jawirkegelapan` (superadmin) | `/sopir` | 403 |
| `ljubljana` (staff_tiket) | `/audit` | 403 |

POST logout tanpa CSRF → 403.

Tanpa sesi (dari VM1):

```bash
curl -sS -o /dev/null -w '%{http_code} -> %{redirect_url}\n' \
  --cacert /etc/ssl/travel-app/ca.crt https://192.168.18.24/sopir
# 303 -> https://192.168.18.24/login
```

Matriks database:

```bash
# VM2 tidak boleh memakai ag_backup -> FATAL no pg_hba.conf entry
PGPASSWORD='x' psql "host=10.10.22.13 port=6969 dbname=travel_agensi user=ag_backup \
  sslmode=verify-full sslrootcert=/etc/ssl/travel-app/ca.crt" -c 'SELECT 1;'

# VM4 tidak boleh memakai ag_sopir -> FATAL no pg_hba.conf entry
PGPASSWORD='x' psql "host=10.10.33.13 port=6969 dbname=travel_agensi user=ag_sopir \
  sslmode=verify-full sslrootcert=/etc/ssl/travel-app/ca.crt" -c 'SELECT 1;'
```

---

## 7. Akun, password, dan nama

Kebijakan aplikasi: password **12–128 byte** (dicek sebelum hash), username
`^[a-z0-9_.-]{3,50}$`. Password tidak di-trim.

Peta akun:

| Username | Nama karyawan | Role |
|---|---|---|
| `lucky` | Lucky Yono | sopir |
| `dimas` | Dimas Udin | sopir |
| `fibkodong` | Raja Ubaid | sopir |
| `auronau` | Ryan Nabil | staff_maintenance |
| `ljubljana` | Sabilar Rasyad | staff_tiket |
| `capreskonoha` | Mikel Zain | admin_operasional |
| `jawirkegelapan` | Bima Ade | superadmin |
| `joko` | Joko Susilo | sopir (akun NONAKTIF) |
| `rina` | Rina Marlina | staff_tiket (karyawan NONAKTIF) |

Reset hash setelah mengubah `SEED_*_PW` di `/etc/travel-app/db.env`:

```bash
cd /root/travel-app/deploy-vm/vm3-db
./45-reset-seed-pw.sh
```

Samakan nama karyawan dengan username (database yang ter-seed peta lama):

```bash
cd /root/travel-app/deploy-vm/vm3-db
./46-sync-seed-nama.sh
```

Lihat jejak login dan penyebab gagal:

```bash
runuser -u postgres -- psql -d travel_agensi -c "
SELECT waktu_aktivitas, jenis_aksi,
       detail_aktivitas::jsonb ->> 'username' AS username,
       detail_aktivitas::jsonb ->> 'alasan'   AS alasan,
       host(alamat_ip) AS ip
FROM app.audit_log
WHERE jenis_aksi IN ('LOGIN','LOGIN_GAGAL','LOGIN_DIBLOKIR')
ORDER BY waktu_aktivitas DESC LIMIT 25;"
```

Rate limit: 5 gagal/15 menit per akun, 30 gagal/60 menit per IP. Percobaan saat
terkunci dicatat `LOGIN_DIBLOKIR` dan tidak memperpanjang jendela.

---

## 8. Backup, restore test, monitoring (VM4)

```bash
systemctl start travel-backup.service
journalctl -u travel-backup.service -n 20 --no-pager
ls -lh /var/backups/travel-app/
cd /var/backups/travel-app && sha256sum -c *.sha256

/usr/local/sbin/travel-restore-test.sh
/usr/local/sbin/travel-monitoring.sh; echo "exit=$?"

systemctl list-timers 'travel-*' --no-pager
```

Cek status di database (role `ag_backup`, bukan `ag_backup_status`):

```bash
cd /root/travel-app/deploy-vm/vm4-backup
set -a; . /etc/travel-app/backup.env; set +a

PGPASSWORD="$BACKUP_DB_PASSWORD" \
PGSSLMODE=verify-full PGSSLROOTCERT="$BACKUP_SSLROOTCERT" \
psql -h "$BACKUP_DB_HOST" -p "$BACKUP_DB_PORT" \
  -U "$BACKUP_DB_USER" -d "$BACKUP_DB_NAME" \
  -Atc "SELECT backup_id || '|' || jenis || '|' || status || '|' ||
               coalesce(nama_file,'') || '|' || ukuran_byte
        FROM app.backup_log ORDER BY backup_id DESC LIMIT 5;"
```

`ag_backup_status` memang **tidak boleh** `SELECT` tabel:

```bash
# harus ERROR: permission denied for table backup_log
PGPASSWORD="$BACKUP_STATUS_PASSWORD" \
PGSSLMODE=verify-full PGSSLROOTCERT="$BACKUP_SSLROOTCERT" \
psql -h "$BACKUP_DB_HOST" -p "$BACKUP_DB_PORT" \
  -U "$BACKUP_STATUS_USER" -d "$BACKUP_DB_NAME" \
  -c "SELECT count(*) FROM app.backup_log;"
```

Catatan `age`: kunci operator memakai format post-quantum (`age1pq1…`), butuh
`age >= 1.4`. Binary ada di `/usr/local/bin/age` agar menang dari versi apt.

---

## 9. AIDE VM2 (belum selesai)

Penyebab kegagalan: `aide-common` (penyedia `/etc/aide/aide.conf` dan
`aideinit`) belum terpasang; `10-base.sh` memakai `--no-install-recommends`.
VM2 tidak punya internet setelah `60-firewall.sh`.

Paket Debian 13 trixie amd64 sudah disiapkan di Windows `E:\aide-deb\`:

```text
aide_0.19.1-2+deb13u6_amd64.deb        e1906256…a587b2
aide-common_0.19.1-2+deb13u6_all.deb   249b9efa…bc8257
liblockfile1_1.17-2_amd64.deb          aca725e9…af579d
ucf_3.0052_all.deb                     ab5a6d5a…dcb95b
```

Salin lalu pasang:

```bash
# dari Windows (atau lewat VM4 bila tidak ada route)
scp -P 6767 E:\aide-deb\*.deb root@10.10.33.12:/root/deb/

# di VM2
cd /root/deb && sha256sum *.deb && dpkg -i *.deb
command -v aideinit && ls -l /etc/aide/aide.conf

rm -f /var/lib/aide/aide.db /var/lib/aide/aide.db.new   # hanya bila sisa gagal
cd /root/travel-app/deploy-vm/vm2-app && ./70-aide.sh
aide --config /etc/aide/aide.conf --check; echo "exit=$?"
```

Verifikasi auditd:

```bash
cat /etc/audit/rules.d/50-travel.rules
auditctl -l          # tiga watch: travel_config, travel_code, travel_public
```

Kalau `auditctl -l` kosong: `augenrules --load && systemctl restart auditd`.

---

## 10. Sertifikat di klien (Windows/Brave)

`ERR_CERT_AUTHORITY_INVALID` = CA lab belum ada di trust store Windows.

```powershell
Import-Certificate -FilePath "$env:USERPROFILE\travel-pki\ca.crt" `
  -CertStoreLocation Cert:\CurrentUser\Root

Get-ChildItem Cert:\CurrentUser\Root |
  Where-Object { $_.Subject -like '*Travel Lab Private CA*' } |
  Format-List Subject, Thumbprint

# penentu: 200 berarti Windows sudah percaya
curl.exe -sS --ssl-no-revoke -o NUL -w '%{http_code}\n' https://192.168.18.24/login
```

Brave/Chrome/Edge memakai store Windows yang sama. Tutup **semua** proses
browser, bukan hanya tab:

```powershell
Get-Process brave -ErrorAction SilentlyContinue | Stop-Process -Force
Start-Process brave
```

Yang boleh dibagikan ke penguji hanya `ca.crt`. **Jangan** `ca.key` atau
`vmN.key`. Penguji yang tidak mengimpor CA akan melihat peringatan; itu wajar
untuk private CA, catat sebagai kondisi lab.

---

## 11. Log terpusat dan waktu

```bash
# VM1, VM2, VM3
logger -t uji-manual "tes rsyslog dari $(hostname)"
chronyc sources | grep '\^\*'        # harus menunjuk 10.10.33.14

# VM4
ls -l /var/log/remote/
grep -h uji-manual /var/log/remote/* | tail
chronyc tracking
```

---

## 12. Shutdown, start, dan snapshot

Shutdown: **VM1 → VM2 → VM3 → VM4** (log/NTP/backup mati terakhir).
Start: **VM4 → VM3 → VM2 → VM1** (server waktu hidup dulu).

Sebelum shutdown:

```bash
# pastikan IP eksternal VM1 statis / ada DHCP reservation
ip -br addr show | grep 192.168.18.
nmcli -g ipv4.method connection show <nama-koneksi>
```

Kalau `192.168.18.24` berubah setelah reboot, tiga tempat ini harus ikut:
SAN sertifikat, `SERVER_NAME` di `/etc/travel-app/vm1.env`, dan `BASE_URL` di
`/etc/travel-app/vm2.env` + `./40-config.sh`. Prosedur lengkapnya di §13.

Setelah start:

```bash
# VM4
ssh vm1 hostname; ssh vm2 hostname; ssh vm3 hostname
systemctl list-timers 'travel-*' --no-pager

# VM2
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/login

# VM1
curl -sS -o /dev/null -w '%{http_code}\n' \
  --cacert /etc/ssl/travel-app/ca.crt https://192.168.18.24/login
```

Snapshot diambil setelah shutdown bersih dan setelah gate hijau.

---

## 13. Kalau alamat eksternal VM1 berubah

Alamat yang berlaku **sekarang: `192.168.18.24`** (per 13 Des 2026, sebelumnya
`192.168.18.53`). Prosedur ini dipakai lagi bila alamat itu berubah: DHCP
memberi alamat lain, pindah jaringan, atau beralih ke hostname/DNS. Tiga nilai
wajib sama persis:

1. SAN di sertifikat VM1,
2. `SERVER_NAME` di `/etc/travel-app/vm1.env`,
3. `BASE_URL` di `/etc/travel-app/vm2.env` (dan hasil render `config.php`).

Kalau ketiganya tidak sama: nginx tetap melayani, tetapi curl gagal di nama
sertifikat dan POST login ditolak 403 oleh pemeriksaan origin CSRF.

### 13.1 Tetapkan alamat baru lebih dulu

```bash
# VM1
IP_BARU=192.168.18.24      # ganti dengan alamat yang berlaku
ip -br addr
nmcli -g ipv4.method connection show <nama-koneksi>
```

Jadikan statis atau pasang DHCP reservation, supaya tidak berubah lagi. Kalau
nama interface eksternal ikut berubah, sesuaikan `EXTERNAL_IFACE` di
`/etc/travel-app/vm1.env` lalu jalankan `./40-firewall.sh`.

### 13.2 Terbitkan ulang sertifikat (Windows, folder PKI)

Preset `vm1` sekarang memuat `192.168.18.24`. Kalau alamat barunya lain, beri
`-CommonName` dan `-San` eksplisit; tanpa itu sertifikat tetap memakai preset
dan `20-tls.sh` akan menolaknya:

```powershell
# alamat masih 192.168.18.24: preset sudah benar
powershell -NoProfile -ExecutionPolicy Bypass -File .\New-TravelCert.ps1 vm1

# alamat lain: sebutkan eksplisit
powershell -NoProfile -ExecutionPolicy Bypass -File .\New-TravelCert.ps1 vm1 `
  -CommonName 192.168.18.99 -San "IP:192.168.18.99"

# atau hostname (butuh hosts/DNS di setiap klien)
powershell -NoProfile -ExecutionPolicy Bypass -File .\New-TravelCert.ps1 vm1 `
  -CommonName travel.lab.local -San "DNS:travel.lab.local,IP:192.168.18.24"
```

Verifikasi sebelum menyalin (`IP_BARU` = alamat yang dipakai):

```powershell
$IP_BARU = "192.168.18.24"
& openssl verify -CAfile "$env:USERPROFILE\travel-pki\ca.crt" `
  "$env:USERPROFILE\travel-pki\vm1.crt"
& openssl x509 -in "$env:USERPROFILE\travel-pki\vm1.crt" -noout `
  -subject -checkip $IP_BARU -ext subjectAltName
```

Harus `OK` dan `does match certificate`. `ca.crt` **tidak** berubah, jadi
penguji tidak perlu impor ulang CA.

### 13.3 Salin sertifikat ke VM1

```powershell
scp -P 6767 "$env:USERPROFILE\travel-pki\vm1.crt" `
           "$env:USERPROFILE\travel-pki\vm1.key" root@10.10.33.11:/root/pki/
```

### 13.4 VM1

```bash
IP_BARU=192.168.18.24
sed -i "s|^SERVER_NAME=.*|SERVER_NAME=${IP_BARU}|" /etc/travel-app/vm1.env
grep -n '^SERVER_NAME=' /etc/travel-app/vm1.env
cd /root/travel-app/deploy-vm/vm1-proxy
./20-tls.sh          # berhenti kalau SAN tidak memuat alamat baru
./30-nginx.sh
nginx -t
```

### 13.5 VM2

```bash
IP_BARU=192.168.18.24
sed -i "s|^BASE_URL=.*|BASE_URL=https://${IP_BARU}|" /etc/travel-app/vm2.env
grep -n '^BASE_URL=' /etc/travel-app/vm2.env
cd /root/travel-app/deploy-vm/vm2-app
./40-config.sh
systemctl reload "php$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-fpm"
grep -n base_url /var/www/travel-app/config/config.php
```

### 13.6 Verifikasi

```bash
# VM1
IP_BARU=192.168.18.24
curl -sS -o /dev/null -w '%{http_code}\n' "http://${IP_BARU}/"        # 301
curl -sS -o /dev/null -w '%{http_code}\n' \
  --cacert /etc/ssl/travel-app/ca.crt "https://${IP_BARU}/login"      # 200
openssl x509 -in /root/pki/vm1.crt -noout -checkip "${IP_BARU}"
```

Terakhir login lewat browser di alamat baru. Kalau halaman terbuka tetapi POST
login 403, `BASE_URL`/`config.php` belum ikut berubah. Kalau curl gagal
`(60)`, SAN sertifikat belum diperbarui.

### 13.7 Rapikan dokumentasi

```bash
grep -RIn '192.168.18.24' --exclude-dir=.git . | cut -d: -f1 | sort -u
```

Perbarui `arch-plan.md`, `deploy-vm/PLAN.md`, `deploy-vm/README.md`,
`00-pki/README.md` dan `00-pki/*.sh`, `vm1-proxy/deploy.env.example`,
`vm1-proxy/20-tls.sh`, `vm2-app/deploy.env.example`, `vm2-app/render-config.php`,
`00-pki/windows/New-TravelCert.ps1` (preset `vm1`), `config/config.example.php`,
dan §2 + §12 di catatan ini. Penggantian serentak:

```bash
cd /root/travel-app
OLD=192.168.18.24 NEW=192.168.18.99   # OLD = alamat sekarang, NEW = alamat baru
grep -rl "$OLD" --exclude-dir=.git . | grep -v '^./note.md$' \
  | xargs sed -i "s/${OLD//./\\.}/${NEW}/g"
grep -RIn "$NEW" --exclude-dir=.git . | wc -l
```

### Yang tidak perlu diubah

- Aturan `ufw` VM1: berbasis interface (`allow in on EXTERNAL_IFACE to 80/443`),
  bukan IP.
- `ufw`/`pg_hba` VM2–VM4, backup, `age.key`, dan `backup.env`.
- `ca.crt` di semua VM dan di mesin penguji — selama **CA** tidak diterbitkan
  ulang.

### Kalau yang berubah adalah CA-nya

Berbeda dari sekadar ganti IP: seluruh mesin harus memakai `ca.crt` baru.

```bash
# VM1, VM2, VM3, VM4: salin ca.crt baru ke /root/pki/ dan /etc/ssl/travel-app/
systemctl reload nginx          # VM1, VM2
systemctl restart postgresql    # VM3
```

`sslmode=verify-full` di VM2 dan backup VM4 akan gagal sampai `ca.crt` baru
terpasang di jalur yang tercantum di env (`BACKUP_SSLROOTCERT`,
`TRAVEL_DB_SSLROOTCERT`). Penguji juga harus mengimpor CA baru; sertifikat lama
yang sudah dipercaya tidak lagi valid.

## 14. Gejala → penyebab → tindakan

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| `ufw: command not found` | PATH tanpa `/usr/sbin` | §3 |
| systemd `203/EXEC` / `Exec format error` | baris pertama skrip tercemar header nano | pasang ulang dari repo, `head -1 <file>` harus `#!/usr/bin/env bash` |
| `missing configuration` dari aide | `aide-common` belum ada | §9 |
| Login selalu `Username atau password salah` | password < 12 byte, atau hash ≠ `db.env` | cek `alasan` di audit, lalu `45-reset-seed-pw.sh` |
| Login `429`/`LOGIN_DIBLOKIR` | rate limit 5/15 menit per akun | tunggu jendela habis |
| POST login 403 | `BASE_URL` ≠ origin browser | samakan `BASE_URL`, `SERVER_NAME`, SAN |
| `ERR_CERT_AUTHORITY_INVALID` | CA belum diimpor | §10 |
| `CERT_TRUST_REVOCATION_STATUS_UNKNOWN` | lab offline, CRL tak terjangkau | `--ssl-no-revoke` (curl) atau impor CA |
| curl `(60) certificate subject name` tidak cocok | IP eksternal VM1 berubah, SAN lama | §13 |
| Situs terbuka tapi POST login 403 setelah ganti IP | `BASE_URL`/`config.php` belum ikut | §13.5 |
| Backup gagal `AGE_RECIPIENT tidak valid` | kunci PQ butuh age ≥ 1.4 | pastikan `/usr/local/bin/age --version` = 1.4.x |
| `pg_dump` gagal setelah firewall | aturan keluar VM4 hilang | `ufw status numbered`, harus ada `ALLOW OUT 10.10.33.13 6969/tcp` |
| SSH ke VM1 menggantung | port/interface/rule tidak cocok | cek `ss -ltnp \| grep 6767`, `MGMT_IFACE`, log `UFW BLOCK` |
| Nama karyawan tertukar dengan username | seed lama | `46-sync-seed-nama.sh` |

---

## 15. Aturan singkat saat mengubah apa pun

- Satu sesi = satu perubahan dengan batas jelas.
- Skrip deploy wajib punya komentar `Manual:` yang setara.
- Setelah mengubah skrip: `bash -n` dan `shellcheck -S warning` harus bersih.
- Jangan menambal dengan perintah yang tidak tercatat di skrip/PLAN.
- Jangan mengubah `master-plan.md`, `db-plan.md`, `security-plan.md`, atau
  `database/*.sql` tanpa alasan deployment yang jelas.
- Jangan melemahkan kontrol keamanan (matikan ufw, `-k` pada curl, `verify-full`
  diganti) hanya agar lebih mudah.
