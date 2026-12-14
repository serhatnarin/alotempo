variable "name" {
  description = "Environment name (staging or production)."
  type        = string
}

variable "app_url" {
  description = "Public base URL of the environment, e.g. https://staging.alotempo.com."
  type        = string
}

variable "database" {
  description = "Database facts from the environment module (no credentials); null while the environment hibernates (ADR-0051)."
  type = object({
    endpoint          = string
    port              = number
    master_username   = string
    master_secret_arn = string
    resource_id       = string
    security_group_id = string
    kms_key_arn       = string
  })
  default = null
}

variable "email" {
  description = "Outbound e-mail facts from the email module (ADR-0040)."
  type = object({
    identity_arn           = string
    configuration_set_arn  = string
    configuration_set_name = string
    from_address           = string
  })
}

variable "log_retention_days" {
  description = "Application log retention (rulebook 04 as amended by ADR-0046: server logs 1 year)."
  type        = number
  default     = 365

  validation {
    condition     = var.log_retention_days >= 365
    error_message = "Server logs are kept for at least one year (ADR-0046)."
  }
}

variable "guardduty_agent_registries" {
  description = "AWS-owned ECR registry account per region that hosts the GuardDuty Runtime Monitoring agent for Fargate (https://docs.aws.amazon.com/guardduty/latest/ug/ecs-runtime-agent-ecr-image-uri.html). ECS adds the agent as a sidecar to every task and pulls it with the task's execution role."
  type        = map(string)
  default = {
    eu-central-1 = "323658145986"
    eu-west-1    = "694911143906"
  }

  validation {
    condition     = alltrue([for id in values(var.guardduty_agent_registries) : can(regex("^[0-9]{12}$", id))])
    error_message = "Each registry is a 12-digit AWS account ID."
  }
}

variable "platform_console" {
  description = <<-EOT
    Platform administration console (ADR-0048): its host and the IAM Identity
    Center SAML application's issuer, sign-in URL and signing certificate body
    (public values, see docs/runbooks/platform-console-identity.md). Leave
    unset until the Identity Center application exists: the console then
    answers 404 everywhere.
  EOT
  type = object({
    host                 = string
    idp_entity_id        = string
    idp_sso_url          = string
    idp_certificate_body = string
  })
  default = null

  validation {
    condition = var.platform_console == null ? true : (
      can(regex("^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$", var.platform_console.host))
      && startswith(var.platform_console.idp_entity_id, "https://")
      && startswith(var.platform_console.idp_sso_url, "https://")
      && can(regex("^[A-Za-z0-9+/=]{100,}$", var.platform_console.idp_certificate_body))
    )
    error_message = "platform_console needs a host name, https issuer and sign-in URLs and the certificate's base64 body without PEM armour."
  }
}

variable "database_admin_sign_in" {
  description = <<-EOT
    How the migration task signs in as the RDS master user to run
    db:bootstrap-roles (ADR-0049). "password" only for the first release of a
    new database: that bootstrap makes the master a member of rds_iam, after
    which RDS refuses its password and the environment must use "iam".
  EOT
  type        = string
  default     = "password"

  validation {
    condition     = contains(["password", "iam"], var.database_admin_sign_in)
    error_message = "database_admin_sign_in is \"password\" (first release of a new database only) or \"iam\"."
  }
}
