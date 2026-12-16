# Ringkasan Arsitektur dan Rencana Deployment
 
Web manajemen agensi travel (PHP native + PostgreSQL) untuk UAS Keamanan Basis Data, dengan pentest antar tim di jaringan lab kampus.
OS : Debian 13 via VMWare
Webapp : PHP Native
Reverse Proxy + Web Server : nginx
Database : PostgreSQL 18

 
## Gambaran Arsitektur
 
```mermaid
flowchart LR
    ATK["Tim lawan<br/>(jaringan eksternal)"]

    subgraph LAB["Laptop host VMware (LAN Segment)"]
        VM1["VM1 Reverse Proxy<br/>192.168.18.24 (ekst) / 10.10.11.11 / 10.10.33.11"]
        VM2["VM2 Web/App<br/>10.10.11.12 / 10.10.22.12 / 10.10.33.12"]
        VM3["VM3 Database<br/>10.10.22.13 / 10.10.33.13"]
        VM4["VM4 Backup + Monitoring<br/>10.10.33.14"]
    end
 
    ATK -->|"HTTPS 443 (80 redirect)"| VM1
    VM1 -->|"SEG-APP: HTTP 80"| VM2
    VM2 -->|"SEG-DB: PostgreSQL 6969 (TLS)"| VM3
    VM4 -.->|"SEG-MGMT: SSH 6767"| VM1
    VM4 -.->|"SEG-MGMT: SSH 6767"| VM2
    VM4 -.->|"SEG-MGMT: SSH 6767 + backup 6969"| VM3
    VM1 & VM2 & VM3 -.->|"SEG-MGMT: log 514/tcp, NTP 123/udp"| VM4
```
 
Garis tegas adalah jalur trafik aplikasi, garis putus-putus adalah jalur manajemen.
 
### Alur koneksi yang diizinkan
 
Semua koneksi lain ditolak (default deny di ufw).
 
| Dari | Ke | Segmen | Protokol/Port | Fungsi |
|---|---|---|---|---|
| Tim lawan | VM1 | Eksternal | TCP 443 (80 hanya redirect) | Akses web |
| VM1 | VM2 | SEG-APP | TCP 80 | Meneruskan request (proxy_pass) |
| VM2 | VM3 | SEG-DB | TCP 6969 (TLS) | Query aplikasi |
| VM4 | VM1, VM2, VM3 | SEG-MGMT | TCP 6767 | Administrasi lewat SSH |
| VM4 | VM3 | SEG-MGMT | TCP 6969 (TLS) | Backup `pg_dump` (role `backup_ro`) |
| VM1, VM2, VM3 | VM4 | SEG-MGMT | TCP 514 | Pengiriman log (rsyslog) |
| VM1, VM2, VM3 | VM4 | SEG-MGMT | UDP 123 | Sinkronisasi waktu (chrony) |
 
Tiga lapis (proxy, aplikasi, database) ditambah satu node manajemen. Tiap lapis berada di segmen terpisah (LAN Segment VMware), dan hanya VM1 yang terlihat dari jaringan pentest. Semua firewall memakai ufw dengan default deny untuk incoming dan outgoing.
 
| Segmen | Subnet | Anggota |
|---|---|---|
| Eksternal (bridged) | 192.168.18.0/24 (VM1 .53; penguji di segmen ini) | VM1 |
| SEG-APP | 10.10.11.0/24 | VM1 (.11), VM2 (.12) |
| SEG-DB | 10.10.22.0/24 | VM2 (.12), VM3 (.13) |
| SEG-MGMT | 10.10.33.0/24 | VM1 (.11), VM2 (.12), VM3 (.13), VM4 (.14) |

## Isi Tiap VM
 
### VM1, Reverse Proxy (satu-satunya yang terekspos)
 
- nginx dengan HTTPS (sertifikat dari CA privat), redirect 80 ke 443
- Rate limit dan batas koneksi, header keamanan, `server_tokens off`
- fail2ban (banaction ufw) dan anti-flood di ufw
- Meneruskan ke VM2 saja, dengan header IP asli penyerang
- Log dikirim ke VM4
 
### VM2, Web/App
 
- nginx + PHP-FPM dengan konfigurasi PHP yang diperketat
- Aplikasi: prepared statement, CSRF, otorisasi di setiap endpoint, session cookie aman, validasi upload
- Kredensial DB dan sertifikat klien di luar webroot
- Audit log aplikasi, AIDE untuk deteksi perubahan file, AppArmor
- Hanya menerima dari VM1 dan hanya menyambung keluar ke VM3
 
### VM3, Database
 
- PostgreSQL dengan TLS, `pg_hba.conf` ketat (hanya VM2 dan VM4), SCRAM, opsional sertifikat klien
- Pemisahan role: owner, `app_user` (hak minimal), `backup_ro`
- pgaudit, trigger audit di tabel sensitif, timeout query
- Hak per kolom, RLS, dan `pgcrypto` untuk data sensitif (menyusul setelah skema dibagikan)
- Tidak punya akses internet
 
### VM4, Backup + Monitoring
 
- Server log terpusat (rsyslog) dan server waktu (chrony) untuk semua VM
- Backup pull: `pg_dump` terjadwal, backup konfigurasi, enkripsi dengan kunci publik, uji restore
- Skrip deteksi dari log (pola serangan, lonjakan error, backup basi) dan alat laporan seperti pgbadger dan goaccess
- Punya SSH ke VM lain, jadi paling dijaga: tanpa forwarding, key khusus per tujuan
 
## Di Luar VM
 
- **Laptop tim (offline):** root CA dan kunci privat backup. Kunci CA tidak boleh ada di VM mana pun, dan perangkatnya di luar scope pentest.
- **MikroTik/AP:** jaringan tertutup tanpa uplink kampus, password default diganti, service tidak perlu dimatikan. VM1 statis di `192.168.18.24` pada segmen eksternal lab (`192.168.18.0/24`); penguji terhubung ke segmen itu. Jika memakai MikroTik/router, route jaringan penguji ke segmen eksternal tersebut. SEG-APP, SEG-DB, dan SEG-MGMT tidak diekspos ke penguji.
- **Laptop host:** inbound diblokir di firewall Windows pada profil jaringan itu, dan VM dipasang di LAN Segment, bukan Host-only.
 
## Berlaku di Semua VM
 
- ufw default deny, SSH key-only dari VM4, IPv6 mati
- Sertifikat dan key terpisah per layanan, semuanya diterbitkan CA yang sama
- Log dikirim ke VM4, jam disinkronkan lewat VM4
- Paket diinstal dan diperbarui sebelum internet diputus
- Snapshot baseline sebelum sesi pentest
