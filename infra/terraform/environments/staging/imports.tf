# The first staging apply (d6f7a7f) created this parameter group, then AWS
# rejected a parameter value, so Terraform never recorded it in state.
# Adopt it declaratively instead of deleting it outside Terraform.
import {
  to = module.environment.module.database.aws_db_parameter_group.this
  id = "alotempo-staging-postgres18"
}
