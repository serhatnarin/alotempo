#!/bin/sh
# Drains this media node before it is replaced (ADR-0041): refuses new
# inbound calls (edges and call control move them to the other nodes) and
# waits until the calls in progress have ended or the deadline passes.
# Usage: freeswitch-drain [max-seconds]   (default 3600)
set -eu

deadline=$(( $(date +%s) + ${1:-3600} ))
password=$(cat /run/freeswitch/event-socket-password)
cli() { /opt/freeswitch/bin/fs_cli -H "$PRIVATE_IP" -P 8021 -p "$password" -t 5000 -x "$1"; }

cli 'fsctl pause inbound' >/dev/null

while :; do
	active=$(cli 'show calls count' | sed -n 's/^\([0-9][0-9]*\) total\.$/\1/p')
	active=${active:-0}
	if [ "$active" -eq 0 ]; then
		echo "drained"
		exit 0
	fi
	if [ "$(date +%s)" -ge "$deadline" ]; then
		echo "deadline reached with $active active calls" >&2
		exit 75
	fi
	sleep 5
done
