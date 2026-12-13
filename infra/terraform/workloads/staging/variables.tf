variable "home_region" {
  description = "Region of the environment."
  type        = string
  default     = "eu-central-1"
}

variable "deploy_role_name" {
  description = "Deploy role CI assumes in the staging account (ADR-0021)."
  type        = string
  default     = "alotempo-terraform-deploy"
}

variable "app_image_tag" {
  description = "Web application image tag: the Git tree hash of web/ (set by CI, or by the release bundle for production)."
  type        = string
}
