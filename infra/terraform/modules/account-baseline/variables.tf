variable "account_name" {
  description = "Short alotempo account name (security, log-archive, staging, production)."
  type        = string
}

variable "github_oidc_subject" {
  description = "Exact GitHub OIDC subject allowed to assume the deploy role (immutable-ID form, main branch)."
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
