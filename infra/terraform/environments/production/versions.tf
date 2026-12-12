terraform {
  required_version = ">= 1.14.0, < 2.0.0"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.75"
    }
    cloudflare = {
      source  = "cloudflare/cloudflare"
      version = "~> 5.30"
    }
  }

  backend "s3" {
    bucket       = "alotempo-tfstate-135263545238-eu-central-1"
    key          = "environments/production/terraform.tfstate"
    region       = "eu-central-1"
    encrypt      = true
    kms_key_id   = "arn:aws:kms:eu-central-1:135263545238:key/c9f1d255-48cb-4eba-9ec9-3c6e89e3d061"
    use_lockfile = true
  }
}
