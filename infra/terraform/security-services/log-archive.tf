module "log_archive" {
  source    = "../modules/log-archive"
  providers = { aws = aws.log_archive }

  organization_id           = data.aws_organizations_organization.this.id
  management_account_id     = local.management_account_id
  trail_name                = var.trail_name
  config_source_account_ids = local.config_account_ids
  investigator_account_id   = local.security_account_id
  retention_days            = var.audit_retention_days
}
