module "security" {
  source       = "../modules/account-baseline"
  providers    = { aws = aws.security }
  account_name = "security"
  ci_role_arn  = var.ci_role_arn

  organization_read_access = true
  organization_id          = data.terraform_remote_state.organization.outputs.organization_id
}

module "log_archive" {
  source       = "../modules/account-baseline"
  providers    = { aws = aws.log_archive }
  account_name = "log-archive"
  ci_role_arn  = var.ci_role_arn
}

module "staging" {
  source       = "../modules/account-baseline"
  providers    = { aws = aws.staging }
  account_name = "staging"
  ci_role_arn  = var.ci_role_arn
}

module "production" {
  source       = "../modules/account-baseline"
  providers    = { aws = aws.production }
  account_name = "production"
  ci_role_arn  = var.ci_role_arn
}
