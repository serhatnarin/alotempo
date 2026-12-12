# --- Organization trail -----------------------------------------------------
# Owned and managed by the management account, as AWS designs organization
# trails. (A trail created by the delegated administrator cannot be read
# back by the Terraform AWS provider, issue hashicorp/terraform-provider-aws
# #51505.) The management CI role may manage only alotempo-named trails and
# can never delete or stop one (ADR-0026). Every account, every region,
# management events, validated log files, write-once storage in
# log-archive, and a copy in CloudWatch Logs for alarms and queries.
data "aws_partition" "current" {}

locals {
  partition           = data.aws_partition.current.partition
  trail_arn           = "arn:${local.partition}:cloudtrail:${var.home_region}:${local.management_account_id}:trail/${var.trail_name}"
  trail_log_group     = "/alotempo/organization/cloudtrail"
  management_iam_base = "arn:${local.partition}:iam::${local.management_account_id}"
}

resource "aws_kms_key" "trail" {
  description             = "alotempo organization trail copy in CloudWatch Logs and its notifications"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = "${local.management_iam_base}:root" }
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
            "kms:EncryptionContext:aws:logs:arn" = "arn:${local.partition}:logs:${var.home_region}:${local.management_account_id}:log-group:${local.trail_log_group}"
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

resource "aws_kms_alias" "trail" {
  name          = "alias/alotempo-organization-trail"
  target_key_id = aws_kms_key.trail.key_id
}

resource "aws_cloudwatch_log_group" "trail_copy" {
  name              = local.trail_log_group
  retention_in_days = 365
  kms_key_id        = aws_kms_key.trail.arn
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
    resources = ["${aws_cloudwatch_log_group.trail_copy.arn}:log-stream:*"]
  }
}

resource "aws_iam_role" "trail_copy" {
  name                 = "alotempo-organization-trail-to-logs"
  path                 = "/alotempo/"
  description          = "Lets the organization trail write its copy to CloudWatch Logs."
  assume_role_policy   = data.aws_iam_policy_document.trail_to_logs_trust.json
  permissions_boundary = "${local.management_iam_base}:policy/alotempo/alotempo-management-boundary"
}

resource "aws_iam_role_policy" "trail_copy" {
  name   = "write-trail-log-group"
  role   = aws_iam_role.trail_copy.id
  policy = data.aws_iam_policy_document.trail_to_logs.json
}

resource "aws_sns_topic" "trail_notices" {
  name              = "alotempo-organization-trail"
  kms_master_key_id = aws_kms_key.trail.arn
}

data "aws_iam_policy_document" "trail_topic" {
  statement {
    sid       = "OrganizationTrailPublishes"
    actions   = ["sns:Publish"]
    resources = [aws_sns_topic.trail_notices.arn]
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

resource "aws_sns_topic_policy" "trail_notices" {
  arn    = aws_sns_topic.trail_notices.arn
  policy = data.aws_iam_policy_document.trail_topic.json
}

resource "aws_cloudtrail" "this" {
  name                          = var.trail_name
  is_organization_trail         = true
  is_multi_region_trail         = true
  include_global_service_events = true
  enable_log_file_validation    = true
  s3_bucket_name                = module.log_archive.cloudtrail_bucket_name
  kms_key_id                    = module.log_archive.kms_key_arn
  cloud_watch_logs_group_arn    = "${aws_cloudwatch_log_group.trail_copy.arn}:*"
  cloud_watch_logs_role_arn     = aws_iam_role.trail_copy.arn
  sns_topic_name                = aws_sns_topic.trail_notices.name

  depends_on = [
    aws_iam_service_linked_role.cloudtrail,
    aws_iam_role_policy.trail_copy,
    aws_sns_topic_policy.trail_notices,
  ]
}

# The trail first created from the security account is the same trail (the
# management account owns it either way): keep it, and manage it from here.
removed {
  from = aws_cloudtrail.organization
  lifecycle {
    destroy = false
  }
}

import {
  to = aws_cloudtrail.this
  id = local.trail_arn
}
