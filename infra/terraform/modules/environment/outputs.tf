output "vpc_id" {
  description = "Environment VPC ID."
  value       = module.network.vpc_id
}

output "subnet_ids" {
  description = "Subnet IDs by tier."
  value = {
    public = module.network.public_subnet_ids
    app    = module.network.app_subnet_ids
    data   = module.network.data_subnet_ids
  }
}


output "database" {
  description = "Database connection facts (no credentials); null while the environment hibernates (ADR-0051)."
  value = module.database.endpoint == null ? null : {
    endpoint          = module.database.endpoint
    port              = module.database.port
    master_username   = module.database.master_username
    master_secret_arn = module.database.master_user_secret_arn
    resource_id       = module.database.resource_id
    security_group_id = module.database.security_group_id
    kms_key_arn       = module.database.kms_key_arn
  }
}

output "cache" {
  description = "Cache connection facts (no credentials); null while the environment hibernates (ADR-0051)."
  value = module.cache.primary_endpoint == null ? null : {
    endpoint = module.cache.primary_endpoint
    app_user = module.cache.app_user_name
  }
}

output "image_repositories" {
  description = "Container image repository URLs."
  value       = module.registry.repository_urls
}

output "ecs_cluster_name" {
  description = "ECS cluster name."
  value       = module.compute.cluster_name
}

output "lifecycle_state" {
  description = "Lifecycle state of the environment (ADR-0051)."
  value       = var.lifecycle_state
}

output "runtime" {
  description = "Hourly-billed runtime this environment keeps in its lifecycle state (ADR-0051)."
  value = {
    database                     = module.database.endpoint != null
    database_deletion_protection = module.database.deletion_protection
    database_final_snapshot      = module.database.final_snapshot_identifier
    cache                        = module.cache.primary_endpoint != null
    nat_gateways                 = length(module.network.nat_gateway_ids)
  }
}

output "allow_destroy" {
  description = "Whether the stack's repositories and buckets may be emptied by a destroy (ADR-0051)."
  value       = local.allow_destroy
}
