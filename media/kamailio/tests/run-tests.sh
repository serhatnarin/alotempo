#!/bin/sh
# Starts the SIP edge image the way ECS runs it (read-only root, tmpfs run
# directory, unprivileged user, host network) with throwaway test values,
# runs the behaviour tests, and checks that no secret reached the logs.
# Usage: media/kamailio/tests/run-tests.sh <image>
set -eu

image=$1
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'docker rm -f kamailio-test >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

openssl req -x509 -newkey rsa:2048 -nodes -subj /CN=edge.test -days 1 \
	-keyout "$work/key.pem" -out "$work/cert.pem" 2>/dev/null

secret=$(openssl rand -hex 32)
previous=$(openssl rand -hex 32)
mask=$(openssl rand -hex 32)
domain=sip.ci.alotempo.test

docker run -d --name kamailio-test --network host --read-only \
	--tmpfs /run/kamailio:uid=10001,mode=0700 \
	-e PRIVATE_IP=127.0.0.1 -e PUBLIC_IP=203.0.113.10 -e DMQ_PEER_IP=127.0.0.2 \
	-e SIP_DOMAIN="$domain" \
	-e SIP_EPHEMERAL_SECRET="$secret" -e SIP_EPHEMERAL_SECRET_PREVIOUS="$previous" \
	-e TOPOLOGY_MASK_KEY="$mask" \
	-e TLS_CERTIFICATE_PEM="$(cat "$work/cert.pem")" -e TLS_PRIVATE_KEY_PEM="$(cat "$work/key.pem")" \
	-e DISPATCHER_LIST='1 sip:127.0.0.3:5060;transport=tcp 0 0' \
	-e ADDRESS_LIST='2 127.0.0.3 32 0 media' \
	-e KAMAILIO_SHM_MB=64 \
	"$image" >/dev/null

for _ in $(seq 1 30); do
	if curl -fsS http://127.0.0.1:9090/health >/dev/null 2>&1; then break; fi
	sleep 1
done

python3 -m venv "$work/venv"
"$work/venv/bin/pip" install --quiet --require-hashes -r "$here/requirements.txt"

status=0
SIP_DOMAIN=$domain SIP_EPHEMERAL_SECRET=$secret SIP_EPHEMERAL_SECRET_PREVIOUS=$previous \
	KAMCMD="docker exec kamailio-test kamcmd -s unix:/run/kamailio/kamailio_ctl" \
	"$work/venv/bin/python" "$here/test_edge.py" || status=$?

docker logs kamailio-test > "$work/kamailio.log" 2>&1
if grep -q -e "$secret" -e "$previous" -e "$mask" "$work/kamailio.log"; then
	echo "A secret appeared in the Kamailio log." >&2
	status=1
fi
if [ "$status" -ne 0 ]; then
	tail -50 "$work/kamailio.log"
fi
exit "$status"
