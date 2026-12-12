# --- GuardDuty: threat detection, administered from the security account ---
resource "aws_guardduty_detector" "admin" {
  provider                     = aws.security
  enable                       = true
  finding_publishing_frequency = "FIFTEEN_MINUTES"
}

# Existing alotempo accounts are added explicitly below, so the management
# account and existing SellTickets workloads are untouched. Any account that
# joins the organization later gets threat detection from its first day.
resource "aws_guardduty_organization_configuration" "this" {
  provider                         = aws.security
  detector_id                      = aws_guardduty_detector.admin.id
  auto_enable_organization_members = "NEW"
  depends_on                       = [aws_guardduty_organization_admin_account.this]
}

# Organization members are associated by CreateMembers alone; AWS rejects
# invitations for them. The provider reports an enabled member as
# invite = true and would disassociate it to reconcile invite = false, and
# a replacement reuses the stored invite value, so invite is set for the
# first creation only and ignored afterwards. The members were associated
# by earlier applies and are adopted here by import.
resource "aws_guardduty_member" "alotempo" {
  provider                   = aws.security
  for_each                   = local.guardduty_member_ids
  detector_id                = aws_guardduty_detector.admin.id
  account_id                 = each.value
  email                      = local.account_emails[each.value]
  disable_email_notification = true
  invite                     = false
  depends_on                 = [aws_guardduty_organization_configuration.this]

  lifecycle {
    ignore_changes = [email, invite, disable_email_notification]
  }
}

import {
  for_each = local.guardduty_member_ids
  to       = aws_guardduty_member.alotempo[each.key]
  id       = "${aws_guardduty_detector.admin.id}:${each.value}"
}

removed {
  from = aws_guardduty_member.this
  lifecycle {
    destroy = false
  }
}

removed {
  from = terraform_data.guardduty_membership
  lifecycle {
    destroy = false
  }
}

resource "aws_guardduty_detector_feature" "admin" {
  provider    = aws.security
  for_each    = var.guardduty_features
  detector_id = aws_guardduty_detector.admin.id
  name        = each.key
  status      = "ENABLED"

  dynamic "additional_configuration" {
    for_each = each.value
    content {
      name   = additional_configuration.value.name
      status = additional_configuration.value.enabled ? "ENABLED" : "DISABLED"
    }
  }
}

resource "aws_guardduty_organization_configuration_feature" "this" {
  provider    = aws.security
  for_each    = var.guardduty_features
  detector_id = aws_guardduty_detector.admin.id
  name        = each.key
  auto_enable = "NEW"

  dynamic "additional_configuration" {
    for_each = flatten([
      for n in var.guardduty_organization_additional_configuration_order : [for c in each.value : c if c.name == n]
    ])
    content {
      name        = additional_configuration.value.name
      auto_enable = additional_configuration.value.enabled ? "NEW" : "NONE"
    }
  }

  depends_on = [aws_guardduty_organization_configuration.this, aws_organizations_aws_service_access.this]
}

locals {
  guardduty_member_features = merge([
    for account, id in local.guardduty_member_ids : {
      for feature, extras in var.guardduty_features : "${account}/${feature}" => {
        account_id = id
        feature    = feature
        extras     = extras
      }
    }
  ]...)
}

resource "aws_guardduty_member_detector_feature" "this" {
  provider    = aws.security
  for_each    = local.guardduty_member_features
  detector_id = aws_guardduty_detector.admin.id
  account_id  = each.value.account_id
  name        = each.value.feature
  status      = "ENABLED"

  dynamic "additional_configuration" {
    for_each = each.value.extras
    content {
      name   = additional_configuration.value.name
      status = additional_configuration.value.enabled ? "ENABLED" : "DISABLED"
    }
  }

  depends_on = [aws_guardduty_member.alotempo, aws_organizations_aws_service_access.this]
}
