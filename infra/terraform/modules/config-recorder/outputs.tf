output "recorder_name" {
  description = "AWS Config recorder name."
  value       = aws_config_configuration_recorder_status.this.name
}
