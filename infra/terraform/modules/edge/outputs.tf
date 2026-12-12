output "tunnel_id" {
  description = "Cloudflare Tunnel ID."
  value       = cloudflare_zero_trust_tunnel_cloudflared.this.id
}

output "tunnel_token_parameter_name" {
  description = "SSM SecureString parameter that CI fills with the tunnel token."
  value       = "/alotempo/${var.name}/cloudflared/tunnel-token"
}

output "tunnel_token_kms_key_alias" {
  description = "KMS alias used to encrypt the tunnel token parameter."
  value       = aws_kms_alias.edge.name
}

output "hostname" {
  description = "Public hostname."
  value       = var.hostname
}

output "kms_key_arn" {
  description = "Key encrypting the tunnel token, connector logs and the platform parameters."
  value       = aws_kms_key.edge.arn
}
