variable "home_region" {
  description = "Primary region for alotempo."
  type        = string
  default     = "eu-central-1"
}

variable "github_oidc_subject" {
  description = "GitHub OIDC subject (immutable IDs, main branch) trusted by every deploy role (ADR-0020)."
  type        = string
  default     = "repo:serhatnarin@4801794/alotempo@1493516047:ref:refs/heads/main"
}

variable "bootstrap_role_name" {
  description = "Role created by AWS Organizations in each member account."
  type        = string
  default     = "alotempo-bootstrap-admin"
}
