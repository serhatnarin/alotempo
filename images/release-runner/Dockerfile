# syntax=docker/dockerfile:1
# Release runner for the production release pipeline (ADR-0030): CodeBuild
# plans and applies the production workloads stack with exactly this
# Terraform. Every input is pinned: base image by digest, Terraform by the
# SHA-256 from HashiCorp's SHA256SUMS, whose signature was verified against
# HashiCorp's release key (C874 011F 0AB4 0511 0D02 1055 3436 5D94 72D7 468F).

FROM public.ecr.aws/docker/library/alpine:3.25.0@sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc AS terraform
ARG TERRAFORM_VERSION=1.17.3
ARG TERRAFORM_SHA256=c020da3e2b9e6ab1484119034bfe4233aa2b1669fc10e2455edded020ccd0510
RUN wget -q -O /tmp/terraform.zip \
      "https://releases.hashicorp.com/terraform/${TERRAFORM_VERSION}/terraform_${TERRAFORM_VERSION}_linux_amd64.zip" \
 && echo "${TERRAFORM_SHA256}  /tmp/terraform.zip" | sha256sum -c - \
 && unzip -q /tmp/terraform.zip -d /out terraform

FROM public.ecr.aws/docker/library/alpine:3.25.0@sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc
COPY --from=terraform /out/terraform /usr/local/bin/terraform
RUN apk add --no-cache aws-cli bash ca-certificates git jq \
 && terraform version \
 && adduser -D -u 10001 runner

ENV TF_IN_AUTOMATION=1 TF_INPUT=0 CHECKPOINT_DISABLE=1
# A short-lived CodeBuild job, not a service: there is nothing to probe.
HEALTHCHECK NONE
USER 10001
WORKDIR /home/runner
