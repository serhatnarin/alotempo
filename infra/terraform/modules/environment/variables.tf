variable "name" {
  description = "Environment name (staging or production)."
  type        = string
  validation {
    condition     = contains(["staging", "production"], var.name)
    error_message = "Environment must be staging or production."
  }
}

variable "vpc_cidr" {
  description = "VPC IPv4 CIDR (/16), unique per environment so VPCs can be peered or routed later."
  type        = string
}

variable "availability_zones" {
  description = "Availability zones the environment spans."
  type        = list(string)
}

variable "nat_gateway_count" {
  description = "NAT gateways (1 for staging, one per AZ for production)."
  type        = number
}
