output "deploy_role_arn" {
  description = "Role GitHub Actions assumes to deploy this account."
  value       = aws_iam_role.deploy.arn
}

output "permissions_boundary_arn" {
  description = "Boundary every Terraform-created role in this account must carry."
  value       = aws_iam_policy.boundary.arn
}
