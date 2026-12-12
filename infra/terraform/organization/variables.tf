variable "management_account_id" {
  description = "SellTickets Ltd AWS Organization management account."
  type        = string
  default     = "135263545238"
}

variable "home_region" {
  description = "Primary region for all alotempo data and workloads (rulebook 02/04: EU, Frankfurt)."
  type        = string
  default     = "eu-central-1"
}

variable "allowed_regions" {
  description = "Regions alotempo member accounts may use. A region is added only together with its security services (ADR-0026); eu-west-1 joins with disaster recovery."
  type        = list(string)
  default     = ["eu-central-1"]
}

variable "account_email_local_part" {
  description = "Mailbox local part; each account gets <local>+aws-alotempo-<name>@<domain> (Google Workspace plus-addressing)."
  type        = string
  default     = "serhat"
}

variable "account_email_domain" {
  description = "Company mail domain for AWS account root e-mails."
  type        = string
  default     = "selltickets.net"
}

variable "member_bootstrap_role_name" {
  description = "Role created in each new member account; must match the bootstrap stack parameter."
  type        = string
  default     = "alotempo-bootstrap-admin"
}

variable "member_accounts" {
  description = "alotempo member accounts and the OU each belongs to."
  type = map(object({
    ou = string
  }))
  default = {
    security    = { ou = "security" }
    log-archive = { ou = "security" }
    staging     = { ou = "staging" }
    production  = { ou = "production" }
  }
}
