terraform {
  required_version = ">= 1.14.0, < 2.0.0"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.75"
    }
  }

  # Production workloads are applied only by the release pipeline after the
  # owner approves the plan (ADR-0023, ADR-0030). The state lives in the
  # production release bucket; the pipeline passes bucket, key and KMS key
  # as backend configuration.
  backend "s3" {
    encrypt      = true
    use_lockfile = true
  }
}
