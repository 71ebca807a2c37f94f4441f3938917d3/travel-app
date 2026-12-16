#!/usr/bin/env bash
# ============================================================================
# VM3 — 45-reset-seed-pw.sh: set ulang hash password akun seed dari db.env.
#
# Kapan dipakai:
#   - SEED_*_PW di /etc/travel-app/db.env diganti setelah 40-schema.sh selesai.
#     05_seed.sql memakai ON CONFLICT (username) DO NOTHING, jadi menjalankan
#     40-schema.sh lagi tidak mengubah password akun yang sudah ada.
#   - Password seed lama di luar 12-128 byte. Aplikasi menolak password pendek
#     sebelum hash dicek (AuthController), jadi akun tidak akan pernah bisa
#     login walaupun hash-nya benar.
#
# Aman dijalankan berulang: hanya kolom password_hash yang ditulis, hash baru
# selalu berbeda karena salt acak. Audit, tiket, dan backup tidak disentuh.
#
# Manual (setara dengan yang dilakukan skrip, per akun):
#   . /etc/travel-app/vm3.env
#   . /etc/travel-app/db.env
#   HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_ARGON2ID,
#     ["memory_cost" => 65536, "time_cost" => 3, "threads" => 2]), PHP_EOL;' \
#     "$SEED_LUCKY_PW")
#   runuser -u postgres -- psql -v ON_ERROR_STOP=1 -d travel_agensi \
#     -c "SET log_statement = 'none'" \
#     -c "UPDATE app.akun_pengguna SET password_hash = '$HASH'
#         WHERE username = 'lucky'"
#   # ulangi untuk setiap akun di daftar AKUN di bawah.
# ============================================================================

set -Eeuo pipefail

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../lib/common.sh
. "${SCRIPT_DIR}/../lib/common.sh"

require_root
load_env_file "${ENV_FILE:-/etc/travel-app/vm3.env}"
load_env_file "${DB_ENV_FILE:-/etc/travel-app/db.env}"

[[ ${DB_NAME:-} =~ ^[A-Za-z0-9_]+$ ]] || die "DB_NAME tidak valid"
command -v php >/dev/null 2>&1 || die "php tidak ada; pasang php-cli (lihat 10-base.sh)"

# username:variabel_password
AKUN=(
    "lucky:SEED_LUCKY_PW"
    "dimas:SEED_DIMAS_PW"
    "fibkodong:SEED_FIBKODONG_PW"
    "auronau:SEED_AURONAU_PW"
    "ljubljana:SEED_LJUBLJANA_PW"
    "capreskonoha:SEED_CAPRESKONOHA_PW"
    "jawirkegelapan:SEED_JAWIRKEGELAPAN_PW"
    "joko:SEED_JOKO_PW"
    "rina:SEED_RINA_PW"
)

seed_hash() {
    # shellcheck disable=SC2016 # kode PHP sengaja memakai tanda kutip tunggal
    php -r '
        $options = ["memory_cost" => 65536, "time_cost" => 3, "threads" => 2];
        $hash = password_hash($argv[1], PASSWORD_ARGON2ID, $options);
        if (!is_string($hash) || !str_starts_with($hash, "\$argon2id\$")) {
            fwrite(STDERR, "Gagal membuat hash Argon2id\n");
            exit(1);
        }
        echo $hash;
    ' "$1"
}

TMP_DIR=$(mktemp -d "${TMPDIR:-/tmp}/reset-seed.XXXXXX")
trap 'rm -rf "${TMP_DIR}"' EXIT
chmod 0700 "${TMP_DIR}"
SQL_FILE="${TMP_DIR}/reset.sql"

printf '%s\n' 'BEGIN;' "SET LOCAL log_statement = 'none';" > "${SQL_FILE}"

usernames=()
for item in "${AKUN[@]}"; do
    username=${item%%:*}
    var=${item#*:}
    value=${!var:-}
    [[ -n $value && $value != '__GANTI__' ]] \
        || die "${var} belum diisi di db.env"

    bytes=$(printf '%s' "$value" | wc -c)
    if (( bytes < 12 || bytes > 128 )); then
        die "${var} sekarang ${bytes} byte; kebijakan login aplikasi 12-128 byte"
    fi

    hash=$(seed_hash "$value")
    [[ $hash == \$argon2id\$* ]] || die "${var}: hash Argon2id gagal dibuat"

    # Hash dikirim lewat environment + \getenv, bukan argv, supaya tidak
    # muncul di process list.
    envvar=$(printf '%s' "${var^^}" | tr -c 'A-Z0-9_' '_')
    export "${envvar}=${hash}"
    printf '\\getenv hash_%s %s\n' "$username" "$envvar" >> "${SQL_FILE}"
    printf "UPDATE app.akun_pengguna SET password_hash = :'hash_%s' WHERE username = '%s';\n" \
        "$username" "$username" >> "${SQL_FILE}"
    usernames+=("$username")
done

printf '%s\n' 'COMMIT;' >> "${SQL_FILE}"

# pgaudit hanya bisa dimatikan per sesi kalau library benar-benar dimuat.
pgoptions="-c log_statement=none -c log_min_duration_statement=-1"
if [[ -f "/usr/lib/postgresql/${PG_VERSION}/lib/pgaudit.so" ]]; then
    if runuser -u postgres -- \
        psql -X -Atc "SELECT 1 FROM pg_settings WHERE name = 'pgaudit.log'" 2>/dev/null \
        | grep -qx 1; then
        pgoptions+=" -c pgaudit.log=none"
    fi
fi

log "menulis ulang hash password ${#usernames[@]} akun seed"
HOME=/var/lib/postgresql PGOPTIONS="${pgoptions}" \
    runuser -p -u postgres -- psql -q -v ON_ERROR_STOP=1 -d "${DB_NAME}" \
    < "${SQL_FILE}"

in_list=$(printf "'%s'," "${usernames[@]}")
in_list=${in_list%,}
jumlah=$(runuser -u postgres -- psql -X -At -v ON_ERROR_STOP=1 -d "${DB_NAME}" \
    -c "SELECT count(*) FROM app.akun_pengguna
        WHERE username IN (${in_list})
          AND password_hash LIKE '\$argon2id\$%'
          AND status_akun = 'AKTIF'")

log "akun seed AKTIF dengan hash valid: ${jumlah}/${#usernames[@]}"
warn "akun NONAKTIF (joko) tetap tidak bisa login; itu status di database"
warn "hitung mundur rate limit login tetap berjalan; tunggu 15 menit bila baru gagal 5 kali"
log "selesai. Uji login lewat https://<IP eksternal VM1>/login"
