# --- Start the pipeline when CI uploads a release bundle ---------------------
resource "aws_cloudwatch_event_rule" "bundle_uploaded" {
  name        = "${local.identifier}-bundle-uploaded"
  description = "A new release bundle starts the production release pipeline."
  event_pattern = jsonencode({
    source      = ["aws.s3"]
    detail-type = ["Object Created"]
    detail = {
      bucket = { name = [aws_s3_bucket.release.id] }
      object = { key = [local.bundle_key] }
    }
  })
}

data "aws_iam_policy_document" "events_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["events.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [local.account_id]
    }
  }
}

data "aws_iam_policy_document" "events_start_pipeline" {
  statement {
    actions   = ["codepipeline:StartPipelineExecution"]
    resources = [aws_codepipeline.release.arn]
  }
}

resource "aws_iam_role" "events" {
  name                 = "${local.identifier}-trigger"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.events_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "events" {
  name   = "start-release-pipeline"
  role   = aws_iam_role.events.id
  policy = data.aws_iam_policy_document.events_start_pipeline.json
}

resource "aws_cloudwatch_event_target" "start_pipeline" {
  rule     = aws_cloudwatch_event_rule.bundle_uploaded.name
  arn      = aws_codepipeline.release.arn
  role_arn = aws_iam_role.events.arn
}

# --- Tell the owner whenever the release path itself changes -----------------
# CI may change the pipeline from main (ADR-0020); every such change, and
# every approval decision, is announced so nothing about the gate changes
# silently.
resource "aws_cloudwatch_event_rule" "pipeline_changes" {
  name        = "${local.identifier}-changes"
  description = "Changes to the production release path and approval decisions."
  event_pattern = jsonencode({
    detail-type = ["AWS API Call via CloudTrail"]
    detail = {
      eventSource = ["codepipeline.amazonaws.com", "codebuild.amazonaws.com", "s3.amazonaws.com"]
      eventName = [
        "UpdatePipeline", "DeletePipeline", "PutApprovalResult",
        "CreateProject", "UpdateProject", "DeleteProject",
        "PutBucketPolicy", "DeleteBucketPolicy",
      ]
    }
  })
}

resource "aws_cloudwatch_event_target" "pipeline_changes" {
  rule = aws_cloudwatch_event_rule.pipeline_changes.name
  arn  = aws_sns_topic.notices.arn
}
