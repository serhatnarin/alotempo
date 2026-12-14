# Identities of the web service and the migration task (ADR-0036). Each has
# its own execution role (what ECS needs to start it) and task role (what
# the code may do), so the web service can never read the database master
# secret or connect as the schema owner.

data "aws_iam_policy_document" "ecs_tasks_trust" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["ecs-tasks.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [local.account]
    }
  }
}

# --- Web service -------------------------------------------------------------------
data "aws_iam_policy_document" "web_execution" {
  source_policy_documents = [data.aws_iam_policy_document.web_execution_base.json]

  statement {
    sid       = "WriteWebLogs"
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents"]
    resources = ["${aws_cloudwatch_log_group.web.arn}:*"]
  }
}

resource "aws_iam_role" "web_execution" {
  name                 = "${local.identifier}-web-execution"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.ecs_tasks_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "web_execution" {
  name   = "start-web"
  role   = aws_iam_role.web_execution.id
  policy = data.aws_iam_policy_document.web_execution.json
}

data "aws_iam_policy_document" "web_task" {
  dynamic "statement" {
    for_each = local.database_present ? [1] : []
    content {
      sid       = "ConnectAsTheApplicationRoleOnly"
      actions   = ["rds-db:connect"]
      resources = ["${local.db_user_arn}/alotempo_app"]
    }
  }

  # Platform e-mail (ADR-0040): only from the platform sender, only through
  # the configuration set that enforces TLS and suppression.
  statement {
    sid       = "SendPlatformEmail"
    actions   = ["ses:SendEmail"]
    resources = [var.email.identity_arn, var.email.configuration_set_arn]
    condition {
      test     = "StringEquals"
      variable = "ses:FromAddress"
      values   = [var.email.from_address]
    }
  }
}

resource "aws_iam_role" "web_task" {
  name                 = "${local.identifier}-web-task"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.ecs_tasks_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "web_task" {
  name   = "web-runtime"
  role   = aws_iam_role.web_task.id
  policy = data.aws_iam_policy_document.web_task.json
}

# --- Migration task ---------------------------------------------------------------
data "aws_iam_policy_document" "migrate_execution" {
  source_policy_documents = [data.aws_iam_policy_document.web_execution_base.json]

  # Only a new database's first release signs the master in by password
  # (ADR-0049); afterwards the secret never reaches the task.
  dynamic "statement" {
    for_each = local.database_present && var.database_admin_sign_in == "password" ? [1] : []
    content {
      sid       = "ReadTheDatabaseMasterSecret"
      actions   = ["secretsmanager:GetSecretValue"]
      resources = [var.database.master_secret_arn]
    }
  }
  dynamic "statement" {
    for_each = local.database_present && var.database_admin_sign_in == "password" ? [1] : []
    content {
      sid       = "DecryptTheDatabaseMasterSecret"
      actions   = ["kms:Decrypt"]
      resources = [var.database.kms_key_arn]
    }
  }
  statement {
    sid       = "WriteMigrationLogs"
    actions   = ["logs:CreateLogStream", "logs:PutLogEvents"]
    resources = ["${aws_cloudwatch_log_group.migrate.arn}:*"]
  }
}

# Image pull and application key, shared by both execution roles.
data "aws_iam_policy_document" "web_execution_base" {
  statement {
    sid       = "PullTheAppImage"
    actions   = ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"]
    resources = [local.app_image_arn]
  }
  # GuardDuty Runtime Monitoring (ADR-0026) adds its agent to every task;
  # without this pull the agent never starts and the task runs unwatched.
  statement {
    sid       = "PullTheGuardDutyAgent"
    actions   = ["ecr:BatchGetImage", "ecr:GetDownloadUrlForLayer", "ecr:BatchCheckLayerAvailability"]
    resources = [local.guardduty_agent_arn]
  }
  statement {
    sid       = "RegistrySignIn"
    actions   = ["ecr:GetAuthorizationToken"]
    resources = ["*"]
  }
  statement {
    sid       = "ReadTheApplicationKey"
    actions   = ["ssm:GetParameters"]
    resources = [aws_ssm_parameter.app_key.arn]
  }
  statement {
    sid       = "DecryptTheApplicationKey"
    actions   = ["kms:Decrypt"]
    resources = [aws_kms_key.web.arn]
  }
}

resource "aws_iam_role" "migrate_execution" {
  name                 = "${local.identifier}-migrate-execution"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.ecs_tasks_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

resource "aws_iam_role_policy" "migrate_execution" {
  name   = "start-migrate"
  role   = aws_iam_role.migrate_execution.id
  policy = data.aws_iam_policy_document.migrate_execution.json
}

data "aws_iam_policy_document" "migrate_task" {
  count = local.database_present ? 1 : 0

  statement {
    sid       = "ConnectAsTheSchemaOwner"
    actions   = ["rds-db:connect"]
    resources = ["${local.db_user_arn}/alotempo_owner"]
  }
  # The master user runs db:bootstrap-roles. Once it has created the roles
  # it is a member of rds_iam and signs in only with a token (ADR-0049);
  # this task already holds the master's identity, so this adds no reach.
  dynamic "statement" {
    for_each = var.database_admin_sign_in == "iam" ? [1] : []
    content {
      sid       = "ConnectAsTheMasterForRoleBootstrap"
      actions   = ["rds-db:connect"]
      resources = ["${local.db_user_arn}/${var.database.master_username}"]
    }
  }
}

resource "aws_iam_role" "migrate_task" {
  name                 = "${local.identifier}-migrate-task"
  path                 = "/alotempo/"
  assume_role_policy   = data.aws_iam_policy_document.ecs_tasks_trust.json
  permissions_boundary = data.aws_iam_policy.boundary.arn
}

# The migration task only ever talks to the database, so while there is
# none (hibernation) its role holds no permissions at all.
resource "aws_iam_role_policy" "migrate_task" {
  count  = local.database_present ? 1 : 0
  name   = "migrate-runtime"
  role   = aws_iam_role.migrate_task.id
  policy = data.aws_iam_policy_document.migrate_task[0].json
}

moved {
  from = aws_iam_role_policy.migrate_task
  to   = aws_iam_role_policy.migrate_task[0]
}
