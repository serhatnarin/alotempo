#!/bin/sh
# Renders validated runtime files into tmpfs and starts Kamailio in the
# foreground. Fails closed: any missing or malformed value stops the task.
set -eu

run=/run/kamailio
umask 077
mkdir -p "$run/tls"

fail() { echo "kamailio-entrypoint: $*" >&2; exit 64; }

is_ipv4() {
	printf '%s' "$1" | grep -Eq '^((25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])\.){3}(25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])$'
}

is_ipv4 "${PRIVATE_IP:-}" || fail "PRIVATE_IP must be an IPv4 address"
is_ipv4 "${PUBLIC_IP:-}" || fail "PUBLIC_IP must be an IPv4 address"
is_ipv4 "${DMQ_PEER_IP:-}" || fail "DMQ_PEER_IP must be an IPv4 address"
printf '%s' "${SIP_DOMAIN:-}" | grep -Eq '^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$' \
	|| fail "SIP_DOMAIN must be a lower-case host name"
long_enough() { [ "${#1}" -ge 32 ]; }
long_enough "${SIP_EPHEMERAL_SECRET:-}" || fail "SIP_EPHEMERAL_SECRET must be at least 32 characters"
long_enough "${SIP_EPHEMERAL_SECRET_PREVIOUS:-}" || fail "SIP_EPHEMERAL_SECRET_PREVIOUS must be at least 32 characters"
long_enough "${TOPOLOGY_MASK_KEY:-}" || fail "TOPOLOGY_MASK_KEY must be at least 32 characters"
[ -n "${TLS_CERTIFICATE_PEM:-}" ] || fail "TLS_CERTIFICATE_PEM is required"
[ -n "${TLS_PRIVATE_KEY_PEM:-}" ] || fail "TLS_PRIVATE_KEY_PEM is required"
[ -n "${DISPATCHER_LIST:-}" ] || fail "DISPATCHER_LIST is required"
[ -n "${ADDRESS_LIST:-}" ] || fail "ADDRESS_LIST is required"

cat > "$run/defs.cfg" <<DEFS
#!substdef "!PRIVATE_IP!${PRIVATE_IP}!g"
#!substdef "!PUBLIC_IP!${PUBLIC_IP}!g"
#!substdef "!DMQ_PEER_IP!${DMQ_PEER_IP}!g"
#!substdef "!SIP_DOMAIN!${SIP_DOMAIN}!g"
DEFS

printf '%s\n' "$TLS_CERTIFICATE_PEM" > "$run/tls/cert.pem"
printf '%s\n' "$TLS_PRIVATE_KEY_PEM" > "$run/tls/key.pem"
unset TLS_CERTIFICATE_PEM TLS_PRIVATE_KEY_PEM

# Routing data (carrier gateways, media nodes, carrier signalling ranges)
# comes from Terraform as plain text; the list formats are validated by
# Kamailio itself at load.
printf '%s\n' "$DISPATCHER_LIST" > "$run/dispatcher.list"
printf '%s\n' "$ADDRESS_LIST" > "$run/address.list"
unset DISPATCHER_LIST ADDRESS_LIST

/opt/kamailio/sbin/kamailio -c -f /etc/kamailio/kamailio.cfg >/dev/null 2>&1 \
	|| { /opt/kamailio/sbin/kamailio -c -f /etc/kamailio/kamailio.cfg; fail "configuration check failed"; }

exec /opt/kamailio/sbin/kamailio -DD -E -f /etc/kamailio/kamailio.cfg \
	-m "${KAMAILIO_SHM_MB:-512}" -M "${KAMAILIO_PKG_MB:-16}"
