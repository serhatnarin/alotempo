resource "aws_db_subnet_group" "this" {
  name        = local.identifier
  description = "${local.identifier} data-tier subnets"
  subnet_ids  = var.subnet_ids
}

resource "aws_security_group" "db" {
  name        = "${local.identifier}-postgres"
  description = "PostgreSQL for ${local.identifier}; reachable only from application workloads"
  vpc_id      = var.vpc_id
}

resource "aws_vpc_security_group_ingress_rule" "from_clients" {
  for_each                     = toset(var.client_security_group_ids)
  security_group_id            = aws_security_group.db.id
  description                  = "PostgreSQL from application workloads"
  ip_protocol                  = "tcp"
  from_port                    = 5432
  to_port                      = 5432
  referenced_security_group_id = each.value
}

# No egress rule: the database never initiates connections.

resource "aws_db_parameter_group" "this" {
  # Prefix, not a fixed name: create_before_destroy needs the replacement
  # group to coexist with the old one while the instance switches over.
  name_prefix = "${local.identifier}-postgres18-"
  family      = "postgres18"
  description = "${local.identifier} PostgreSQL 18 hardening"

  parameter {
    name  = "rds.force_ssl"
    value = "1"
  }
  parameter {
    name  = "ssl_min_protocol_version"
    value = "TLSv1.2"
  }
  parameter {
    name  = "password_encryption"
    value = "scram-sha-256"
  }
  parameter {
    name  = "log_connections"
    value = "receipt,authentication,authorization"
  }
  parameter {
    name  = "log_disconnections"
    value = "1"
  }
  # Keep statement text (and any PII in bind values) out of logs
  # (rulebook 04): errors are logged without the failing statement.
  parameter {
    name  = "log_min_error_statement"
    value = "panic"
  }
  parameter {
    name  = "log_statement"
    value = "none"
  }
  parameter {
    name  = "log_min_duration_statement"
    value = "-1"
  }
  parameter {
    name  = "log_error_verbosity"
    value = "terse"
  }
  parameter {
    name         = "shared_preload_libraries"
    value        = "pg_stat_statements"
    apply_method = "pending-reboot"
  }

  lifecycle {
    create_before_destroy = true
  }
}

resource "aws_cloudwatch_log_group" "exports" {
  for_each          = toset(local.log_exports)
  name              = "/aws/rds/instance/${local.identifier}/${each.value}"
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.db.arn
}

locals {
  log_exports = ["postgresql", "upgrade", "iam-db-auth-error"]
}

# ADR-0051: the instance exists unless the environment hibernates. Its final
# snapshot is named by the lifecycle so the same snapshot restores it later;
# the key, subnet group, parameter group, security group and log groups stay.
resource "aws_db_instance" "this" {
  # checkov:skip=CKV_AWS_293: EXC-010 protection is lifted only in the reviewed "hibernating" lifecycle state (ADR-0051)
  count = var.instance_enabled ? 1 : 0

  identifier     = local.identifier
  engine         = "postgres"
  engine_version = "18"
  instance_class = var.instance_class

  db_name  = "alotempo"
  username = "alotempo_admin"
  # Master password generated, stored and rotated by RDS in Secrets Manager;
  # it never appears in Terraform state, code or CI logs.
  manage_master_user_password   = true
  master_user_secret_kms_key_id = aws_kms_key.db.arn

  storage_type          = "gp3"
  allocated_storage     = var.allocated_storage_gb
  max_allocated_storage = var.max_allocated_storage_gb
  storage_encrypted     = true
  kms_key_id            = aws_kms_key.db.arn

  multi_az               = true
  db_subnet_group_name   = aws_db_subnet_group.this.name
  vpc_security_group_ids = [aws_security_group.db.id]
  publicly_accessible    = false
  network_type           = "IPV4"
  ca_cert_identifier     = "rds-ca-ecc384-g1"
  parameter_group_name   = aws_db_parameter_group.this.name

  iam_database_authentication_enabled = true

  backup_retention_period  = var.backup_retention_days
  backup_window            = "01:00-02:00"
  maintenance_window       = "sun:02:30-sun:03:30"
  copy_tags_to_snapshot    = true
  delete_automated_backups = !var.keep_final_snapshot

  deletion_protection = var.deletion_protection
  # Only a decommissioning environment whose lifecycle names no snapshot
  # discards its data (ADR-0051); every other deletion writes a snapshot.
  skip_final_snapshot       = !var.keep_final_snapshot
  final_snapshot_identifier = var.keep_final_snapshot ? coalesce(var.snapshot, "${local.identifier}-final") : null
  # Restores a hibernated database; an existing instance is never rebuilt
  # because the lifecycle names a new snapshot (see lifecycle below).
  snapshot_identifier = var.snapshot

  auto_minor_version_upgrade  = true
  allow_major_version_upgrade = false
  apply_immediately           = false

  performance_insights_enabled          = true
  performance_insights_kms_key_id       = aws_kms_key.db.arn
  performance_insights_retention_period = 7
  monitoring_interval                   = 60
  monitoring_role_arn                   = aws_iam_role.monitoring.arn

  enabled_cloudwatch_logs_exports = local.log_exports

  depends_on = [aws_cloudwatch_log_group.exports]

  lifecycle {
    # The snapshot only matters when the instance is created. Naming the
    # next hibernation snapshot must not replace a running database.
    ignore_changes = [snapshot_identifier]
  }
}

moved {
  from = aws_db_instance.this
  to   = aws_db_instance.this[0]
}
