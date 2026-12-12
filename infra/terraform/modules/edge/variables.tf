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
