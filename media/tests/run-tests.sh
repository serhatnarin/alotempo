#!/bin/sh
# Runs an edge node as ECS does (host network, read-only root, tmpfs run
# directories, unprivileged users): rtpengine plus two Kamailio nodes that
# replicate registrations to each other, a stand-in media node played by the
# tests, and throwaway secrets. Then checks that no secret reached a log.
# Usage: media/tests/run-tests.sh <kamailio-image> <rtpengine-image>
set -eu

kamailio_image=$1
rtpengine_image=$2
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
containers="edge-rtpengine edge-kamailio-a edge-kamailio-b"
trap 'docker rm -f $containers >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

openssl req -x509 -newkey rsa:2048 -nodes -subj /CN=edge.test -days 1 \
	-keyout "$work/key.pem" -out "$work/cert.pem" 2>/dev/null
secret=$(openssl rand -hex 32)
previous=$(openssl rand -hex 32)
mask=$(openssl rand -hex 32)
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

for c in $containers; do
	docker logs "$c" > "$work/$c.log" 2>&1
	if grep -q -e "$secret" -e "$previous" -e "$mask" "$work/$c.log"; then
		echo "A secret appeared in the $c log." >&2
		status=1
	fi
	if [ "$status" -ne 0 ]; then
		echo "--- $c"; tail -40 "$work/$c.log"
	fi
done
exit "$status"
