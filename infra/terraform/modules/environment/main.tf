# Composition of everything one alotempo environment runs on. Staging and
# production call this module with their own sizing so both stay identical
# in shape (rulebook 09: one artefact promoted staging -> production).

module "network" {
  source = "../network"

  name               = var.name
  cidr_block         = var.vpc_cidr
  availability_zones = var.availability_zones
  nat_gateway_count  = var.nat_gateway_count
}

module "database" {
  source = "../database"

  name                     = var.name
  vpc_id                   = module.network.vpc_id
  subnet_ids               = module.network.data_subnet_ids
  instance_class           = var.db_instance_class
  allocated_storage_gb     = var.db_allocated_storage_gb
  max_allocated_storage_gb = var.db_max_allocated_storage_gb
}

module "cache" {
  source = "../cache"

  name       = var.name
  vpc_id     = module.network.vpc_id
  subnet_ids = module.network.data_subnet_ids
  node_type  = var.cache_node_type
  node_count = var.cache_node_count
}

module "registry" {
  source = "../registry"

  name                               = var.name
  replicate_to_account_id            = var.registry_replicate_to_account_id
  accept_replication_from_account_id = var.registry_accept_replication_from_account_id
}

module "compute" {
  source = "../compute"

  name = var.name
}
