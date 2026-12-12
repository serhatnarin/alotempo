variable "account_name" {
  description = "Short alotempo account name (security, log-archive, staging, production)."
  type        = string
}

variable "ci_role_arn" {
  description = "Management-account CI role allowed to assume the deploy role (ADR-0020)."
  type        = string
}

variable "iam_path" {
  description = "IAM path for every role and policy Terraform creates in this account."
  type        = string
  default     = "/alotempo/"
}

variable "workload_services" {
  description = "AWS service prefixes that workload roles may ever use (permissions boundary cap)."
  type        = list(string)
  default = [
    "application-autoscaling", "autoscaling", "bedrock", "cloudwatch", "ec2", "ec2messages", "ecr", "ecs",
    "elasticache", "elasticloadbalancing", "events", "kms", "logs", "rds", "rds-db", "s3", "scheduler",
    "secretsmanager", "ses", "sns", "sqs", "ssm", "ssmmessages", "sts", "xray", "servicediscovery",
  ]
}

variable "organization_read_access" {
  description = "Let the deploy role read the organization (only the security account, which administers organization-wide security services)."
  type        = bool
  default     = false
}
