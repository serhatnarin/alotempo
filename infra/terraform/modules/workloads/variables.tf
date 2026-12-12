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
