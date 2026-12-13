# Customer-facing workloads of one environment (ADR-0030). Staging is
# applied by CI; production only by the release pipeline after the owner
# approves the plan. Platform facts come from the environment stack through
# SSM parameters, so this stack never reads another stack's state.

data "aws_region" "current" {}

locals {
  identifier = "alotempo-${var.name}"
  platform   = "/alotempo/${var.name}/platform"
}

data "aws_ssm_parameter" "platform" {
  for_each = toset([
    "cluster-name",
    "app-subnet-ids",
    "vpc-id",
    "cloudflared/execution-role-arn",
    "cloudflared/log-group-name",
    "cloudflared/tunnel-token-param",
    "cloudflared/image-repository",
    "web/execution-role-arn",
    "web/task-role-arn",
    "web/log-group-name",
    "web/app-key-param",
    "web/app-url",
    "web/image-repository",
    "migrate/execution-role-arn",
    "migrate/task-role-arn",
    "migrate/log-group-name",
    "database/host",
    "database/port",
    "database/master-secret-arn",
    "database/master-username",
    "database/admin-sign-in",
    "database/security-group-id",
    "service-connect/namespace-arn",
    "mail/from-address",
    "mail/configuration-set",
    "console/settings",
  ])
  name = "${local.platform}/${each.key}"
}

locals {
  p              = { for k, v in data.aws_ssm_parameter.platform : k => nonsensitive(v.value) }
  app_subnet_ids = split(",", local.p["app-subnet-ids"])
  console        = jsondecode(local.p["console/settings"])
}
