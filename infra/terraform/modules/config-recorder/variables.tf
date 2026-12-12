variable "bucket_name" {
  description = "Central AWS Config bucket in the log-archive account."
  type        = string
}

variable "kms_key_arn" {
  description = "Key the central bucket uses for audit evidence."
  type        = string
}

variable "record_global_resources" {
  description = "Record global resources (IAM) here; true only in the home region to avoid duplicates."
  type        = bool
  default     = true
}

variable "retention_days" {
  description = "Configuration history retention (rulebook 04: audit 2 years)."
  type        = number
  default     = 730
}
