# The Organization itself was created in the console on 2026-12-12
# (o-1i50ahzuh6). It is read here, never managed, so Terraform can never
# delete it or change settings that affect other SellTickets workloads.
data "aws_organizations_organization" "this" {}

locals {
  root_id = data.aws_organizations_organization.this.roots[0].id
}

# --- Organizational units -------------------------------------------------
resource "aws_organizations_organizational_unit" "alotempo" {
  name      = "alotempo"
  parent_id = local.root_id
}

resource "aws_organizations_organizational_unit" "security" {
  name      = "security"
  parent_id = aws_organizations_organizational_unit.alotempo.id
}

resource "aws_organizations_organizational_unit" "workloads" {
  name      = "workloads"
  parent_id = aws_organizations_organizational_unit.alotempo.id
}

resource "aws_organizations_organizational_unit" "staging" {
  name      = "staging"
  parent_id = aws_organizations_organizational_unit.workloads.id
}

resource "aws_organizations_organizational_unit" "production" {
  name      = "production"
  parent_id = aws_organizations_organizational_unit.workloads.id
}

locals {
  ou_ids = {
    security   = aws_organizations_organizational_unit.security.id
    staging    = aws_organizations_organizational_unit.staging.id
    production = aws_organizations_organizational_unit.production.id
  }
}

# --- Member accounts ------------------------------------------------------
resource "aws_organizations_account" "member" {
  for_each = var.member_accounts

  name      = "alotempo-${each.key}"
  email     = "${var.account_email_local_part}+aws-alotempo-${each.key}@${var.account_email_domain}"
  parent_id = local.ou_ids[each.value.ou]
  role_name = var.member_bootstrap_role_name

  iam_user_access_to_billing = "DENY"
  close_on_deletion          = false

  lifecycle {
    # Closing an AWS account is irreversible after 90 days; it is never
    # done by an ordinary apply. role_name and e-mail are only read at
    # creation time by AWS.
    prevent_destroy = true
    ignore_changes  = [role_name, iam_user_access_to_billing]
  }
}
