# Runs as the management-account CI role and enters staging through its
# deploy role (ADR-0020, ADR-0021).
data "terraform_remote_state" "organization" {
  backend = "s3"
  config = {
    bucket = "alotempo-tfstate-135263545238-eu-central-1"
    key    = "organization/terraform.tfstate"
    region = "eu-central-1"
  }
}

locals {
  account_id = data.terraform_remote_state.organization.outputs.account_ids["staging"]
}

provider "aws" {
  region              = var.home_region
  allowed_account_ids = [local.account_id]
  assume_role {
    role_arn     = "arn:aws:iam::${local.account_id}:role/${var.deploy_role_name}"
    session_name = "alotempo-workloads-staging"
  }
  default_tags {
    tags = {
      project     = "alotempo"
      owner       = "selltickets-ltd"
      managed-by  = "terraform"
      stack       = "workloads/staging"
      environment = "staging"
    }
  }
}
