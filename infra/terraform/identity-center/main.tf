# --- Delegation ----------------------------------------------------------------
# AWS recommends administering Identity Center from a delegated member account
# so day-to-day changes never need the management account. The management
# account keeps user creation (owner, console) and its own sign-in.
resource "aws_organizations_delegated_administrator" "sso" {
  account_id        = local.accounts["security"]
  service_principal = "sso.amazonaws.com"
}

data "aws_ssoadmin_instances" "this" {
  provider   = aws.security
  depends_on = [aws_organizations_delegated_administrator.sso]
}

locals {
  instance_arn      = one(data.aws_ssoadmin_instances.this.arns)
  identity_store_id = one(data.aws_ssoadmin_instances.this.identity_store_ids)
}

# --- Groups ----------------------------------------------------------------------
resource "aws_identitystore_group" "this" {
  provider          = aws.security
  for_each          = var.groups
  identity_store_id = local.identity_store_id
  display_name      = each.key
  description       = each.value.description
}

locals {
  memberships = merge([
    for group, ids in var.group_members : {
      for id in ids : "${group}/${id}" => { group = group, user_id = id }
    }
  ]...)
}

resource "aws_identitystore_group_membership" "this" {
  provider          = aws.security
  for_each          = local.memberships
  identity_store_id = local.identity_store_id
  group_id          = aws_identitystore_group.this[each.value.group].group_id
  member_id         = each.value.user_id
}

# --- Assignments -----------------------------------------------------------------
locals {
  permission_set_arns = {
    AlotempoOperator           = aws_ssoadmin_permission_set.operator.arn
    AlotempoViewOnly           = aws_ssoadmin_permission_set.view_only.arn
    AlotempoProductionApprover = aws_ssoadmin_permission_set.production_approver.arn
  }

  account_assignments = merge([
    for name, a in var.assignments : {
      for account in a.accounts : "${name}/${account}" => {
        group          = a.group
        permission_set = a.permission_set
        account_id     = local.accounts[account]
      }
    }
  ]...)
}

resource "aws_ssoadmin_account_assignment" "this" {
  provider           = aws.security
  for_each           = local.account_assignments
  instance_arn       = local.instance_arn
  permission_set_arn = local.permission_set_arns[each.value.permission_set]
  principal_type     = "GROUP"
  principal_id       = aws_identitystore_group.this[each.value.group].group_id
  target_type        = "AWS_ACCOUNT"
  target_id          = each.value.account_id
}
