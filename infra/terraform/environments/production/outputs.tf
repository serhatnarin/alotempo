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

output "tunnel_id" {
  description = "Cloudflare Tunnel ID."
  value       = module.edge.tunnel_id
}

output "tunnel_token_parameter_name" {
  description = "SSM parameter holding the tunnel token."
  value       = module.edge.tunnel_token_parameter_name
}

output "tunnel_token_kms_key_alias" {
  description = "KMS alias for the tunnel token parameter."
  value       = module.edge.tunnel_token_kms_key_alias
}

output "public_hostname" {
  description = "Public hostname."
  value       = module.edge.hostname
}

output "account_id" {
  description = "AWS account of this environment."
  value       = local.account_id
}

output "cloudflare_account_id" {
  description = "Cloudflare account holding the tunnel."
  value       = var.cloudflare_account_id
}

output "release" {
  description = "Release pipeline facts CI needs to hand over a bundle."
  value = {
    bucket        = module.release_pipeline.bucket_name
    bundle_key    = module.release_pipeline.bundle_key
    pipeline_name = module.release_pipeline.pipeline_name
  }
}
