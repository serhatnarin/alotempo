variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "vpc_id" {
  description = "Environment VPC ID."
  type        = string
}

variable "subnet_ids" {
  description = "Data-tier subnet IDs (no internet route)."
  type        = list(string)
}

variable "client_security_group_ids" {
  description = "Security groups of workloads allowed to connect on 6379 (ECS tasks)."
  type        = list(string)
  default     = []
}

variable "node_type" {
  description = "Cache node type (Graviton), e.g. cache.t4g.small or cache.t4g.medium."
  type        = string
}

variable "node_count" {
  description = "Nodes in the replication group (primary plus replicas across AZs for automatic failover)."
  type        = number
  validation {
    condition     = var.node_count >= 2 && var.node_count <= 6
    error_message = "node_count must be between 2 and 6 so a node or AZ failure fails over automatically."
  }
}


variable "log_retention_days" {
  description = "Retention for engine and slow logs (no keys or values are logged)."
  type        = number
  default     = 365
}

variable "enabled" {
  description = "Whether the replication group exists; false only while the environment hibernates (ADR-0051)."
  type        = bool
  default     = true
}
