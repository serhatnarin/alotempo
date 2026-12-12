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

resource "aws_guardduty_member" "this" {
  provider                   = aws.security
  for_each                   = local.guardduty_member_ids
  detector_id                = aws_guardduty_detector.admin.id
  account_id                 = each.value
  email                      = local.account_emails[each.value]
  disable_email_notification = true
  depends_on                 = [aws_guardduty_organization_configuration.this]

  lifecycle {
    ignore_changes = [email]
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
      name   = additional_configuration.value
      status = "ENABLED"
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
    for_each = each.value
    content {
      name        = additional_configuration.value
      auto_enable = "NEW"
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
      name   = additional_configuration.value
      status = "ENABLED"
    }
  }

  depends_on = [aws_guardduty_member.this, aws_organizations_aws_service_access.this]
}
