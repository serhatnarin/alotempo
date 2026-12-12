data "aws_caller_identity" "current" {}
data "aws_partition" "current" {}

locals {
  account_id    = data.aws_caller_identity.current.account_id
  partition     = data.aws_partition.current.partition
  iam_prefix    = "arn:${local.partition}:iam::${local.account_id}"
  boundary_name = "alotempo-workload-boundary"
  boundary_arn  = "${local.iam_prefix}:policy${var.iam_path}${local.boundary_name}"
  deploy_role   = "alotempo-terraform-deploy"
}

# --- Account-wide secure defaults ------------------------------------------
resource "aws_ebs_encryption_by_default" "this" {
  enabled = true
}

resource "aws_s3_account_public_access_block" "this" {
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_ec2_instance_metadata_defaults" "this" {
  http_tokens                 = "required"
  http_put_response_hop_limit = 2
  http_endpoint               = "enabled"
  instance_metadata_tags      = "disabled"
}

# --- Who may deploy ---------------------------------------------------------
# Only the management-account CI role (itself reachable only from main of the
# alotempo repository via GitHub OIDC, ADR-0020) may assume the deploy role.
# Terraform state stays in the management account's state bucket.
data "aws_iam_policy_document" "deploy_trust" {
  statement {
    actions = ["sts:AssumeRole", "sts:TagSession"]
    principals {
      type        = "AWS"
      identifiers = [var.ci_role_arn]
    }
  }
}

# --- Permissions boundary for every workload role ---------------------------
# Roles created by the deploy role must carry this boundary, so no role in the
# account can ever exceed it, escalate through IAM, or touch the baseline.
data "aws_iam_policy_document" "boundary" {
  # A boundary grants nothing by itself; it caps what attached policies can
  # grant. Only the AWS services alotempo runs on are within the cap.
  statement {
    sid       = "AllowAlotempoServices"
    actions   = [for s in var.workload_services : "${s}:*"]
    resources = ["*"]
  }

  # Workload roles never administer IAM, but ECS and the release pipeline
  # (ADR-0030) must hand pre-created alotempo roles to their services.
  statement {
    sid       = "PassAlotempoRolesToWorkloadServicesOnly"
    actions   = ["iam:PassRole"]
    resources = ["${local.iam_prefix}:role${var.iam_path}*"]
    condition {
      test     = "StringEquals"
      variable = "iam:PassedToService"
      values   = ["ecs-tasks.amazonaws.com", "codebuild.amazonaws.com", "codepipeline.amazonaws.com"]
    }
  }

  statement {
    sid    = "DenyIdentityAndAccountAdministration"
    effect = "Deny"
    actions = [
      "iam:CreateUser", "iam:CreateAccessKey", "iam:CreateLoginProfile",
      "iam:CreateOpenIDConnectProvider", "iam:DeleteOpenIDConnectProvider", "iam:UpdateOpenIDConnectProviderThumbprint",
      "iam:CreateSAMLProvider", "iam:DeleteSAMLProvider",
      "organizations:*", "account:*",
    ]
    resources = ["*"]
  }

  statement {
    sid    = "ProtectBaseline"
    effect = "Deny"
    actions = [
      "iam:DeletePolicy", "iam:CreatePolicyVersion", "iam:DeletePolicyVersion", "iam:SetDefaultPolicyVersion",
      "iam:DeleteRole", "iam:UpdateAssumeRolePolicy", "iam:PutRolePolicy", "iam:DeleteRolePolicy",
      "iam:AttachRolePolicy", "iam:DetachRolePolicy", "iam:DeleteRolePermissionsBoundary", "iam:PutRolePermissionsBoundary",
    ]
    resources = [
      local.boundary_arn,
      "${local.iam_prefix}:role/${local.deploy_role}",
      "${local.iam_prefix}:role/alotempo-bootstrap-admin",
    ]
  }
}

resource "aws_iam_policy" "boundary" {
  name        = local.boundary_name
  path        = var.iam_path
  description = "Maximum permissions for any role Terraform creates in alotempo-${var.account_name}."
  policy      = data.aws_iam_policy_document.boundary.json
}

# --- Deploy role used by GitHub Actions -------------------------------------
data "aws_iam_policy_document" "deploy_iam" {
  statement {
    sid = "ManageRolesAndPoliciesOnlyUnderAlotempoPath"
    actions = [
      "iam:CreatePolicy", "iam:DeletePolicy", "iam:CreatePolicyVersion", "iam:DeletePolicyVersion",
      "iam:TagPolicy", "iam:UntagPolicy",
      "iam:DeleteRole", "iam:UpdateRole", "iam:UpdateRoleDescription", "iam:TagRole", "iam:UntagRole",
      "iam:PutRolePolicy", "iam:DeleteRolePolicy", "iam:AttachRolePolicy", "iam:DetachRolePolicy",
      "iam:UpdateAssumeRolePolicy",
      "iam:CreateInstanceProfile", "iam:DeleteInstanceProfile", "iam:AddRoleToInstanceProfile",
      "iam:RemoveRoleFromInstanceProfile", "iam:TagInstanceProfile", "iam:UntagInstanceProfile",
    ]
    resources = [
      "${local.iam_prefix}:role${var.iam_path}*",
      "${local.iam_prefix}:policy${var.iam_path}*",
      "${local.iam_prefix}:instance-profile${var.iam_path}*",
    ]
  }

  statement {
    sid       = "CreateRolesOnlyWithTheBoundary"
    actions   = ["iam:CreateRole", "iam:PutRolePermissionsBoundary"]
    resources = ["${local.iam_prefix}:role${var.iam_path}*"]
    condition {
      test     = "StringEquals"
      variable = "iam:PermissionsBoundary"
      values   = [local.boundary_arn]
    }
  }

  statement {
    sid       = "PassOnlyAlotempoRoles"
    actions   = ["iam:PassRole"]
    resources = ["${local.iam_prefix}:role${var.iam_path}*"]
  }

  # AWS Config records through its service-linked role (ADR-0026).
  statement {
    sid       = "PassConfigServiceLinkedRoleToConfigOnly"
    actions   = ["iam:PassRole"]
    resources = ["${local.iam_prefix}:role/aws-service-role/config.amazonaws.com/AWSServiceRoleForConfig"]
    condition {
      test     = "StringEquals"
      variable = "iam:PassedToService"
      values   = ["config.amazonaws.com"]
    }
  }

  statement {
    sid       = "ServiceLinkedRoles"
    actions   = ["iam:CreateServiceLinkedRole", "iam:DeleteServiceLinkedRole", "iam:GetServiceLinkedRoleDeletionStatus", "iam:TagRole", "iam:UntagRole"]
    resources = ["${local.iam_prefix}:role/aws-service-role/*"]
  }

  statement {
    sid       = "ReadIamInThisAccount"
    actions   = ["iam:Get*", "iam:List*"]
    resources = ["${local.iam_prefix}:*"]
  }

  # CI proves the release roles can do everything a release needs before it
  # hands a release over (scripts/check-release-permissions.py).
  statement {
    sid       = "SimulateAlotempoRoles"
    actions   = ["iam:SimulatePrincipalPolicy", "iam:GetContextKeysForPrincipalPolicy"]
    resources = ["${local.iam_prefix}:role${var.iam_path}*"]
  }

  statement {
    sid       = "ListIamCollections"
    actions   = ["iam:ListRoles", "iam:ListPolicies", "iam:ListInstanceProfiles", "iam:ListOpenIDConnectProviders"]
    resources = ["*"]
  }

  statement {
    sid       = "NeverRemoveOrEditTheBoundary"
    effect    = "Deny"
    actions   = ["iam:DeleteRolePermissionsBoundary", "iam:CreatePolicyVersion", "iam:DeletePolicy", "iam:SetDefaultPolicyVersion"]
    resources = [local.boundary_arn, "${local.iam_prefix}:role${var.iam_path}*"]
    condition {
      test     = "StringEquals"
      variable = "aws:ResourceAccount"
      values   = [local.account_id]
    }
  }

  # CI may start a production release but never approve it or run release
  # builds itself (ADR-0023, ADR-0030).
  statement {
    sid       = "NeverApproveOrRunReleases"
    effect    = "Deny"
    actions   = ["codepipeline:PutApprovalResult", "codebuild:StartBuild", "codebuild:StartBuildBatch", "codebuild:RetryBuild", "codebuild:RetryBuildBatch"]
    resources = ["*"]
  }
}

resource "aws_iam_role" "deploy" {
  name                 = local.deploy_role
  description          = "CI (main of alotempo, via the management CI role) deploys alotempo-${var.account_name} with Terraform."
  assume_role_policy   = data.aws_iam_policy_document.deploy_trust.json
  max_session_duration = 3600
}

resource "aws_iam_role_policy_attachment" "deploy_power_user" {
  role       = aws_iam_role.deploy.name
  policy_arn = "arn:${local.partition}:iam::aws:policy/PowerUserAccess"
}

resource "aws_iam_role_policy" "deploy_iam" {
  name   = "scoped-iam"
  role   = aws_iam_role.deploy.id
  policy = data.aws_iam_policy_document.deploy_iam.json
}

# The security account is delegated administrator for GuardDuty, Security
# Hub, CloudTrail, Config and Access Analyzer (ADR-0026). Those services need
# the caller to read the organization's structure; PowerUserAccess excludes
# it. Read-only: no Organizations change is possible from a member account.
data "aws_iam_policy_document" "deploy_organization_read" {
  count = var.organization_read_access ? 1 : 0

  # These calls have no resource-level permissions in AWS Organizations.
  statement {
    sid = "ReadOrganizationWideLists"
    actions = [
      "organizations:DescribeOrganization",
      "organizations:ListAccounts",
      "organizations:ListRoots",
      "organizations:ListAWSServiceAccessForOrganization",
      "organizations:ListDelegatedAdministrators",
      "organizations:ListPolicies",
    ]
    resources = ["*"]
  }

  statement {
    sid = "ReadThisOrganizationsResources"
    actions = [
      "organizations:DescribeAccount",
      "organizations:DescribeOrganizationalUnit",
      "organizations:DescribePolicy",
      "organizations:ListAccountsForParent",
      "organizations:ListChildren",
      "organizations:ListDelegatedServicesForAccount",
      "organizations:ListOrganizationalUnitsForParent",
      "organizations:ListParents",
      "organizations:ListPoliciesForTarget",
      "organizations:ListTagsForResource",
      "organizations:ListTargetsForPolicy",
    ]
    resources = [
      "arn:${local.partition}:organizations::*:account/${var.organization_id}/*",
      "arn:${local.partition}:organizations::*:ou/${var.organization_id}/*",
      "arn:${local.partition}:organizations::*:root/${var.organization_id}/*",
      "arn:${local.partition}:organizations::*:policy/${var.organization_id}/*",
      "arn:${local.partition}:organizations::aws:policy/*",
    ]
  }
}

resource "aws_iam_role_policy" "deploy_organization_read" {
  count  = var.organization_read_access ? 1 : 0
  name   = "organization-read"
  role   = aws_iam_role.deploy.id
  policy = data.aws_iam_policy_document.deploy_organization_read[0].json
}
