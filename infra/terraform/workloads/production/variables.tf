variable "home_region" {
  description = "Region of the environment."
  type        = string
  default     = "eu-central-1"
}

variable "account_id" {
  description = "Production account; the provider refuses to act anywhere else."
  type        = string
}
