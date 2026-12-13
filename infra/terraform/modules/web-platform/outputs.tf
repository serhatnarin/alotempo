output "service_connect_namespace_arn" {
  description = "ECS Service Connect namespace of the environment."
  value       = aws_service_discovery_http_namespace.this.arn
}

output "kms_key_arn" {
  description = "Key of the web platform parameters, logs and application key."
  value       = aws_kms_key.web.arn
}
