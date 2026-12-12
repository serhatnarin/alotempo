output "organization_id" {
  description = "SellTickets AWS Organization ID."
  value       = data.aws_organizations_organization.this.id
}

output "ou_ids" {
  description = "alotempo organizational unit IDs by name."
  value       = merge(local.ou_ids, { alotempo = aws_organizations_organizational_unit.alotempo.id })
}

output "account_ids" {
  description = "alotempo member account IDs by name."
  value       = { for k, a in aws_organizations_account.member : k => a.id }
}
