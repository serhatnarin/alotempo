output "access_portal_identity_store_id" {
  description = "Identity Store of the organization instance; the access portal URL is https://<id>.awsapps.com/start."
  value       = local.identity_store_id
}

output "group_ids" {
  description = "Identity Store group IDs by name."
  value       = { for k, g in aws_identitystore_group.this : k => g.group_id }
}

output "permission_set_arns" {
  description = "Permission set ARNs by name."
  value       = local.permission_set_arns
}
