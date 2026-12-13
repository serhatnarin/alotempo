#!/bin/sh
# Container health: the core answers over the event socket and the SIP
# profile towards the edges is running.
set -eu
password=$(cat /run/freeswitch/event-socket-password)
/opt/freeswitch/bin/fs_cli -H "$PRIVATE_IP" -P 8021 -p "$password" -t 3000 -x 'sofia status' \
	| grep -Eq '^[[:space:]]*edge[[:space:]]+profile[[:space:]].*RUNNING'
