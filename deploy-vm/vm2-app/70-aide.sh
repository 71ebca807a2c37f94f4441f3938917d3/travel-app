#!/usr/bin/env bash
# ============================================================================
# VM2 — 70-aide.sh: deteksi perubahan file (AIDE), AppArmor, dan auditd.
#
# Manual:
#   apt-get install -y aide aide-common
#   aideinit -y -f
#   cp /var/lib/aide/aide.db.new /var/lib/aide/aide.db
#   tulis /etc/cron.daily/travel-aide-check
#   tulis /etc/audit/rules.d/50-travel.rules
#   augenrules --load && systemctl restart auditd
#
# aideinit bisa memakan beberapa menit pada disk lambat.
# ============================================================================

set -Eeuo pipefail

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../lib/common.sh
. "${SCRIPT_DIR}/../lib/common.sh"

require_root
load_env_file "${ENV_FILE:-/etc/travel-app/vm2.env}"

log "menyiapkan AIDE"
# Paket aide saja hanya memasang binary. Konfigurasi, database awal, dan
# aideinit ada di aide-common, yang tidak ikut terpasang dengan
# --no-install-recommends. Cek keduanya tanpa bergantung pada keberadaan
# aide.db, karena database sisa percobaan lama bisa menutupi paket yang hilang.
command -v aide >/dev/null 2>&1 \
    || die "paket aide belum terpasang; install aide + aide-common"
command -v aideinit >/dev/null 2>&1 \
    || die "aideinit tidak ditemukan; install paket aide-common (butuh liblockfile1 dan ucf)"
[[ -f /etc/aide/aide.conf ]] \
    || die "konfigurasi /etc/aide/aide.conf tidak ada; install paket aide-common"

if [[ ! -s /var/lib/aide/aide.db ]]; then
    aideinit -y -f || aideinit
    if [[ -f /var/lib/aide/aide.db.new ]]; then
        mv /var/lib/aide/aide.db.new /var/lib/aide/aide.db
    fi
fi

# aide --check memakai /etc/aide/aide.conf secara default; jalankan sekali
# supaya kegagalan konfigurasi terlihat di sini, bukan di cron besok.
aide --config /etc/aide/aide.conf --check >/dev/null 2>&1 \
    || warn "aide --check melaporkan perubahan/kegagalan; periksa manual setelah init"

cat > /etc/cron.daily/travel-aide-check <<'EOF'
#!/bin/sh
# Dikirim ke syslog lokal, lalu rsyslog meneruskan ke VM4.
/usr/bin/aide --check 2>&1 | logger -t travel-aide
EOF
chmod 0755 /etc/cron.daily/travel-aide-check

log "mengaktifkan AppArmor"
systemctl enable apparmor >/dev/null 2>&1 || true
systemctl start apparmor >/dev/null 2>&1 || true
aa-status || warn "AppArmor belum aktif; cek kernel/VM"

log "menulis aturan auditd untuk file aplikasi"
cat > /etc/audit/rules.d/50-travel.rules <<EOF
# Perubahan konfigurasi, kode, dan aset publik harus terlihat di audit log.
-w ${APP_ROOT}/config/config.php -p wa -k travel_config
-w ${APP_ROOT}/app -p wa -k travel_code
-w ${APP_ROOT}/public -p wa -k travel_public
EOF
systemctl enable auditd >/dev/null 2>&1 || true
systemctl restart auditd >/dev/null 2>&1 || true
augenrules --load || warn "augenrules --load gagal; periksa /etc/audit/rules.d"

log "AIDE/AppArmor/auditd selesai. VM2 siap menerima trafik dari VM1."
