#!/usr/bin/env bash
# ============================================================================
# VM4 — 60-restore-test.sh: pasang uji restore mingguan.
#
# Tanpa skrip:
#   install -m 0750 travel-restore-test.sh /usr/local/sbin/travel-restore-test.sh
#   tulis /etc/systemd/system/travel-restore-test.service dan .timer
#   systemctl daemon-reload
#   systemctl enable --now travel-restore-test.timer
#
# Timer hanya diaktifkan jika backup.env ada, AGE_IDENTITY bisa dibaca, dan
# private key age sudah dipasang.
# ============================================================================

set -Eeuo pipefail

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../lib/common.sh
. "${SCRIPT_DIR}/../lib/common.sh"

require_root
load_env_file "${ENV_FILE:-/etc/travel-app/vm4.env}"

install -m 0750 -o root -g root \
    "${SCRIPT_DIR}/travel-restore-test.sh" /usr/local/sbin/travel-restore-test.sh

cat > /etc/systemd/system/travel-restore-test.service <<EOF
[Unit]
Description=Uji restore backup travel app ke PostgreSQL lokal
After=network-online.target postgresql.service
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/travel-restore-test.sh
User=root
Group=root
PrivateTmp=true
NoNewPrivileges=true
ReadWritePaths=/run/lock
EOF

cat > /etc/systemd/system/travel-restore-test.timer <<'EOF'
[Unit]
Description=Uji restore mingguan

[Timer]
OnCalendar=Sun *-*-* 03:30:00
Persistent=true

[Install]
WantedBy=timers.target
EOF

systemctl daemon-reload

# Recipient dan private key harus sepasang. Kalau tidak, backup terenkripsi ke
# kunci lain dan uji restore selalu gagal walau timer menyala.
if [[ -f /etc/travel-app/backup.env && -r /etc/travel-app/age.key ]] \
    && command -v age-keygen >/dev/null 2>&1; then
    identity_pub=$(age-keygen -y /etc/travel-app/age.key 2>/dev/null || true)
    # shellcheck disable=SC1091
    configured_pub=$(set -a; . /etc/travel-app/backup.env; set +a; printf '%s' "${AGE_RECIPIENT:-}")
    if [[ -n ${identity_pub} && ${configured_pub} != "${identity_pub}" ]]; then
        warn "AGE_RECIPIENT di backup.env tidak cocok dengan /etc/travel-app/age.key"
        warn "perbaiki dengan: age-keygen -y /etc/travel-app/age.key"
    fi
fi

if [[ -f /etc/travel-app/backup.env ]] \
    && ! grep -q '__GANTI__' /etc/travel-app/backup.env \
    && [[ -r /etc/travel-app/age.key ]]; then
    systemctl enable --now travel-restore-test.timer
    systemctl list-timers travel-restore-test.timer --no-pager || true
else
    warn "backup.env/age.key belum siap; timer restore TIDAK diaktifkan"
    warn "setelah siap: systemctl enable --now travel-restore-test.timer"
fi

log "Uji restore terpasang. Lanjut 70-monitoring.sh."
