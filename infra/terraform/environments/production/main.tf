# Lifecycle of this environment (ADR-0051), shared with its workloads stack.
locals {
  lifecycle = jsondecode(file("${path.root}/../../../lifecycle.json"))["production"]
}

# Production: one NAT gateway per AZ so an AZ failure never cuts egress
# for the other (docs/architecture/cost-estimate.md).
module "environment" {
  source = "../../modules/environment"

  # ADR-0051: running, hibernating or hibernated, from infra/lifecycle.json.
  lifecycle_state   = local.lifecycle.state
  database_snapshot = local.lifecycle.database_snapshot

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

module "email" {
  source = "../../modules/email"

  name               = "production"
  domain             = "notify.alotempo.com"
  cloudflare_zone_id = var.cloudflare_zone_id
}

module "web" {
  source = "../../modules/web-platform"

  name     = "production"
  app_url  = "https://app.alotempo.com"
  database = module.environment.database
  email    = module.email

  # The first bootstrap (release 29c7255f, 13 Dec 2026) made the master a member of rds_iam (ADR-0049).
  database_admin_sign_in = "iam"
}

# Production release pipeline (ADR-0023, ADR-0030): the only path by which
# customer-facing workloads change in production.
module "release_pipeline" {
  source = "../../modules/release-pipeline"

  name                             = "production"
  runner_image                     = var.release_runner_image
  notification_emails              = var.release_notification_emails
  ci_role_arn                      = "arn:aws:iam::${local.account_id}:role/${var.deploy_role_name}"
  platform_parameters_kms_key_arns = [module.edge.kms_key_arn, module.web.kms_key_arn]
  allow_destroy                    = module.environment.allow_destroy
}
