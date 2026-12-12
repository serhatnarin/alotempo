variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "vpc_id" {
  description = "Environment VPC ID."
  type        = string
}

variable "subnet_ids" {
  description = "Data-tier subnet IDs (no internet route), at least two AZs."
  type        = list(string)
}

variable "client_security_group_ids" {
  description = "Security groups of workloads allowed to connect on 5432 (ECS tasks)."
  type        = list(string)
  default     = []
}

variable "instance_class" {
  description = "RDS instance class (Graviton), e.g. db.t4g.medium or db.m7g.large."
  type        = string
}

variable "allocated_storage_gb" {
  description = "Initial gp3 storage in GB."
  type        = number
}

variable "max_allocated_storage_gb" {
  description = "Storage autoscaling ceiling in GB."
  type        = number
}


variable "backup_retention_days" {
  description = "Automated backup and PITR window (rulebook 04: backups 35 days)."
  type        = number
  default     = 35
}

variable "log_retention_days" {
  description = "Retention for exported PostgreSQL logs (connection and auth security events)."
  type        = number
  default     = 365
}
