variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "domain" {
  description = "Sending domain of the environment, a subdomain of alotempo.com (for example notify.alotempo.com)."
  type        = string

  validation {
    condition     = can(regex("^([a-z0-9-]+\\.)+alotempo\\.com$", var.domain))
    error_message = "The sending domain must be a subdomain of alotempo.com."
  }
}

variable "cloudflare_zone_id" {
  description = "Cloudflare zone ID of alotempo.com."
  type        = string
}
