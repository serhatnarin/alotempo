# The default provider is the management-account CI role (ADR-0020). It only
# names the security account as delegated administrator for IAM Identity
# Center. Groups, permission sets and assignments are managed from the
# security account through its deploy role (ADR-0021, ADR-0027).
data "terraform_remote_state" "organization" {
  backend = "s3"
  config = {
    bucket = "alotempo-tfstate-135263545238-eu-central-1"
    key    = "organization/terraform.tfstate"
    region = "eu-central-1"
  }
}

locals {
  accounts = data.terraform_remote_state.organization.outputs.account_ids
  tags = {
    project    = "alotempo"
    owner      = "selltickets-ltd"
    managed-by = "terraform"
    stack      = "identity-center"
  }
}

provider "aws" {
  region = var.home_region
  default_tags { tags = local.tags }
}

provider "aws" {
  alias               = "security"
  region              = var.home_region
  allowed_account_ids = [local.accounts["security"]]
  assume_role {
    role_arn     = "arn:aws:iam::${local.accounts["security"]}:role/${var.deploy_role_name}"
    session_name = "alotempo-identity-center"
  }
  default_tags { tags = local.tags }
}
