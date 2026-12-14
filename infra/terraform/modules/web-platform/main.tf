# Foundations for the web application and its migration task (ADR-0036):
# identity, network policy, logs, the application key and the service
# namespace. The ECS services themselves are customer-facing and live in
# the workloads stack (production applies them only after the owner's
# approval, ADR-0030); they find these resources through the platform
# parameters at the end of this file.

data "aws_caller_identity" "current" {}
data "aws_partition" "current" {}
data "aws_region" "current" {}

data "aws_iam_policy" "boundary" {
  name        = "alotempo-workload-boundary"
  path_prefix = "/alotempo/"
}

locals {
  identifier   = "alotempo-${var.name}"
  account      = data.aws_caller_identity.current.account_id
  region       = data.aws_region.current.region
  partition    = data.aws_partition.current.partition
  web_logs     = "/alotempo/${var.name}/web"
  migrate_logs = "/alotempo/${var.name}/migrate"
  # Without a database (hibernation, ADR-0051) no role may connect to one.
  database_present = var.database != null
  db_user_arn      = local.database_present ? "arn:${local.partition}:rds-db:${local.region}:${local.account}:dbuser:${var.database.resource_id}" : null
  app_image_arn    = "arn:${local.partition}:ecr:${local.region}:${local.account}:repository/alotempo/app"
  # Fails the plan in a region whose GuardDuty agent registry is not listed.
  guardduty_agent_arn = "arn:${local.partition}:ecr:${local.region}:${var.guardduty_agent_registries[local.region]}:repository/aws-guardduty-agent-fargate"
}

# --- Encryption key for logs, the application key and platform facts --------
resource "aws_kms_key" "web" {
  description             = "${local.identifier} web application logs and secrets"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = "arn:${local.partition}:iam::${local.account}:root" }
        Action    = "kms:*"
        Resource  = "*"
      },
      {
        Sid       = "CloudWatchLogsForWebLogGroupsOnly"
        Effect    = "Allow"
        Principal = { Service = "logs.${local.region}.amazonaws.com" }
        Action    = ["kms:Encrypt", "kms:Decrypt", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
        Resource  = "*"
        Condition = {
          ArnLike = {
            "kms:EncryptionContext:aws:logs:arn" = [
              "arn:${local.partition}:logs:${local.region}:${local.account}:log-group:${local.web_logs}",
              "arn:${local.partition}:logs:${local.region}:${local.account}:log-group:${local.migrate_logs}",
            ]
          }
        }
      },
    ]
  })
}

resource "aws_kms_alias" "web" {
  name          = "alias/${local.identifier}-web"
  target_key_id = aws_kms_key.web.key_id
}

resource "aws_cloudwatch_log_group" "web" {
  name              = local.web_logs
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.web.arn
}

resource "aws_cloudwatch_log_group" "migrate" {
  name              = local.migrate_logs
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.web.arn
}

# --- Application key (Laravel APP_KEY) -----------------------------------------
# Generated ephemerally and written write-only, so it never enters Terraform
# state or plan output; stored like the tunnel token (ADR-0025) as a KMS
# encrypted parameter. Rotation is a deliberate version bump with the old
# key kept in APP_PREVIOUS_KEYS until sessions expire.
ephemeral "aws_secretsmanager_random_password" "app_key" {
  password_length     = 32
  exclude_punctuation = true
}

resource "aws_ssm_parameter" "app_key" {
  name             = "/alotempo/${var.name}/web/app-key"
  description      = "Laravel application key for ${local.identifier} (cookie and session encryption)."
  type             = "SecureString"
  key_id           = aws_kms_key.web.arn
  value_wo         = "base64:${base64encode(ephemeral.aws_secretsmanager_random_password.app_key.random_password)}"
  value_wo_version = 1
}

# --- Service Connect namespace ----------------------------------------------------
resource "aws_service_discovery_http_namespace" "this" {
  name        = local.identifier
  description = "ECS Service Connect namespace for ${local.identifier}"
}
