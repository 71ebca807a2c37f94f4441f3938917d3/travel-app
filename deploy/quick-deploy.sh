#!/usr/bin/env bash
#
# quick-deploy.sh — deploy Ces Mangkati ke test/dev server.
#
# Scope: aplikasi PHP native + PostgreSQL + PHP built-in server.
# Tidak mencakup part 14 (Nginx, TLS, PHP-FPM, firewall, backup, monitoring)
# dan tidak menjalankan security gate part 15. Script ini untuk test server.
#
# Perintah:
#   up           deploy database + config + jalankan server (default)
#   stop         hentikan server, database tetap ada
#   stop --clean hentikan server lalu hapus database, role, config, state, log
#   clean        alias stop --clean
#   reset        clean lalu up
#   status       ringkasan server, database, config
#   logs [-f]    tampilkan log aplikasi/server
#   credentials  tampilkan kredensial seed dan role database
#
# Contoh:
#   ./deploy/quick-deploy.sh up
#   ./deploy/quick-deploy.sh up --port 8080 --db-host 127.0.0.1 --db-port 5432
#   PG_ADMIN_URL='postgresql://postgres@127.0.0.1:5432/postgres' \
#     ./deploy/quick-deploy.sh up --port 8080
#   ./deploy/quick-deploy.sh stop --clean --yes
#
# Admin PostgreSQL:
#   Default memakai peer/sudo ke OS user postgres. Jika server memakai
#   scram-sha-256, set PG_ADMIN_URL atau PG_ADMIN_USER + PG_ADMIN_PASSWORD.
#   URL harus menyertakan database awal, misalnya .../postgres.
#
# Clean stop menghapus database dan role ag_* yang dibuat script ini. Script
# menolak menghapus database tanpa marker quick-deploy kecuali diberi --force.

set -Eeuo pipefail
IFS=$'\n\t'
umask 027

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
ROOT_DIR=$(cd -- "$SCRIPT_DIR/.." && pwd)

DEPLOY_DIR="$SCRIPT_DIR"
DATABASE_DIR="$ROOT_DIR/database"
CONFIG_FILE="$ROOT_DIR/config/config.php"
SESSIONS_DIR="$ROOT_DIR/var/sessions"
LOGS_DIR="$ROOT_DIR/var/logs"
APP_LOG="$LOGS_DIR/app.log"
SERVER_LOG="$LOGS_DIR/server.log"
RUNTIME_DIR="$ROOT_DIR/var/quick-deploy"
STATE_FILE="$RUNTIME_DIR/state.env"
CRED_FILE="$RUNTIME_DIR/credentials.txt"
PID_FILE="$RUNTIME_DIR/server.pid"

MARKER_PREFIX='quick-deploy:travel-app'
MARKER_CREATING="$MARKER_PREFIX:creating"
MARKER_READY="$MARKER_PREFIX:ready"
DB_ROLES=(ag_owner ag_auth ag_sopir ag_maint ag_tiket ag_admin ag_super ag_backup)
SEED_KEYS=(lucky dimas fibkodong auronau ljubljana capreskonoha jawirkegelapan joko rina)
SEED_USERS=(lucky dimas fibkodong auronau ljubljana capreskonoha jawirkegelapan joko rina)

COMMAND=''
NO_START=0
FOREGROUND=0
FOLLOW=0
ASSUME_YES=0
FORCE=0
CLEAN=0
FRESH=0
HOST_PORT_SET=0
BASE_URL_CLI=0
TMP_SQL_DIR=''

declare -A SEED_PW=()
declare -A SEED_HASH=()

log()  { printf '[quick-deploy] %s\n' "$*"; }
warn() { printf '[quick-deploy] PERINGATAN: %s\n' "$*" >&2; }
die()  { printf '[quick-deploy] ERROR: %s\n' "$*" >&2; exit 1; }

usage() {
    cat <<'EOF'
quick-deploy.sh — deploy Ces Mangkati ke test/dev server.

Perintah:
  up           deploy database + config + jalankan server (default)
  stop         hentikan server, database tetap ada
  stop --clean hentikan server lalu hapus database, role, config, state, log
  clean        alias stop --clean
  reset        clean lalu up
  status       ringkasan server, database, config
  logs [-f]    tampilkan log aplikasi/server
  credentials  tampilkan kredensial seed dan role database

Opsi:
  --host <host>            bind address PHP server (default 127.0.0.1)
  --port <port>            port PHP server (default 8080)
  --base-url <url>         base URL aplikasi, wajib cocok untuk CSRF
  --db-host <host|socket>  host PostgreSQL (default socket /var/run/postgresql)
  --db-port <port>         port PostgreSQL (default 5432)
  --db-name <name>         nama database (default travel_agensi)
  --admin-url <url>        URL admin PostgreSQL, mis. postgresql://user:pass@host:5432/postgres
  --admin-user <user>      user admin PostgreSQL
  --admin-password <pw>    password admin PostgreSQL
  --admin-host <host>      host admin PostgreSQL
  --admin-port <port>      port admin PostgreSQL
  --no-start               deploy database + config tanpa menjalankan server
  --foreground             jalankan server di foreground
  --follow, -f             ikuti log (untuk perintah logs)
  --clean                  clean saat perintah stop
  --yes, -y                konfirmasi non-interaktif untuk clean/reset
  --force                  izinkan hapus DB/role tanpa marker quick-deploy
  -h, --help               tampilkan bantuan ini

Environment:
  APP_HOST APP_PORT BASE_URL DB_HOST DB_PORT DB_NAME
  PG_ADMIN_URL PG_ADMIN_USER PG_ADMIN_PASSWORD PG_ADMIN_HOST PG_ADMIN_PORT

Contoh:
  ./deploy/quick-deploy.sh up
  ./deploy/quick-deploy.sh up --port 8080 --db-host 127.0.0.1 --db-port 5432
  PG_ADMIN_URL='postgresql://postgres@127.0.0.1:5432/postgres' \
    ./deploy/quick-deploy.sh up --port 8080
  ./deploy/quick-deploy.sh stop --clean --yes
EOF
}

cleanup() {
    if [[ -n "$TMP_SQL_DIR" && -d "$TMP_SQL_DIR" ]]; then
        rm -rf -- "$TMP_SQL_DIR"
    fi
}
trap cleanup EXIT

require_cmd() {
    command -v "$1" >/dev/null 2>&1 || die "Perintah '$1' tidak ditemukan."
}

require_file() {
    [[ -f "$1" ]] || die "File '$1' tidak ditemukan."
}

require_dependencies() {
    require_cmd php
    require_cmd psql
    require_cmd curl
    require_file "$DEPLOY_DIR/dev-router.php"
    require_file "$DEPLOY_DIR/render-config.php"
    require_file "$DATABASE_DIR/00_roles.sql"
    require_file "$DATABASE_DIR/01_schema.sql"
    require_file "$DATABASE_DIR/02_helpers.sql"
    require_file "$DATABASE_DIR/03_views.sql"
    require_file "$DATABASE_DIR/04_functions.sql"
    require_file "$DATABASE_DIR/05_seed.sql"
    require_file "$DATABASE_DIR/06_audit.sql"
    require_file "$DATABASE_DIR/07_grants.sql"
    require_file "$DATABASE_DIR/99_verify.sql"

    php -m | grep -qx 'pdo_pgsql' || die "Ekstensi PHP pdo_pgsql belum aktif."
    php -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);' \
        || die "PHP tidak mendukung PASSWORD_ARGON2ID."
}

validate_port() {
    local name=$1 value=$2
    [[ "$value" =~ ^[1-9][0-9]{0,4}$ ]] || die "$name harus berupa angka 1-65535."
    (( value >= 1 && value <= 65535 )) || die "$name harus 1-65535."
}

validate_settings() {
    validate_port 'APP_PORT' "$APP_PORT"
    validate_port 'DB_PORT' "$DB_PORT"

    [[ -n "$APP_HOST" ]] || die "APP_HOST tidak boleh kosong."
    [[ -n "$DB_HOST" ]] || die "DB_HOST tidak boleh kosong."
    [[ "$APP_HOST" != *[[:space:]]* ]] || die "APP_HOST tidak boleh mengandung spasi."
    [[ "$DB_HOST" != *[[:space:]]* ]] || die "DB_HOST tidak boleh mengandung spasi."
    [[ "$DB_HOST" != *';'* ]] || die "DB_HOST tidak boleh mengandung ';'."
    [[ "$DB_NAME" =~ ^[a-z_][a-z0-9_]*$ ]] \
        || die "DB_NAME hanya boleh huruf kecil, angka, dan garis bawah."
    (( ${#DB_NAME} <= 63 )) || die "DB_NAME maksimal 63 karakter."

    case "$APP_HOST" in
        127.*|::1|localhost) ;;
        *) warn "APP_HOST=$APP_HOST bukan loopback. PHP built-in server ini tanpa TLS dan header produksi; hanya untuk test/dev." ;;
    esac

    if [[ -n "$BASE_URL" ]]; then
        [[ "$BASE_URL" =~ ^https?://[^[:space:]]+$ ]] \
            || die "BASE_URL harus diawali http:// atau https://."
        BASE_URL=${BASE_URL%/}
    fi
}

set_defaults() {
    APP_HOST=${APP_HOST:-127.0.0.1}
    APP_PORT=${APP_PORT:-8080}
    BASE_URL=${BASE_URL:-}
    if [[ -d /var/run/postgresql ]]; then
        DB_HOST=${DB_HOST:-/var/run/postgresql}
    else
        DB_HOST=${DB_HOST:-127.0.0.1}
    fi
    DB_PORT=${DB_PORT:-5432}
    DB_NAME=${DB_NAME:-travel_agensi}
}

load_state() {
    if [[ -f "$STATE_FILE" ]]; then
        # File dibuat oleh write_state dengan printf %q.
        # shellcheck disable=SC1090
        source "$STATE_FILE"
    fi
}

# Environment menang atas state, CLI menang atas keduanya.
capture_environment() {
    local var
    for var in APP_HOST APP_PORT BASE_URL DB_HOST DB_PORT DB_NAME; do
        if [[ -n ${!var+x} ]]; then
            ENV_OVERRIDES[$var]=${!var}
            case "$var" in
                APP_HOST|APP_PORT) HOST_PORT_SET=1 ;;
            esac
        fi
    done
}

apply_environment() {
    local var
    for var in "${!ENV_OVERRIDES[@]}"; do
        printf -v "$var" '%s' "${ENV_OVERRIDES[$var]}"
    done
}

parse_args() {
    while [[ $# -gt 0 ]]; do
        case "$1" in
            up|start|deploy) COMMAND=up; shift ;;
            stop|down)       COMMAND=stop; shift ;;
            clean)           COMMAND=clean; shift ;;
            reset)           COMMAND=reset; shift ;;
            status)          COMMAND=status; shift ;;
            logs)            COMMAND=logs; shift ;;
            credentials)     COMMAND=credentials; shift ;;
            help|-h|--help)  usage; exit 0 ;;
            --host)          [[ $# -ge 2 ]] || die "--host butuh nilai."; APP_HOST=$2; HOST_PORT_SET=1; shift 2 ;;
            --port)          [[ $# -ge 2 ]] || die "--port butuh nilai."; APP_PORT=$2; HOST_PORT_SET=1; shift 2 ;;
            --base-url)      [[ $# -ge 2 ]] || die "--base-url butuh nilai."; BASE_URL=$2; BASE_URL_CLI=1; shift 2 ;;
            --db-host)       [[ $# -ge 2 ]] || die "--db-host butuh nilai."; DB_HOST=$2; shift 2 ;;
            --db-port)       [[ $# -ge 2 ]] || die "--db-port butuh nilai."; DB_PORT=$2; shift 2 ;;
            --db-name)       [[ $# -ge 2 ]] || die "--db-name butuh nilai."; DB_NAME=$2; shift 2 ;;
            --admin-url)     [[ $# -ge 2 ]] || die "--admin-url butuh nilai."; PG_ADMIN_URL=$2; shift 2 ;;
            --admin-user)    [[ $# -ge 2 ]] || die "--admin-user butuh nilai."; PG_ADMIN_USER=$2; shift 2 ;;
            --admin-password) [[ $# -ge 2 ]] || die "--admin-password butuh nilai."; PG_ADMIN_PASSWORD=$2; shift 2 ;;
            --admin-host)    [[ $# -ge 2 ]] || die "--admin-host butuh nilai."; PG_ADMIN_HOST=$2; shift 2 ;;
            --admin-port)    [[ $# -ge 2 ]] || die "--admin-port butuh nilai."; PG_ADMIN_PORT=$2; shift 2 ;;
            --no-start)      NO_START=1; shift ;;
            --foreground)    FOREGROUND=1; shift ;;
            --follow|-f)     FOLLOW=1; shift ;;
            --clean)         CLEAN=1; shift ;;
            --yes|-y)        ASSUME_YES=1; shift ;;
            --force)         FORCE=1; shift ;;
            --)              shift; break ;;
            *) die "Perintah/opsi tidak dikenal: $1. Jalankan --help." ;;
        esac
    done

    if [[ -z "$COMMAND" ]]; then
        if [[ "$CLEAN" -eq 1 ]]; then
            COMMAND=clean
        else
            COMMAND=up
        fi
    fi

    # BASE_URL from state/config can go stale when host or port changes on the
    # command line. Recompute unless the user pinned it with --base-url or the
    # environment (environment wins over state, CLI host/port wins over state).
    local rebuild_base=0
    if [[ "$BASE_URL_CLI" -eq 0 ]]; then
        if [[ -z "$BASE_URL" ]]; then
            rebuild_base=1
        elif [[ "$HOST_PORT_SET" -eq 1 && -z "${ENV_OVERRIDES[BASE_URL]+x}" ]]; then
            rebuild_base=1
        fi
    fi

    if [[ "$rebuild_base" -eq 1 ]]; then
        local probe_host=$APP_HOST
        case "$probe_host" in
            0.0.0.0|::|'') probe_host=127.0.0.1 ;;
        esac
        if [[ "$probe_host" == *:* ]]; then
            probe_host="[$probe_host]"
        fi
        BASE_URL="http://$probe_host:$APP_PORT"
    fi
    BASE_URL=${BASE_URL%/}
}

random_hex() {
    local bytes=$1
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -hex "$bytes"
    else
        php -r 'echo bin2hex(random_bytes((int) $argv[1]));' -- "$bytes"
    fi
}

argon_hash() {
    php -r '
        echo password_hash($argv[1], PASSWORD_ARGON2ID, [
            "memory_cost" => 65536,
            "time_cost"   => 3,
            "threads"     => 2,
        ]);
    ' -- "$1"
}

admin_init() {
    ADMIN_MODE=''

    if [[ -n "${PG_ADMIN_URL:-}" ]]; then
        ADMIN_MODE=url
    elif [[ -n "${PG_ADMIN_USER:-}" || -n "${PG_ADMIN_PASSWORD:-}" \
         || -n "${PG_ADMIN_HOST:-}" || -n "${PG_ADMIN_PORT:-}" ]]; then
        ADMIN_MODE=env
    elif [[ "$(id -un)" == 'postgres' ]]; then
        ADMIN_MODE=direct
    elif [[ "$EUID" -eq 0 ]] && id postgres >/dev/null 2>&1 \
         && command -v runuser >/dev/null 2>&1; then
        ADMIN_MODE=runuser
    elif command -v sudo >/dev/null 2>&1 && sudo -n true >/dev/null 2>&1; then
        ADMIN_MODE=sudo
    else
        ADMIN_MODE=direct
    fi
}

admin_url_for_db() {
    local db=$1
    php -r '
        $url = $argv[1];
        $db  = $argv[2];
        $parts = parse_url($url);
        if ($parts === false || empty($parts["scheme"]) || empty($parts["host"])) {
            exit(1);
        }
        $parts["path"] = "/" . $db;
        $out = $parts["scheme"] . "://";
        if (isset($parts["user"])) {
            $out .= $parts["user"];
            if (isset($parts["pass"])) {
                $out .= ":" . $parts["pass"];
            }
            $out .= "@";
        }
        $out .= $parts["host"];
        if (isset($parts["port"])) {
            $out .= ":" . $parts["port"];
        }
        $out .= $parts["path"];
        if (isset($parts["query"])) {
            $out .= "?" . $parts["query"];
        }
        echo $out;
    ' -- "$PG_ADMIN_URL" "$db"
}

admin_psql() {
    local db=$1
    shift

    case "$ADMIN_MODE" in
        url)
            local url
            url=$(admin_url_for_db "$db") \
                || die "PG_ADMIN_URL tidak valid. Contoh: postgresql://user:pass@127.0.0.1:5432/postgres"
            if [[ -n "${PG_ADMIN_PASSWORD:-}" ]]; then
                PGPASSWORD="$PG_ADMIN_PASSWORD" psql -X -w "$url" "$@"
            else
                psql -X -w "$url" "$@"
            fi
            ;;
        env)
            local args=(-X -w -U "${PG_ADMIN_USER:-postgres}" -d "$db")
            [[ -n "${PG_ADMIN_HOST:-}" ]] && args+=(-h "$PG_ADMIN_HOST")
            [[ -n "${PG_ADMIN_PORT:-}" ]] && args+=(-p "$PG_ADMIN_PORT")
            if [[ -n "${PG_ADMIN_PASSWORD:-}" ]]; then
                PGPASSWORD="$PG_ADMIN_PASSWORD" psql "${args[@]}" "$@"
            else
                psql "${args[@]}" "$@"
            fi
            ;;
        runuser)
            local args=(-X -w -d "$db")
            [[ -n "${PG_ADMIN_HOST:-}" ]] && args+=(-h "$PG_ADMIN_HOST")
            [[ -n "${PG_ADMIN_PORT:-}" ]] && args+=(-p "$PG_ADMIN_PORT")
            runuser -u postgres -- psql "${args[@]}" "$@"
            ;;
        sudo)
            local args=(-X -w -d "$db")
            [[ -n "${PG_ADMIN_HOST:-}" ]] && args+=(-h "$PG_ADMIN_HOST")
            [[ -n "${PG_ADMIN_PORT:-}" ]] && args+=(-p "$PG_ADMIN_PORT")
            sudo -n -u postgres -- psql "${args[@]}" "$@"
            ;;
        direct)
            local args=(-X -w -d "$db")
            [[ -n "${PG_ADMIN_HOST:-}" ]] && args+=(-h "$PG_ADMIN_HOST")
            [[ -n "${PG_ADMIN_PORT:-}" ]] && args+=(-p "$PG_ADMIN_PORT")
            psql "${args[@]}" "$@"
            ;;
        *)
            die "Mode admin PostgreSQL tidak dikenal."
            ;;
    esac
}

admin_check() {
    admin_psql postgres -Atqc 'SELECT 1' >/dev/null 2>&1
}

admin_require() {
    admin_init
    local error
    if ! error=$(admin_psql postgres -Atqc 'SELECT 1' 2>&1); then
        die "Tidak dapat terhubung ke PostgreSQL admin. Set PG_ADMIN_URL atau PG_ADMIN_USER/PG_ADMIN_PASSWORD. Detail: ${error:-tanpa detail}"
    fi
}

db_exists() {
    local result
    result=$(admin_psql postgres -Atqc \
        "SELECT 1 FROM pg_database WHERE datname = '$DB_NAME'" 2>/dev/null) || return 1
    [[ "$result" == '1' ]]
}

db_marker() {
    admin_psql postgres -Atqc \
        "SELECT COALESCE(shobj_description(oid, 'pg_database'), '') FROM pg_database WHERE datname = '$DB_NAME'" \
        2>/dev/null || true
}

roles_count() {
    local count
    count=$(admin_psql postgres -Atqc \
        "SELECT count(*) FROM pg_roles WHERE rolname IN ('ag_owner','ag_auth','ag_sopir','ag_maint','ag_tiket','ag_admin','ag_super','ag_backup')" \
        2>/dev/null) || count=0
    printf '%s' "${count:-0}"
}

drop_roles() {
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "DROP ROLE IF EXISTS ag_auth, ag_sopir, ag_maint, ag_tiket, ag_admin, ag_super, ag_backup, ag_owner;"
}

drop_database() {
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = '$DB_NAME' AND pid <> pg_backend_pid();" \
        >/dev/null
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "DROP DATABASE IF EXISTS \"$DB_NAME\";"
}

generate_secrets() {
    log 'Membuat secret acak...'
    AUTH_PW=$(random_hex 24)
    SOPIR_PW=$(random_hex 24)
    MAINT_PW=$(random_hex 24)
    TIKET_PW=$(random_hex 24)
    ADMIN_PW=$(random_hex 24)
    SUPER_PW=$(random_hex 24)
    BACKUP_PW=$(random_hex 24)
    APP_SECRET=$(random_hex 32)

    local dummy_pw
    dummy_pw=$(random_hex 16)
    DUMMY_HASH=$(argon_hash "$dummy_pw")

    local output
    output=$(php -r '
        $keys = ["lucky", "dimas", "fibkodong", "auronau", "ljubljana", "capreskonoha", "jawirkegelapan", "joko", "rina"];
        $options = [
            "memory_cost" => 65536,
            "time_cost"   => 3,
            "threads"     => 2,
        ];
        foreach ($keys as $key) {
            $password = bin2hex(random_bytes(16));
            $hash = password_hash($password, PASSWORD_ARGON2ID, $options);
            if ($hash === false) {
                exit(1);
            }
            echo $key, "\t", $password, "\t", $hash, "\n";
        }
    ') || die "Gagal membuat password/hash seed."

    local key password hash
    while IFS=$'\t' read -r key password hash; do
        [[ -n "$key" && -n "$password" && -n "$hash" ]] || continue
        SEED_PW["$key"]=$password
        SEED_HASH["$key"]=$hash
    done <<< "$output"

    for key in "${SEED_KEYS[@]}"; do
        [[ -n "${SEED_PW[$key]:-}" && -n "${SEED_HASH[$key]:-}" ]] \
            || die "Hash seed untuk '$key' tidak terbentuk."
    done
}

render_config() {
    log 'Membuat config/config.php...'
    mkdir -p "$ROOT_DIR/config"
    rm -f "$CONFIG_FILE"

    (
        umask 077
        QD_CONFIG_OUT="$CONFIG_FILE" \
        QD_APP_ENV='development' \
        QD_BASE_URL="$BASE_URL" \
        QD_DB_HOST="$DB_HOST" \
        QD_DB_PORT="$DB_PORT" \
        QD_DB_NAME="$DB_NAME" \
        QD_DB_AUTH_PASSWORD="$AUTH_PW" \
        QD_DB_SOPIR_PASSWORD="$SOPIR_PW" \
        QD_DB_MAINT_PASSWORD="$MAINT_PW" \
        QD_DB_TIKET_PASSWORD="$TIKET_PW" \
        QD_DB_ADMIN_PASSWORD="$ADMIN_PW" \
        QD_DB_SUPER_PASSWORD="$SUPER_PW" \
        QD_SESSION_PATH="$SESSIONS_DIR" \
        QD_APP_SECRET="$APP_SECRET" \
        QD_DUMMY_HASH="$DUMMY_HASH" \
        QD_LOG_PATH="$APP_LOG" \
        php "$DEPLOY_DIR/render-config.php"
    ) || die "Gagal membuat config/config.php."

    chmod 600 "$CONFIG_FILE"
}

config_db_matches() {
    [[ -f "$CONFIG_FILE" ]] || return 1

    local output host port name
    output=$(php -r '
        $config = require $argv[1];
        if (!is_array($config)) {
            exit(1);
        }
        echo $config["db"]["host"] ?? "", "\t",
             $config["db"]["port"] ?? "", "\t",
             $config["db"]["name"] ?? "";
    ' "$CONFIG_FILE" 2>/dev/null) || return 1

    IFS=$'\t' read -r host port name <<< "$output"
    [[ "$host" == "$DB_HOST" && "$port" == "$DB_PORT" && "$name" == "$DB_NAME" ]]
}

config_update_runtime() {
    php -r '
        $file = $argv[1];
        $config = require $file;
        if (!is_array($config)) {
            exit(1);
        }
        $config["app"]["env"] = "development";
        $config["app"]["base_url"] = $argv[2];
        $config["session"]["name"] = "__Host-travel_session";
        $config["session"]["save_path"] = $argv[3];
        $config["log"]["path"] = $argv[4];

        $code = "<?php\ndeclare(strict_types=1);\n\nreturn "
            . var_export($config, true) . ";\n";
        if (file_put_contents($file, $code, LOCK_EX) === false) {
            exit(1);
        }
        chmod($file, 0600);
    ' "$CONFIG_FILE" "$BASE_URL" "$SESSIONS_DIR" "$APP_LOG" \
        || die "Gagal memperbarui base_url/session/log pada config/config.php."
}

write_credentials() {
    mkdir -p "$RUNTIME_DIR"

    local i
    (
        umask 077
        {
            printf '# quick-deploy credentials\n'
            printf '# generated: %s\n' "$(date -Is)"
            printf '# file ini 0600 dan berada di luar webroot\n'
            printf '\n'
            printf 'BASE_URL=%s\n' "$BASE_URL"
            printf 'DB_NAME=%s\n' "$DB_NAME"
            printf 'DB_HOST=%s\n' "$DB_HOST"
            printf 'DB_PORT=%s\n' "$DB_PORT"
            printf '\n'
            printf 'DB_AUTH_PASSWORD=%s\n' "$AUTH_PW"
            printf 'DB_SOPIR_PASSWORD=%s\n' "$SOPIR_PW"
            printf 'DB_MAINT_PASSWORD=%s\n' "$MAINT_PW"
            printf 'DB_TIKET_PASSWORD=%s\n' "$TIKET_PW"
            printf 'DB_ADMIN_PASSWORD=%s\n' "$ADMIN_PW"
            printf 'DB_SUPER_PASSWORD=%s\n' "$SUPER_PW"
            printf 'DB_BACKUP_PASSWORD=%s\n' "$BACKUP_PW"
            printf '\n'
            printf '# Akun seed (username: password)\n'
            for i in "${!SEED_KEYS[@]}"; do
                printf '%s: %s\n' "${SEED_USERS[$i]}" "${SEED_PW[${SEED_KEYS[$i]}]}"
            done
        } > "$CRED_FILE"
    )

    chmod 600 "$CRED_FILE"
}

write_state() {
    mkdir -p "$RUNTIME_DIR"
    (
        umask 077
        {
            printf 'QD_STATE_VERSION=%q\n' '1'
            printf 'APP_HOST=%q\n' "$APP_HOST"
            printf 'APP_PORT=%q\n' "$APP_PORT"
            printf 'BASE_URL=%q\n' "$BASE_URL"
            printf 'DB_HOST=%q\n' "$DB_HOST"
            printf 'DB_PORT=%q\n' "$DB_PORT"
            printf 'DB_NAME=%q\n' "$DB_NAME"
        } > "$STATE_FILE"
    )
    chmod 600 "$STATE_FILE"
}

ensure_runtime_dirs() {
    mkdir -p "$RUNTIME_DIR" "$SESSIONS_DIR" "$LOGS_DIR"
    chmod 700 "$RUNTIME_DIR" "$SESSIONS_DIR" 2>/dev/null || true
    chmod 750 "$LOGS_DIR" 2>/dev/null || true
}

run_sql() {
    local file=$1
    shift
    log "SQL: $(basename "$file")"
    # Feed the file through stdin: the admin psql may run as another OS user
    # (runuser/sudo) and must not need read access to the repo directory.
    admin_psql "$DB_NAME" -v ON_ERROR_STOP=1 "$@" -f - < "$file"
}

provision() {
    log 'Membuat role PostgreSQL...'
    admin_psql postgres -v ON_ERROR_STOP=1 \
        -v "auth_pw=$AUTH_PW" \
        -v "sopir_pw=$SOPIR_PW" \
        -v "maint_pw=$MAINT_PW" \
        -v "tiket_pw=$TIKET_PW" \
        -v "admin_pw=$ADMIN_PW" \
        -v "super_pw=$SUPER_PW" \
        -v "backup_pw=$BACKUP_PW" \
        -f - < "$DATABASE_DIR/00_roles.sql"

    log "Membuat database $DB_NAME..."
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "CREATE DATABASE \"$DB_NAME\" OWNER ag_owner TEMPLATE template0 ENCODING 'UTF8';"
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "ALTER DATABASE \"$DB_NAME\" SET timezone TO 'Asia/Jakarta';"
    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "COMMENT ON DATABASE \"$DB_NAME\" IS '$MARKER_CREATING $(date -u +%Y-%m-%dT%H:%M:%SZ)';"

    local schema_file="$DATABASE_DIR/01_schema.sql"
    if [[ "$DB_NAME" != 'travel_agensi' ]]; then
        TMP_SQL_DIR=$(mktemp -d "${TMPDIR:-/tmp}/travel-quick-sql.XXXXXX")
        sed "s/travel_agensi/${DB_NAME}/g" "$schema_file" > "$TMP_SQL_DIR/01_schema.sql"
        schema_file="$TMP_SQL_DIR/01_schema.sql"
    fi

    run_sql "$schema_file"
    run_sql "$DATABASE_DIR/02_helpers.sql"
    run_sql "$DATABASE_DIR/03_views.sql"
    run_sql "$DATABASE_DIR/04_functions.sql"

    local seed_vars=()
    local key
    for key in "${SEED_KEYS[@]}"; do
        seed_vars+=(-v "hash_${key}=${SEED_HASH[$key]}")
    done
    run_sql "$DATABASE_DIR/05_seed.sql" "${seed_vars[@]}"

    run_sql "$DATABASE_DIR/06_audit.sql"
    run_sql "$DATABASE_DIR/07_grants.sql"
    run_sql "$DATABASE_DIR/99_verify.sql"

    admin_psql postgres -v ON_ERROR_STOP=1 -c \
        "COMMENT ON DATABASE \"$DB_NAME\" IS '$MARKER_READY $(date -u +%Y-%m-%dT%H:%M:%SZ)';"
}

deploy_db() {
    admin_require

    if db_exists; then
        local marker
        marker=$(db_marker)

        case "$marker" in
            "$MARKER_READY"*)
                log "Database $DB_NAME sudah siap dan milik quick-deploy; provisioning dilewati."
                if [[ "$(roles_count)" != "${#DB_ROLES[@]}" ]]; then
                    die "Role ag_* tidak lengkap. Jalankan 'clean --force --yes' lalu 'up' lagi."
                fi
                FRESH=0
                return
                ;;
            "$MARKER_CREATING"*)
                warn "Deploy sebelumnya belum selesai. Database setengah jadi akan dibuat ulang."
                drop_database
                drop_roles
                ;;
            *)
                die "Database $DB_NAME sudah ada tetapi bukan milik quick-deploy. Gunakan --db-name lain, atau clean --force jika yakin."
                ;;
        esac
    fi

    local existing_roles
    existing_roles=$(roles_count)
    if [[ "$existing_roles" != '0' ]]; then
        if [[ "$FORCE" -eq 1 ]]; then
            warn "Role ag_* sisa ditemukan; menghapus karena --force."
            drop_roles
        else
            die "Role ag_* sudah ada tanpa database quick-deploy. Jalankan 'clean --force --yes', lalu 'up' lagi."
        fi
    fi

    generate_secrets
    provision
    FRESH=1
}

verify_config_connections() {
    log 'Memeriksa koneksi database dari config...'
    php -r '
        $config = require $argv[1];
        $base = sprintf(
            "pgsql:host=%s;port=%d;dbname=%s;connect_timeout=5",
            (string) ($config["db"]["host"] ?? ""),
            (int) ($config["db"]["port"] ?? 0),
            (string) ($config["db"]["name"] ?? "")
        );
        $options = [
            PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT       => false,
        ];
        foreach (["auth", "sopir", "maint", "tiket", "admin", "super"] as $key) {
            $role = $config["db"]["roles"][$key] ?? null;
            if (!is_array($role)) {
                fwrite(STDERR, "CONFIG_DB_ROLE_HILANG: {$key}" . PHP_EOL);
                exit(1);
            }
            try {
                $pdo = new PDO($base, (string) $role["user"], (string) $role["password"], $options);
                $pdo->query("SELECT current_database()")->fetchColumn();
            } catch (Throwable $e) {
                fwrite(STDERR, "CONFIG_DB_CONNECT_GAGAL: {$key}" . PHP_EOL);
                exit(1);
            }
        }
    ' "$CONFIG_FILE" >/dev/null \
        || die "config/config.php tidak dapat terhubung ke database $DB_NAME ($DB_HOST:$DB_PORT). Periksa --db-host/--db-port atau jalankan 'reset'."
}

ensure_config() {
    if [[ "$FRESH" -eq 1 ]]; then
        render_config
        write_credentials
        verify_config_connections
        return
    fi

    [[ -f "$CONFIG_FILE" ]] \
        || die "config/config.php hilang padahal database sudah ada. Jalankan 'reset' untuk deploy ulang dari nol."

    config_db_matches \
        || die "config/config.php tidak cocok dengan target DB $DB_NAME ($DB_HOST:$DB_PORT). Jalankan 'reset'."

    config_update_runtime
    [[ -f "$CRED_FILE" ]] \
        || warn "Credentials seed tidak ditemukan. Password akun seed tidak dapat dipulihkan tanpa reset."

    verify_config_connections
}

server_pid() {
    [[ -f "$PID_FILE" ]] || return 1

    local pid
    pid=$(cat "$PID_FILE" 2>/dev/null || true)
    [[ "$pid" =~ ^[0-9]+$ ]] || return 1
    kill -0 "$pid" 2>/dev/null || return 1
    ps -p "$pid" -o args= 2>/dev/null \
        | grep -F "$DEPLOY_DIR/dev-router.php" >/dev/null \
        || return 1

    printf '%s' "$pid"
}

server_pid_matches_bind() {
    local pid=$1 bind=$2
    ps -p "$pid" -o args= 2>/dev/null | grep -F -- "-S $bind" >/dev/null
}

port_in_use() {
    command -v ss >/dev/null 2>&1 || return 1
    ss -ltnH "sport = :$APP_PORT" 2>/dev/null | grep -q .
}

write_pid_file() {
    local pid=$1
    (
        umask 077
        printf '%s\n' "$pid" > "$PID_FILE"
    )
}

wait_for_server() {
    local pid=$1
    local probe_host=$APP_HOST
    case "$probe_host" in
        0.0.0.0|::|'') probe_host=127.0.0.1 ;;
    esac
    if [[ "$probe_host" == *:* ]]; then
        probe_host="[$probe_host]"
    fi
    local probe_url="http://$probe_host:$APP_PORT/login"

    local attempt
    for attempt in $(seq 1 100); do
        if curl -fsS --max-time 2 "$probe_url" 2>/dev/null | grep -q 'Masuk'; then
            return 0
        fi
        if ! kill -0 "$pid" 2>/dev/null; then
            return 1
        fi
        sleep 0.1
    done

    return 1
}

start_server() {
    local pid bind
    if [[ "$APP_HOST" == *:* ]]; then
        bind="[$APP_HOST]:$APP_PORT"
    else
        bind="$APP_HOST:$APP_PORT"
    fi

    if pid=$(server_pid); then
        if server_pid_matches_bind "$pid" "$bind"; then
            log "Server sudah berjalan (pid $pid): $BASE_URL"
            return 0
        fi
        log "Server berjalan dengan bind lain; menghentikan sebelum pindah ke $bind..."
        stop_server
    fi

    ensure_runtime_dirs

    if port_in_use; then
        die "Port $APP_PORT sudah dipakai proses lain. Pilih --port lain."
    fi

    local cmd=(
        php
        -d display_errors=0
        -d log_errors=1
        -d "error_log=$APP_LOG"
        -d file_uploads=0
        -d max_file_uploads=0
        -d upload_max_filesize=0
        -S "$bind"
        -t "$ROOT_DIR/public"
        "$DEPLOY_DIR/dev-router.php"
    )

    if [[ "$FOREGROUND" -eq 1 ]]; then
        # Temp SQL is already applied; clear it before blocking so the EXIT trap
        # does not have to run while the server owns the terminal.
        cleanup
        TMP_SQL_DIR=''

        log "Menjalankan PHP built-in server di $bind (foreground, Ctrl-C untuk berhenti)..."
        "${cmd[@]}" >>"$SERVER_LOG" 2>&1 &
        pid=$!
        write_pid_file "$pid"

        if ! wait_for_server "$pid"; then
            warn "Server gagal lulus health check. 40 baris terakhir $SERVER_LOG:"
            tail -n 40 "$SERVER_LOG" >&2 2>/dev/null || true
            stop_server >/dev/null 2>&1 || true
            die "PHP server tidak siap. Periksa log di $SERVER_LOG."
        fi

        log "Server siap: $BASE_URL"
        trap 'kill -TERM "$pid" 2>/dev/null || true' INT TERM
        wait "$pid" || true
        trap - INT TERM
        rm -f "$PID_FILE"
        log 'Server foreground dihentikan.'
        return 0
    fi

    log "Menjalankan PHP built-in server di $bind..."
    nohup "${cmd[@]}" >>"$SERVER_LOG" 2>&1 &
    pid=$!
    write_pid_file "$pid"

    if ! wait_for_server "$pid"; then
        warn "Server gagal lulus health check. 40 baris terakhir $SERVER_LOG:"
        tail -n 40 "$SERVER_LOG" >&2 2>/dev/null || true
        stop_server >/dev/null 2>&1 || true
        die "PHP server tidak siap. Periksa log di $SERVER_LOG."
    fi

    log "Server siap: $BASE_URL"
}

stop_server() {
    local pid
    if ! pid=$(server_pid); then
        rm -f "$PID_FILE"
        log 'Server tidak berjalan.'
        return 0
    fi

    log "Menghentikan server (pid $pid)..."
    kill -TERM "$pid" 2>/dev/null || true

    local attempt
    for attempt in $(seq 1 50); do
        kill -0 "$pid" 2>/dev/null || break
        sleep 0.1
    done

    if kill -0 "$pid" 2>/dev/null; then
        kill -KILL "$pid" 2>/dev/null || true
    fi

    rm -f "$PID_FILE"
    log 'Server dihentikan.'
}

confirm_clean() {
    if [[ "$ASSUME_YES" -eq 1 ]]; then
        return 0
    fi

    [[ -t 0 ]] \
        || die "Clean butuh konfirmasi. Jalankan dengan --yes untuk mode non-interaktif."

    printf 'Hapus database %s, role ag_*, config, state, sesi, dan log? [y/N] ' "$DB_NAME"
    local answer
    read -r answer
    [[ "$answer" =~ ^[yY]([eE][sS])?$ ]] || die 'Dibatalkan.'
}

clean_all() {
    require_cmd psql
    confirm_clean

    admin_init
    admin_check \
        || die 'Tidak dapat terhubung ke PostgreSQL admin. Tidak ada database, role, config, atau state yang dihapus. Set PG_ADMIN_URL/PG_ADMIN_PASSWORD lalu ulangi.'

    local db_present=0 marker='' role_total=0
    if db_exists; then
        db_present=1
        marker=$(db_marker)
    fi
    role_total=$(roles_count)

    # Preflight ownership before deleting anything, so a refusal cannot leave a
    # half-cleaned deployment behind.
    if [[ "$db_present" -eq 1 || "$role_total" != '0' ]]; then
        if [[ "$marker" != "$MARKER_PREFIX"* && "$FORCE" -ne 1 ]]; then
            die "Database/role bukan milik quick-deploy (marker: ${marker:-tidak ada}). Tidak ada yang dihapus. Gunakan --force jika yakin."
        fi
    fi

    stop_server

    if [[ "$db_present" -eq 1 ]]; then
        log "Menghapus database $DB_NAME..."
        drop_database || die "Gagal menghapus database $DB_NAME."
    fi

    if [[ "$role_total" != '0' ]]; then
        log 'Menghapus role ag_*...'
        drop_roles || die 'Gagal menghapus role ag_*.'
    fi

    log 'Menghapus config, state, sesi, dan log quick-deploy...'
    rm -f "$CONFIG_FILE"
    rm -rf "$RUNTIME_DIR"
    rm -rf "$SESSIONS_DIR" "$LOGS_DIR"
    mkdir -p "$SESSIONS_DIR" "$LOGS_DIR"
    chmod 700 "$SESSIONS_DIR" 2>/dev/null || true
    chmod 750 "$LOGS_DIR" 2>/dev/null || true

    log 'Clean selesai: semua state quick-deploy direset.'
}

cmd_up() {
    require_dependencies
    ensure_runtime_dirs
    deploy_db
    ensure_config
    write_state

    if [[ "$NO_START" -eq 1 ]]; then
        log 'Deploy selesai tanpa menjalankan server (--no-start).'
        return 0
    fi

    start_server
}

cmd_stop() {
    if [[ "$CLEAN" -eq 1 ]]; then
        clean_all
    else
        stop_server
    fi
}

cmd_status() {
    printf 'root         : %s\n' "$ROOT_DIR"
    printf 'url          : %s\n' "$BASE_URL"

    local pid
    if pid=$(server_pid); then
        printf 'server       : berjalan (pid %s)\n' "$pid"
    else
        printf 'server       : berhenti\n'
    fi

    printf 'database     : %s @ %s:%s\n' "$DB_NAME" "$DB_HOST" "$DB_PORT"

    admin_init
    if admin_check; then
        if db_exists; then
            local marker
            marker=$(db_marker)
            printf 'database ada : ya (%s)\n' "${marker:-tanpa marker quick-deploy}"
            printf 'role ag_*    : %s/%s\n' "$(roles_count)" "${#DB_ROLES[@]}"
        else
            printf 'database ada : tidak\n'
        fi
    else
        printf 'database ada : tidak dapat diperiksa (admin DB tidak terhubung)\n'
    fi

    if [[ -f "$CONFIG_FILE" ]]; then
        printf 'config       : ada (mode %s)\n' "$(stat -c '%a' "$CONFIG_FILE" 2>/dev/null || echo '?')"
    else
        printf 'config       : tidak ada\n'
    fi

    if [[ -f "$CRED_FILE" ]]; then
        printf 'credentials  : %s\n' "$CRED_FILE"
    else
        printf 'credentials  : tidak ada\n'
    fi
}

cmd_logs() {
    local files=()
    [[ -f "$APP_LOG" ]] && files+=("$APP_LOG")
    [[ -f "$SERVER_LOG" ]] && files+=("$SERVER_LOG")

    if [[ "${#files[@]}" -eq 0 ]]; then
        warn 'Belum ada file log.'
        return 0
    fi

    if [[ "$FOLLOW" -eq 1 ]]; then
        tail -n 100 -f "${files[@]}"
    else
        tail -n 100 "${files[@]}"
    fi
}

cmd_credentials() {
    [[ -f "$CRED_FILE" ]] || die "Belum ada credentials. Jalankan 'up' terlebih dahulu."
    cat "$CRED_FILE"
}

main() {
    declare -gA ENV_OVERRIDES=()
    capture_environment
    set_defaults
    load_state
    apply_environment

    parse_args "$@"
    validate_settings

    case "$COMMAND" in
        up)          cmd_up ;;
        stop)        cmd_stop ;;
        clean)       clean_all ;;
        reset)       clean_all; cmd_up ;;
        status)      cmd_status ;;
        logs)        cmd_logs ;;
        credentials) cmd_credentials ;;
        *)           die "Perintah tidak dikenal: $COMMAND" ;;
    esac
}

main "$@"
