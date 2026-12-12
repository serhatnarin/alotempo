# --- Security Hub: central configuration for the alotempo OU ---------------
data "aws_region" "home" {}

resource "aws_securityhub_finding_aggregator" "this" {
  provider     = aws.security
  linking_mode = "NO_REGIONS"
  depends_on   = [aws_securityhub_organization_admin_account.this]
}

resource "aws_securityhub_organization_configuration" "this" {
  provider              = aws.security
  auto_enable           = false
  auto_enable_standards = "NONE"
  organization_configuration {
    configuration_type = "CENTRAL"
  }
  depends_on = [aws_securityhub_finding_aggregator.this]
}

resource "aws_securityhub_configuration_policy" "alotempo" {
  provider    = aws.security
  name        = "alotempo-baseline"
  description = "Security Hub on, AWS Foundational Security Best Practices and CIS benchmark, every control enabled."

  configuration_policy {
    service_enabled       = true
    enabled_standard_arns = [for s in var.securityhub_standards : "arn:aws:securityhub:${data.aws_region.home.region}::${s}"]
    security_controls_configuration {
      disabled_control_identifiers = []
    }
  }

  depends_on = [aws_securityhub_organization_configuration.this]
}

# Only the alotempo OU: other SellTickets workloads are not affected.
resource "aws_securityhub_configuration_policy_association" "alotempo" {
  provider  = aws.security
  policy_id = aws_securityhub_configuration_policy.alotempo.id
  target_id = data.terraform_remote_state.organization.outputs.ou_ids["alotempo"]
}
