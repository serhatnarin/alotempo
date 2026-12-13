# Web application and its migrations (ADR-0036). Each release first runs the
# migration task to completion (database roles, then schema changes as the
# owner), then rolls the web service to the same image. Migrations are
# backward compatible, so old tasks keep serving while new ones start.

data "aws_ecr_image" "app" {
  repository_name = "alotempo/app"
  image_tag       = var.app_image_tag
}

locals {
  app_image = "${local.p["web/image-repository"]}@${data.aws_ecr_image.app.image_digest}"

  # Laravel writes its caches at start-up; the root filesystem stays read-only.
  # Must equal the VOLUME list in web/Dockerfile (scripts/check-scratch-volumes.py):
  # only declared paths keep the image owner (uid 10001) in a Fargate bind volume.
  scratch_paths = {
    bootstrap-cache = "/app/bootstrap/cache"
    views           = "/app/storage/framework/views"
    framework-cache = "/app/storage/framework/cache"
    logs            = "/app/storage/logs"
    tmp             = "/tmp"
    caddy-data      = "/data"
    caddy-config    = "/config"
  }

  common_environment = [
    { name = "APP_URL", value = local.p["web/app-url"] },
    { name = "AWS_REGION", value = data.aws_region.current.region },
    { name = "DB_HOST", value = local.p["database/host"] },
    { name = "DB_PORT", value = local.p["database/port"] },
    { name = "DB_DATABASE", value = "alotempo" },
    { name = "DB_IAM_AUTH", value = "1" },
    { name = "SESSION_DRIVER", value = "database" },
    { name = "SESSION_SECURE_COOKIE", value = "true" },
    { name = "CACHE_STORE", value = "database" },
    { name = "QUEUE_CONNECTION", value = "sync" },
    { name = "FEATURE_PASSWORD_RESET", value = var.password_reset_enabled ? "1" : "0" },
    { name = "MAIL_MAILER", value = "ses-v2" },
    { name = "MAIL_FROM_ADDRESS", value = local.p["mail/from-address"] },
    { name = "MAIL_FROM_NAME", value = "alotempo" },
    { name = "SES_CONFIGURATION_SET", value = local.p["mail/configuration-set"] },
    # Platform console (ADR-0048); empty values keep it off.
    { name = "PLATFORM_ADMIN_HOST", value = local.console.host },
    { name = "PLATFORM_SAML_IDP_ENTITY_ID", value = local.console.idp_entity_id },
    { name = "PLATFORM_SAML_IDP_SSO_URL", value = local.console.idp_sso_url },
    { name = "PLATFORM_SAML_IDP_CERTIFICATE", value = local.console.idp_certificate_body },
  ]

  common_container = {
    image                  = local.app_image
    essential              = true
    readonlyRootFilesystem = true
    user                   = "10001"
    secrets                = [{ name = "APP_KEY", valueFrom = local.p["web/app-key-param"] }]
    mountPoints            = [for name, path in local.scratch_paths : { sourceVolume = name, containerPath = path, readOnly = false }]
    dockerLabels           = { "alotempo.image-tag" = var.app_image_tag }
  }
}

# --- Migration task ----------------------------------------------------------------
resource "aws_ecs_task_definition" "migrate" {
  family                   = "${local.identifier}-migrate"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = 512
  memory                   = 1024
  execution_role_arn       = local.p["migrate/execution-role-arn"]
  task_role_arn            = local.p["migrate/task-role-arn"]

  runtime_platform {
    operating_system_family = "LINUX"
    cpu_architecture        = "X86_64"
  }

  dynamic "volume" {
    for_each = local.scratch_paths
    content {
      name = volume.key
    }
  }

  container_definitions = jsonencode([merge(local.common_container, {
    name    = "migrate"
    command = ["sh", "-c", "php artisan db:bootstrap-roles --no-interaction && php artisan migrate --force --database=pgsql_owner --no-interaction"]
    environment = concat(local.common_environment, [
      { name = "DB_OWNER_USERNAME", value = "alotempo_owner" },
      { name = "DB_ADMIN_USERNAME", value = local.p["database/master-username"] },
      # ADR-0049: token sign-in once the master is a member of rds_iam.
      { name = "DB_ADMIN_IAM_AUTH", value = local.p["database/admin-sign-in"] == "iam" ? "1" : "0" },
    ])
    # The master password reaches the task only for a new database's first release.
    secrets = concat(local.common_container.secrets, local.p["database/admin-sign-in"] == "iam" ? [] : [
      { name = "DB_ADMIN_PASSWORD", valueFrom = "${local.p["database/master-secret-arn"]}:password::" },
    ])
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = local.p["migrate/log-group-name"]
        awslogs-region        = data.aws_region.current.region
        awslogs-stream-prefix = "migrate"
      }
    }
  })])
}

# Runs the migration task once per new task definition and fails the apply
# (before the web service changes) if it does not exit 0.
resource "terraform_data" "migrate" {
  triggers_replace = [aws_ecs_task_definition.migrate.arn]

  provisioner "local-exec" {
    command = "bash ${path.module}/scripts/run-migration-task.sh"
    environment = {
      CLUSTER         = local.p["cluster-name"]
      TASK_DEFINITION = aws_ecs_task_definition.migrate.arn
      SUBNETS         = local.p["app-subnet-ids"]
      SECURITY_GROUP  = aws_security_group.web.id
      ROLE_ARN        = var.run_task_role_arn
      AWS_REGION      = data.aws_region.current.region
      LOG_GROUP       = local.p["migrate/log-group-name"]
    }
  }
}

# --- Web service ------------------------------------------------------------------------
resource "aws_ecs_task_definition" "web" {
  family                   = "${local.identifier}-web"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = var.web_cpu
  memory                   = var.web_memory_mib
  execution_role_arn       = local.p["web/execution-role-arn"]
  task_role_arn            = local.p["web/task-role-arn"]

  runtime_platform {
    operating_system_family = "LINUX"
    cpu_architecture        = "X86_64"
  }

  dynamic "volume" {
    for_each = local.scratch_paths
    content {
      name = volume.key
    }
  }

  container_definitions = jsonencode([merge(local.common_container, {
    name = "web"
    portMappings = [{
      name          = "http"
      containerPort = 8080
      protocol      = "tcp"
      appProtocol   = "http"
    }]
    environment = concat(local.common_environment, [
      { name = "DB_USERNAME", value = "alotempo_app" },
    ])
    healthCheck = {
      command     = ["CMD", "php", "-r", "exit(@file_get_contents('http://127.0.0.1:8080/up') === false ? 1 : 0);"]
      interval    = 15
      timeout     = 5
      retries     = 3
      startPeriod = 30
    }
    stopTimeout = 30
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = local.p["web/log-group-name"]
        awslogs-region        = data.aws_region.current.region
        awslogs-stream-prefix = "web"
      }
    }
  })])
}

# --- Network policy -------------------------------------------------------------
# The web and migration tasks reach only PostgreSQL and HTTPS APIs; inbound
# traffic comes only from the tunnel connector.
resource "aws_security_group" "web" {
  name        = "${local.identifier}-web"
  description = "alotempo web and migration tasks: inbound only from the tunnel connector"
  vpc_id      = local.p["vpc-id"]

  tags = { Name = "${local.identifier}-web" }
}

resource "aws_vpc_security_group_egress_rule" "web_to_database" {
  security_group_id            = aws_security_group.web.id
  description                  = "PostgreSQL"
  ip_protocol                  = "tcp"
  from_port                    = tonumber(local.p["database/port"])
  to_port                      = tonumber(local.p["database/port"])
  referenced_security_group_id = local.p["database/security-group-id"]
}

resource "aws_vpc_security_group_egress_rule" "web_https" {
  security_group_id = aws_security_group.web.id
  description       = "HTTPS to AWS APIs (registry, logs, parameters, database auth tokens)"
  ip_protocol       = "tcp"
  from_port         = 443
  to_port           = 443
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_vpc_security_group_ingress_rule" "database_from_web" {
  security_group_id            = local.p["database/security-group-id"]
  description                  = "PostgreSQL from the web and migration tasks"
  ip_protocol                  = "tcp"
  from_port                    = tonumber(local.p["database/port"])
  to_port                      = tonumber(local.p["database/port"])
  referenced_security_group_id = aws_security_group.web.id
}

resource "aws_vpc_security_group_ingress_rule" "web_from_cloudflared" {
  security_group_id            = aws_security_group.web.id
  description                  = "HTTP from the tunnel connector (Service Connect)"
  ip_protocol                  = "tcp"
  from_port                    = 8080
  to_port                      = 8080
  referenced_security_group_id = aws_security_group.cloudflared.id
}

resource "aws_vpc_security_group_egress_rule" "cloudflared_to_web" {
  security_group_id            = aws_security_group.cloudflared.id
  description                  = "HTTP to the web service (Service Connect)"
  ip_protocol                  = "tcp"
  from_port                    = 8080
  to_port                      = 8080
  referenced_security_group_id = aws_security_group.web.id
}

resource "aws_ecs_service" "web" {
  name                    = "web"
  cluster                 = local.p["cluster-name"]
  task_definition         = aws_ecs_task_definition.web.arn
  desired_count           = var.web_desired_count
  launch_type             = "FARGATE"
  platform_version        = "LATEST"
  enable_ecs_managed_tags = true
  propagate_tags          = "SERVICE"
  wait_for_steady_state   = true

  deployment_minimum_healthy_percent = 100
  deployment_maximum_percent         = 200

  deployment_circuit_breaker {
    enable   = true
    rollback = true
  }

  network_configuration {
    subnets          = local.app_subnet_ids
    security_groups  = [aws_security_group.web.id]
    assign_public_ip = false
  }

  service_connect_configuration {
    enabled   = true
    namespace = local.p["service-connect/namespace-arn"]

    service {
      port_name      = "http"
      discovery_name = "web"
      client_alias {
        port     = 8080
        dns_name = "web"
      }
    }
  }

  depends_on = [terraform_data.migrate, aws_vpc_security_group_ingress_rule.web_from_cloudflared]
}
