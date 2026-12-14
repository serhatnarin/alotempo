# Container images are built once in CI, pushed to staging, and replicated
# byte-for-byte (same digest) to production, so production only ever runs
# an artefact that ran in staging first (rulebook 09, ADR-0024).

data "aws_caller_identity" "current" {}
data "aws_region" "current" {}
data "aws_partition" "current" {}

locals {
  account_id = data.aws_caller_identity.current.account_id
  region     = data.aws_region.current.region
  partition  = data.aws_partition.current.partition
}

resource "aws_kms_key" "images" {
  description             = "alotempo-${var.name} container images"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Sid       = "AccountAdministration"
      Effect    = "Allow"
      Principal = { AWS = "arn:${local.partition}:iam::${local.account_id}:root" }
      Action    = "kms:*"
      Resource  = "*"
    }]
  })
}

resource "aws_kms_alias" "images" {
  name          = "alias/alotempo-${var.name}-images"
  target_key_id = aws_kms_key.images.key_id
}

resource "aws_ecr_repository" "this" {
  for_each             = var.repositories
  name                 = "alotempo/${each.value}"
  image_tag_mutability = "IMMUTABLE"
  # Images can only go with the repository on the way to decommissioning
  # (ADR-0051), after they have been archived.
  force_delete = var.allow_destroy

  encryption_configuration {
    encryption_type = "KMS"
    kms_key         = aws_kms_key.images.arn
  }

  image_scanning_configuration {
    scan_on_push = true
  }
}

resource "aws_ecr_lifecycle_policy" "this" {
  for_each   = aws_ecr_repository.this
  repository = each.value.name
  policy = jsonencode({
    rules = [
      {
        rulePriority = 1
        description  = "Expire untagged images"
        selection = {
          tagStatus   = "untagged"
          countType   = "sinceImagePushed"
          countUnit   = "days"
          countNumber = var.untagged_expiry_days
        }
        action = { type = "expire" }
      },
      {
        rulePriority = 2
        description  = "Keep the most recent release images"
        selection = {
          tagStatus     = "tagged"
          tagPrefixList = ["v"]
          countType     = "imageCountMoreThan"
          countNumber   = var.max_release_images
        }
        action = { type = "expire" }
      },
    ]
  })
}

resource "aws_ecr_replication_configuration" "this" {
  count = var.replicate_to_account_id == null ? 0 : 1

  replication_configuration {
    rule {
      destination {
        region      = local.region
        registry_id = var.replicate_to_account_id
      }
      repository_filter {
        filter      = "alotempo/"
        filter_type = "PREFIX_MATCH"
      }
    }
  }
}

resource "aws_ecr_registry_policy" "accept_replication" {
  count = var.accept_replication_from_account_id == null ? 0 : 1
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [{
      Sid       = "AcceptReplicationFromStaging"
      Effect    = "Allow"
      Principal = { AWS = "arn:${local.partition}:iam::${var.accept_replication_from_account_id}:root" }
      Action    = ["ecr:ReplicateImage"]
      Resource  = "arn:${local.partition}:ecr:${local.region}:${local.account_id}:repository/alotempo/*"
    }]
  })
}
