data "aws_iam_policy_document" "pipeline_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["codepipeline.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [local.account_id]
    }
  }
}

data "aws_iam_policy_document" "pipeline" {
  statement {
    sid       = "ReleaseBucketObjects"
    actions   = ["s3:GetObject", "s3:GetObjectVersion", "s3:PutObject"]
    resources = ["${aws_s3_bucket.release.arn}/*"]
  }

  statement {
    sid       = "ReleaseBucket"
    actions   = ["s3:ListBucket", "s3:GetBucketVersioning", "s3:GetBucketLocation"]
    resources = [aws_s3_bucket.release.arn]
  }

  statement {
    sid       = "ReleaseKey"
    actions   = ["kms:Decrypt", "kms:Encrypt", "kms:GenerateDataKey*", "kms:DescribeKey"]
    resources = [aws_kms_key.release.arn]
  }

  statement {
    sid       = "RunReleaseBuilds"
    actions   = ["codebuild:StartBuild", "codebuild:BatchGetBuilds", "codebuild:StopBuild"]
    resources = [aws_codebuild_project.plan.arn, aws_codebuild_project.apply.arn]
  }

  statement {
    sid       = "NotifyApprovers"
    actions   = ["sns:Publish"]
    resources = [aws_sns_topic.notices.arn]
  }
}

resource "aws_iam_role" "pipeline" {
  name                 = "${local.identifier}-pipeline"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.pipeline_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "pipeline" {
  name   = "run-release"
  role   = aws_iam_role.pipeline.id
  policy = data.aws_iam_policy_document.pipeline.json
}

resource "aws_codepipeline" "release" {
  name           = local.pipeline_name
  role_arn       = aws_iam_role.pipeline.arn
  pipeline_type  = "V2"
  execution_mode = "QUEUED" # every release is planned and approved on its own

  artifact_store {
    location = aws_s3_bucket.release.id
    type     = "S3"
    encryption_key {
      id   = aws_kms_key.release.arn
      type = "KMS"
    }
  }

  stage {
    name = "Source"
    action {
      name             = "ReleaseBundle"
      category         = "Source"
      owner            = "AWS"
      provider         = "S3"
      version          = "1"
      output_artifacts = ["bundle"]
      configuration = {
        S3Bucket             = aws_s3_bucket.release.id
        S3ObjectKey          = local.bundle_key
        PollForSourceChanges = "false"
      }
    }
  }

  stage {
    name = "Plan"
    action {
      name             = "TerraformPlan"
      category         = "Build"
      owner            = "AWS"
      provider         = "CodeBuild"
      version          = "1"
      input_artifacts  = ["bundle"]
      output_artifacts = ["planned"]
      configuration = {
        ProjectName = aws_codebuild_project.plan.name
      }
    }
  }

  stage {
    name = "Approve"
    action {
      name     = "OwnerApproval"
      category = "Approval"
      owner    = "AWS"
      provider = "Manual"
      version  = "1"
      configuration = {
        NotificationArn = aws_sns_topic.notices.arn
        CustomData      = "Read the plan in the Plan stage's build log (section 'Plan to approve'). Approve only if every change is expected."
      }
    }
  }

  stage {
    name = "Apply"
    action {
      name            = "TerraformApplyApprovedPlan"
      category        = "Build"
      owner           = "AWS"
      provider        = "CodeBuild"
      version         = "1"
      input_artifacts = ["planned"]
      configuration = {
        ProjectName = aws_codebuild_project.apply.name
      }
    }
  }
}
