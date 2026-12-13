# syntax=docker/dockerfile:1
# alotempo media relay image (ADR-0041): rtpengine built from the upstream
# release tag, verified against its commit, on Debian trixie pinned by
# digest. Userspace forwarding only (no kernel module on Bottlerocket) and
# no transcoding: FreeSWITCH owns codecs; rtpengine relays, converts
# WebRTC (ICE, DTLS-SRTP, rtcp-mux) and SDES-SRTP to plain RTP.

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS build
ARG RTPENGINE_VERSION=mr26.3.1.6
ARG RTPENGINE_COMMIT=cc316a53f14519d5b2b3c48be1175b9464df034d
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        build-essential ca-certificates git gperf pkg-config \
        libcap-dev libcurl4-openssl-dev libevent-dev libglib2.0-dev libhiredis-dev \
        libjson-glib-dev libjwt-dev libmariadb-dev libncurses-dev libopus-dev libpcap-dev \
        libpcre2-dev libssl-dev libwebsockets-dev zlib1g-dev \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /src
RUN git clone --depth 1 --branch "${RTPENGINE_VERSION}" https://github.com/sipwise/rtpengine.git . \
    && test "$(git rev-parse HEAD)" = "${RTPENGINE_COMMIT}"
RUN cd daemon \
    && with_transcoding=no make -j"$(nproc)" rtpengine \
    && install -D -m 0755 rtpengine /opt/rtpengine/bin/rtpengine \
    && ldd /opt/rtpengine/bin/rtpengine | awk '/=>/ {print $3}' | xargs -r realpath \
        | xargs -r dpkg -S | cut -d: -f1 | sort -u > /opt/rtpengine/runtime-packages \
    && cat /opt/rtpengine/runtime-packages

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS runtime
COPY --from=build /opt/rtpengine /opt/rtpengine
# Runtime libraries are exactly the packages the binary links against.
RUN apt-get update \
    && xargs -a /opt/rtpengine/runtime-packages apt-get install -y --no-install-recommends \
    && rm -rf /var/lib/apt/lists/* \
    && ! { ldd /opt/rtpengine/bin/rtpengine | grep 'not found'; } \
    && useradd --no-create-home --uid 10002 --shell /usr/sbin/nologin rtpengine
COPY entrypoint.sh /usr/local/bin/rtpengine-entrypoint
COPY healthcheck.sh /usr/local/bin/rtpengine-healthcheck
USER rtpengine
# The metrics endpoint answers only while the daemon's control loop runs.
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
    CMD ["/usr/local/bin/rtpengine-healthcheck"]
ENTRYPOINT ["/usr/local/bin/rtpengine-entrypoint"]
