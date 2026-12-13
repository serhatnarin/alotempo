#!/bin/bash
# Container health: the HTTP listener on the private address answers 200.
# Uses bash's /dev/tcp so the image needs no HTTP client.
set -euo pipefail
exec 3<>"/dev/tcp/${PRIVATE_IP}/9101"
printf 'GET /metrics HTTP/1.0\r\nHost: localhost\r\n\r\n' >&3
IFS= read -r status <&3
[[ $status == "HTTP/1."?" 200"* ]]
