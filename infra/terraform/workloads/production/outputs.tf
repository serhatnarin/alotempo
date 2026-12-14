output "cloudflared_service" {
  description = "Connector ECS service name and running task definition."
  value       = one(module.workloads[*].cloudflared_service)
}

output "web_service" {
  description = "Web ECS service name, running task definition and image."
  value       = one(module.workloads[*].web_service)
}
