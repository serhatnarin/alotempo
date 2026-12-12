# AWS Config in every alotempo account, delivering to the log-archive
# account. Security Hub controls evaluate these recordings.
module "config_security" {
  source         = "../modules/config-recorder"
  providers      = { aws = aws.security }
  bucket_name    = module.log_archive.config_bucket_name
  kms_key_arn    = module.log_archive.kms_key_arn
  retention_days = var.audit_retention_days
}

module "config_log_archive" {
  source         = "../modules/config-recorder"
  providers      = { aws = aws.log_archive }
  bucket_name    = module.log_archive.config_bucket_name
  kms_key_arn    = module.log_archive.kms_key_arn
  retention_days = var.audit_retention_days
}

module "config_staging" {
  source         = "../modules/config-recorder"
  providers      = { aws = aws.staging }
  bucket_name    = module.log_archive.config_bucket_name
  kms_key_arn    = module.log_archive.kms_key_arn
  retention_days = var.audit_retention_days
}

module "config_production" {
  source         = "../modules/config-recorder"
  providers      = { aws = aws.production }
  bucket_name    = module.log_archive.config_bucket_name
  kms_key_arn    = module.log_archive.kms_key_arn
  retention_days = var.audit_retention_days
}
