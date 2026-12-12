# Production: one NAT gateway per AZ so an AZ failure never cuts egress
# for the other (docs/architecture/cost-estimate.md).
module "environment" {
  source = "../../modules/environment"

  name               = "production"
  vpc_cidr           = "10.30.0.0/16"
  availability_zones = ["eu-central-1a", "eu-central-1b"]
  nat_gateway_count  = 2
}
