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

variable "release_runner_image" {
  description = "Release runner by digest in this account's registry (replicated from staging; images/README.md). Updated by a reviewed commit when the runner changes."
  type        = string
  default     = "927206674659.dkr.ecr.eu-central-1.amazonaws.com/alotempo/release-runner@sha256:4df6d5deecca8a4002e5c14ceb8b33a96fafa4371ca67c4fec53600ce20a749c"
}

variable "release_notification_emails" {
  description = "Mailboxes told about pending production approvals and changes to the release path (company plus-addressing, as for account root e-mails)."
  type        = list(string)
  default     = ["serhat+alotempo-releases@selltickets.net"]
}
