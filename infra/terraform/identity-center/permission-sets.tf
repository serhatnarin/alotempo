# Short sessions: a stolen browser session expires within the hour. Sign-in
# itself requires MFA every time (Identity Center authentication settings,
# runbook identity-center-owner-setup).

# Operators change non-production resources by hand when diagnosing; IAM and
# Organizations stay with Terraform. Nobody holds standing administrator
# access (ADR-0027).
resource "aws_ssoadmin_permission_set" "operator" {
  provider         = aws.security
  instance_arn     = local.instance_arn
  name             = "AlotempoOperator"
  description      = "Operate one non-production alotempo account; no IAM or Organizations changes."
  session_duration = "PT1H"
}

resource "aws_ssoadmin_managed_policy_attachment" "operator" {
  provider           = aws.security
  instance_arn       = local.instance_arn
  permission_set_arn = aws_ssoadmin_permission_set.operator.arn
  managed_policy_arn = "arn:aws:iam::aws:policy/PowerUserAccess"
}

resource "aws_ssoadmin_permission_set" "view_only" {
  provider         = aws.security
  instance_arn     = local.instance_arn
  name             = "AlotempoViewOnly"
  description      = "See resources and configuration without reading stored data."
  session_duration = "PT4H"
}

resource "aws_ssoadmin_managed_policy_attachment" "view_only" {
  provider           = aws.security
  instance_arn       = local.instance_arn
  permission_set_arn = aws_ssoadmin_permission_set.view_only.arn
  managed_policy_arn = "arn:aws:iam::aws:policy/job-function/ViewOnlyAccess"
}

# The approver can look at production and grant or reject the manual approval
# of the production rollout pipelines, nothing else (ADR-0023).
resource "aws_ssoadmin_permission_set" "production_approver" {
  provider         = aws.security
  instance_arn     = local.instance_arn
  name             = "AlotempoProductionApprover"
  description      = "Approve or reject production rollouts."
  session_duration = "PT1H"
}

resource "aws_ssoadmin_managed_policy_attachment" "production_approver" {
  provider           = aws.security
  instance_arn       = local.instance_arn
  permission_set_arn = aws_ssoadmin_permission_set.production_approver.arn
  managed_policy_arn = "arn:aws:iam::aws:policy/job-function/ViewOnlyAccess"
}

data "aws_iam_policy_document" "production_approver" {
  statement {
    sid = "ApproveProductionRollouts"
    actions = [
      "codepipeline:GetPipeline",
      "codepipeline:GetPipelineExecution",
      "codepipeline:GetPipelineState",
      "codepipeline:ListActionExecutions",
      "codepipeline:ListPipelineExecutions",
      "codepipeline:PutApprovalResult",
    ]
    resources = [
      "arn:aws:codepipeline:${var.home_region}:${local.accounts["production"]}:${var.production_pipeline_prefix}*",
    ]
  }

  # The approver reads the plan being approved and the outcome of applying it.
  statement {
    sid       = "ReadThePlanToApprove"
    actions   = ["codebuild:BatchGetProjects", "codebuild:BatchGetBuilds", "codebuild:ListBuildsForProject"]
    resources = ["arn:aws:codebuild:${var.home_region}:${local.accounts["production"]}:project/${var.production_pipeline_prefix}*"]
  }

  statement {
    sid     = "ReadReleaseLogs"
    actions = ["logs:DescribeLogStreams", "logs:GetLogEvents", "logs:FilterLogEvents"]
    resources = [
      "arn:aws:logs:${var.home_region}:${local.accounts["production"]}:log-group:/alotempo/production/release/plan:*",
      "arn:aws:logs:${var.home_region}:${local.accounts["production"]}:log-group:/alotempo/production/release/apply:*",
    ]
  }
}

resource "aws_ssoadmin_permission_set_inline_policy" "production_approver" {
  provider           = aws.security
  instance_arn       = local.instance_arn
  permission_set_arn = aws_ssoadmin_permission_set.production_approver.arn
  inline_policy      = data.aws_iam_policy_document.production_approver.json
}
