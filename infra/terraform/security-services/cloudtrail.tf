# --- Organization trail -----------------------------------------------------
# Created by the security account as CloudTrail delegated administrator; the
# management account owns it (AWS design). Every account, every region,
# management events, validated log files, write-once storage in log-archive,
# and a copy in CloudWatch Logs for alarms and queries.
data "aws_partition" "current" {}

locals {
  partition         = data.aws_partition.current.partition
  trail_arn         = "arn:${local.partition}:cloudtrail:${var.home_region}:${local.management_account_id}:trail/${var.trail_name}"
  trail_log_group   = "/alotempo/organization/cloudtrail"
  security_iam_base = "arn:${local.partition}:iam::${local.security_account_id}"
}

resource "aws_kms_key" "trail_signals" {
  provider                = aws.security
  description             = "alotempo organization trail copy in CloudWatch Logs and its notifications"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = "${local.security_iam_base}:root" }
        Action    = "kms:*"
        Resource  = "*"
      },
      {
        Sid       = "CloudWatchLogsForTheTrailLogGroupOnly"
        Effect    = "Allow"
        Principal = { Service = "logs.${var.home_region}.amazonaws.com" }
        Action    = ["kms:Encrypt", "kms:Decrypt", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
        Resource  = "*"
        Condition = {
          ArnEquals = {
            "kms:EncryptionContext:aws:logs:arn" = "arn:${local.partition}:logs:${var.home_region}:${local.security_account_id}:log-group:${local.trail_log_group}"
          }
        }
      },
      {
        Sid       = "OrganizationTrailPublishesNotifications"
        Effect    = "Allow"
        Principal = { Service = "cloudtrail.amazonaws.com" }
        Action    = ["kms:GenerateDataKey*", "kms:Decrypt"]
        Resource  = "*"
        Condition = { StringEquals = { "aws:SourceArn" = local.trail_arn } }
      },
    ]
  })
}

resource "aws_kms_alias" "trail_signals" {
  provider      = aws.security
  name          = "alias/alotempo-organization-trail"
  target_key_id = aws_kms_key.trail_signals.key_id
}

resource "aws_cloudwatch_log_group" "trail" {
  provider          = aws.security
  name              = local.trail_log_group
  retention_in_days = 365
  kms_key_id        = aws_kms_key.trail_signals.arn
}

data "aws_iam_policy_document" "trail_to_logs_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["cloudtrail.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceArn"
      values   = [local.trail_arn]
    }
  }
}

data "aws_iam_policy_document" "trail_to_logs" {
  statement {
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents"]
    resources = ["${aws_cloudwatch_log_group.trail.arn}:log-stream:*"]
  }
}

resource "aws_iam_role" "trail_to_logs" {
  provider             = aws.security
  name                 = "alotempo-organization-trail-to-logs"
  path                 = "/alotempo/"
  description          = "Lets the organization trail write its copy to CloudWatch Logs."
  assume_role_policy   = data.aws_iam_policy_document.trail_to_logs_trust.json
  permissions_boundary = "${local.security_iam_base}:policy/alotempo/alotempo-workload-boundary"
}

resource "aws_iam_role_policy" "trail_to_logs" {
  provider = aws.security
  name     = "write-trail-log-group"
  role     = aws_iam_role.trail_to_logs.id
  policy   = data.aws_iam_policy_document.trail_to_logs.json
}

resource "aws_sns_topic" "trail" {
  provider          = aws.security
  name              = "alotempo-organization-trail"
  kms_master_key_id = aws_kms_key.trail_signals.arn
}

data "aws_iam_policy_document" "trail_topic" {
  statement {
    sid       = "OrganizationTrailPublishes"
    actions   = ["sns:Publish"]
    resources = [aws_sns_topic.trail.arn]
    principals {
      type        = "Service"
      identifiers = ["cloudtrail.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceArn"
      values   = [local.trail_arn]
    }
  }
}

resource "aws_sns_topic_policy" "trail" {
  provider = aws.security
  arn      = aws_sns_topic.trail.arn
  policy   = data.aws_iam_policy_document.trail_topic.json
}

resource "aws_cloudtrail" "organization" {
  provider                      = aws.security
  name                          = var.trail_name
  is_organization_trail         = true
  is_multi_region_trail         = true
  include_global_service_events = true
  enable_log_file_validation    = true
  s3_bucket_name                = module.log_archive.cloudtrail_bucket_name
  kms_key_id                    = module.log_archive.kms_key_arn
  cloud_watch_logs_group_arn    = "${aws_cloudwatch_log_group.trail.arn}:*"
  cloud_watch_logs_role_arn     = aws_iam_role.trail_to_logs.arn
  sns_topic_name                = aws_sns_topic.trail.arn

  depends_on = [
    aws_organizations_delegated_administrator.this,
    aws_iam_service_linked_role.cloudtrail,
    aws_iam_role_policy.trail_to_logs,
    aws_sns_topic_policy.trail,
  ]
}
