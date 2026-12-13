variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "cloudflared_image" {
  description = "Mirrored cloudflared image as tag and digest (images/mirrors.json)."
  type = object({
    tag    = string
    digest = string
  })

  validation {
    condition     = can(regex("^sha256:[0-9a-f]{64}$", var.cloudflared_image.digest))
    error_message = "cloudflared_image.digest must be a sha256 digest."
  }
}

variable "cloudflared_desired_count" {
  description = "Connector replicas; two or more spread across Availability Zones keep the tunnel up through a task or AZ failure."
  type        = number
  default     = 2

  validation {
    condition     = var.cloudflared_desired_count >= 2
    error_message = "Run at least two connectors."
  }
}

variable "cloudflared_cpu" {
  description = "Fargate CPU units per connector task."
  type        = number
  default     = 256
}

variable "cloudflared_memory_mib" {
  description = "Fargate memory per connector task in MiB."
  type        = number
  default     = 512
}

variable "app_image_tag" {
  description = "Tag of the web application image: the Git tree hash of web/ (CI passes it; tags are immutable)."
  type        = string

  validation {
    condition     = can(regex("^[0-9a-f]{40}$", var.app_image_tag))
    error_message = "app_image_tag must be a 40-character Git tree hash."
  }
}

variable "web_desired_count" {
  description = "Web tasks; two or more spread across Availability Zones keep the app up through a task or AZ failure."
  type        = number
  default     = 2

  validation {
    condition     = var.web_desired_count >= 2
    error_message = "Run at least two web tasks."
  }
}

variable "web_cpu" {
  description = "Fargate CPU units per web task."
  type        = number
  default     = 512
}

variable "web_memory_mib" {
  description = "Fargate memory per web task in MiB."
  type        = number
  default     = 1024
}

variable "run_task_role_arn" {
  description = "Role the migration runner assumes to start the one-off task; empty when Terraform already runs inside the target account (the production release pipeline)."
  type        = string
  default     = ""
}

variable "password_reset_enabled" {
  description = "Offer password reset by e-mail; off until outbound e-mail (SES) is configured for the environment."
  type        = bool
  default     = false
}
