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
