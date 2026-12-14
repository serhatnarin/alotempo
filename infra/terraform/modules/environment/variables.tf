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

variable "registry_replicate_to_account_id" {
  description = "Account that receives image replicas from this environment (staging -> production)."
  type        = string
  default     = null
}

variable "registry_accept_replication_from_account_id" {
  description = "Account allowed to replicate images into this environment (production <- staging)."
  type        = string
  default     = null
}

variable "lifecycle_state" {
  description = "running, hibernating or hibernated (ADR-0051, infra/lifecycle.json)."
  type        = string
  default     = "running"
  validation {
    condition     = contains(["running", "hibernating", "hibernated", "decommissioned"], var.lifecycle_state)
    error_message = "lifecycle_state is running, hibernating, hibernated or decommissioned."
  }
}

variable "database_snapshot" {
  description = "Manual snapshot the database hibernates into and is restored from (ADR-0051). Outside \"running\", null means the data is discarded (no final snapshot, no retained backups): an owner decision recorded in the runbook."
  type        = string
  default     = null
  validation {
    condition     = var.lifecycle_state != "hibernated" || var.database_snapshot != null
    error_message = "A hibernated environment is kept for restart, so it needs database_snapshot (alotempo-<env>-hibernate-YYYYMMDD)."
  }
}
