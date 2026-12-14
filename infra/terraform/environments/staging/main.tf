# Lifecycle of this environment (ADR-0051), shared with its workloads stack.
locals {
  lifecycle = jsondecode(file("${path.root}/../../../lifecycle.json"))["staging"]
}

# Staging: same shape as production, cost-first sizing
# (docs/architecture/cost-estimate.md).
module "environment" {
  source = "../../modules/environment"

  # ADR-0051: running, hibernating or hibernated, from infra/lifecycle.json.
  lifecycle_state   = local.lifecycle.state
  database_snapshot = local.lifecycle.database_snapshot

  name                             = "staging"
  vpc_cidr                         = "10.20.0.0/16"
  availability_zones               = ["eu-central-1a", "eu-central-1b"]
  nat_gateway_count                = 1
  db_instance_class                = "db.t4g.medium"
  db_allocated_storage_gb          = 50
  db_max_allocated_storage_gb      = 200
  cache_node_type                  = "cache.t4g.small"
  cache_node_count                 = 2
  registry_replicate_to_account_id = data.terraform_remote_state.organization.outputs.account_ids["production"]
}

module "edge" {
  source = "../../modules/edge"

  name                  = "staging"
  cloudflare_account_id = var.cloudflare_account_id
  cloudflare_zone_id    = var.cloudflare_zone_id
  hostname              = "staging.alotempo.com"
  vpc_id                = module.environment.vpc_id
  app_subnet_ids        = module.environment.subnet_ids["app"]
  cluster_name          = module.environment.ecs_cluster_name
}

module "email" {
  source = "../../modules/email"

  name               = "staging"
  domain             = "notify.staging.alotempo.com"
  cloudflare_zone_id = var.cloudflare_zone_id
}

module "web" {
  source = "../../modules/web-platform"

  name     = "staging"
  app_url  = "https://staging.alotempo.com"
  database = module.environment.database
  email    = module.email

  # The first bootstrap (13 Dec 2026) made the master a member of rds_iam (ADR-0049).
  database_admin_sign_in = "iam"
}
