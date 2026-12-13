output "cloudflared_service" {
  description = "Connector ECS service name and running task definition."
  value = {
    name            = aws_ecs_service.cloudflared.name
    task_definition = aws_ecs_task_definition.cloudflared.arn
  }
}

output "web_service" {
  description = "Web ECS service name, running task definition and image."
  value = {
    name            = aws_ecs_service.web.name
    task_definition = aws_ecs_task_definition.web.arn
    image           = local.app_image
  }
}
