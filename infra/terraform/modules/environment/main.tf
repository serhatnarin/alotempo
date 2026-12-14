# Composition of everything one alotempo environment runs on. Staging and
# production call this module with their own sizing so both stay identical
# in shape (rulebook 09: one artefact promoted staging -> production).
#
# Lifecycle (ADR-0051): "running" is the normal state. "hibernating" lifts
# the database's deletion protection and names its final snapshot while the
# workloads stacks remove the services. "hibernated" removes the hourly-billed
# runtime (database after its final snapshot, cache, NAT gateways) and keeps
# everything that holds keys, identity, configuration, images or logs.

# "decommissioned" (owner decision 2026-12-15): CI destroys the whole
# environment stack. The stack must first pass through "hibernating" so the
# services are gone, deletion protection is lifted and the destroy flags
# below are in state.

locals {
  runtime_present = !contains(["hibernated", "decommissioned"], var.lifecycle_state)
  allow_destroy   = var.lifecycle_state != "running"
}

module "network" {
  source = "../network"

  name               = var.name
  cidr_block         = var.vpc_cidr
  availability_zones = var.availability_zones
  nat_gateway_count  = var.nat_gateway_count
  egress_enabled     = local.runtime_present
}

module "database" {
  source = "../database"

  name                     = var.name
  vpc_id                   = module.network.vpc_id
  subnet_ids               = module.network.data_subnet_ids
  instance_class           = var.db_instance_class
  allocated_storage_gb     = var.db_allocated_storage_gb
  max_allocated_storage_gb = var.db_max_allocated_storage_gb
  instance_enabled         = local.runtime_present
  deletion_protection      = var.lifecycle_state == "running"
  snapshot                 = var.database_snapshot
  keep_final_snapshot      = var.lifecycle_state == "running" || var.database_snapshot != null
}

module "cache" {
  source = "../cache"

  name       = var.name
  vpc_id     = module.network.vpc_id
  subnet_ids = module.network.data_subnet_ids
  node_type  = var.cache_node_type
  node_count = var.cache_node_count
  enabled    = local.runtime_present
}

module "registry" {
  source = "../registry"

  name                               = var.name
  replicate_to_account_id            = var.registry_replicate_to_account_id
  accept_replication_from_account_id = var.registry_accept_replication_from_account_id
  allow_destroy                      = local.allow_destroy
}

module "compute" {
  source = "../compute"

  name = var.name
}

# The runtime goes only after the workloads stacks have removed every
# service: a plan that would delete the database under running tasks fails.
data "aws_ecs_cluster" "this" {
  count        = local.runtime_present ? 0 : 1
  cluster_name = module.compute.cluster_name
}

resource "terraform_data" "hibernation_guard" {
  count = local.runtime_present ? 0 : 1
  input = var.database_snapshot

  lifecycle {
    precondition {
      condition     = data.aws_ecs_cluster.this[0].running_tasks_count == 0 && data.aws_ecs_cluster.this[0].pending_tasks_count == 0
      error_message = "Tasks still run in this environment's cluster. Hibernate the workloads first (state \"hibernating\", production release approved), then set \"hibernated\"."
    }
  }
}
