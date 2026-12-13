variable "home_region" {
  description = "Region of the environment."
  type        = string
  default     = "eu-central-1"
}

variable "account_id" {
  description = "Production account; the provider refuses to act anywhere else."
  type        = string
}

variable "app_image_tag" {
  description = "Web application image tag: the Git tree hash of web/ (set by CI, or by the release bundle for production)."
  type        = string
}
