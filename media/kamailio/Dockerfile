# syntax=docker/dockerfile:1
# alotempo SIP edge image (ADR-0041): Kamailio built from the upstream
# release tag, verified against its commit, on Debian trixie pinned by
# digest. Refresh versions through a reviewed commit, never floating tags.

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS build
ARG KAMAILIO_VERSION=6.1.6
ARG KAMAILIO_COMMIT=1f8fd8d192ec19b6bc43566a1dd48004b15b22ba
# Exactly the modules kamailio.cfg loads.
ARG KAMAILIO_MODULES="auth auth_ephemeral cfgutils corex counters ctl dialog dispatcher dmq dmq_usrloc htable ipops jsonrpcs kex maxfwd nathelper permissions pike pv registrar rr rtpengine sanity sdpops siputils sl textops textopsx tls tm tmx topoh usrloc websocket xhttp xhttp_prom xlog"
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        bison build-essential ca-certificates flex git libssl-dev libunistring-dev pkg-config \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /src
RUN git clone --depth 1 --branch "${KAMAILIO_VERSION}" https://github.com/kamailio/kamailio.git . \
    && test "$(git rev-parse HEAD)" = "${KAMAILIO_COMMIT}"
RUN make PREFIX=/opt/kamailio cfg include_modules="${KAMAILIO_MODULES}" \
    && make -j"$(nproc)" all \
    && make install \
    && mkdir /opt/modules \
    && for m in ${KAMAILIO_MODULES}; do cp "/opt/kamailio/lib64/kamailio/modules/${m}.so" /opt/modules/; done \
    && rm -rf /opt/kamailio/lib64/kamailio/modules /opt/kamailio/share /opt/kamailio/etc \
    && mv /opt/modules /opt/kamailio/lib64/kamailio/modules \
    && rm -f /opt/kamailio/sbin/kamctl /opt/kamailio/sbin/kamdbctl \
    && test -x /opt/kamailio/sbin/kamcmd

FROM debian:trixie-20261123-slim@sha256:8aa5a7bf5a1955bddbe7d74fcdd0b91ab30e74362a8b73af672b0481b35b44a0 AS runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libssl3t64 libunistring5 \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --no-create-home --uid 10001 --shell /usr/sbin/nologin kamailio
COPY --from=build /opt/kamailio /opt/kamailio
# Every module must resolve its libraries in this image.
RUN ! { ldd /opt/kamailio/sbin/kamailio /opt/kamailio/lib64/kamailio/modules/*.so | grep 'not found'; }
COPY kamailio.cfg tls.cfg /etc/kamailio/
COPY entrypoint.sh /usr/local/bin/kamailio-entrypoint
COPY drain.sh /usr/local/bin/kamailio-drain
ENV PATH=/opt/kamailio/sbin:${PATH}
# /run/kamailio is a tmpfs in the task definition; the root filesystem is
# read-only.
USER kamailio
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=3 \
    CMD ["kamcmd", "-s", "unix:/run/kamailio/kamailio_ctl", "core.uptime"]
ENTRYPOINT ["/usr/local/bin/kamailio-entrypoint"]
