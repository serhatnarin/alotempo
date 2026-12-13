# Media relay image (rtpengine)

rtpengine built from the upstream release tag (commit verified) on Debian trixie pinned by digest. Runs on the edge nodes next to Kamailio (ADR-0041), controlled by Kamailio over the NG protocol on `127.0.0.1:2223` (loopback only).

- Userspace forwarding (no kernel module on Bottlerocket) and no transcoding: FreeSWITCH owns codecs.
- Two logical interfaces on the node's private address: `internal` (plain RTP to the media pool) and `external` (advertised as the Elastic IP, towards carriers and browsers).
- Browsers: ICE, DTLS-SRTP (ECDSA P-256 certificate generated at start, SHA-256 fingerprint), rtcp-mux. Carriers: SDES-SRTP limited to `AES_CM_128_HMAC_SHA1_80` and `AES_256_CM_HMAC_SHA1_80` where the carrier requires SRTP.
- RTP ports `RTP_PORT_MIN`-`RTP_PORT_MAX` (default 20000-29999, the security-group range); DSCP EF on media packets.
- Prometheus metrics on `PRIVATE_IP:9101/metrics`.

Environment: `PRIVATE_IP`, `PUBLIC_IP` (validated), optional `RTP_PORT_MIN`, `RTP_PORT_MAX`, `RTPENGINE_LOG_LEVEL` (default 5, notice). Runs as uid 10002 with a read-only root filesystem.

Tests: `media/tests/run-tests.sh` (CI job `media-edge`).
