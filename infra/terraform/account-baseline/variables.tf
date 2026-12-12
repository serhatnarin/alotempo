variable "home_region" {
  description = "Primary region for alotempo."
  type        = string
  default     = "eu-central-1"
}

variable "ci_role_arn" {
  description = "Management-account CI role (ADR-0020), the only principal allowed to assume deploy roles."
  type        = string
  default     = "arn:aws:iam::135263545238:role/alotempo-github-terraform-management"
}

variable "bootstrap_role_name" {
  description = "Role created by AWS Organizations in each member account."
  type        = string
  default     = "alotempo-bootstrap-admin"
}
