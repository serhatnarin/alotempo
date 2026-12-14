output "primary_endpoint" {
  description = "Valkey primary endpoint (TLS required); null while the environment hibernates."
  value       = one(aws_elasticache_replication_group.this[*].primary_endpoint_address)
}

output "app_user_name" {
  description = "Valkey user for application workloads (IAM authentication)."
  value       = aws_elasticache_user.app.user_name
}

output "app_connect_resource_arns" {
  description = "Resources a workload role needs elasticache:Connect on."
  value       = concat(aws_elasticache_replication_group.this[*].arn, [aws_elasticache_user.app.arn])
}

output "kms_key_arn" {
  description = "Cache KMS key ARN."
  value       = aws_kms_key.cache.arn
}

output "security_group_id" {
  description = "Cache security group ID."
  value       = aws_security_group.cache.id
}
