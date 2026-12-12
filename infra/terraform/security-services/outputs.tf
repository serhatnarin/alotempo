output "security_account_id" {
  description = "Delegated administrator for GuardDuty, Security Hub, CloudTrail, Config and Access Analyzer."
  value       = local.security_account_id
}

output "guardduty_detector_id" {
  description = "GuardDuty administrator detector."
  value       = aws_guardduty_detector.admin.id
}

output "organization_trail_arn" {
  description = "Organization trail (owned by the management account)."
  value       = aws_cloudtrail.organization.arn
}

output "cloudtrail_bucket_name" {
  description = "Write-once bucket holding the organization trail."
  value       = module.log_archive.cloudtrail_bucket_name
}

output "config_bucket_name" {
  description = "Bucket holding AWS Config history for every alotempo account."
  value       = module.log_archive.config_bucket_name
}
