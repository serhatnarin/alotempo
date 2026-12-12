output "vpc_id" {
  description = "Environment VPC ID."
  value       = module.environment.vpc_id
}

output "subnet_ids" {
  description = "Subnet IDs by tier."
  value       = module.environment.subnet_ids
}

output "database" {
  description = "Database connection facts (no credentials)."
  value       = module.environment.database
}

output "cache" {
  description = "Cache connection facts (no credentials)."
  value       = module.environment.cache
}

output "image_repositories" {
  description = "Container image repository URLs."
  value       = module.environment.image_repositories
}

output "ecs_cluster_name" {
  description = "ECS cluster name."
  value       = module.environment.ecs_cluster_name
}
