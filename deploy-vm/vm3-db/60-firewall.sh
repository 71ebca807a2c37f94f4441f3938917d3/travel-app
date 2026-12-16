#!/usr/bin/env bash
# ============================================================================
# VM3 — 60-firewall.sh: PostgreSQL hanya dari VM2 dan VM4.
#
# Manual: set `SSH_PORT=6767`, lalu blok `ufw` di bawah.
# Jika terkunci dari SSH: masuk konsol VMware, `ufw disable`.
# ============================================================================

set -Eeuo pipefail

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../lib/common.sh
. "${SCRIPT_DIR}/../lib/common.sh"

require_root
load_env_file "${ENV_FILE:-/etc/travel-app/vm3.env}"
SSH_PORT=${SSH_PORT:-6767}

sed -i 's/^IPV6=.*/IPV6=no/' /etc/default/ufw

ufw --force reset >/dev/null
ufw default deny incoming
ufw default deny outgoing
ufw default deny routed

ufw allow from "${MGMT_IP}" to any port "${SSH_PORT}" proto tcp comment 'SSH dari VM4'
ufw allow from "${APP_IP}" to any port 6969 proto tcp comment 'PostgreSQL dari VM2'
ufw allow from "${MGMT_IP}" to any port 6969 proto tcp comment 'pg_dump/backup dari VM4'

ufw allow out to "${MGMT_IP}" port 514 proto tcp comment 'rsyslog ke VM4'
ufw allow out to "${MGMT_IP}" port 123 proto udp comment 'NTP ke VM4'

ufw --force enable
ufw status verbose

log "Firewall VM3 aktif. Lanjut 70-pgaudit.sh."
