variable "name" {
  description = "Environment name, e.g. staging or production."
  type        = string
}

variable "cidr_block" {
  description = "VPC IPv4 CIDR (/16)."
  type        = string
}

variable "availability_zones" {
  description = "Availability zones to span (at least two; RDS and ElastiCache need two)."
  type        = list(string)
  validation {
    condition     = length(var.availability_zones) >= 2
    error_message = "At least two availability zones are required."
  }
}

variable "nat_gateway_count" {
  description = "NAT gateways: 1 (cost-first, staging) or one per AZ (production resilience)."
  type        = number
  validation {
    condition     = var.nat_gateway_count >= 1
    error_message = "At least one NAT gateway is required for private egress."
  }
}

variable "egress_enabled" {
  description = "Whether the NAT gateways (and so private internet egress) exist; false only while the environment hibernates (ADR-0051)."
  type        = bool
  default     = true
}

variable "flow_log_retention_days" {
  description = "VPC flow log retention (security log; rulebook 04 audit retention)."
  type        = number
  default     = 365
}
