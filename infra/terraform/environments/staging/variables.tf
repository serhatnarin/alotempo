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

variable "cloudflare_account_id" {
  description = "Cloudflare account (Omnipulse) holding the alotempo.com zone and tunnels."
  type        = string
  default     = "9c40bf3a81d00781ff6d6629d45345a0"
}

variable "cloudflare_zone_id" {
  description = "Cloudflare zone ID of alotempo.com."
  type        = string
  default     = "002286e180de523c1e7eb6271cf0d467"
}
