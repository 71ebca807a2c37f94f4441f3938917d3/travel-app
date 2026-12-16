#!/usr/bin/env bash
# ============================================================================
# VM3 — 46-sync-seed-nama.sh: samakan nama karyawan dengan akun seed.
#
# 05_seed.sql lama memetakan nama karyawan ke akun yang berbeda dengan maksud
# username-nya (mis. username `lucky` tampil sebagai "Bima Ade", sedangkan
# "Lucky Yono" masuk lewat `jawirkegelapan`). Skrip ini hanya membetulkan
# kolom app.karyawan.nama_karyawan agar sesuai peta yang disepakati:
#
#   lucky          -> Lucky Yono
#   dimas          -> Dimas Udin
#   fibkodong      -> Raja Ubaid
#   auronau        -> Ryan Nabil
#   ljubljana      -> Sabilar Rasyad
#   capreskonoha   -> Mikel Zain
#   jawirkegelapan -> Bima Ade
#   joko           -> Joko Susilo
#   rina           -> Rina Marlina
#
# Role, username, hash password, dan status tidak diubah. Aman dijalankan
# berulang; pada database yang baru di-seed dengan 05_seed.sql terbaru skrip
# ini tidak mengubah apa pun.
#
# Manual:
#   runuser -u postgres -- psql -v ON_ERROR_STOP=1 -d travel_agensi <<'SQL'
#   BEGIN;
#   WITH target(username, nama) AS (VALUES
#     ('lucky','Lucky Yono'), ('dimas','Dimas Udin'),
#     ('fibkodong','Raja Ubaid'), ('auronau','Ryan Nabil'),
#     ('ljubljana','Sabilar Rasyad'), ('capreskonoha','Mikel Zain'),
#     ('jawirkegelapan','Bima Ade'), ('joko','Joko Susilo'),
#     ('rina','Rina Marlina')
#   )
#   UPDATE app.karyawan k SET nama_karyawan = t.nama
#   FROM target t
#   JOIN app.akun_pengguna a ON a.username = t.username
#   WHERE k.karyawan_id = a.karyawan_id;
#   COMMIT;
#   SQL
# ============================================================================

set -Eeuo pipefail

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../lib/common.sh
. "${SCRIPT_DIR}/../lib/common.sh"

require_root
load_env_file "${ENV_FILE:-/etc/travel-app/vm3.env}"
load_env_file "${DB_ENV_FILE:-/etc/travel-app/db.env}"

[[ ${DB_NAME:-} =~ ^[A-Za-z0-9_]+$ ]] || die "DB_NAME tidak valid"

log "menyamakan nama karyawan dengan akun seed"
runuser -u postgres -- psql -q -v ON_ERROR_STOP=1 -d "${DB_NAME}" <<'SQL'
BEGIN;

WITH target(username, nama) AS (VALUES
  ('lucky',          'Lucky Yono'),
  ('dimas',          'Dimas Udin'),
  ('fibkodong',      'Raja Ubaid'),
  ('auronau',        'Ryan Nabil'),
  ('ljubljana',      'Sabilar Rasyad'),
  ('capreskonoha',   'Mikel Zain'),
  ('jawirkegelapan', 'Bima Ade'),
  ('joko',           'Joko Susilo'),
  ('rina',           'Rina Marlina')
)
UPDATE app.karyawan k
SET nama_karyawan = t.nama
FROM target t
JOIN app.akun_pengguna a ON a.username = t.username
WHERE k.karyawan_id = a.karyawan_id;

DO $$
DECLARE
  v_salah int;
BEGIN
  SELECT count(*) INTO v_salah
  FROM (VALUES
    ('lucky',          'Lucky Yono'),
    ('dimas',          'Dimas Udin'),
    ('fibkodong',      'Raja Ubaid'),
    ('auronau',        'Ryan Nabil'),
    ('ljubljana',      'Sabilar Rasyad'),
    ('capreskonoha',   'Mikel Zain'),
    ('jawirkegelapan', 'Bima Ade'),
    ('joko',           'Joko Susilo'),
    ('rina',           'Rina Marlina')
  ) AS t(username, nama)
  JOIN app.akun_pengguna a ON a.username = t.username
  JOIN app.karyawan k ON k.karyawan_id = a.karyawan_id
  WHERE k.nama_karyawan <> t.nama;

  IF v_salah > 0 THEN
    RAISE EXCEPTION 'NAMA_SEED_TIDAK_SINKRON: % baris', v_salah;
  END IF;
END
$$;

COMMIT;
SQL

log "peta akun seed saat ini"
runuser -u postgres -- psql -d "${DB_NAME}" -c "
SELECT a.username, k.nomor_induk, k.nama_karyawan, r.nama_role,
       a.status_akun, k.status_karyawan
FROM app.akun_pengguna a
JOIN app.karyawan k USING (karyawan_id)
JOIN app.role r USING (role_id)
ORDER BY k.nomor_induk;"

warn "sesi login yang sedang aktif masih menyimpan nama lama; login ulang"
log "selesai"
