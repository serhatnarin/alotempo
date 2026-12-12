module "security" {
  source              = "../modules/account-baseline"
  providers           = { aws = aws.security }
  account_name        = "security"
  github_oidc_subject = var.github_oidc_subject
}

module "log_archive" {
  source              = "../modules/account-baseline"
  providers           = { aws = aws.log_archive }
  account_name        = "log-archive"
  github_oidc_subject = var.github_oidc_subject
}

module "staging" {
  source              = "../modules/account-baseline"
  providers           = { aws = aws.staging }
  account_name        = "staging"
  github_oidc_subject = var.github_oidc_subject
}

module "production" {
  source              = "../modules/account-baseline"
  providers           = { aws = aws.production }
  account_name        = "production"
  github_oidc_subject = var.github_oidc_subject
}
