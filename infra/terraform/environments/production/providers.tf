# Runs as the management-account CI role (ADR-0020) and enters the production
# account through its deploy role (ADR-0021), never the bootstrap role.
data "terraform_remote_state" "organization" {
  backend = "s3"
  config = {
    bucket = "alotempo-tfstate-135263545238-eu-central-1"
    key    = "organization/terraform.tfstate"
    region = "eu-central-1"
  }
}

locals {
  account_id = data.terraform_remote_state.organization.outputs.account_ids["production"]
}

provider "aws" {
  region              = var.home_region
  allowed_account_ids = [local.account_id]
  assume_role {
    role_arn     = "arn:aws:iam::${local.account_id}:role/${var.deploy_role_name}"
    session_name = "alotempo-production"
  }
  default_tags {
    tags = {
      project     = "alotempo"
      owner       = "selltickets-ltd"
      managed-by  = "terraform"
      stack       = "environments/production"
      environment = "production"
    }
  }
}

# The API token comes from the CLOUDFLARE_API_TOKEN environment variable,
# which CI reads from Secrets Manager (alotempo/ci/cloudflare-api-token)
# and masks; it is never in code or state.
provider "cloudflare" {}
