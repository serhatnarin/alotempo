#!/bin/sh
# Drains this edge node before it is replaced (ADR-0041): new calls are
# refused with 503 (carriers fail over to the peer edge), the health check
# turns red so the load balancer stops sending new browser connections, and
# the script waits until active calls end or the deadline passes.
# Usage: kamailio-drain [max-seconds]   (default 3600)
set -eu

deadline=$(( $(date +%s) + ${1:-3600} ))
ctl="kamcmd -s unix:/run/kamailio/kamailio_ctl"

$ctl htable.seti node draining 1 >/dev/null

while :; do
	active=$($ctl stats.get_statistics dialog:active_dialogs | sed -n 's/.*= *\([0-9][0-9]*\).*/\1/p')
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
