# Cloudflare Tunnel connector (ADR-0025): dials out to Cloudflare and
# forwards requests for the environment's hostname to in-VPC origins. No
# inbound port, public IP or load balancer exists.

resource "aws_security_group" "cloudflared" {
  name        = "${local.identifier}-cloudflared"
  description = "cloudflared: no inbound; outbound to the Cloudflare edge and HTTPS only"
  vpc_id      = local.p["vpc-id"]

  tags = { Name = "${local.identifier}-cloudflared" }
}

# Cloudflare Tunnel uses port 7844 (QUIC over UDP, HTTP/2 over TCP as
# fallback) and HTTPS for its API.
resource "aws_vpc_security_group_egress_rule" "cloudflared_quic" {
  security_group_id = aws_security_group.cloudflared.id
  description       = "Cloudflare Tunnel QUIC"
  ip_protocol       = "udp"
  from_port         = 7844
  to_port           = 7844
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_vpc_security_group_egress_rule" "cloudflared_http2" {
  security_group_id = aws_security_group.cloudflared.id
  description       = "Cloudflare Tunnel HTTP/2 fallback"
  ip_protocol       = "tcp"
  from_port         = 7844
  to_port           = 7844
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_vpc_security_group_egress_rule" "cloudflared_https" {
  security_group_id = aws_security_group.cloudflared.id
  description       = "Cloudflare API"
  ip_protocol       = "tcp"
  from_port         = 443
  to_port           = 443
  cidr_ipv4         = "0.0.0.0/0"
}

resource "aws_ecs_task_definition" "cloudflared" {
  family                   = "${local.identifier}-cloudflared"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = var.cloudflared_cpu
  memory                   = var.cloudflared_memory_mib
  execution_role_arn       = local.p["cloudflared/execution-role-arn"]

  runtime_platform {
    operating_system_family = "LINUX"
    cpu_architecture        = "ARM64"
  }

  container_definitions = jsonencode([{
    name                   = "cloudflared"
    image                  = "${local.p["cloudflared/image-repository"]}@${var.cloudflared_image.digest}"
    essential              = true
    readonlyRootFilesystem = true
    command                = ["tunnel", "--no-autoupdate", "--loglevel", "info", "--metrics", "127.0.0.1:2000", "run"]
    secrets = [{
      name      = "TUNNEL_TOKEN"
      valueFrom = local.p["cloudflared/tunnel-token-param"]
    }]
    stopTimeout = 30
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = local.p["cloudflared/log-group-name"]
        awslogs-region        = data.aws_region.current.region
        awslogs-stream-prefix = "cloudflared"
      }
    }
    dockerLabels = {
      "alotempo.image-tag" = var.cloudflared_image.tag
    }
  }])
}

resource "aws_ecs_service" "cloudflared" {
  name                    = "cloudflared"
  cluster                 = local.p["cluster-name"]
  task_definition         = aws_ecs_task_definition.cloudflared.arn
  desired_count           = var.cloudflared_desired_count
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
    security_groups  = [aws_security_group.cloudflared.id]
    assign_public_ip = false
  }

  # Client of the environment's Service Connect namespace, so the tunnel's
  # origin http://web:8080 resolves to healthy web tasks (ADR-0036).
  service_connect_configuration {
    enabled   = true
    namespace = local.p["service-connect/namespace-arn"]
  }

  # A Service Connect client learns the namespace's endpoints only when its
  # tasks start, so connector tasks started before the web service existed
  # (or before its endpoint changed) answer the tunnel with 502. Roll the
  # connectors, one task at a time with the minimum above, whenever the web
  # service or its published endpoint changes.
  force_new_deployment = true
  triggers = {
    web_endpoint = sha256(jsonencode({
      service  = aws_ecs_service.web.id
      endpoint = aws_ecs_service.web.service_connect_configuration
    }))
  }
}
