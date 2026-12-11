# Ces Mangkati: Web Manajemen Travel Agensi

Aplikasi manajemen travel agensi (PHP native + PostgreSQL) untuk UAS Keamanan
Basis Data. Fokus repo saat ini adalah **deployment nyata per VM** sesuai
`arch-plan.md`, bukan lagi membangun fitur per part.

## Mulai dari sini

1. [`arch-plan.md`](arch-plan.md): arsitektur, segmen, dan matriks koneksi.
2. [`deploy-vm/PLAN.md`](deploy-vm/PLAN.md): runbook deploy per fase, gate, dan
   matriks rahasia.
3. [`deploy-vm/README.md`](deploy-vm/README.md): peta VM, lokasi rahasia, dan
   verifikasi.

Dokumen requirement kanonik (`master-plan.md`, `db-plan.md`,
`security-plan.md`), arahan visual (`DESIGN.md`), dan folder `parts/` adalah
dokumen internal dan tidak disertakan di repo. Urutan build yang dipakai adalah
`deploy-vm/`, bukan urutan part.

## Isi repo

- `app/`: kode aplikasi PHP (router, auth, database, keamanan, view).
- `public/`: document root aplikasi.
- `config/config.example.php`: contoh konfigurasi produksi.
- `database/`: DDL yang dijalankan untuk role, skema, view, function, grant,
  audit, backup, dan verifikasi.
- `deploy-vm/`: runbook dan skrip deployment per VM.
- `arch-plan.md`: arsitektur, segmen, dan matriks koneksi.

## Deployment

```text
deploy-vm/
├── PLAN.md              runbook fase + gate + matriks rahasia
├── 00-pki/              CA offline + sertifikat Windows (PowerShell)
├── lib/common.sh        helper bersama
├── vm1-proxy/           nginx TLS + rate limit + firewall
├── vm2-app/             nginx internal + PHP-FPM + aplikasi
├── vm3-db/              PostgreSQL 18 + TLS + pg_hba + pgaudit
└── vm4-backup/          rsyslog + chrony + backup + monitoring
```

Seluruh PKI dibuat di laptop/Windows (`deploy-vm/00-pki/windows/*.ps1`),
terpisah dari VM. Private key CA tidak pernah masuk VM mana pun.

Setiap skrip bisa dijalankan manual: blok perintah yang setara ada di komentar
`Manual:` di dalam file. Jangan menambal deployment dengan perintah yang tidak
tercatat di skrip.

## Catatan

- Password dummy di seed hanya untuk lingkungan pengembangan dan wajib
  dirotasi sebelum deploy atau pentest.
- `config/config.php` berisi rahasia dan tidak pernah di-commit.
- Jika skrip bertentangan dengan dokumen sumber atau `arch-plan.md`, berhenti
  dan catat konflik; jangan memilih salah satu secara diam-diam.
