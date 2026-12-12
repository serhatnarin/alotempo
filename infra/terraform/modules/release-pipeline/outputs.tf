output "bucket_name" {
  description = "Release bucket; CI uploads bundles to bundles/release.zip."
  value       = aws_s3_bucket.release.id
}

output "bundle_key" {
  description = "Object key of the release bundle that starts the pipeline."
  value       = local.bundle_key
}

output "pipeline_name" {
  description = "Production release pipeline."
  value       = aws_codepipeline.release.name
}

output "kms_key_arn" {
  description = "Key for release bundles, artefacts and the workloads state."
  value       = aws_kms_key.release.arn
}

output "plan_log_group_arn" {
  description = "Log group holding the plans the owner reviews."
  value       = aws_cloudwatch_log_group.plan.arn
}
