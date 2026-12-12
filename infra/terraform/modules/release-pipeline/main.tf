# Production release pipeline (ADR-0030): a release bundle uploaded by CI is
# planned, approved by the owner (ADR-0023) and only the approved plan is
# applied to the production workloads stack.

data "aws_caller_identity" "current" {}
data "aws_region" "current" {}
data "aws_partition" "current" {}

locals {
  identifier    = "alotempo-${var.name}-release"
  account_id    = data.aws_caller_identity.current.account_id
  region        = data.aws_region.current.region
  partition     = data.aws_partition.current.partition
  account_root  = "arn:${local.partition}:iam::${local.account_id}:root"
  bucket_name   = "${local.identifier}-${local.account_id}-${local.region}"
  bundle_key    = "bundles/release.zip"
  pipeline_name = local.identifier
  log_group     = "/alotempo/${var.name}/release"
}

# --- Key for bundles, artefacts, plans, state, logs and notifications -------
resource "aws_kms_key" "release" {
  description             = "${local.identifier} bundles, artefacts, state, logs and notifications"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = local.account_root }
        Action    = "kms:*"
        Resource  = "*"
      },
      {
        Sid       = "CloudWatchLogsForReleaseLogsOnly"
        Effect    = "Allow"
        Principal = { Service = "logs.${local.region}.amazonaws.com" }
        Action    = ["kms:Encrypt", "kms:Decrypt", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
        Resource  = "*"
        Condition = {
          ArnLike = {
            "kms:EncryptionContext:aws:logs:arn" = "arn:${local.partition}:logs:${local.region}:${local.account_id}:log-group:${local.log_group}/*"
          }
        }
      },
      {
        # EventBridge delivers release-path alerts to the encrypted topic.
        Sid       = "EventBridgeToEncryptedTopic"
        Effect    = "Allow"
        Principal = { Service = "events.amazonaws.com" }
        Action    = ["kms:Decrypt", "kms:GenerateDataKey*"]
        Resource  = "*"
        Condition = { StringEquals = { "aws:SourceAccount" = local.account_id } }
      },
    ]
  })
}

resource "aws_kms_alias" "release" {
  name          = "alias/${local.identifier}"
  target_key_id = aws_kms_key.release.key_id
}

# --- Notifications ------------------------------------------------------------
resource "aws_sns_topic" "notices" {
  name              = local.identifier
  kms_master_key_id = aws_kms_key.release.arn
}

data "aws_iam_policy_document" "notices" {
  statement {
    sid       = "PipelineTamperingAlertsFromEventBridge"
    actions   = ["sns:Publish"]
    resources = [aws_sns_topic.notices.arn]
    principals {
      type        = "Service"
      identifiers = ["events.amazonaws.com"]
    }
    condition {
      test     = "ArnEquals"
      variable = "aws:SourceArn"
      values   = [aws_cloudwatch_event_rule.pipeline_changes.arn]
    }
  }

  statement {
    sid       = "OwnerAccountManagesTopic"
    actions   = ["sns:GetTopicAttributes", "sns:SetTopicAttributes", "sns:Subscribe", "sns:ListSubscriptionsByTopic", "sns:Publish"]
    resources = [aws_sns_topic.notices.arn]
    principals {
      type        = "AWS"
      identifiers = [local.account_root]
    }
  }
}

resource "aws_sns_topic_policy" "notices" {
  arn    = aws_sns_topic.notices.arn
  policy = data.aws_iam_policy_document.notices.json
}

resource "aws_sns_topic_subscription" "email" {
  for_each  = toset(var.notification_emails)
  topic_arn = aws_sns_topic.notices.arn
  protocol  = "email"
  endpoint  = each.value
}

resource "aws_cloudwatch_log_group" "plan" {
  name              = "${local.log_group}/plan"
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.release.arn
}

resource "aws_cloudwatch_log_group" "apply" {
  name              = "${local.log_group}/apply"
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.release.arn
}
