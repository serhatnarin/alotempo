output "identity_arn" {
  description = "SES identity of the sending domain."
  value       = aws_sesv2_email_identity.domain.arn
}

output "configuration_set_name" {
  description = "SES configuration set every platform message uses."
  value       = aws_sesv2_configuration_set.this.configuration_set_name
}

output "configuration_set_arn" {
  description = "ARN of the configuration set (for IAM conditions)."
  value       = aws_sesv2_configuration_set.this.arn
}

output "from_address" {
  description = "Sender address of platform messages."
  value       = "no-reply@${var.domain}"
}
