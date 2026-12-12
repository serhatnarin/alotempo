# Production: one NAT gateway per AZ so an AZ failure never cuts egress
# for the other (docs/architecture/cost-estimate.md).
module "environment" {
  source = "../../modules/environment"

  name                                        = "production"
  vpc_cidr                                    = "10.30.0.0/16"
  availability_zones                          = ["eu-central-1a", "eu-central-1b"]
  nat_gateway_count                           = 2
  db_instance_class                           = "db.m7g.large"
  db_allocated_storage_gb                     = 100
  db_max_allocated_storage_gb                 = 500
  cache_node_type                             = "cache.t4g.medium"
  cache_node_count                            = 2
  registry_accept_replication_from_account_id = data.terraform_remote_state.organization.outputs.account_ids["staging"]
}

module "edge" {
  source = "../../modules/edge"

  name                  = "production"
  cloudflare_account_id = var.cloudflare_account_id
  cloudflare_zone_id    = var.cloudflare_zone_id
  hostname              = "app.alotempo.com"
  vpc_id                = module.environment.vpc_id
  app_subnet_ids        = module.environment.subnet_ids["app"]
  cluster_name          = module.environment.ecs_cluster_name
}
