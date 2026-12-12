# Staging: same shape as production, cost-first sizing
# (docs/architecture/cost-estimate.md).
module "environment" {
  source = "../../modules/environment"

  name               = "staging"
  vpc_cidr           = "10.20.0.0/16"
  availability_zones = ["eu-central-1a", "eu-central-1b"]
  nat_gateway_count  = 1
}
