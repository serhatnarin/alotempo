# --- Management account: trusted access and delegated administration -------
# The security account administers every security service for the
# organization, so day-to-day security work never needs the management
# account (ADR-0026).
data "aws_caller_identity" "management" {}
data "aws_organizations_organization" "this" {}

locals {
  management_account_id = data.aws_caller_identity.management.account_id
  security_account_id   = local.accounts["security"]
  account_emails        = { for a in data.aws_organizations_organization.this.accounts : a.id => a.email }

  # Accounts GuardDuty adds as members (the administrator is covered by its
  # own detector). The management account and other SellTickets workloads
  # are deliberately out of scope.
  guardduty_member_ids = { for k in ["log-archive", "staging", "production"] : k => local.accounts[k] }

  # Every alotempo account records its configuration (Security Hub needs it).
  config_account_ids = [for k in ["security", "log-archive", "staging", "production"] : local.accounts[k]]
}

# Services whose own delegation API does not enable trusted access
# (CloudTrail, GuardDuty Malware Protection and Access Analyzer refuse to
# work for the organization until it is enabled here).
resource "aws_organizations_aws_service_access" "this" {
  for_each = toset([
    "config.amazonaws.com",
    "config-multiaccountsetup.amazonaws.com",
    "access-analyzer.amazonaws.com",
    "cloudtrail.amazonaws.com",
    "malware-protection.guardduty.amazonaws.com",
  ])
  service_principal = each.value

  lifecycle {
    prevent_destroy = true
  }
}

resource "aws_organizations_delegated_administrator" "this" {
  for_each          = toset(["config.amazonaws.com", "access-analyzer.amazonaws.com", "cloudtrail.amazonaws.com"])
  account_id        = local.security_account_id
  service_principal = each.value
  depends_on        = [aws_organizations_aws_service_access.this]
}

resource "aws_guardduty_organization_admin_account" "this" {
  admin_account_id = local.security_account_id
  depends_on       = [aws_guardduty_detector.admin]
}

resource "aws_securityhub_organization_admin_account" "this" {
  admin_account_id = local.security_account_id
}

# CloudTrail is delegated through Organizations like Config and Access
# Analyzer. CloudTrail's own RegisterOrganizationDelegatedAdmin call is
# refused for the management CI role, whose Organizations permissions are
# limited to resources tagged project=alotempo (ADR-0020); the
# service-linked role that call would create is created explicitly below.
resource "aws_iam_service_linked_role" "cloudtrail" {
  provider         = aws.management_untagged
  aws_service_name = "cloudtrail.amazonaws.com"
}

# Access Analyzer needs its service-linked role in the management account
# before an organization analyzer can exist. Created through a provider
# without default tags: the management CI role may create service-linked
# roles but not tag IAM roles (ADR-0020).
resource "aws_iam_service_linked_role" "access_analyzer" {
  provider         = aws.management_untagged
  aws_service_name = "access-analyzer.amazonaws.com"
}
