#!/usr/bin/env bash
# Each invocation runs in its own loopback-only Linux network namespace.
set -euo pipefail
cd "$(dirname "$0")/../.."
profile=${1:?choose bounded or default}
case "$profile" in bounded|default) ;; *) exit 2 ;; esac
rounds=${2:-24}
period_ms=${3:-400}
pause_ms=${4:-6500}
: "${KING_MODULE:?set an absolute path to the benchmark module}"
: "${WS_MODULE:?set a path to the ws module}"
: "${IIBIN_MODULE:?set a path to the IIBIN module}"
unshare -Urn bash -eu -c '
    ip link set lo up
    if [[ $1 == bounded ]]; then
        sysctl -qw net.ipv4.tcp_wmem="4096 16384 32768" net.ipv4.tcp_rmem="4096 16384 32768"
    fi
    for slow in 0 1 1 0; do
        taskset -c "${CLIENT_CPUS:-2,4,6,12}" node tests/websocket/slow-readers.mjs 20000 "$slow" "$2" "$3" "$4"
    done
' _ "$profile" "$rounds" "$period_ms" "$pause_ms"
