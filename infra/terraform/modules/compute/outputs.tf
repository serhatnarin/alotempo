output "cluster_name" {
  description = "ECS cluster name."
  value       = aws_ecs_cluster.this.name
}

output "cluster_arn" {
  description = "ECS cluster ARN."
  value       = aws_ecs_cluster.this.arn
}

output "exec_kms_key_arn" {
  description = "KMS key for ECS Exec sessions (task roles need kms:Decrypt on it)."
  value       = aws_kms_key.exec.arn
}
