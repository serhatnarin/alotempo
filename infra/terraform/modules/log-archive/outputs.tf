output "cloudtrail_bucket_name" {
  description = "Bucket the organization trail writes to."
  value       = aws_s3_bucket.cloudtrail.id
}

output "config_bucket_name" {
  description = "Bucket every AWS Config recorder delivers to."
  value       = aws_s3_bucket.config.id
}

output "kms_key_arn" {
  description = "Key encrypting all audit evidence."
  value       = aws_kms_key.logs.arn
}
