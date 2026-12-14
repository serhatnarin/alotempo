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

variable "instance_enabled" {
  description = "Whether the database instance exists; false only while the environment hibernates (ADR-0051)."
  type        = bool
  default     = true
}

variable "deletion_protection" {
  description = "RDS deletion protection; lifted only on the way into hibernation (ADR-0051)."
  type        = bool
  default     = true
}

variable "snapshot" {
  description = "Manual snapshot the instance is written to when it is deleted for hibernation and restored from when it is created again (ADR-0051); null for a database that has never hibernated."
  type        = string
  default     = null
  validation {
    condition     = var.snapshot == null || can(regex("^alotempo-${var.name}-hibernate-[0-9]{8}$", var.snapshot))
    error_message = "snapshot must be alotempo-<this environment>-hibernate-YYYYMMDD."
  }
}

variable "keep_final_snapshot" {
  description = "Whether deleting the instance writes a final snapshot and keeps automated backups; false only when the owner decided to discard the data on the way to decommissioning (ADR-0051)."
  type        = bool
  default     = true
}
