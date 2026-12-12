# Public web entry through a Cloudflare Tunnel (ADR-0025): cloudflared
# tasks in private subnets dial out to Cloudflare, so no load balancer,
# public IP or inbound port exists for the application.

data "aws_caller_identity" "current" {}
data "aws_partition" "current" {}
data "aws_region" "current" {}

locals {
  identifier = "alotempo-${var.name}"
  log_group  = "/alotempo/${var.name}/cloudflared"
}

resource "cloudflare_zero_trust_tunnel_cloudflared" "this" {
  account_id = var.cloudflare_account_id
  name       = local.identifier
  # Remotely managed: ingress rules live in Terraform below; Cloudflare
  # generates the tunnel secret, which never enters Terraform state.
  config_src = "cloudflare"
}

resource "cloudflare_zero_trust_tunnel_cloudflared_config" "this" {
  account_id = var.cloudflare_account_id
  tunnel_id  = cloudflare_zero_trust_tunnel_cloudflared.this.id
  config = {
    ingress = [
      {
        hostname = var.hostname
        service  = var.origin_service
        origin_request = {
          connect_timeout = 10
          tls_timeout     = 10
          http2_origin    = false
        }
      },
      {
        service = "http_status:404"
      },
    ]
  }
}

resource "cloudflare_dns_record" "this" {
  zone_id = var.cloudflare_zone_id
  name    = var.hostname
  type    = "CNAME"
  content = "${cloudflare_zero_trust_tunnel_cloudflared.this.id}.cfargotunnel.com"
  proxied = true
  ttl     = 1
  comment = "alotempo ${var.name} web entry (Cloudflare Tunnel, Terraform-managed)"
}

# Key for the SecureString parameter that holds the tunnel token. CI writes
# the token straight from the Cloudflare API into SSM after each apply, so
# it is never stored in Terraform state, code or logs.
resource "aws_kms_key" "edge" {
  description             = "${local.identifier} Cloudflare Tunnel token"
  enable_key_rotation     = true
  deletion_window_in_days = 30
  policy = jsonencode({
    Version = "2012-10-17"
    Statement = [
      {
        Sid       = "AccountAdministration"
        Effect    = "Allow"
        Principal = { AWS = "arn:${data.aws_partition.current.partition}:iam::${data.aws_caller_identity.current.account_id}:root" }
        Action    = "kms:*"
        Resource  = "*"
      },
      {
        Sid       = "CloudWatchLogsForConnectorLogsOnly"
        Effect    = "Allow"
        Principal = { Service = "logs.${data.aws_region.current.region}.amazonaws.com" }
        Action    = ["kms:Encrypt", "kms:Decrypt", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
        Resource  = "*"
        Condition = {
          ArnLike = {
            "kms:EncryptionContext:aws:logs:arn" = "arn:${data.aws_partition.current.partition}:logs:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:log-group:${local.log_group}"
          }
        }
      },
    ]
  })
}

resource "aws_kms_alias" "edge" {
  name          = "alias/${local.identifier}-edge"
  target_key_id = aws_kms_key.edge.key_id
}
