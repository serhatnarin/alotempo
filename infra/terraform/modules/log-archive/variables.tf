variable "organization_id" {
  description = "AWS Organization ID whose trail writes here."
  type        = string
}

variable "management_account_id" {
  description = "Organization management account; it owns the organization trail."
  type        = string
}

variable "trail_name" {
  description = "Name of the organization trail allowed to write to the trail bucket."
  type        = string
}

variable "config_source_account_ids" {
  description = "Accounts whose AWS Config recorders deliver to the config bucket."
  type        = list(string)
}

variable "investigator_account_id" {
  description = "Security account allowed to read and decrypt the logs for investigations."
  type        = string
}

variable "retention_days" {
  description = "How long audit evidence is kept and locked (rulebook 04: audit logs 2 years)."
  type        = number
  default     = 730
}
