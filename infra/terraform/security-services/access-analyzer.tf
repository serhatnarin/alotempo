# --- IAM Access Analyzer: anything shared outside the organization ---------
resource "aws_accessanalyzer_analyzer" "organization" {
  provider      = aws.security
  analyzer_name = "alotempo-organization"
  type          = "ORGANIZATION"
  depends_on    = [aws_organizations_delegated_administrator.this, aws_iam_service_linked_role.access_analyzer]
}
