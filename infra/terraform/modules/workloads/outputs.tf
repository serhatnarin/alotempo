output "cloudflared_service" {
  description = "Connector ECS service name and running task definition."
  value = {
    name            = aws_ecs_service.cloudflared.name
    task_definition = aws_ecs_task_definition.cloudflared.arn
  }
}
