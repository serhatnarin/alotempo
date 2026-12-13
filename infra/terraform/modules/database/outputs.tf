output "endpoint" {
  description = "PostgreSQL endpoint (host)."
  value       = aws_db_instance.this.address
}

output "port" {
  description = "PostgreSQL port."
  value       = aws_db_instance.this.port
}

output "master_username" {
  description = "Name of the RDS master user (no credential)."
  value       = aws_db_instance.this.username
}

output "master_user_secret_arn" {
  description = "Secrets Manager ARN of the RDS-managed master credentials (used only by migrations bootstrap)."
  value       = aws_db_instance.this.master_user_secret[0].secret_arn
}

output "kms_key_arn" {
  description = "Database KMS key ARN."
  value       = aws_kms_key.db.arn
}

output "security_group_id" {
  description = "Database security group ID."
  value       = aws_security_group.db.id
}

output "resource_id" {
  description = "DbiResourceId, used in rds-db:connect ARNs for IAM database authentication."
  value       = aws_db_instance.this.resource_id
}
