variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "app_url" {
  description = "Public base URL of the environment, e.g. https://staging.alotempo.com."
  type        = string
}

variable "database" {
  description = "Database facts from the environment module (no credentials)."
  type = object({
    endpoint          = string
    port              = number
    master_secret_arn = string
    resource_id       = string
    security_group_id = string
    kms_key_arn       = string
  })
}

variable "email" {
  description = "Outbound e-mail facts from the email module (ADR-0040)."
  type = object({
    identity_arn           = string
    configuration_set_arn  = string
    configuration_set_name = string
    from_address           = string
  })
}

variable "log_retention_days" {
  description = "Application log retention (rulebook 04 as amended by ADR-0046: server logs 1 year)."
  type        = number
  default     = 365

  validation {
    condition     = var.log_retention_days >= 365
    error_message = "Server logs are kept for at least one year (ADR-0046)."
  }
}

variable "guardduty_agent_registries" {
  description = "AWS-owned ECR registry account per region that hosts the GuardDuty Runtime Monitoring agent for Fargate (https://docs.aws.amazon.com/guardduty/latest/ug/ecs-runtime-agent-ecr-image-uri.html). ECS adds the agent as a sidecar to every task and pulls it with the task's execution role."
  type        = map(string)
  default = {
    eu-central-1 = "323658145986"
    eu-west-1    = "694911143906"
  }

  validation {
    condition     = alltrue([for id in values(var.guardduty_agent_registries) : can(regex("^[0-9]{12}$", id))])
    error_message = "Each registry is a 12-digit AWS account ID."
  }
}
