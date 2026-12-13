# Plan and apply run in the pinned release runner (ADR-0030). Both roles carry
# the workload permissions boundary; only the apply role can change ECS.

data "aws_iam_policy" "boundary" {
  name        = "alotempo-workload-boundary"
  path_prefix = "/alotempo/"
}

data "aws_iam_policy_document" "codebuild_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["codebuild.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [local.account_id]
    }
  }
}

locals {
  runner_repository_arn   = "arn:${local.partition}:ecr:${local.region}:${local.account_id}:repository/alotempo/release-runner"
  platform_parameters     = "arn:${local.partition}:ssm:${local.region}:${local.account_id}:parameter/alotempo/${var.name}/platform/*"
  cluster_arn             = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:cluster/alotempo-${var.name}"
  service_arns            = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:service/alotempo-${var.name}/*"
  task_definition_arns    = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:task-definition/alotempo-${var.name}-*:*"
  service_deployment_arns = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:service-deployment/alotempo-${var.name}/*"
  service_revision_arns   = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:service-revision/alotempo-${var.name}/*"
  workload_role_arns      = "arn:${local.partition}:iam::${local.account_id}:role/alotempo/alotempo-${var.name}-*"
  app_repository_arn      = "arn:${local.partition}:ecr:${local.region}:${local.account_id}:repository/alotempo/app"
  migrate_task_def_arns   = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:task-definition/alotempo-${var.name}-migrate:*"
  task_arns               = "arn:${local.partition}:ecs:${local.region}:${local.account_id}:task/alotempo-${var.name}/*"
}

# What both builds need: the runner image, the bundle and artefacts, the
# workloads state, platform parameters and read access to what they manage.
data "aws_iam_policy_document" "build_common" {
  statement {
    sid       = "PullTheReleaseRunner"
    actions   = ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"]
    resources = [local.runner_repository_arn]
  }

  statement {
    sid       = "RegistrySignIn"
    actions   = ["ecr:GetAuthorizationToken"]
    resources = ["*"]
  }

  statement {
    sid       = "ReleaseBucketObjects"
    actions   = ["s3:GetObject", "s3:GetObjectVersion", "s3:PutObject", "s3:DeleteObject"]
    resources = ["${aws_s3_bucket.release.arn}/*"]
  }

  statement {
    sid       = "ReleaseBucket"
    actions   = ["s3:ListBucket", "s3:GetBucketLocation", "s3:GetBucketVersioning"]
    resources = [aws_s3_bucket.release.arn]
  }

  statement {
    sid       = "ReleaseKey"
    actions   = ["kms:Decrypt", "kms:Encrypt", "kms:GenerateDataKey*", "kms:DescribeKey"]
    resources = [aws_kms_key.release.arn]
  }

  statement {
    sid       = "PlatformParameters"
    actions   = ["ssm:GetParameter", "ssm:GetParameters", "ssm:GetParametersByPath"]
    resources = [local.platform_parameters]
  }

  statement {
    sid       = "DecryptPlatformParametersThroughSsm"
    actions   = ["kms:Decrypt"]
    resources = var.platform_parameters_kms_key_arns
    condition {
      test     = "StringEquals"
      variable = "kms:ViaService"
      values   = ["ssm.${local.region}.amazonaws.com"]
    }
  }

  statement {
    sid       = "ReadWorkloadSecurityGroupRules"
    actions   = ["ec2:DescribeSecurityGroupRules"]
    resources = ["*"]
  }

  statement {
    sid       = "ReadTheCluster"
    actions   = ["ecs:DescribeClusters"]
    resources = [local.cluster_arn]
  }

  statement {
    sid       = "ReadWorkloadServicesAndTags"
    actions   = ["ecs:DescribeServices", "ecs:ListTagsForResource", "ecs:ListServiceDeployments"]
    resources = [local.service_arns, local.task_definition_arns]
  }

  # The AWS provider waits for steady state through the service deployment
  # APIs, which ECS authorises against the service AND the deployment or
  # revision ARN.
  statement {
    sid       = "ReadWorkloadServiceDeployments"
    actions   = ["ecs:DescribeServiceDeployments", "ecs:DescribeServiceRevisions"]
    resources = [local.service_arns, local.service_deployment_arns, local.service_revision_arns]
  }

  # These describe calls have no resource-level permissions in AWS.
  statement {
    sid = "DescribeWithoutResourceScope"
    actions = [
      "ecs:DescribeTaskDefinition",
      "ec2:DescribeSubnets", "ec2:DescribeSecurityGroups", "ec2:DescribeVpcs", "ec2:DescribeNetworkInterfaces",
      "logs:DescribeLogGroups",
    ]
    resources = ["*"]
  }

  # The workloads stack resolves the web image tag to its digest
  # (aws_ecr_image reads the image, then its repository for the URI).
  statement {
    sid       = "ReadTheAppImage"
    actions   = ["ecr:DescribeImages", "ecr:DescribeRepositories"]
    resources = [local.app_repository_arn]
  }
}

data "aws_iam_policy_document" "build_logs" {
  for_each = { plan = aws_cloudwatch_log_group.plan.arn, apply = aws_cloudwatch_log_group.apply.arn }

  statement {
    sid       = "WriteBuildLogs"
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents"]
    resources = ["${each.value}:*"]
  }
}

data "aws_iam_policy_document" "apply_changes" {
  statement {
    sid       = "ChangeWorkloadServices"
    actions   = ["ecs:CreateService", "ecs:UpdateService", "ecs:DeleteService"]
    resources = [local.service_arns]
    condition {
      test     = "ArnEquals"
      variable = "ecs:cluster"
      values   = [local.cluster_arn]
    }
  }

  # The provider rolls a deployment back when an apply is interrupted.
  statement {
    sid       = "StopWorkloadServiceDeployments"
    actions   = ["ecs:StopServiceDeployment"]
    resources = [local.service_arns, local.service_deployment_arns]
  }

  # ecs:TagResource and ecs:UntagResource do not carry the ecs:cluster
  # condition key; the service ARN already names the environment cluster.
  statement {
    sid       = "TagWorkloadServicesAndTaskDefinitions"
    actions   = ["ecs:TagResource", "ecs:UntagResource"]
    resources = [local.service_arns, local.task_definition_arns]
  }

  # Registration is limited to tagged alotempo task definitions.
  statement {
    sid       = "RegisterWorkloadTaskDefinitions"
    actions   = ["ecs:RegisterTaskDefinition"]
    resources = ["*"]
    condition {
      test     = "StringEquals"
      variable = "aws:RequestTag/project"
      values   = ["alotempo"]
    }
  }

  # Deregistration carries no tags and has no resource-level permissions in
  # ECS; this role exists only in the environment account.
  statement {
    sid       = "DeregisterWorkloadTaskDefinitions"
    actions   = ["ecs:DeregisterTaskDefinition"]
    resources = ["*"]
  }

  # Workload security groups: created only in the environment VPC and only
  # tagged as alotempo; changed or deleted only when already tagged so.
  statement {
    sid       = "CreateWorkloadSecurityGroups"
    actions   = ["ec2:CreateSecurityGroup"]
    resources = ["arn:${local.partition}:ec2:${local.region}:${local.account_id}:vpc/*"]
  }

  statement {
    sid       = "CreateTaggedSecurityGroupsOnly"
    actions   = ["ec2:CreateSecurityGroup", "ec2:CreateTags"]
    resources = ["arn:${local.partition}:ec2:${local.region}:${local.account_id}:security-group/*"]
    condition {
      test     = "StringEquals"
      variable = "aws:RequestTag/project"
      values   = ["alotempo"]
    }
  }

  statement {
    sid = "ChangeAlotempoSecurityGroups"
    actions = [
      "ec2:AuthorizeSecurityGroupEgress", "ec2:RevokeSecurityGroupEgress",
      "ec2:AuthorizeSecurityGroupIngress", "ec2:RevokeSecurityGroupIngress",
      "ec2:UpdateSecurityGroupRuleDescriptionsEgress", "ec2:UpdateSecurityGroupRuleDescriptionsIngress",
      "ec2:ModifySecurityGroupRules", "ec2:DeleteSecurityGroup", "ec2:CreateTags", "ec2:DeleteTags",
    ]
    resources = ["arn:${local.partition}:ec2:${local.region}:${local.account_id}:security-group/*"]
    condition {
      test     = "StringEquals"
      variable = "aws:ResourceTag/project"
      values   = ["alotempo"]
    }
  }

  # Adding a rule is also authorised against the new security-group-rule
  # resource, which carries only the tags in the request.
  statement {
    sid = "CreateTaggedSecurityGroupRulesOnly"
    actions = [
      "ec2:AuthorizeSecurityGroupEgress", "ec2:AuthorizeSecurityGroupIngress", "ec2:CreateTags",
    ]
    resources = ["arn:${local.partition}:ec2:${local.region}:${local.account_id}:security-group-rule/*"]
    condition {
      test     = "StringEquals"
      variable = "aws:RequestTag/project"
      values   = ["alotempo"]
    }
  }

  statement {
    sid       = "ChangeAlotempoSecurityGroupRules"
    actions   = ["ec2:ModifySecurityGroupRules", "ec2:CreateTags", "ec2:DeleteTags"]
    resources = ["arn:${local.partition}:ec2:${local.region}:${local.account_id}:security-group-rule/*"]
    condition {
      test     = "StringEquals"
      variable = "aws:ResourceTag/project"
      values   = ["alotempo"]
    }
  }

  # Each release runs the one-off migration task before the web service rolls
  # (ADR-0036) and waits for it to finish.
  statement {
    sid       = "RunTheMigrationTask"
    actions   = ["ecs:RunTask"]
    resources = [local.migrate_task_def_arns]
    condition {
      test     = "ArnEquals"
      variable = "ecs:cluster"
      values   = [local.cluster_arn]
    }
  }

  statement {
    sid       = "TagMigrationTasksAtLaunch"
    actions   = ["ecs:TagResource"]
    resources = [local.task_arns]
    condition {
      test     = "StringEquals"
      variable = "ecs:CreateAction"
      values   = ["RunTask"]
    }
  }

  statement {
    sid       = "WatchMigrationTasks"
    actions   = ["ecs:DescribeTasks"]
    resources = [local.task_arns]
    condition {
      test     = "ArnEquals"
      variable = "ecs:cluster"
      values   = [local.cluster_arn]
    }
  }

  # A failed migration prints its own log so the release says why.
  statement {
    sid       = "ReadMigrationLogs"
    actions   = ["logs:GetLogEvents"]
    resources = ["arn:${local.partition}:logs:${local.region}:${local.account_id}:log-group:/alotempo/${var.name}/migrate:log-stream:migrate/*"]
  }

  statement {
    sid       = "HandWorkloadRolesToEcsTasks"
    actions   = ["iam:PassRole"]
    resources = [local.workload_role_arns]
    condition {
      test     = "StringEquals"
      variable = "iam:PassedToService"
      values   = ["ecs-tasks.amazonaws.com"]
    }
  }
}

resource "aws_iam_role" "plan" {
  name                 = "${local.identifier}-plan"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.codebuild_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "plan_common" {
  name   = "release-build"
  role   = aws_iam_role.plan.id
  policy = data.aws_iam_policy_document.build_common.json
}

resource "aws_iam_role_policy" "plan_logs" {
  name   = "build-logs"
  role   = aws_iam_role.plan.id
  policy = data.aws_iam_policy_document.build_logs["plan"].json
}

resource "aws_iam_role" "apply" {
  name                 = "${local.identifier}-apply"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.codebuild_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "apply_common" {
  name   = "release-build"
  role   = aws_iam_role.apply.id
  policy = data.aws_iam_policy_document.build_common.json
}

resource "aws_iam_role_policy" "apply_logs" {
  name   = "build-logs"
  role   = aws_iam_role.apply.id
  policy = data.aws_iam_policy_document.build_logs["apply"].json
}

resource "aws_iam_role_policy" "apply_changes" {
  name   = "change-workloads"
  role   = aws_iam_role.apply.id
  policy = data.aws_iam_policy_document.apply_changes.json
}

locals {
  terraform_init = join(" ", [
    "terraform init -lockfile=readonly",
    "-backend-config=bucket=${aws_s3_bucket.release.id}",
    "-backend-config=key=state/workloads/terraform.tfstate",
    "-backend-config=region=${local.region}",
    "-backend-config=kms_key_id=${aws_kms_key.release.arn}",
  ])

  plan_buildspec = yamlencode({
    version = "0.2"
    env     = { shell = "bash" }
    phases = {
      build = {
        commands = [
          "set -euo pipefail",
          "cd \"$CODEBUILD_SRC_DIR/${var.workloads_stack_path}\"",
          local.terraform_init,
          "terraform plan -lock-timeout=5m -out=release.tfplan",
          "echo '===== Plan to approve =====' && terraform show -no-color release.tfplan",
        ]
      }
    }
    artifacts = {
      "base-directory" = "$CODEBUILD_SRC_DIR"
      files            = ["**/*"]
      "exclude-paths"  = ["**/.terraform/**"]
    }
  })

  apply_buildspec = yamlencode({
    version = "0.2"
    env     = { shell = "bash" }
    phases = {
      build = {
        commands = [
          "set -euo pipefail",
          "cd \"$CODEBUILD_SRC_DIR/${var.workloads_stack_path}\"",
          local.terraform_init,
          "terraform apply -lock-timeout=5m release.tfplan",
        ]
      }
    }
  })
}

resource "aws_codebuild_project" "plan" {
  name           = "${local.identifier}-plan"
  description    = "Plans the production workloads stack from a release bundle (ADR-0030)."
  service_role   = aws_iam_role.plan.arn
  encryption_key = aws_kms_key.release.arn
  build_timeout  = 30

  source {
    type      = "CODEPIPELINE"
    buildspec = local.plan_buildspec
  }

  artifacts {
    type = "CODEPIPELINE"
  }

  environment {
    type                        = "LINUX_CONTAINER"
    compute_type                = "BUILD_GENERAL1_SMALL"
    image                       = var.runner_image
    image_pull_credentials_type = "SERVICE_ROLE"
    privileged_mode             = false
  }

  logs_config {
    cloudwatch_logs {
      group_name = aws_cloudwatch_log_group.plan.name
    }
    s3_logs {
      status = "DISABLED"
    }
  }
}

resource "aws_codebuild_project" "apply" {
  name           = "${local.identifier}-apply"
  description    = "Applies exactly the plan the owner approved (ADR-0023, ADR-0030)."
  service_role   = aws_iam_role.apply.arn
  encryption_key = aws_kms_key.release.arn
  build_timeout  = 60

  source {
    type      = "CODEPIPELINE"
    buildspec = local.apply_buildspec
  }

  artifacts {
    type = "CODEPIPELINE"
  }

  environment {
    type                        = "LINUX_CONTAINER"
    compute_type                = "BUILD_GENERAL1_SMALL"
    image                       = var.runner_image
    image_pull_credentials_type = "SERVICE_ROLE"
    privileged_mode             = false
  }

  logs_config {
    cloudwatch_logs {
      group_name = aws_cloudwatch_log_group.apply.name
    }
    s3_logs {
      status = "DISABLED"
    }
  }
}
