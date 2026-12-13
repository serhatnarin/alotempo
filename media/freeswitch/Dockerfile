# syntax=docker/dockerfile:1
# alotempo media node image (ADR-0041): FreeSWITCH with sofia-sip and
# spandsp built from verified upstream release commits (FreeSWITCH's own
# Debian packages need a vendor account token), on Debian trixie pinned by
# digest. Only the modules in modules.conf are built.

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS build
ARG SOFIA_SIP_VERSION=v1.13.20
ARG SOFIA_SIP_COMMIT=32d723dd1877f00ac8fa119b2544a97c460593e2
ARG SPANDSP_VERSION=v3.1.2
ARG SPANDSP_COMMIT=8a1ca58291c9d8bd2f5adf1f86f1e2d56f7b3b0d
ARG FREESWITCH_VERSION=v1.11.5
ARG FREESWITCH_COMMIT=4bd5e8085484b876ef69813d75bc73bbebf660cb
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        autoconf automake build-essential ca-certificates git libtool libtool-bin pkg-config yasm \
        libcurl4-openssl-dev libedit-dev libjpeg-dev libldns-dev libminiupnpc-dev libnatpmp-dev \
        libopus-dev libpcre2-dev libsndfile1-dev libspeex-dev libspeexdsp-dev libsqlite3-dev \
        libsrtp2-dev libssl-dev libtiff-dev uuid-dev zlib1g-dev \
    && rm -rf /var/lib/apt/lists/*
COPY build.sh modules.conf /build/
RUN SOFIA_SIP_VERSION="${SOFIA_SIP_VERSION}" SOFIA_SIP_COMMIT="${SOFIA_SIP_COMMIT}" \
    SPANDSP_VERSION="${SPANDSP_VERSION}" SPANDSP_COMMIT="${SPANDSP_COMMIT}" \
    FREESWITCH_VERSION="${FREESWITCH_VERSION}" FREESWITCH_COMMIT="${FREESWITCH_COMMIT}" \
    /build/build.sh /src /opt/freeswitch /build/modules.conf \
    && find /opt/freeswitch -type f \( -perm -u+x -o -name '*.so*' \) -exec ldd {} + 2>/dev/null \
        | awk '/=>/ && $3 !~ /^\/opt\// {print $3}' | sort -u | xargs -r realpath \
        | xargs -r dpkg -S | cut -d: -f1 | sort -u > /opt/freeswitch/runtime-packages \
    && cat /opt/freeswitch/runtime-packages

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS runtime
COPY --from=build /opt/freeswitch /opt/freeswitch
RUN apt-get update \
    && xargs -a /opt/freeswitch/runtime-packages apt-get install -y --no-install-recommends \
    && rm -rf /var/lib/apt/lists/* \
    && ! { find /opt/freeswitch -type f \( -perm -u+x -o -name '*.so*' \) -exec ldd {} + 2>/dev/null | grep 'not found'; } \
    && useradd --no-create-home --uid 10003 --shell /usr/sbin/nologin freeswitch \
    && install -d -o freeswitch -g freeswitch -m 0700 /var/lib/freeswitch/recordings
COPY conf /etc/freeswitch
COPY entrypoint.sh /usr/local/bin/freeswitch-entrypoint
COPY drain.sh /usr/local/bin/freeswitch-drain
COPY healthcheck.sh /usr/local/bin/freeswitch-healthcheck
USER freeswitch
HEALTHCHECK --interval=10s --timeout=5s --start-period=20s --retries=3 \
    CMD ["/usr/local/bin/freeswitch-healthcheck"]
ENTRYPOINT ["/usr/local/bin/freeswitch-entrypoint"]
