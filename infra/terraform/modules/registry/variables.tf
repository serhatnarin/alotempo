variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "repositories" {
  description = "Image repositories (created as alotempo/<name>)."
  type        = set(string)
  default     = ["app", "call-control", "cloudflared", "release-runner"]
}

variable "replicate_to_account_id" {
  description = "Account that receives replicas of every image pushed here (staging replicates to production). Null to disable."
  type        = string
  default     = null
}

variable "accept_replication_from_account_id" {
  description = "Account allowed to replicate images into this registry (production accepts from staging). Null to disable."
  type        = string
  default     = null
}

variable "untagged_expiry_days" {
  description = "Days after which untagged images are expired."
  type        = number
  default     = 7
}

variable "max_release_images" {
  description = "Release images (tags starting with v) kept per repository."
  type        = number
  default     = 200
}

variable "allow_destroy" {
  description = "Whether destroying the stack may delete repositories that still hold images; true only on the way to decommissioning (ADR-0051)."
  type        = bool
  default     = false
}
