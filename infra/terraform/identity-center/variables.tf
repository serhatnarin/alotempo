variable "home_region" {
  description = "Region of the organization's IAM Identity Center instance (Frankfurt, single-Region)."
  type        = string
  default     = "eu-central-1"
}

variable "deploy_role_name" {
  description = "Least-privilege deploy role in each member account (ADR-0021)."
  type        = string
  default     = "alotempo-terraform-deploy"
}

variable "production_pipeline_prefix" {
  description = "Name prefix of the production rollout pipelines whose manual approval the approvers group may grant (ADR-0023)."
  type        = string
  default     = "alotempo-production-"
}

variable "groups" {
  description = "Identity Center groups for alotempo. Membership grants access only through the assignments below."
  type = map(object({
    description = string
  }))
  default = {
    alotempo-operators = {
      description = "Operate the alotempo security, log-archive and staging accounts (no IAM changes)."
    }
    alotempo-read-only = {
      description = "View configuration (not data) in every alotempo account."
    }
    alotempo-production-approvers = {
      description = "Approve production rollouts (ADR-0023)."
    }
    alotempo-platform-staff = {
      description = "Sign in to the alotempo platform console (ADR-0048); also needs an entry on the console allow-list."
    }
  }
}

variable "assignments" {
  description = "Which group gets which permission set in which alotempo account (account names from the organization stack)."
  type = map(object({
    group          = string
    permission_set = string
    accounts       = list(string)
  }))
  default = {
    operators = {
      group          = "alotempo-operators"
      permission_set = "AlotempoOperator"
      accounts       = ["security", "log-archive", "staging"]
    }
    read-only = {
      group          = "alotempo-read-only"
      permission_set = "AlotempoViewOnly"
      accounts       = ["security", "log-archive", "staging", "production"]
    }
    production-approvers = {
      group          = "alotempo-production-approvers"
      permission_set = "AlotempoProductionApprover"
      accounts       = ["production"]
    }
  }
}

variable "group_members" {
  description = "Identity Store user IDs (opaque GUIDs, no names or e-mail addresses) per group. Users themselves are created by the owner in the Identity Center console."
  type        = map(list(string))
  default     = {}

  validation {
    condition = alltrue(flatten([
      for ids in values(var.group_members) : [
        for id in ids : can(regex("^([0-9a-f]{10}-)?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$", id))
      ]
    ]))
    error_message = "group_members must contain Identity Store user IDs only."
  }
}
