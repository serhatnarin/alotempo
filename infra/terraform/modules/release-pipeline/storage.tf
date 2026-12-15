# One release bucket with separate prefixes, each writable only by its
# owner (bucket policy below):
#   bundles/    CI's deploy role uploads release bundles
#   (other)     CodePipeline and CodeBuild artefacts, including saved plans
#   state/      Terraform state of the production workloads stack (CodeBuild only)

resource "aws_s3_bucket" "release" {
  # checkov:skip=CKV_AWS_144: EXC-009 single allowed region until disaster recovery (ADR-0026)
  bucket = local.bucket_name
  # Only on the way to decommissioning (ADR-0051).
  force_destroy = var.allow_destroy

  # prevent_destroy removed for decommissioning (ADR-0051, owner 2026-12-15);
  # put it back when the environment is rebuilt (runbook section 4).
}

resource "aws_s3_bucket_ownership_controls" "release" {
  bucket = aws_s3_bucket.release.id
  rule {
    object_ownership = "BucketOwnerEnforced"
  }
}

resource "aws_s3_bucket_public_access_block" "release" {
  bucket                  = aws_s3_bucket.release.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket_versioning" "release" {
  bucket = aws_s3_bucket.release.id
  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_server_side_encryption_configuration" "release" {
  bucket = aws_s3_bucket.release.id
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm     = "aws:kms"
      kms_master_key_id = aws_kms_key.release.arn
    }
    bucket_key_enabled = true
  }
}

resource "aws_s3_bucket_lifecycle_configuration" "release" {
  bucket = aws_s3_bucket.release.id

  rule {
    id     = "expire-superseded-bundles-and-artefacts"
    status = "Enabled"
    filter {}
    noncurrent_version_expiration {
      noncurrent_days = var.bundle_retention_days
    }
    abort_incomplete_multipart_upload {
      days_after_initiation = 7
    }
  }

  depends_on = [aws_s3_bucket_versioning.release]
}

resource "aws_s3_bucket_logging" "release" {
  bucket        = aws_s3_bucket.release.id
  target_bucket = aws_s3_bucket.access_logs.id
  target_prefix = "${local.bucket_name}/"
}

# Object events drive the pipeline trigger (events.tf).
resource "aws_s3_bucket_notification" "release" {
  bucket      = aws_s3_bucket.release.id
  eventbridge = true
}

data "aws_iam_policy_document" "release_bucket" {
  statement {
    sid       = "DenyInsecureTransport"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.release.arn, "${aws_s3_bucket.release.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }

  statement {
    sid       = "OnlyReleaseBuildsTouchWorkloadState"
    effect    = "Deny"
    actions   = ["s3:GetObject*", "s3:PutObject*", "s3:DeleteObject*", "s3:RestoreObject"]
    resources = ["${aws_s3_bucket.release.arn}/state/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "ArnNotEquals"
      variable = "aws:PrincipalArn"
      values   = [aws_iam_role.plan.arn, aws_iam_role.apply.arn]
    }
  }

  statement {
    sid       = "OnlyCiUploadsBundles"
    effect    = "Deny"
    actions   = ["s3:PutObject*", "s3:DeleteObject*", "s3:RestoreObject"]
    resources = ["${aws_s3_bucket.release.arn}/bundles/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "ArnNotEquals"
      variable = "aws:PrincipalArn"
      values   = [var.ci_role_arn]
    }
  }

  # CodePipeline chooses its own artefact prefix, so everything outside
  # bundles/ and state/ is writable only by the pipeline and its builds:
  # nobody can swap the approved plan between approval and apply.
  statement {
    sid           = "OnlyThePipelineWritesArtefacts"
    effect        = "Deny"
    actions       = ["s3:PutObject*", "s3:DeleteObject*", "s3:RestoreObject"]
    not_resources = ["${aws_s3_bucket.release.arn}/bundles/*", "${aws_s3_bucket.release.arn}/state/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "ArnNotEquals"
      variable = "aws:PrincipalArn"
      values   = [aws_iam_role.pipeline.arn, aws_iam_role.plan.arn, aws_iam_role.apply.arn]
    }
  }
}

resource "aws_s3_bucket_policy" "release" {
  bucket     = aws_s3_bucket.release.id
  policy     = data.aws_iam_policy_document.release_bucket.json
  depends_on = [aws_s3_bucket_public_access_block.release]
}

# --- Server access logs of the release bucket --------------------------------
resource "aws_s3_bucket" "access_logs" {
  # checkov:skip=CKV_AWS_145: EXC-007 AWS delivers server access logs only to SSE-S3 buckets
  # checkov:skip=CKV_AWS_144: EXC-008 single allowed region until disaster recovery (ADR-0026)
  bucket = "alotempo-s3-access-logs-${local.account_id}-${local.region}"
  # Only on the way to decommissioning (ADR-0051).
  force_destroy = var.allow_destroy

  # prevent_destroy removed for decommissioning (ADR-0051, owner 2026-12-15);
  # put it back when the environment is rebuilt (runbook section 4).
}

resource "aws_s3_bucket_ownership_controls" "access_logs" {
  bucket = aws_s3_bucket.access_logs.id
  rule {
    object_ownership = "BucketOwnerEnforced"
  }
}

resource "aws_s3_bucket_public_access_block" "access_logs" {
  bucket                  = aws_s3_bucket.access_logs.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket_versioning" "access_logs" {
  bucket = aws_s3_bucket.access_logs.id
  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_server_side_encryption_configuration" "access_logs" {
  bucket = aws_s3_bucket.access_logs.id
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

resource "aws_s3_bucket_lifecycle_configuration" "access_logs" {
  bucket = aws_s3_bucket.access_logs.id
  rule {
    id     = "retain-access-logs"
    status = "Enabled"
    filter {}
    expiration {
      days = var.access_log_retention_days
    }
    noncurrent_version_expiration {
      noncurrent_days = 30
    }
    abort_incomplete_multipart_upload {
      days_after_initiation = 7
    }
  }
  depends_on = [aws_s3_bucket_versioning.access_logs]
}

resource "aws_s3_bucket_notification" "access_logs" {
  bucket      = aws_s3_bucket.access_logs.id
  eventbridge = true
}

data "aws_iam_policy_document" "access_logs" {
  statement {
    sid       = "S3ServerAccessLogsFromTheReleaseBucket"
    actions   = ["s3:PutObject"]
    resources = ["${aws_s3_bucket.access_logs.arn}/*"]
    principals {
      type        = "Service"
      identifiers = ["logging.s3.amazonaws.com"]
    }
    condition {
      test     = "ArnLike"
      variable = "aws:SourceArn"
      values   = [aws_s3_bucket.release.arn]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [local.account_id]
    }
  }

  statement {
    sid       = "DenyInsecureTransport"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.access_logs.arn, "${aws_s3_bucket.access_logs.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }
}

resource "aws_s3_bucket_policy" "access_logs" {
  bucket     = aws_s3_bucket.access_logs.id
  policy     = data.aws_iam_policy_document.access_logs.json
  depends_on = [aws_s3_bucket_public_access_block.access_logs]
}
