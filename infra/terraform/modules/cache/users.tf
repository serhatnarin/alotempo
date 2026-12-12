# Role-based access control with IAM authentication: no password exists for
# the application user, so there is no secret to store, leak or rotate.
# Workloads authenticate with a short-lived SigV4 token signed by their
# task role (elasticache:Connect on this replication group and user).
# A VALKEY-engine user group has no default user: ElastiCache turns the
# built-in default user off when the group is attached.

resource "aws_elasticache_user" "app" {
  # IAM authentication requires user_id and user_name to be identical.
  user_id       = "${local.identifier}-app"
  user_name     = "${local.identifier}-app"
  engine        = "valkey"
  access_string = "on ~* &* +@all -@admin -@dangerous +info +flushdb"
  authentication_mode {
    type = "iam"
  }
}

resource "aws_elasticache_user_group" "this" {
  user_group_id = "${local.identifier}-valkey"
  engine        = "valkey"
  user_ids      = [aws_elasticache_user.app.user_id]
}
