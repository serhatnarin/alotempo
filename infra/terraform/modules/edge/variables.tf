variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "cloudflare_account_id" {
  description = "Cloudflare account that owns the alotempo.com zone and the tunnels."
  type        = string
}

variable "cloudflare_zone_id" {
  description = "Cloudflare zone ID of alotempo.com."
  type        = string
}

variable "hostname" {
  description = "Public hostname served through this environment's tunnel."
  type        = string
}

variable "origin_service" {
  description = "In-VPC origin that cloudflared forwards to (ECS Service Connect name of the web service)."
  type        = string
  default     = "http://web:8080"
}

variable "vpc_id" {
  description = "Environment VPC (published for the workloads stack)."
  type        = string
}

variable "app_subnet_ids" {
  description = "Private application subnets the connector tasks run in."
  type        = list(string)
}

variable "cluster_name" {
  description = "ECS cluster that runs the connector (published for the workloads stack)."
  type        = string
}

variable "log_retention_days" {
  description = "Connector log retention. cloudflared logs connection events only (no request content or client data); kept a year for incident analysis."
  type        = number
  default     = 365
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
