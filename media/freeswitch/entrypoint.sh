#!/bin/sh
# Renders validated runtime values into tmpfs and starts FreeSWITCH in the
# foreground. Its log passes through a redaction filter (rulebook 04: no
# phone numbers or SIP identities in logs). Fails closed.
set -eu

run=/run/freeswitch
umask 077
mkdir -p "$run/db" "$run/log" "$run/tmp" "$run/storage" "$run/cache" "$run/certs"

fail() { echo "freeswitch-entrypoint: $*" >&2; exit 64; }

octet='(25[0-5]|2[0-4][0-9]|1?[0-9]?[0-9])'
is_ipv4() { printf '%s' "$1" | grep -Eq "^($octet\\.){3}$octet\$"; }
is_cidr() { printf '%s' "$1" | grep -Eq "^($octet\\.){3}$octet/([0-9]|[12][0-9]|3[0-2])\$"; }
is_int() { printf '%s' "$1" | grep -Eq '^[1-9][0-9]{0,5}$'; }

acl_nodes() { # comma-separated CIDRs -> <node> elements
	nodes=""
	old_ifs=$IFS
	IFS=,
	for cidr in $1; do
		is_cidr "$cidr" || fail "$2 contains an invalid CIDR"
		nodes="$nodes<node type=\"allow\" cidr=\"$cidr\"/>"
	done
	IFS=$old_ifs
	[ -n "$nodes" ] || fail "$2 is required"
	printf '%s' "$nodes"
}

is_ipv4 "${PRIVATE_IP:-}" || fail "PRIVATE_IP must be an IPv4 address"
edge_nodes=$(acl_nodes "${EDGE_CIDRS:-}" EDGE_CIDRS)
# The node itself may use the event socket too (health check, drain).
call_control_nodes=$(acl_nodes "${CALL_CONTROL_CIDRS:-},$PRIVATE_IP/32" CALL_CONTROL_CIDRS)
printf '%s' "${CALL_CONTROL_ADDRESS:-}" | grep -Eq '^[a-z0-9.-]+:[0-9]{1,5}$' \
	|| fail "CALL_CONTROL_ADDRESS must be host:port"
printf '%s' "${EVENT_SOCKET_PASSWORD:-}" | grep -Eq '^[A-Za-z0-9]{32,128}$' \
	|| fail "EVENT_SOCKET_PASSWORD must be 32-128 letters and digits"
max_sessions=${MAX_SESSIONS:-500}
sessions_per_second=${SESSIONS_PER_SECOND:-30}
is_int "$max_sessions" || fail "MAX_SESSIONS must be a positive integer"
is_int "$sessions_per_second" || fail "SESSIONS_PER_SECOND must be a positive integer"
case "${FREESWITCH_LOG_LEVEL:-warning}" in
	err|warning|notice|info) log_level=${FREESWITCH_LOG_LEVEL:-warning} ;;
	*) fail "FREESWITCH_LOG_LEVEL must be err, warning, notice or info" ;;
esac

cat > "$run/vars.xml" <<VARS
<include>
  <X-PRE-PROCESS cmd="set" data="private_ip=$PRIVATE_IP"/>
  <X-PRE-PROCESS cmd="set" data="call_control_address=$CALL_CONTROL_ADDRESS"/>
  <X-PRE-PROCESS cmd="set" data="event_socket_password=$EVENT_SOCKET_PASSWORD"/>
  <X-PRE-PROCESS cmd="set" data="max_sessions=$max_sessions"/>
  <X-PRE-PROCESS cmd="set" data="sessions_per_second=$sessions_per_second"/>
  <X-PRE-PROCESS cmd="set" data="console_loglevel=$log_level"/>
</include>
VARS

cat > "$run/acl.conf.xml" <<ACL
<configuration name="acl.conf" description="Network lists">
  <network-lists>
    <list name="edges" default="deny">$edge_nodes</list>
    <list name="call-control" default="deny">$call_control_nodes</list>
  </network-lists>
</configuration>
ACL
printf '%s' "$EVENT_SOCKET_PASSWORD" > "$run/event-socket-password"
unset EVENT_SOCKET_PASSWORD

# FreeSWITCH stays PID 1 (signals, exit status); its console output goes
# through the redaction filter. The filter masks SIP user parts, the user
# part of channel names (sofia/<profile>/<user>@, where a leading + is
# URL-encoded as %2B), and digit runs of 7 to 15 (E.164 numbers) that stand
# alone.
mkfifo "$run/console"
sed -u -E \
	-e 's/(sips?:)[^@;>" ]+@/\1[redacted]@/g' \
	-e 's#(sofia/[A-Za-z0-9_-]+/)[^]@ /[]+@#\1[redacted]@#g' \
	-e 's/%2[Bb][0-9]{7,15}/[number]/g' \
	-e 's/(^|[^0-9A-Za-z.:-])\+?[0-9]{7,15}([^0-9A-Za-z.-]|$)/\1[number]\2/g' \
	-e 's/(^|[^0-9A-Za-z.:-])\+?[0-9]{7,15}([^0-9A-Za-z.-]|$)/\1[number]\2/g' \
	< "$run/console" &

# mod_console writes with stdio and never flushes; on a FIFO stdout is
# fully buffered, so log lines would sit in a 4 KiB buffer (and be lost
# on a crash). Line-buffer stdout and stderr; stdbuf execs, so FreeSWITCH
# keeps PID 1.
exec stdbuf -oL -eL /opt/freeswitch/bin/freeswitch -nonat -c \
	-conf /etc/freeswitch -log "$run/log" -db "$run/db" -run "$run" -temp "$run/tmp" \
	-storage "$run/storage" -cache "$run/cache" -certs "$run/certs" \
	-recordings /var/lib/freeswitch/recordings \
	< /dev/null > "$run/console" 2>&1
