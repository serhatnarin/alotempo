# The default provider is the management-account CI role (ADR-0020): it only
# enables trusted access and names the security account as delegated
# administrator. Everything else runs inside alotempo member accounts through
# their deploy roles (ADR-0021).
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
    stack      = "security-services"
  }
}

provider "aws" {
  region = var.home_region
  default_tags { tags = local.tags }
}

provider "aws" {
  alias  = "management_untagged"
  region = var.home_region
}

provider "aws" {
  alias               = "security"
  region              = var.home_region
  allowed_account_ids = [local.accounts["security"]]
  assume_role {
    role_arn     = "arn:aws:iam::${local.accounts["security"]}:role/${var.deploy_role_name}"
    session_name = "alotempo-security-services"
  }
  default_tags { tags = local.tags }
}

provider "aws" {
  alias               = "log_archive"
  region              = var.home_region
  allowed_account_ids = [local.accounts["log-archive"]]
  assume_role {
    role_arn     = "arn:aws:iam::${local.accounts["log-archive"]}:role/${var.deploy_role_name}"
    session_name = "alotempo-security-services"
  }
  default_tags { tags = local.tags }
}

provider "aws" {
  alias               = "staging"
  region              = var.home_region
  allowed_account_ids = [local.accounts["staging"]]
  assume_role {
    role_arn     = "arn:aws:iam::${local.accounts["staging"]}:role/${var.deploy_role_name}"
    session_name = "alotempo-security-services"
  }
  default_tags { tags = local.tags }
}

provider "aws" {
  alias               = "production"
  region              = var.home_region
  allowed_account_ids = [local.accounts["production"]]
  assume_role {
    role_arn     = "arn:aws:iam::${local.accounts["production"]}:role/${var.deploy_role_name}"
    session_name = "alotempo-security-services"
  }
  default_tags { tags = local.tags }
}
