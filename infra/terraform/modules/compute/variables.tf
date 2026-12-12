variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "log_retention_days" {
  description = "Retention for ECS Exec session logs (audited operator access)."
  type        = number
  default     = 365
}
