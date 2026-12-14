# Platform facts read by the workloads stack (ADR-0030), which never reads
# another stack's state.
locals {
  platform_parameters = {
    "web/execution-role-arn"        = aws_iam_role.web_execution.arn
    "web/task-role-arn"             = aws_iam_role.web_task.arn
    "web/log-group-name"            = aws_cloudwatch_log_group.web.name
    "web/app-key-param"             = aws_ssm_parameter.app_key.arn
    "web/app-url"                   = var.app_url
    "web/image-repository"          = "${local.account}.dkr.ecr.${local.region}.amazonaws.com/alotempo/app"
    "migrate/execution-role-arn"    = aws_iam_role.migrate_execution.arn
    "migrate/task-role-arn"         = aws_iam_role.migrate_task.arn
    "migrate/log-group-name"        = aws_cloudwatch_log_group.migrate.name
    "service-connect/namespace-arn" = aws_service_discovery_http_namespace.this.arn
    "mail/from-address"             = var.email.from_address
    "mail/configuration-set"        = var.email.configuration_set_name
    # One JSON document so the workloads stack can read it before the
    # console is configured (SSM refuses empty values); empty strings keep
    # the console switched off.
    "console/settings" = jsonencode(var.platform_console != null ? var.platform_console : {
      host                 = ""
      idp_entity_id        = ""
      idp_sso_url          = ""
      idp_certificate_body = ""
    })
  }
}

# Database facts exist only while there is a database (ADR-0051); the
# workloads stack reads none of them while the environment hibernates.
locals {
  database_parameters = local.database_present ? {
    "database/host"              = var.database.endpoint
    "database/port"              = tostring(var.database.port)
    "database/master-secret-arn" = var.database.master_secret_arn
    "database/master-username"   = var.database.master_username
    "database/admin-sign-in"     = var.database_admin_sign_in
    "database/security-group-id" = var.database.security_group_id
  } : {}
}

resource "aws_ssm_parameter" "platform" {
  for_each    = merge(local.platform_parameters, local.database_parameters)
  name        = "/alotempo/${var.name}/platform/${each.key}"
  description = "Platform fact for the alotempo workloads stack (ADR-0030, ADR-0036)."
  type        = "SecureString"
  key_id      = aws_kms_key.web.arn
  value       = each.value
}
