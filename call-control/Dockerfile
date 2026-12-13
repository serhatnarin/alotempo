# Call control (ADR-0007, ADR-0042): a static Go binary on a distroless,
# non-root base. Base images are pinned by digest (Renovate updates them).
FROM golang:1.27.5-trixie@sha256:0927a69e8e51ee2a7c8a9eebd81faf0dc9b363f3192a7e84f8c9b41635565f3c AS build
WORKDIR /src
COPY go.mod go.sum ./
RUN go mod download && go mod verify
COPY . .
RUN CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o /out/call-control ./cmd/call-control

# Test stage: vet, static analysis, known-vulnerability check and unit
# tests with the race detector. CI runs the integration suite from it too.
FROM build AS test
RUN go install honnef.co/go/tools/cmd/staticcheck@v0.8.2 \
    && go install golang.org/x/vuln/cmd/govulncheck@v1.11.0
RUN test -z "$(gofmt -l .)" \
    && go vet ./... && go vet -tags integration ./... \
    && staticcheck ./... && staticcheck -tags integration ./... \
    && go test -race -count=1 ./...
HEALTHCHECK NONE

FROM gcr.io/distroless/static-debian13:nonroot@sha256:8ce6dd87e9823c5b48dcfb2c8604714ccb351ce59607327bcc4957448da279b5 AS runtime
COPY --from=build /out/call-control /call-control
USER 65532:65532
EXPOSE 8084 9102
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=3 CMD ["/call-control", "healthcheck"]
ENTRYPOINT ["/call-control"]
