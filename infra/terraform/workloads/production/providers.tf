# Runs inside the release pipeline's CodeBuild projects with their own role
# in the production account; no role is assumed.
provider "aws" {
  region              = var.home_region
  allowed_account_ids = [var.account_id]
  default_tags {
    tags = {
      project     = "alotempo"
      owner       = "selltickets-ltd"
      managed-by  = "terraform"
      stack       = "workloads/production"
      environment = "production"
    }
  }
}
