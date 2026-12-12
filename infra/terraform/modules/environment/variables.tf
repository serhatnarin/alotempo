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

variable "db_instance_class" {
  description = "RDS PostgreSQL instance class."
  type        = string
}

variable "db_allocated_storage_gb" {
  description = "Initial database storage in GB."
  type        = number
}

variable "db_max_allocated_storage_gb" {
  description = "Database storage autoscaling ceiling in GB."
  type        = number
}


variable "cache_node_type" {
  description = "Valkey node type."
  type        = string
}

variable "cache_node_count" {
  description = "Valkey nodes (at least 2, across AZs)."
  type        = number
}
