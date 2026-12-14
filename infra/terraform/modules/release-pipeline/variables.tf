variable "name" {
  description = "Environment name; the pipeline exists only in production (ADR-0030)."
  type        = string
}

variable "runner_image" {
  description = "Release runner image in this account's registry, by digest (alotempo/release-runner@sha256:...)."
  type        = string

  validation {
    condition     = can(regex("^[0-9]{12}\\.dkr\\.ecr\\.[a-z0-9-]+\\.amazonaws\\.com/alotempo/release-runner@sha256:[0-9a-f]{64}$", var.runner_image))
    error_message = "runner_image must reference alotempo/release-runner in ECR by digest."
  }
}

variable "workloads_stack_path" {
  description = "Path of the workloads Terraform root inside the release bundle."
  type        = string
  default     = "infra/terraform/workloads/production"
}

variable "notification_emails" {
  description = "Role mailboxes notified of pending approvals and changes to the pipeline itself."
  type        = list(string)
}

variable "ci_role_arn" {
  description = "Deploy role CI uses in this account; it may upload bundles but never approve, build or touch the workloads state."
  type        = string
}

variable "bundle_retention_days" {
  description = "How long superseded release bundles and pipeline artefacts are kept."
  type        = number
  default     = 400
}

variable "access_log_retention_days" {
  description = "Retention of S3 server access logs (rulebook 04: audit 2 years)."
  type        = number
  default     = 730
}

variable "log_retention_days" {
  description = "Retention of CodeBuild logs, which include the plans the owner approved."
  type        = number
  default     = 731
}

variable "platform_parameters_kms_key_arns" {
  description = "KMS keys that encrypt the platform parameters the workloads stack reads (edge and web)."
  type        = list(string)
}

variable "allow_destroy" {
  description = "Whether destroying the stack may empty and delete the release and access-log buckets; true only on the way to decommissioning (ADR-0051)."
  type        = bool
  default     = false
}
