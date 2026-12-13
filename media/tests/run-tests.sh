#!/bin/sh
# Runs an edge node as ECS does (host network, read-only root, tmpfs run
# directories, unprivileged users): rtpengine plus two Kamailio nodes that
# replicate registrations to each other, a stand-in media node played by the
# tests, and throwaway secrets; then a FreeSWITCH media node with the tests
# playing the edge and call control; then the same media node driven by the
# real call-control service against the migrated schema (end-to-end calls).
# Checks that no secret or test phone number reached a log.
# Usage: media/tests/run-tests.sh <kamailio-image> <rtpengine-image> <freeswitch-image> <call-control-image>
# The end-to-end calls need a migrated PostgreSQL on 127.0.0.1:5432 and
# E2E_DATABASE, E2E_OWNER_PASSWORD and E2E_CALL_CONTROL_PASSWORD.
set -eu

kamailio_image=$1
rtpengine_image=$2
freeswitch_image=$3
call_control_image=$4
: "${E2E_DATABASE:?}" "${E2E_OWNER_PASSWORD:?}" "${E2E_CALL_CONTROL_PASSWORD:?}"
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
containers="edge-rtpengine edge-kamailio-a edge-kamailio-b media-freeswitch call-control"
trap 'docker rm -f $containers >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

openssl req -x509 -newkey rsa:2048 -nodes -subj /CN=edge.test -days 1 \
	-keyout "$work/key.pem" -out "$work/cert.pem" 2>/dev/null
secret=$(openssl rand -hex 32)
previous=$(openssl rand -hex 32)
mask=$(openssl rand -hex 32)
event_socket_password=$(openssl rand -hex 24)
domain=sip.ci.alotempo.test
public_ip=203.0.113.10

docker run -d --name edge-rtpengine --network host --read-only \
	-e PRIVATE_IP=127.0.0.1 -e PUBLIC_IP="$public_ip" -e RTP_PORT_MIN=20000 -e RTP_PORT_MAX=20999 \
	"$rtpengine_image" >/dev/null

start_kamailio() { # name private-ip peer-ip
	docker run -d --name "$1" --network host --read-only \
		--tmpfs /run/kamailio:uid=10001,mode=0700 \
		-e PRIVATE_IP="$2" -e PUBLIC_IP="$public_ip" -e DMQ_PEER_IP="$3" -e SIP_DOMAIN="$domain" \
		-e SIP_EPHEMERAL_SECRET="$secret" -e SIP_EPHEMERAL_SECRET_PREVIOUS="$previous" \
		-e TOPOLOGY_MASK_KEY="$mask" \
		-e TLS_CERTIFICATE_PEM="$(cat "$work/cert.pem")" -e TLS_PRIVATE_KEY_PEM="$(cat "$work/key.pem")" \
		-e DISPATCHER_LIST='1 sip:127.0.0.3:5060;transport=tcp 0 0' \
		-e ADDRESS_LIST="$(printf '2 127.0.0.3 32 0 media\n3 %s 32 0 edge' "$3")" \
		-e KAMAILIO_SHM_MB=64 \
		"$kamailio_image" >/dev/null
}
start_kamailio edge-kamailio-a 127.0.0.1 127.0.0.2
start_kamailio edge-kamailio-b 127.0.0.2 127.0.0.1

for host in 127.0.0.1 127.0.0.2; do
	ready=no
	for _ in $(seq 1 30); do
		if curl -fsS "http://$host:9090/health" >/dev/null 2>&1; then ready=yes; break; fi
		sleep 1
	done
	[ "$ready" = yes ] || { docker logs edge-kamailio-a; exit 1; }
done

python3 -m venv "$work/venv"
"$work/venv/bin/pip" install --quiet --require-hashes -r "$here/requirements.txt"

status=0
export SIP_DOMAIN="$domain" SIP_EPHEMERAL_SECRET="$secret" SIP_EPHEMERAL_SECRET_PREVIOUS="$previous" \
	PUBLIC_IP="$public_ip" KAMCMD="docker exec edge-kamailio-a kamcmd -s unix:/run/kamailio/kamailio_ctl"
for suite in test_edge.py test_call_path.py test_rtpengine.py; do
	"$work/venv/bin/python" "$here/$suite" || status=1
done

# Media node: the edge stand-in above used 127.0.0.3, FreeSWITCH takes it now.
docker run -d --name media-freeswitch --network host --read-only \
	--tmpfs /run/freeswitch:uid=10003,mode=0700 \
	--tmpfs /var/lib/freeswitch/recordings:uid=10003,mode=0700 \
	-e PRIVATE_IP=127.0.0.3 -e EDGE_CIDRS=127.0.0.1/32,127.0.0.2/32 \
	-e CALL_CONTROL_CIDRS=127.0.0.1/32 -e CALL_CONTROL_ADDRESS=127.0.0.1:8084 \
	-e EVENT_SOCKET_PASSWORD="$event_socket_password" -e FREESWITCH_LOG_LEVEL=info \
	"$freeswitch_image" >/dev/null
healthy=no
for _ in $(seq 1 60); do
	if [ "$(docker inspect -f '{{.State.Health.Status}}' media-freeswitch)" = healthy ]; then healthy=yes; break; fi
	sleep 2
done
if [ "$healthy" = yes ]; then
	FREESWITCH_LOGS="docker logs media-freeswitch" "$work/venv/bin/python" "$here/test_media_node.py" || status=1
else
	echo "FreeSWITCH did not become healthy." >&2
	status=1
fi

# End-to-end calls: the real call-control service takes over the event
# socket address the media node test played. FreeSWITCH connects from
# 127.0.0.1 (loopback source selection) as well as its private address.
if [ "$healthy" = yes ]; then
	PGPASSWORD="$E2E_OWNER_PASSWORD" psql -h 127.0.0.1 -U alotempo_owner -d "$E2E_DATABASE" -q \
		-f "$here/call-control-seed.sql"
	docker run -d --name call-control --network host --read-only \
		-e LISTEN_ADDRESS=127.0.0.1:8084 -e OPS_ADDRESS=127.0.0.1:9184 \
		-e MEDIA_NODE_CIDRS=127.0.0.3/32,127.0.0.1/32 -e EDGE_SIP_PORT=5070 \
		-e DATABASE_HOST=127.0.0.1 -e DATABASE_NAME="$E2E_DATABASE" -e DATABASE_IAM_AUTH=false \
		-e DATABASE_SSLMODE=disable -e DATABASE_PASSWORD="$E2E_CALL_CONTROL_PASSWORD" \
		"$call_control_image" >/dev/null
	ready=no
	for _ in $(seq 1 30); do
		if curl -fsS http://127.0.0.1:9184/health >/dev/null 2>&1; then ready=yes; break; fi
		sleep 1
	done
	if [ "$ready" = yes ]; then
		PGPASSWORD="$E2E_OWNER_PASSWORD" EDGE_SIP_PORT=5070 \
			CALL_CONTROL_PSQL="psql -h 127.0.0.1 -U alotempo_owner -d $E2E_DATABASE -v ON_ERROR_STOP=1" \
			"$work/venv/bin/python" "$here/test_call_control.py" || status=1
	else
		echo "Call control did not become healthy." >&2
		status=1
	fi
fi

for c in $containers; do
	docker logs "$c" > "$work/$c.log" 2>&1
	if grep -q -e "$secret" -e "$previous" -e "$mask" -e "$event_socket_password" -e "$E2E_CALL_CONTROL_PASSWORD" "$work/$c.log"; then
		echo "A secret appeared in the $c log." >&2
		status=1
	fi
	# Test phone numbers (test_media_node.py, test_call_control.py) never
	# reach a log (rulebook 04).
	if grep -q -e 905551234567 -e 905321234567 -e 442071234567 -e 442079460000 "$work/$c.log"; then
		echo "A phone number appeared in the $c log." >&2
		status=1
	fi
	if [ "$status" -ne 0 ]; then
		echo "--- $c"; tail -40 "$work/$c.log"
	fi
done
exit "$status"
