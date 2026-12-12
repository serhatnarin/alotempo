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
  ])
  name = "${local.platform}/${each.key}"
}

locals {
  p              = { for k, v in data.aws_ssm_parameter.platform : k => nonsensitive(v.value) }
  app_subnet_ids = split(",", local.p["app-subnet-ids"])
}
