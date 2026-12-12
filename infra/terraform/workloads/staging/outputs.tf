output "cloudflared_service" {
  description = "Connector ECS service name and running task definition."
  value       = module.workloads.cloudflared_service
}
