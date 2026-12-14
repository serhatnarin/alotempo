data "aws_caller_identity" "current" {}
data "aws_region" "current" {}
data "aws_partition" "current" {}

locals {
  identifier = "alotempo-${var.name}"
  account_id = data.aws_caller_identity.current.account_id
  region     = data.aws_region.current.region
  partition  = data.aws_partition.current.partition
  log_types  = ["slow-log", "engine-log"]
}

resource "aws_kms_key" "cache" {
  description             = "${local.identifier} Valkey data, snapshots and logs"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = "arn:${local.partition}:iam::${local.account_id}:root" }
        Action    = "kms:*"
        Resource  = "*"
      },
      {
        Sid       = "CloudWatchLogsForThisCacheOnly"
        Effect    = "Allow"
        Principal = { Service = "logs.${local.region}.amazonaws.com" }
        Action    = ["kms:Encrypt", "kms:Decrypt", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
        Resource  = "*"
        Condition = {
          ArnLike = {
            "kms:EncryptionContext:aws:logs:arn" = "arn:${local.partition}:logs:${local.region}:${local.account_id}:log-group:/alotempo/${var.name}/valkey/*"
          }
        }
      },
    ]
  })
}

resource "aws_kms_alias" "cache" {
  name          = "alias/${local.identifier}-valkey"
  target_key_id = aws_kms_key.cache.key_id
}

resource "aws_elasticache_subnet_group" "this" {
  name        = "${local.identifier}-valkey"
  description = "${local.identifier} data-tier subnets"
  subnet_ids  = var.subnet_ids
}

resource "aws_security_group" "cache" {
  name        = "${local.identifier}-valkey"
  description = "Valkey for ${local.identifier}; reachable only from application workloads"
  vpc_id      = var.vpc_id
}

resource "aws_vpc_security_group_ingress_rule" "from_clients" {
  for_each                     = toset(var.client_security_group_ids)
  security_group_id            = aws_security_group.cache.id
  description                  = "Valkey from application workloads"
  ip_protocol                  = "tcp"
  from_port                    = 6379
  to_port                      = 6379
  referenced_security_group_id = each.value
}

# No egress rule: the cache never initiates connections.

resource "aws_cloudwatch_log_group" "this" {
  for_each          = toset(local.log_types)
  name              = "/alotempo/${var.name}/valkey/${each.value}"
  retention_in_days = var.log_retention_days
  kms_key_id        = aws_kms_key.cache.arn
}

# ADR-0051: removed while the environment hibernates. It holds only cache,
# sessions and queue data, so it returns empty; users, key, subnet group,
# security group and log groups stay.
resource "aws_elasticache_replication_group" "this" {
  count = var.enabled ? 1 : 0

  replication_group_id = "${local.identifier}-valkey"
  description          = "${local.identifier} cache, sessions and Horizon queues"
  engine               = "valkey"
  engine_version       = "9.1"
  node_type            = var.node_type
  num_cache_clusters   = var.node_count
  port                 = 6379

  subnet_group_name  = aws_elasticache_subnet_group.this.name
  security_group_ids = [aws_security_group.cache.id]
  network_type       = "ipv4"

  automatic_failover_enabled = true
  multi_az_enabled           = true

  at_rest_encryption_enabled = true
  kms_key_id                 = aws_kms_key.cache.arn
  transit_encryption_enabled = true
  transit_encryption_mode    = "required"
  user_group_ids             = [aws_elasticache_user_group.this.user_group_id]

  snapshot_retention_limit   = 7
  snapshot_window            = "00:00-01:00"
  maintenance_window         = "sun:03:30-sun:04:30"
  auto_minor_version_upgrade = true
  apply_immediately          = false

  dynamic "log_delivery_configuration" {
    for_each = toset(local.log_types)
    content {
      destination      = aws_cloudwatch_log_group.this[log_delivery_configuration.value].name
      destination_type = "cloudwatch-logs"
      log_format       = "json"
      log_type         = log_delivery_configuration.value
    }
  }
}

moved {
  from = aws_elasticache_replication_group.this
  to   = aws_elasticache_replication_group.this[0]
}
