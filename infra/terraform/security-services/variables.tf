variable "home_region" {
  description = "Primary region for alotempo; the only region member accounts may use (organization SCP)."
  type        = string
  default     = "eu-central-1"
}

variable "deploy_role_name" {
  description = "Least-privilege deploy role in each member account (ADR-0021)."
  type        = string
  default     = "alotempo-terraform-deploy"
}

variable "trail_name" {
  description = "Organization CloudTrail trail name."
  type        = string
  default     = "alotempo-organization"
}

variable "audit_retention_days" {
  description = "Retention for audit evidence (rulebook 04: audit logs 2 years)."
  type        = number
  default     = 730
}

variable "guardduty_features" {
  description = "GuardDuty protection plans enabled in every alotempo account, with their additional configurations."
  type        = map(list(string))
  default = {
    S3_DATA_EVENTS         = []
    EBS_MALWARE_PROTECTION = []
    RDS_LOGIN_EVENTS       = []
    LAMBDA_NETWORK_LOGS    = []
    RUNTIME_MONITORING     = ["ECS_FARGATE_AGENT_MANAGEMENT", "EC2_AGENT_MANAGEMENT"]
  }
}

variable "securityhub_standards" {
  description = "Security Hub standards (path after the region in the ARN) applied to every alotempo account."
  type        = list(string)
  default = [
    "standards/aws-foundational-security-best-practices/v/1.0.0",
    "standards/cis-aws-foundations-benchmark/v/3.0.0",
  ]
}
