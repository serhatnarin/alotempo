variable "home_region" {
  description = "Primary region for alotempo."
  type        = string
  default     = "eu-central-1"
}

variable "deploy_role_name" {
  description = "Least-privilege deploy role in each workload account (ADR-0021)."
  type        = string
  default     = "alotempo-terraform-deploy"
}
