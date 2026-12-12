output "deploy_role_arns" {
  description = "Deploy role per alotempo account."
  value = {
    security    = module.security.deploy_role_arn
    log-archive = module.log_archive.deploy_role_arn
    staging     = module.staging.deploy_role_arn
    production  = module.production.deploy_role_arn
  }
}

output "permissions_boundary_arns" {
  description = "Workload permissions boundary per alotempo account."
  value = {
    security    = module.security.permissions_boundary_arn
    log-archive = module.log_archive.permissions_boundary_arn
    staging     = module.staging.permissions_boundary_arn
    production  = module.production.permissions_boundary_arn
  }
}
