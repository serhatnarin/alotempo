#!/bin/sh
# Starts rtpengine in the foreground with validated addresses. Fails closed.
#
#   internal  private address, plain RTP to the FreeSWITCH pool
#   external  same private address, advertised as the Elastic IP (AWS maps
#             it 1:1), towards carriers and browsers
set -eu

fail() { echo "rtpengine-entrypoint: $*" >&2; exit 64; }

is_ipv4() {
	printf '%s' "$1" | grep -Eq '^((25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])$'
}
is_int() { printf '%s' "$1" | grep -Eq '^[0-9]+$'; }

is_ipv4 "${PRIVATE_IP:-}" || fail "PRIVATE_IP must be an IPv4 address"
is_ipv4 "${PUBLIC_IP:-}" || fail "PUBLIC_IP must be an IPv4 address"
port_min=${RTP_PORT_MIN:-20000}
port_max=${RTP_PORT_MAX:-29999}
if ! is_int "$port_min" || ! is_int "$port_max" || [ "$port_min" -ge "$port_max" ]; then
	fail "RTP_PORT_MIN and RTP_PORT_MAX must be a port range"
fi

exec /opt/rtpengine/bin/rtpengine \
	--foreground --log-stderr --log-level="${RTPENGINE_LOG_LEVEL:-5}" \
	--table=-1 \
	--interface="internal/${PRIVATE_IP}" \
	--interface="external/${PRIVATE_IP}!${PUBLIC_IP}" \
	--listen-ng=127.0.0.1:2223 \
	--listen-http="${PRIVATE_IP}:9101" \
	--port-min="$port_min" --port-max="$port_max" \
	--tos=184 \
	--timeout=60 --silent-timeout=3600 --final-timeout=14400 \
	--delete-delay=30 \
	--dtls-cert-cipher=prime256v1 --dtls-signature=SHA-256
