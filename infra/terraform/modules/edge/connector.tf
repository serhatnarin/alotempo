# Foundations for the cloudflared connector service: identity, logs and the
# platform facts. The ECS service and its security group are customer-facing
# and live in the workloads stack, which production applies only after the
# owner's approval (ADR-0030); it finds these resources through the
# platform parameters at the end of this file.

data "aws_iam_policy" "boundary" {
  name        = "alotempo-workload-boundary"
  path_prefix = "/alotempo/"
}

resource "aws_cloudwatch_log_group" "connector" {
  name              = local.log_group
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.edge.arn
}

# --- Execution role: pull the image, read the token, write logs ---------------
data "aws_iam_policy_document" "ecs_tasks_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["ecs-tasks.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [data.aws_caller_identity.current.account_id]
    }
  }
}

data "aws_iam_policy_document" "connector_execution" {
  statement {
    sid       = "PullTheConnectorImage"
    actions   = ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"]
    resources = ["arn:${data.aws_partition.current.partition}:ecr:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:repository/alotempo/cloudflared"]
  }

  # GuardDuty Runtime Monitoring (ADR-0026) adds its agent to every task;
  # without this pull the agent never starts and the task runs unwatched.
  statement {
    sid       = "PullTheGuardDutyAgent"
    actions   = ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"]
    resources = ["arn:${data.aws_partition.current.partition}:ecr:${data.aws_region.current.region}:${var.guardduty_agent_registries[data.aws_region.current.region]}:repository/aws-guardduty-agent-fargate"]
  }

  statement {
    sid       = "RegistrySignIn"
    actions   = ["ecr:GetAuthorizationToken"]
    resources = ["*"]
  }

  statement {
    sid       = "ReadTheTunnelToken"
    actions   = ["ssm:GetParameters"]
    resources = ["arn:${data.aws_partition.current.partition}:ssm:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:parameter/alotempo/${var.name}/cloudflared/tunnel-token"]
  }

  statement {
    sid       = "DecryptTheTunnelToken"
    actions   = ["kms:Decrypt"]
    resources = [aws_kms_key.edge.arn]
  }

  statement {
    sid       = "WriteConnectorLogs"
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents"]
    resources = ["${aws_cloudwatch_log_group.connector.arn}:*"]
  }
}

resource "aws_iam_role" "connector_execution" {
  name                 = "${local.identifier}-cloudflared-execution"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.ecs_tasks_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "connector_execution" {
  name   = "start-cloudflared"
  role   = aws_iam_role.connector_execution.id
  policy = data.aws_iam_policy_document.connector_execution.json
}

# --- Platform parameters read by the workloads stack ---------------------------
locals {
  platform_parameters = {
    "cluster-name"                   = var.cluster_name
    "app-subnet-ids"                 = join(",", var.app_subnet_ids)
    "vpc-id"                         = var.vpc_id
    "cloudflared/execution-role-arn" = aws_iam_role.connector_execution.arn
    "cloudflared/log-group-name"     = aws_cloudwatch_log_group.connector.name
    "cloudflared/tunnel-token-param" = "arn:${data.aws_partition.current.partition}:ssm:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:parameter/alotempo/${var.name}/cloudflared/tunnel-token"
    "cloudflared/image-repository"   = "${data.aws_caller_identity.current.account_id}.dkr.ecr.${data.aws_region.current.region}.amazonaws.com/alotempo/cloudflared"
  }
}

resource "aws_ssm_parameter" "platform" {
  for_each    = local.platform_parameters
  name        = "/alotempo/${var.name}/platform/${each.key}"
  description = "Platform fact for the alotempo workloads stack (ADR-0030)."
  type        = "SecureString"
  key_id      = aws_kms_key.edge.arn
  value       = each.value
}
